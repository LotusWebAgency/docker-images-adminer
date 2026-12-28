<?php

/** What the export plugins share. The one rule: a dump that did not finish never becomes a complete
 *  compressed frame, so `zstd -t` / `gzip -t` and restore.php refuse it.
 *
 *   DumpPipe          a compressor process fed without deadlocks
 *   NativeDump        the checks and the streaming of the mysqldump / pg_dump exports
 *   AdminerDumpGuard  notices that Adminer's own dump went wrong, and spoils the file
 *
 * @author Vasilii Dementev
 * @license https://www.apache.org/licenses/LICENSE-2.0
 */

/** A compressor reading from us and writing to us. Both directions go through stream_select(): a
 *  blocking write of the input while the compressor is blocked writing its output hangs both. */
final class DumpPipe
{
    /** @var resource */
    private $proc;
    /** @var array<int, resource> the compressor's stdin, stdout and stderr */
    private $pipes;
    private $errors = '';
    private $poison;

    private function __construct($proc, array $pipes, string $poison)
    {
        $this->proc = $proc;
        $this->pipes = $pipes;
        $this->poison = $poison;
    }

    /** @param string $poison the start of a frame that never ends, sent after a failed dump */
    static function start(array $argv, string $poison): ?self
    {
        $proc = proc_open($argv, array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
        if (!is_resource($proc)) {
            return null;
        }
        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }
        return new self($proc, $pipes, $poison);
    }

    /** Write all of $data and return what the compressor produced meanwhile; null when it is gone. */
    function write(string $data): ?string
    {
        $out = '';
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $read = array(1 => $this->pipes[1], 2 => $this->pipes[2]);
            $write = array($this->pipes[0]);
            $except = null;
            if (@stream_select($read, $write, $except, 1) === false) {
                usleep(10000); // interrupted by a signal
                continue;
            }
            foreach ($read as $pipe) {
                $out .= $this->take($pipe);
            }
            if ($write) {
                $written = @fwrite($this->pipes[0], substr($data, $offset, 65536));
                if ($written === false) {
                    return null;
                }
                $offset += $written;
            }
        }
        return $out . $this->take($this->pipes[1]);
    }

    /** Run a dump client and compress what it writes; null on success, else what went wrong.
     *
     * @param callable $emit   gets the compressed bytes
     * @param callable|null $filter fn(string $chunk, bool $end): string, applied to the client's output
     */
    function pump(array $argv, array $env, callable $emit, ?callable $filter = null): ?string
    {
        $source = proc_open($argv, array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes, null, $env);
        if (!is_resource($source)) {
            return 'could not start ' . $argv[0];
        }
        fclose($pipes[0]);
        $open = array(1 => $pipes[1], 2 => $pipes[2]);
        foreach ($open as $pipe) {
            stream_set_blocking($pipe, false);
        }
        $errors = '';
        $failure = null;
        $send = function (string $sql) use ($emit, &$failure) {
            $out = $this->write($sql);
            if ($out === null) {
                $failure = 'the compressor stopped';
                return;
            }
            $emit($out);
        };
        while ($open && $failure === null) {
            $read = $open;
            $write = $except = null;
            if (@stream_select($read, $write, $except, 1) === false) {
                usleep(10000);
                continue;
            }
            foreach ($read as $pipe) {
                $n = (int)array_search($pipe, $open, true);
                $chunk = (string)fread($pipe, 65536);
                if ($chunk === '') {
                    if (feof($pipe)) {
                        fclose($pipe);
                        unset($open[$n]);
                    }
                } elseif ($n === 2) {
                    $errors = substr($errors . $chunk, -4000);
                } else {
                    $send($filter ? $filter($chunk, false) : $chunk);
                }
            }
            if (connection_aborted()) {
                $failure = 'the client went away';
            }
        }
        if ($failure !== null) {
            proc_terminate($source, 9);
            foreach ($open as $pipe) {
                fclose($pipe);
            }
            proc_close($source);
            return $failure;
        }
        $status = proc_close($source);
        if ($status !== 0) {
            return "exit code $status\n\n" . trim($errors);
        }
        if ($filter) {
            $send($filter('', true));
        }
        if (trim($errors) !== '') {
            error_log('[export] ' . basename($argv[0]) . ': ' . trim($errors));
        }
        return $failure;
    }

    /** End the input and hand the rest of the frame to $emit; false when the compressor failed. */
    function finish(callable $emit): bool
    {
        fclose($this->pipes[0]);
        $open = array(1 => $this->pipes[1], 2 => $this->pipes[2]);
        while ($open) {
            $read = $open;
            $write = $except = null;
            if (@stream_select($read, $write, $except, 1) === false) {
                usleep(10000);
                continue;
            }
            foreach ($read as $pipe) {
                $n = (int)array_search($pipe, $open, true);
                $chunk = (string)fread($pipe, 65536);
                if ($chunk !== '') {
                    if ($n === 1) {
                        $emit($chunk);
                    } else {
                        $this->errors = substr($this->errors . $chunk, -4000);
                    }
                } elseif (feof($pipe)) {
                    fclose($pipe);
                    unset($open[$n]);
                }
            }
        }
        $status = proc_close($this->proc);
        if ($status !== 0) {
            error_log("[export] compressor exit code $status: " . trim($this->errors));
        }
        return $status === 0;
    }

    /** Kill the compressor before it can close its frame. The return value goes after whatever was
     *  already sent, so the file is invalid even if it ends on a block boundary or is empty. */
    function abort(): string
    {
        proc_terminate($this->proc, 9);
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($this->proc);
        return $this->poison;
    }

    private function take($pipe): string
    {
        $data = '';
        while (($chunk = fread($pipe, 65536)) !== false && $chunk !== '') {
            if ($pipe === $this->pipes[2]) {
                $this->errors = substr($this->errors . $chunk, -4000);
            } else {
                $data .= $chunk;
            }
        }
        return $data;
    }
}

