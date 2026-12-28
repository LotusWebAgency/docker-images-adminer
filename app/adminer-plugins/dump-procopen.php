<?php

/** Streaming parallel-compression Adminer plugins
 *
 * This file ships TWO Adminer plugins that pipe Adminer's dump output through
 * an external compressor via `proc_open` so that all CPU cores can be used:
 *
 *   - AdminerDumpPigz   →  output value `pigz`  →  *.sql.gz  (pigz -c -6)
 *   - AdminerDumpPzst   →  output value `pzst`  →  *.sql.zst (zstd -c -3 -T0)
 *
 * Why proc_open instead of `gzencode()` / `zstd_compress_add()`:
 *   PHP's built-in zlib/zstd extensions are single-threaded. On the 16-core
 *   prod host the dump pipeline becomes CPU-bound on one core. Shelling out
 *   to pigz/zstd CLI uses every core and finishes in a fraction of the time,
 *   shrinking the window in which an HTTP/2 flow-control stall, a Cloudflare
 *   idle timeout, or a MySQL net_write_timeout can kill the connection.
 *
 * Why proc_open and not exec/popen:
 *   - The image's php.ini deliberately disables exec/system/shell_exec/passthru.
 *   - `proc_open` is enabled and accepts an argv array (no shell parsing →
 *     no injection vector).
 *
 * Why a trait instead of an abstract base class:
 *   Adminer's `Plugins` bootstrap auto-instantiates every declared subclass
 *   of `Adminer\Plugin` (`Cannot instantiate abstract class …` otherwise).
 *   A trait stays invisible to that scan.
 *
 * Adminer plugin gotchas (already burned by these on the zstd plugin):
 *   - `dumpHeaders()` MUST return a NON-EMPTY STRING (the underlying format
 *     identifier, e.g. "sql"). Returning bool/null trips Adminer's loose
 *     equality `$Mc == "tar"` and enters tar-archive mode → garbage output.
 *   - Adminer's outer wrapper sets `Content-Disposition` itself, building
 *     filename as `<dumpFilename>.<format>.<output>` — so the radio value
 *     ("pigz" / "pzst") doubles as the file extension. We use "pigz" rather
 *     than "gz" so we don't collide with Adminer's built-in `output=gz`.
 *
 * A dump that fails (or whose client goes away) leaves the compressed stream unfinished, see
 * dump-pipeline.php.
 *
 * @author Vasilii Dementev
 * @license https://www.apache.org/licenses/LICENSE-2.0
 */

require_once __DIR__ . '/dump-pipeline.php';


/** Shared streaming-through-subprocess implementation. Concrete plugins
 *  define key()/label()/argv()/contentType()/poison()/isAvailable() and `use` this. */
trait AdminerProcOpenCompressTrait
{
    /** @var DumpPipe|null the running compressor */
    private $pipe = null;

    function dumpOutput()
    {
        if (!function_exists('proc_open') || !$this->isAvailable()) {
            return array();
        }
        return array($this->key() => $this->label());
    }

    function dumpHeaders($identifier, $multi_table = false)
    {
        if (($_POST['output'] ?? '') !== $this->key()) {
            return null;
        }

        $format = preg_match('~sql~', $_POST['format'] ?? '')
            ? 'sql'
            : ($multi_table ? 'tar' : 'csv');

        $this->pipe = DumpPipe::start($this->argv(), $this->poison());
        if (!$this->pipe) {
            NativeDump::refuse('The compressor could not be started.', 500);
        }

        self::tuneDumpSession();

        header('Content-Type: ' . $this->contentType());

        // Adminer's `dump_headers()` wrapper builds Content-Disposition as
        //   <dumpFilename>.<format>.<output-value>
        // — so output=pigz would land us at `dump.sql.pigz` even though the
        // body is a standard gzip stream. Override at send time so the
        // radio-button value never doubles as the file extension.
        $base = \Adminer\adminer()->dumpFilename($identifier);
        $fixedFilename = $base . '.' . $format . '.' . $this->fileExtension();
        header_register_callback(function () use ($fixedFilename) {
            header(
                'Content-Disposition: attachment; filename="'
                    . addslashes($fixedFilename) . '"',
                true
            );
        });

        // Bounded buffer — each callback gets at most ~64 KiB of raw SQL (or one longer statement).
        ob_start(array($this, 'pipeChunk'), 65536);

        return $format;
    }

    /** File extension to advertise on the response (e.g. "gz", "zst"). */
    abstract protected function fileExtension(): string;