/** The mysqldump and pg_dump exports: they exist only on the Export page, dump exactly what is
 *  selected there and refuse anything they cannot map. */
final class NativeDump
{
    const CONTROL = '~[\x00-\x1f\x7f]~';

    /** Offered only on the Export page of one database: the table-data and SQL command pages select
     *  rows, which a native client cannot express, and a whole-server dump is Adminer's job. */
    static function offered(string $driver): bool
    {
        return function_exists('proc_open') && is_executable('/usr/bin/zstd')
            && defined('Adminer\\DRIVER') && \Adminer\DRIVER === $driver
            && defined('Adminer\\DB') && \Adminer\DB !== ''
            && self::onExportPage();
    }

    private static function onExportPage(): bool
    {
        return isset($_GET['dump']) && !isset($_GET['select']) && !isset($_GET['sql'])
            && !isset($_GET['import']) && !isset($_POST['export']);
    }

    static function refuse(string $message, int $status = 400): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $message . "\n";
        exit;
    }

    /** @return array{0: array<string,string>, 1: string, 2: string} server parts, user, password */
    static function connection(string $driver, string $label): array
    {
        if (!self::offered($driver)) {
            self::refuse("The $label export exists only on the Export page of one database, on its own kind of server. Nothing was exported; choose another output.");
        }
        if (($_POST['format'] ?? '') !== 'sql') {
            self::refuse("The $label export writes SQL only: choose the SQL format, or another output.");
        }
        $credentials = \Adminer\adminer()->credentials();
        list($server, $user, $password) = $credentials;
        if (preg_match(self::CONTROL, $server . $user . $password . \Adminer\DB)) {
            self::refuse('Control characters are not allowed in the server, user, password or database name.');
        }
        $parts = \Adminer\parse_server($server);
        if (!$parts) {
            self::refuse('Invalid server.');
        }
        return array($parts, (string)$user, (string)$password);
    }

    static function tableStyle(): string
    {
        $style = $_POST['table_style'] ?? '';
        if (!in_array($style, array('', 'DROP+CREATE', 'CREATE'), true)) {
            self::refuse('This table style cannot be mapped to the native client. Nothing was exported.');
        }
        return $style;
    }

    static function dataStyle(): string
    {
        $style = $_POST['data_style'] ?? '';
        if (!in_array($style, array('', 'INSERT'), true)) {
            self::refuse('The native export cannot apply this data style: choose INSERT or none, or another output. Nothing was exported.');
        }
        return $style;
    }

    /** The posted list of $key, every name checked against $known. */
    static function posted(string $key, array $known): array
    {
        $names = $_POST[$key] ?? array();
        if (!is_array($names)) {
            self::refuse("Invalid $key list. Nothing was exported.");
        }
        foreach ($names as $name) {
            if (!is_string($name) || !in_array($name, $known, true)) {
                self::refuse('Unknown name in the selection: ' . (is_string($name) ? $name : '(not a string)') . '. Nothing was exported.');
            }
        }
        return $names;
    }

    /** What tables[] (structure) and data[] (rows) select, after the two styles.
     *
     * @param array $listing Adminer's tables_list(): name => type
     * @return array{0: string, 1: string[], 2: string[], 3: string[], 4: string[]}
     *         table style, structure, data, every name, the names that have rows
     */
    static function selection(array $listing): array
    {
        $tableStyle = self::tableStyle();
        $dataStyle = self::dataStyle();
        $all = $withRows = array();
        foreach ($listing as $name => $type) {
            $all[] = (string)$name;
            if ($type === null || preg_match('~table~i', (string)$type)) {
                $withRows[] = (string)$name;
            }
        }
        $tables = self::posted('tables', $all);
        $data = self::posted('data', $all);
        $structure = $tableStyle !== '' ? array_values(array_intersect($all, $tables)) : array();
        $rows = $dataStyle !== '' ? array_values(array_intersect($withRows, $data)) : array();
        if (!$structure && !$rows) {
            self::refuse('Nothing to export: select at least one table together with a table or data style.');
        }
        return array($tableStyle, $structure, $rows, $all, $withRows);
    }

    /** Run the client passes through zstd as the response, then exit. Until 64 KiB of output exist
     *  (or the dump finished) a failure is an error page; after that the frame is left broken.
     *
     * @param list<list<string>> $passes argv of each client run, concatenated into one dump
     */
    static function stream(string $label, array $passes, array $env, string $identifier,
        string $prefix = '', string $suffix = '', ?callable $filter = null): void
    {
        ignore_user_abort(true); // a client that went away is handled here: kill, then leave
        $filename = \Adminer\adminer()->dumpFilename($identifier) . '.sql.zst';
        session_write_close();

        $pipe = DumpPipe::start(array('/usr/bin/zstd', '-c', '-3', '-T0', '--no-progress'), "\x28\xb5\x2f\xfd");
        if (!$pipe) {
            self::refuse("$label failed: zstd could not be started.", 500);
        }
        $held = '';
        $sent = false;
        $headers = function () use ($filename) {
            header('Content-Type: application/zstd');
            header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
        };
        $emit = function (string $bytes) use (&$held, &$sent, $headers) {
            if ($bytes === '') {
                return;
            }
            if (!$sent) {
                $held .= $bytes;
                if (strlen($held) < 65536) {
                    return;
                }
                $headers();
                $sent = true;
                $bytes = $held;
                $held = '';
            }
            echo $bytes;
            flush();
        };
        $write = function (string $sql) use ($pipe, $emit): ?string {
            $out = $pipe->write($sql);
            if ($out === null) {
                return 'the compressor stopped';
            }
            $emit($out);
            return null;
        };

        $error = $prefix !== '' ? $write($prefix) : null;
        foreach ($passes as $argv) {
            $error = $error ?? $pipe->pump($argv, $env, $emit, $filter);
        }
        if ($error === null && $suffix !== '') {
            $error = $write($suffix);
        }
        if ($error === null) {
            if (!$pipe->finish($emit)) {
                $error = 'the compressor failed';
                $poison = "\x28\xb5\x2f\xfd";
            }
        } else {
            $poison = $pipe->abort();
        }

        if ($error !== null) {
            error_log("[export] $label failed: " . substr($error, 0, 1000));
            if (!$sent) {
                self::refuse("$label failed: " . substr($error, 0, 2000), 500);
            }
            echo $poison;
            exit;
        }
        if (!$sent) {
            $headers();
            echo $held;
        }
        exit; // don't let Adminer's row-iteration flow run
    }
}

/** Adminer's own dump writes a failed query into the file as a comment and carries on, and a
 *  MySQL query that is killed midway just ends early. On MySQL, MariaDB and PostgreSQL every query
 *  of an export is watched: one failure and the compressing outputs leave their frame unfinished
 *  (they ask here at their end), and an SQL text or file output gets a statement no server accepts.
 *  Adminer's own gzip output writes a complete member per chunk, so it is replaced here by one
 *  streaming member, finished only when the dump is whole. */
class AdminerDumpGuard extends Adminer\Plugin
{
    /** A syntax error for mysql and psql, so Fast Restore does not report such a file as restored. */
    const SQL_POISON = "\n\nEXPORT FAILED, THIS DUMP IS INCOMPLETE;\n";

    private static $failed = false;
    private static $watching = false;
    /** The result of the latest query: an unbuffered one reports a failed fetch only while it lives. */
    private static $result = null;

    static function failed(): bool
    {
        return self::$failed || connection_aborted() || self::crashed();
    }

    private static function crashed(): bool
    {
        $error = error_get_last();
        return $error
            && ($error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR));
    }

    private static function fail(string $reason): void
    {
        self::$failed = true;
        error_log('[export] ' . substr($reason, 0, 1000));
    }

    /** From the first call of an export on; the other pages are none of the guard's business. */
    private static function watch(): bool
    {
        if (!self::$watching && isset($_POST['output']) && in_array(\Adminer\DRIVER, array('server', 'pgsql'), true)) {
            self::$watching = true;
            // A fatal error never reaches dumpFooter().
            register_shutdown_function(static function () {
                if (self::crashed()) {
                    self::poison();
                }
            });
        }
        return self::$watching;
    }

    /** Adminer's own gzip output, as one member. */
    function dumpHeaders($identifier, $multi_table = false)
    {
        if (($_POST['output'] ?? '') !== 'gz') {
            return null;
        }
        $format = preg_match('~sql~', $_POST['format'] ?? '') ? 'sql' : ($multi_table ? 'tar' : 'csv');
        header('Content-Type: application/x-gzip');
        $context = deflate_init(ZLIB_ENCODING_GZIP);
        ob_start(static function (string $data, int $state) use ($context): string {
            $flush = ZLIB_NO_FLUSH;
            if ($state & PHP_OUTPUT_HANDLER_FINAL) {
                // Without ZLIB_FINISH there is no trailer, and `gzip -t` refuses the file.
                $flush = self::failed() ? ZLIB_SYNC_FLUSH : ZLIB_FINISH;
            }
            return (string)deflate_add($context, $data, $flush);
        }, 65536);
        return $format;
    }

    function executeQuery($query, $execute)
    {
        if (!self::$watching) {
            return null;
        }
        self::$result = $execute();
        if (self::$result === false) {
            $connection = \Adminer\connection();
            self::fail('a query failed during the dump: ' . ($connection ? $connection->error : '') . ' -- ' . $query);
        }
        return self::$result;
    }

    function dumpDatabase($db)
    {
        self::watch();
        return null;
    }

    function dumpTable($table, $style, $view = 0)
    {
        self::watch();
        return null;
    }

    /** Run Adminer's own dumpData(), then ask whether the rows stopped before the end. */
    function dumpData($table, $style, $query, array $select = array(), array $where = array(), array $group = array(), array $order = array())
    {
        if (!self::watch()) {
            return null;
        }
        self::$result = null;
        (new \Adminer\Adminer())->dumpData($table, $style, $query, $select, $where, $group, $order);
        $connection = \Adminer\connection();
        if ($style && (!empty($connection->errno)
            || (self::$result instanceof \PDOStatement && !in_array(self::$result->errorCode(), array(null, '', '00000'), true)))
        ) {
            self::fail('reading the rows of a table failed: ' . $connection->error);
        }
        self::$result = null;
        return true; // done, Adminer's own dumpData() must not run again
    }

    /** The end of the dump: a connection lost on the way fails it, and an SQL text is marked. */
    function dumpFooter()
    {
        if (!self::watch()) {
            return null;
        }
        if (!\Adminer\connection()->query('SELECT 1')) {
            self::fail('the database connection was lost during the dump');
        }
        if (self::$failed) {
            self::poison();
        }
        return null;
    }

    /** Mark an SQL text or file output of Adminer's own. A compressed one is left unfinished
     *  instead, and nothing restores a CSV. */
    private static function poison(): void
    {
        $output = (string)($_POST['output'] ?? '');
        if (($output === 'text' || $output === 'file') && preg_match('~sql~', (string)($_POST['format'] ?? ''))) {
            echo self::SQL_POISON;
        }
    }
}