    /**
     * Issue per-session MySQL pragmas that skip work we don't need during a
     * dump. All are best-effort — some require SYSTEM_VARIABLES_ADMIN /
     * SESSION_VARIABLES_ADMIN; failures are silently ignored so a low-privilege
     * Adminer user still gets a working dump (just without the speedup).
     *
     * MySQL/MariaDB only — every statement below is MySQL syntax. The
     * compressors themselves are driver-agnostic and stay available on
     * PostgreSQL, SQLite, MS SQL, Oracle and the rest.
     */
    private static function tuneDumpSession(): void
    {
        if (!defined('Adminer\\DRIVER') || \Adminer\DRIVER !== 'server') {
            return;
        }
        $conn = Adminer\connection();
        if (!$conn) {
            return;
        }
        // Skip the slow-query-log evaluation path entirely for this connection.
        // Saves the per-query "is this slow?" branch + the 1-in-10 file write.
        @$conn->query('SET SESSION slow_query_log = 0');
        @$conn->query('SET SESSION long_query_time = 31536000');  // ≈ 1 year — no query qualifies as slow
        @$conn->query('SET SESSION sql_log_off = 1');             // skip the general log too (no-op if off)

        // Disable binlog for this session. SELECTs aren't written to binlog
        // anyway, but Adminer issues SET / temp-table commands that are; this
        // shaves the binlog-row-image computation off them.
        @$conn->query('SET SESSION sql_log_bin = 0');

        // Long network timeouts in case the dump streams for an hour over a
        // slow link — independent of primary.cnf's global net_*_timeout.
        @$conn->query('SET SESSION net_read_timeout = 14400');
        @$conn->query('SET SESSION net_write_timeout = 14400');

        // Use the same consistent-snapshot trick mysqldump --single-transaction
        // uses: for InnoDB this reads a stable point-in-time view without
        // taking table locks. No-op for non-InnoDB tables.
        @$conn->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        @$conn->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    }

    /** ob_start callback. Returns whatever compressed bytes are ready. After a failure the
     *  compressor is gone and the rest of the SQL is dropped, never sent uncompressed. */
    function pipeChunk($string, $state)
    {
        if ($this->pipe === null) {
            return '';
        }
        $end = (bool)($state & PHP_OUTPUT_HANDLER_FINAL);
        $out = connection_aborted() ? null : $this->pipe->write($string);
        if ($out !== null && $end && !AdminerDumpGuard::failed()) {
            $done = $this->pipe->finish(function (string $bytes) use (&$out) {
                $out .= $bytes;
            });
            $this->pipe = null;
            return $done ? $out : $out . $this->poison();
        }
        if ($out === null || $end) {
            $poison = $this->pipe->abort();
            $this->pipe = null;
            return $out . $poison;
        }
        return $out;
    }
}


/** Parallel gzip via pigz. Produces a standard *.sql.gz consumable by any
 *  gzip-aware tool (gunzip / tar -xzf / etc.). */
class AdminerDumpPigz extends Adminer\Plugin
{
    use AdminerProcOpenCompressTrait;

    private function key(): string             { return 'pigz'; }
    private function label(): string           { return 'gzip (pigz, parallel)'; }
    private function contentType(): string     { return 'application/gzip'; }
    private function poison(): string          { return "\x1f\x8b\x08\x00"; }
    protected function fileExtension(): string { return 'gz'; }

    private function isAvailable(): bool
    {
        return is_executable('/usr/bin/pigz');
    }

    private function argv(): array
    {
        // -c: write to stdout; -6: default compression level.
        // pigz autodetects the number of online processors when -p is omitted.
        return array('/usr/bin/pigz', '-c', '-6');
    }

    protected $translations = array(
        'cs' => array('gzip (pigz, parallel)' => 'gzip (pigz, paralelní)'),
        'de' => array('gzip (pigz, parallel)' => 'gzip (pigz, parallel)'),
        'fr' => array('gzip (pigz, parallel)' => 'gzip (pigz, parallèle)'),
        'es' => array('gzip (pigz, parallel)' => 'gzip (pigz, paralelo)'),
        'ru' => array('gzip (pigz, parallel)' => 'gzip (pigz, параллельный)'),
        'ja' => array('gzip (pigz, parallel)' => 'gzip (pigz、並列)'),
    );
}


/** Parallel zstd via the zstd CLI with -T0 (all cores).
 *  Distinct from `AdminerDumpZstd` (in dump-zstd.php), which uses the
 *  in-process php-ext-zstd streaming API on a single core. */
class AdminerDumpPzst extends Adminer\Plugin
{
    use AdminerProcOpenCompressTrait;

    private function key(): string             { return 'pzst'; }
    private function label(): string           { return 'Zstandard (zstd CLI, parallel)'; }
    private function contentType(): string     { return 'application/zstd'; }
    private function poison(): string          { return "\x28\xb5\x2f\xfd"; }
    protected function fileExtension(): string { return 'zst'; }

    private function isAvailable(): bool
    {
        return is_executable('/usr/bin/zstd');
    }

    private function argv(): array
    {
        // -c: write to stdout; -3: default level; -T0: use all online cores;
        // --no-progress: silence progress meter so stderr stays clean.
        return array('/usr/bin/zstd', '-c', '-3', '-T0', '--no-progress');
    }

    protected $translations = array(
        'cs' => array('Zstandard (zstd CLI, parallel)' => 'Zstandard (zstd CLI, paralelní)'),
        'de' => array('Zstandard (zstd CLI, parallel)' => 'Zstandard (zstd CLI, parallel)'),
        'fr' => array('Zstandard (zstd CLI, parallel)' => 'Zstandard (zstd CLI, parallèle)'),
        'es' => array('Zstandard (zstd CLI, parallel)' => 'Zstandard (zstd CLI, paralelo)'),
        'ru' => array('Zstandard (zstd CLI, parallel)' => 'Zstandard (zstd CLI, параллельный)'),
        'ja' => array('Zstandard (zstd CLI, parallel)' => 'Zstandard (zstd CLI、並列)'),
    );
}
