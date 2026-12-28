<?php

/**
 * Fast Database Restore — companion page to Adminer
 *
 * Receives an uploaded SQL dump (.sql, .sql.gz, or .sql.zst), then shells out
 * to the native CLI:
 *
 *   MySQL/MariaDB   checks, then decompressor | mysql --defaults-extra-file=…
 *   PostgreSQL      { BEGIN; decompressor; COMMIT; check; } | psql -v ON_ERROR_STOP=1 -f -
 *
 * Failure semantics:
 *   - PostgreSQL restores run in one transaction: the stream is `BEGIN;`, the
 *     dump, `COMMIT;`, and the COMMIT is only sent when the decompressor finished
 *     cleanly, so an error, or a compressed dump that turns out truncated or
 *     corrupt, rolls everything back (psql ending with the transaction open
 *     makes the server roll it back). A restore only counts as done when psql
 *     also printed a random sentinel after the COMMIT, from outside any open
 *     transaction: a dump that ends inside a COPY block swallows the COMMIT as
 *     data and psql still exits 0. A second marker goes out just before the
 *     COMMIT: with it and without the sentinel the outcome is unknown, and the
 *     page says so. One exception: plain pg_dump output that
 *     contains large objects carries its own BEGIN/COMMIT around them, so a later
 *     failure can leave what came before that COMMIT committed. And because it
 *     is one transaction, CREATE INDEX CONCURRENTLY, VACUUM and the like in a
 *     dump fail.
 *   - MySQL/MariaDB has no such option: DDL commits implicitly, so a restore that
 *     fails halfway leaves the statements before the failure applied. Restore into
 *     an empty database, or one you can drop. What can be checked beforehand is:
 *     a truncated or corrupt .gz/.zst, and a mysqldump file without its
 *     "-- Dump completed" line, are refused before anything reaches the server
 *     (the compressed file is decompressed once more for this).
 *   - The pipeline runs with `pipefail`, so a truncated or corrupt .gz/.zst is
 *     reported as a failure even when the client itself saw a clean end of input.
 *   - Everything runs in its own process group under a wall-clock limit counted
 *     from the start of the request (the upload included): max_execution_time
 *     (php.ini, 14400 s by default) minus a margin of 60 s (a quarter of the
 *     limit when that is shorter), so the group is killed, the work directory
 *     removed and the "Restore STOPPED" page rendered before the outer limits
 *     fire. Those must stay above max_execution_time: nginx fastcgi_read_timeout
 *     and fastcgi_send_timeout (nginx flavor) and FPM request_terminate_timeout
 *     (nginx and fpm flavors; 30 s above it by default). To allow longer
 *     restores raise all of them together; the standalone flavor has only
 *     max_execution_time. The connect timeout of both clients is 30 s.
 *
 * Pairs with the `dump-mysqldump.php` / `dump-pgdump.php` Adminer plugins:
 * those produce the .sql.zst, this one ingests it. End-to-end the path stays
 * in C-land (mysqldump / pg_dump / zstd / mysql / psql), bypassing Adminer's
 * row-by-row PHP iteration for ~order-of-magnitude speedup vs the built-in
 * Adminer import.
 *
 * Workflow guarantee — "upload first, then restore":
 *   PHP's multipart handler buffers the entire POST body to `upload_tmp_dir`
 *   BEFORE this script is invoked. By the time the script runs, the upload
 *   is complete on disk (regardless of how slow the client side was), so a
 *   subsequent client-network drop can't kill the import. We then move the
 *   tmp file to a stable path and stream it into mysql.
 *
 * Auth — relies on the user having an active Adminer session. Sessions are
 *   the same PHP session as Adminer because we session_start() the same way
 *   and the FastCGI script lives in the same PHP-FPM pool. The target of a
 *   restore has to be a server + username pair that Adminer has logged in to
 *   (AdminerFastRestoreLink::login() records it in the session only after the
 *   connection succeeded; a login that was merely posted does not count) and the
 *   posted password has to be the one that login used. The POST must carry
 *   Adminer's CSRF token. No login → bounce to Adminer's login page. (Password
 *   guessing is Adminer's own lockout's business: the posted password is only
 *   compared with the one of a login that already succeeded.)
 *
 * Client hardening — anyone can point Adminer at a database server they run, so
 *   the real boundary is that the clients can't be turned against the container,
 *   whatever the target and the dump say:
 *   - no user-supplied value is ever a bare argument: mysql gets one
 *     --option=value token per value, psql gets PG* environment variables, and
 *     both run with a fixed minimal environment and a private HOME;
 *   - mysql runs with --sandbox (no \!, system, source, tee) and
 *     --local-infile=0, and EDITOR/VISUAL point at /bin/false because the
 *     sandbox still allows \e;
 *   - psql runs with -X and gets the stream wrapped in \restrict / \unrestrict
 *     with a random key;
 *   - a dump can still make the mysql client reconnect elsewhere (`connect`) and
 *     carry the logged-in credentials along; see SECURITY.md;
 *   - the password file and the dump live in a private 0700 directory that is
 *     removed on every exit, including a client that went away.
 *
 * Routed at /restore.php next to Adminer's index.php (nginx: `location ~ \.php$`;
 *   standalone: php -S), or under whatever prefix Adminer is served from.
 *
 * @author Vasilii Dementev
 * @license https://www.apache.org/licenses/LICENSE-2.0
 */

declare(strict_types=1);

// Adminer's session uses the `adminer_sid` cookie, set on the path of the URL
// Adminer is served from (`/` here; behind a prefix, X-Forwarded-Prefix + `/`).
// To read Adminer's $_SESSION we have to use the same name and a cookie path
// that does not shadow it BEFORE session_start().
$cookiePath = (string)preg_replace('~\?.*~', '', (string)($_SERVER['REQUEST_URI'] ?? '/'));
if (preg_match('~^/[-\w.]~', (string)($_SERVER['HTTP_X_FORWARDED_PREFIX'] ?? ''))) {
    $cookiePath = $_SERVER['HTTP_X_FORWARDED_PREFIX'] . $cookiePath;
}
$cookiePath = strtr(substr($cookiePath, 0, (int)strrpos($cookiePath, '/') + 1), [';' => '%3B', ',' => '%2C']);
session_name('adminer_sid');
session_set_cookie_params([
    'path'     => $cookiePath,
    'secure'   => (!empty($_SERVER['HTTPS']) && strcasecmp((string)$_SERVER['HTTPS'], 'off') !== 0)
        || filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN),
    'httponly' => true,
    'samesite' => 'Lax',
]);

/**
 * Is there a login that Adminer verified in this session (recorded by
 * AdminerFastRestoreLink::login() after a successful connection) and still holds?
 * $_SESSION['pwds'][driver][server][username] is an array while the login is
 * live (null after a logout or a failed login); $verified[driver][server][username]
 * is the HMAC of the password that connected.
 *
 * @param string[]|null $servers accepted spellings of the server, null = any
 * @param string|null   $mac     HMAC of the posted password, null = any
 */
function hasLogin(array $pwds, array $verified, string $driver, ?array $servers = null, ?string $user = null, ?string $mac = null): bool
{
    foreach ((array)($verified[$driver] ?? []) as $server => $users) {
        if ($servers !== null && !in_array((string)$server, $servers, true)) {
            continue;
        }
        foreach ((array)$users as $name => $stored) {
            if ($user !== null && (string)$name !== $user) {
                continue;
            }
            if (!is_string($stored) || !is_array($pwds[$driver][$server][$name] ?? null)) {
                continue;
            }
            if ($mac === null || hash_equals($stored, $mac)) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Send a signal to a whole process group. posix_kill() is in the shipped
 * disable_functions, so the shell's own `kill` does it.
 */
function killGroup(int $pgid, string $signal): void
{
    if ($pgid <= 1) {
        return;
    }
    $k = proc_open(['/bin/sh', '-c', 'kill -s "$1" -- "-$2"', 'sh', $signal, (string)$pgid], [], $unused);
    if (is_resource($k)) {
        proc_close($k);
    }
}

/** Remove the private work directory (files only, one level). */
function removeWorkDir(string $dir): void
{
    foreach ((array)scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
}

// Adminer's own CSRF token: the random half XORed with the session's token,
// so verify_token() in Adminer accepts what this page issues and vice versa.
function csrfToken(string $sessionToken): string
{
    $rand = substr(bin2hex(random_bytes(strlen($sessionToken))), 0, strlen($sessionToken));
    return bin2hex($rand ^ $sessionToken) . ':' . $rand;
}

function csrfValid(string $sessionToken, string $posted): bool
{
    $parts = explode(':', $posted, 2);
    if (count($parts) !== 2 || strlen($parts[1]) !== strlen($sessionToken)) {
        return false;
    }
    return hash_equals(bin2hex($parts[1] ^ $sessionToken), $parts[0])
        && in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['', 'same-origin'], true);
}

// Auth gate: an authenticated Adminer session, not just a cookie. The cookie
// is attacker-chosen, and $_SESSION['pwds'] is filled when a login is POSTed,
// before Adminer has tried it; only $_SESSION['restore_logins'] says a
// connection succeeded.
if (empty($_COOKIE['adminer_sid'])) {
    header('Location: ./');
    exit;
}
session_start();
$sessionToken = $_SESSION['token'] ?? null;
$pwds = (array)($_SESSION['pwds'] ?? []);
$verified = (array)($_SESSION['restore_logins'] ?? []);
$loginKey = $_SESSION['restore_key'] ?? null;
if (!is_string($sessionToken) || $sessionToken === '' || !is_string($loginKey) || $loginKey === ''
    || !(hasLogin($pwds, $verified, 'server') || hasLogin($pwds, $verified, 'pgsql'))) {
    session_abort();
    header('Location: ./');
    exit;
}
$formToken = csrfToken($sessionToken);
// Do not hold the session lock for the length of a restore: other Adminer
// tabs would hang until it is done.
session_write_close();

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function fmtBytes(int $n): string
{
    if ($n < 1024) return $n . ' B';
    if ($n < 1024 * 1024) return number_format($n / 1024, 1) . ' KiB';
    if ($n < 1024 * 1024 * 1024) return number_format($n / 1024 / 1024, 1) . ' MiB';
    return number_format($n / 1024 / 1024 / 1024, 2) . ' GiB';
}

$msg = '';
$ok  = false;

// Which client to pipe into. The Fast Restore link passes ?engine= from the
// driver of the current Adminer connection; the form can override it.
$engine = (($_POST['engine'] ?? $_GET['engine'] ?? '') === 'pgsql') ? 'pgsql' : 'mysql';
$engineName  = ($engine === 'pgsql' ? 'PostgreSQL' : 'MySQL');
$clientName  = ($engine === 'pgsql' ? 'psql' : 'mysql');
$defaultPort = ($engine === 'pgsql' ? 5432 : 3306);

// PHP drops the whole body, token included, when it is over post_max_size: say that, not "CSRF".
$postMax = ini_parse_quantity((string)ini_get('post_max_size'));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $postMax > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postMax) {
    $msg = 'Upload failed: the request is larger than post_max_size (' . ini_get('post_max_size') . '). Nothing was restored.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrfValid($sessionToken, (string)($_POST['token'] ?? ''))) {
    $msg = 'Invalid CSRF token. Reload this page and submit the form again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_FILES['dump']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $code = $_FILES['dump']['error'] ?? UPLOAD_ERR_NO_FILE;
    $reasons = [
        UPLOAD_ERR_INI_SIZE   => 'the file is larger than upload_max_filesize (' . ini_get('upload_max_filesize') . ')',
        UPLOAD_ERR_FORM_SIZE  => 'the file is too large',
        UPLOAD_ERR_PARTIAL    => 'only part of the file arrived',
        UPLOAD_ERR_NO_FILE    => 'no file was sent',
        UPLOAD_ERR_NO_TMP_DIR => 'the server has no temporary directory',
        UPLOAD_ERR_CANT_WRITE => 'the server could not write the file (is /tmp full?)',
    ];
    $msg = 'Upload failed: ' . ($reasons[$code] ?? "error code $code") . '. Nothing was restored.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = trim((string)($_POST['host']     ?? ''));
    $port = (int)         ($_POST['port']     ?? $defaultPort);
    $user = trim((string)($_POST['user']     ?? ''));
    $pass =      (string)($_POST['password'] ?? '');
    $db   = trim((string)($_POST['db']       ?? ''));

    // Adminer names a server `host`, or `host:port` for a non-default port.
    $servers = ["$host:$port"];
    if ($port === $defaultPort) {
        $servers[] = $host;
    }

    if ($host === '' || $user === '' || $db === '') {
        $msg = 'Host, user, and database are required.';
    } elseif (preg_match('~[\x00-\x1f\x7f]~', $host . $user . $db . $pass)) {
        $msg = 'Control characters are not allowed in the target.';
    } elseif ($host[0] === '-' || $user[0] === '-' || $db[0] === '-') {
        $msg = 'Host, user, and database must not start with a dash.';
    } elseif ($port < 1 || $port > 65535) {
        $msg = 'Port must be between 1 and 65535.';
    } elseif (!hasLogin($pwds, $verified, $engine === 'pgsql' ? 'pgsql' : 'server', $servers, $user, hash_hmac('sha256', $pass, $loginKey))) {
        $msg = "No Adminer login for $user on $host:$port with this password in this session. Log in to that server in Adminer first.";
    } else {
        // ---- Private work directory ----------------------------------------
        // The password file and the staged dump live in a 0700 directory that
        // goes away on every exit: a normal end, a fatal error, a client that
        // disconnected (ignore_user_abort keeps the script running to the
        // cleanup), a failed client.
        ignore_user_abort(true);
        $work = '/tmp/restore-' . bin2hex(random_bytes(8));
        if (!mkdir($work, 0700)) {
            $work = '';
        } else {
            register_shutdown_function(static function () use ($work) {
                removeWorkDir($work);
            });
        }
        // ---- Stage the upload to a path the clients can read ---------------
        $staged = "$work/dump";
        if ($work === '' || !move_uploaded_file($_FILES['dump']['tmp_name'], $staged)) {
            $msg = 'Could not stage upload (move_uploaded_file failed).';
        } else {
            chmod($staged, 0600);
            $stagedSize = (int)filesize($staged);

            // ---- Detect compression by magic bytes ----------------------
            $fh = fopen($staged, 'rb');
            $magic = (string)fread($fh, 4);
            fclose($fh);

            if (strncmp($magic, "\x28\xb5\x2f\xfd", 4) === 0) {
                $decomp = '/usr/bin/zstd -dc';
                $fmt    = 'zstd';
            } elseif (strncmp($magic, "\x1f\x8b", 2) === 0) {
                $decomp = '/usr/bin/gunzip -c';
                $fmt    = 'gzip';
            } else {
                $decomp = '/bin/cat';
                $fmt    = 'plain SQL';
            }

            // ---- Environment and credentials, kept out of argv ----------
            // A fixed environment: nothing inherited from php-fpm, a private
            // HOME (no ~/.psqlrc, ~/.my.cnf, ~/.postgresql), EDITOR/VISUAL that
            // do nothing (mysql's --sandbox still allows \e). mysql reads the
            // password from a 0600 defaults file, psql from PGPASSWORD; either
            // way `/proc/<pid>/cmdline` stays clean. proc_open() replaces the
            // environment wholesale, so PATH is spelled out for the shell.
            $env = [
                'PATH'   => '/usr/local/bin:/usr/bin:/bin',
                'LANG'   => 'C.UTF-8',
                'HOME'   => $work,
                'TMPDIR' => $work,
                'EDITOR' => '/bin/false',
                'VISUAL' => '/bin/false',
            ];
            $cnf = "$work/client.cnf";
            if ($engine === 'mysql') {
                $fh = fopen($cnf, 'x');
                chmod($cnf, 0600);
                fwrite($fh, sprintf("[client]\npassword = %s\n", '"' . addcslashes($pass, "\\\"") . '"'));
                fclose($fh);
            } else {
                $env += [
                    'PGHOST'            => $host,
                    'PGPORT'            => (string)$port,
                    'PGUSER'            => $user,
                    'PGDATABASE'        => $db,
                    'PGPASSWORD'        => $pass,
                    'PGCONNECT_TIMEOUT' => '30',
                ];
            }

            // ---- Build & run pipeline -----------------------------------
            // `pipefail`: the status is the last failing command's, so a
            // truncated or corrupt .gz/.zst is a failure even when the client saw
            // a clean end of input. (Busybox ash supports it; if it ever did not,
            // sh would refuse the script and the restore would fail closed.)
            if ($engine === 'mysql') {
                // Every user-supplied value is a single --option=value token, so
                // none of them can be read as another option. --defaults-extra-file
                // has to stay the first option; --local-infile=0 (a server can ask
                // the client for any local file) and --sandbox (the dump is
                // untrusted: no \!, system, source, tee) come last so nothing
                // before them can switch them off.
                //
                // No transaction: DDL commits implicitly, so wrapping the stream
                // would not make a failed restore atomic. It can be partial.
                // What can be known beforehand is checked first: that the whole
                // file decompresses, and that a dump whose header says mysqldump
                // or mariadb-dump ends with that tool's "-- Dump completed".
                $check = sprintf(
                    'umask 077; set -o pipefail; %1$s < %2$s | tail -c 4096 > %3$s || exit 65;'
                    . ' if { %1$s < %2$s 2>/dev/null | head -n 10 || :; } | grep -qE "^-- (MariaDB|MySQL) dump "; then dumper=1; else dumper=; fi;'
                    . ' if ! grep -v "^[[:space:]]*\$" %3$s | tail -n 1 | grep -q "^-- Dump completed"; then'
                    . ' [ -z "$dumper" ] || exit 66;'
                    . ' echo "warning: the file has no \"-- Dump completed\" line, so it cannot be checked for completeness" >&2; fi;',
                    $decomp,
                    escapeshellarg($staged),
                    escapeshellarg("$work/tail")
                );
                $script = $check . sprintf(
                    ' %s < %s | /usr/bin/mysql --defaults-extra-file=%s %s %s %s %s --connect-timeout=30 --ssl-verify-server-cert=0 --default-character-set=utf8mb4 --local-infile=0 --sandbox 2>&1',
                    $decomp,
                    escapeshellarg($staged),
                    escapeshellarg($cnf),
                    escapeshellarg('--host=' . $host),
                    escapeshellarg('--port=' . $port),
                    escapeshellarg('--user=' . $user),
                    escapeshellarg('--database=' . $db)
                );
            } else {
                // ON_ERROR_STOP + a single transaction, spelled out as BEGIN;
                // and COMMIT; in the stream rather than psql -1: the COMMIT is
                // sent only when the decompressor succeeded. psql reads a stream
                // that ends early (truncated .gz/.zst) as a clean end of input,
                // even inside a COPY block, and -1 would commit what it got; with
                // no COMMIT the server rolls the open transaction back when psql
                // exits. The pipeline status, via pipefail, reports the failure.
                // A plain dump cut inside a COPY block is a clean end for psql
                // too, and the trailing COMMIT; would be swallowed as COPY data,
                // so a sentinel SELECT follows it: no sentinel in the output, no
                // success, whatever the exit code. -At prints it as a bare line.
                // It returns no row while a transaction that wrote something is
                // still open, so a COMMIT that a cut-off statement parsed as
                // something else (`... AS COMMIT;`) does not count either.
                // The function that says so depends on the server: 13+, 10-12,
                // older (the transaction's lock), CockroachDB (its own SHOW).
                //
                // Before the COMMIT a marker goes to stderr (\warn: unbuffered
                // and no statement, so it cannot complete a truncated one). From
                // there on a failure means the outcome is unknown.
                //
                // The connection parameters are PG* variables, never a
                // --dbname argument, which libpq would parse as a connection
                // string (host=..., sslkeylogfile=...); PGDATABASE is taken
                // literally. -X skips any psqlrc.
                //
                // The dump is untrusted, so psql runs it in restricted mode:
                // `\restrict <random key>` first, `\unrestrict` last, and every
                // other backslash command (\!, \copy, \o, ...) is refused.
                // pg_dump 17.6+ writes its own \restrict line near the top and
                // \unrestrict as the last statement; those would fail inside
                // restricted mode (and \unrestrict with the dump's key is the way
                // out), so sed drops exactly those two lines.
                $key = bin2hex(random_bytes(16));
                $sentinel = 'restore-ok-' . bin2hex(random_bytes(16));
                $marker = 'restore-commit-' . bin2hex(random_bytes(16));
                $ok_sql = "SELECT '$sentinel'";
                file_put_contents("$work/commit.sql", implode("\n", [
                    '',
                    "\\unrestrict $key",
                    "\\warn $marker",
                    'COMMIT;',
                    "SELECT pg_catalog.current_setting('server_version_num')::int >= 130000 AS v13,"
                        . " pg_catalog.current_setting('server_version_num')::int >= 100000 AS v10,"
                        . " pg_catalog.version() LIKE '%CockroachDB%' AS crdb \\gset",
                    '\\if :crdb',
                    "$ok_sql FROM [SHOW transaction_status] WHERE transaction_status = 'NoTxn';",
                    '\\elif :v13',
                    "$ok_sql WHERE pg_catalog.pg_current_xact_id_if_assigned() IS NULL;",
                    '\\elif :v10',
                    "$ok_sql WHERE pg_catalog.txid_current_if_assigned() IS NULL;",
                    '\\else',
                    "$ok_sql WHERE NOT EXISTS (SELECT 1 FROM pg_catalog.pg_locks WHERE pid = pg_catalog.pg_backend_pid() AND locktype = 'transactionid');",
                    '\\endif',
                    '',
                ]));
                chmod("$work/commit.sql", 0600);
                $script = sprintf(
                    "set -o pipefail; { printf '%%s\\n' %s; printf 'BEGIN;\\n'; %s < %s | sed -e %s -e %s -e %s -e %s; rc=\$?;"
                    . ' if [ "$rc" -eq 0 ]; then cat %s; fi; exit "$rc"; }'
                    . ' | /usr/bin/psql -X --no-password --quiet -At -v ON_ERROR_STOP=1 -f -',
                    escapeshellarg('\\restrict ' . $key),
                    $decomp,
                    escapeshellarg($staged),
                    escapeshellarg('1,20{/^\\\\restrict [[:alnum:]]*$/d}'),
                    escapeshellarg('$!N'),
                    escapeshellarg('${/^\\\\unrestrict [[:alnum:]]*\\n\\{0,1\\}$/d}'),
                    escapeshellarg('P;D'),
                    escapeshellarg("$work/commit.sql")
                );
            }

            // Wall-clock limit for the whole pipeline (php.ini max_execution_time
            // counts CPU time only, and is what a deployment tunes this with),
            // counted from the start of the request so the upload is part of it,
            // like it is for the nginx and FPM limits that sit above it. The
            // margin lets the kill, the cleanup and the STOPPED page happen
            // before those fire.
            $limit = (int)ini_get('max_execution_time');
            if ($limit <= 0) {
                $limit = 14400;
            }
            $startedAt = microtime(true);
            // PHP 8.5's sapi_activate resets the request time, so under FPM
            // REQUEST_TIME_FLOAT is the accept-time value only because the
            // .user.ini lookup calls sapi_get_request_time before the body is
            // read. An empty user_ini.filename, or a proxy that sends no
            // DOCUMENT_ROOT, would make the deadline count from after the upload.
            $requestStart = (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? $startedAt);
            if ($requestStart > $startedAt) {
                $requestStart = $startedAt;
            }
            $limit -= (int)min(60, intdiv($limit, 4));
            $deadline = $requestStart + $limit;

            // setsid: the pipeline is its own process group (and keeps the pid
            // of the shell), so a timeout can take all of it down at once.
            // The upload alone may have used the whole limit: do not start.
            $expired = microtime(true) > $deadline;
            $proc = $expired ? false : proc_open(
                ['/usr/bin/setsid', '/bin/sh', '-c', $script],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
                null,
                $env
            );

            if ($expired) {
                $msg = sprintf(
                    "Restore STOPPED: the request ran longer than %d s (upload included) before the client was started.\n"
                    . "  file: %s (%s, %s)\n"
                    . "  Nothing was restored.\n",
                    $limit,
                    $_FILES['dump']['name'],
                    fmtBytes($stagedSize),
                    $fmt
                );
            } elseif (!is_resource($proc)) {
                $msg = 'proc_open failed — could not start restore pipeline.';
            } else {
                fclose($pipes[0]);
                // Both pipes are drained as the data comes, so a client that
                // writes a lot to either one (a dump of thousands of NOTICEs)
                // never blocks on a full pipe; only the last 64 KiB of each is
                // kept.
                $open = [1 => $pipes[1], 2 => $pipes[2]];
                $outBuf = [1 => '', 2 => ''];
                $dropped = [1 => 0, 2 => 0];
                foreach ($open as $stream) {
                    stream_set_blocking($stream, false);
                }
                $rc = null;
                // exitcode is only valid in the first status call that sees the
                // process gone; proc_close() afterwards reports -1.
                $poll = static function () use ($proc, &$rc): int {
                    $st = proc_get_status($proc);
                    if (!$st['running'] && $rc === null && $st['exitcode'] >= 0) {
                        $rc = $st['exitcode'];
                    }
                    return (int)$st['pid'];
                };
                $pid = $poll();
                $stopAt = null;
                $timedOut = false;
                while ($open) {
                    $read = $open;
                    $write = $except = null;
                    if (stream_select($read, $write, $except, 1) === false) {
                        // Interrupted (EINTR): nothing to read this round, but
                        // the deadline below still has to be checked.
                        $read = [];
                        usleep(100000);
                    }
                    foreach ($read as $stream) {
                        $n = (int)array_search($stream, $open, true);
                        $chunk = fread($stream, 65536);
                        if ($chunk === false || ($chunk === '' && feof($stream))) {
                            fclose($stream);
                            unset($open[$n]);
                            continue;
                        }
                        $outBuf[$n] .= $chunk;
                        $over = strlen($outBuf[$n]) - 65536;
                        if ($over > 0) {
                            $dropped[$n] += $over;
                            $outBuf[$n] = substr($outBuf[$n], $over);
                        }
                    }
                    $poll();
                    if ($stopAt === null && microtime(true) > $deadline) {
                        $timedOut = true;
                        killGroup($pid, 'TERM');
                        $stopAt = microtime(true) + 5;
                    } elseif ($stopAt !== null && microtime(true) > $stopAt) {
                        killGroup($pid, 'KILL');
                        break;
                    }
                }
                foreach ($open as $stream) {
                    fclose($stream);
                }
                $closeRc = proc_close($proc);
                if ($rc === null || $rc < 0) {
                    $rc = $closeRc;
                }
                $stdout = ($dropped[1] ? sprintf("[%s of earlier output not shown]\n", fmtBytes($dropped[1])) : '') . $outBuf[1];
                $stderr = ($dropped[2] ? sprintf("[%s of earlier output not shown]\n", fmtBytes($dropped[2])) : '') . $outBuf[2];

                $committed = false;
                $commitSent = false;
                if ($engine === 'pgsql') {
                    $stdout = str_replace($sentinel . "\n", '', $stdout, $committed);
                    $committed = $committed > 0;
                    $stderr = str_replace($marker . "\n", '', $stderr, $commitSent);
                    $commitSent = $commitSent > 0;
                }

                $elapsed = microtime(true) - $startedAt;

                // What a failed or stopped restore left behind, never claiming more than is known.
                if ($engine !== 'pgsql') {
                    $left = 'Statements before the failure may already be applied.';
                } elseif ($committed) {
                    $left = 'The COMMIT went through: the restore is in the database.';
                } elseif ($commitSent) {
                    $left = 'The COMMIT was sent but not confirmed: whether the restore is in the database is unknown. Check the target before running it again.';
                } else {
                    $left = 'The failure came before this page\'s COMMIT, so its transaction was not committed; what was committed on its own (a COMMIT in the dump, as pg_dump writes around large objects; CockroachDB commits before DDL) stays: check the target.';
                }

                if ($timedOut) {
                    $msg = sprintf(
                        "Restore STOPPED: the request ran longer than %d s (upload included) and the client was killed.\n"
                        . "  file: %s (%s, %s)\n"
                        . "  %s\n"
                        . "\n--- $clientName stdout ---\n%s\n--- $clientName stderr ---\n%s",
                        $limit,
                        $_FILES['dump']['name'],
                        fmtBytes($stagedSize),
                        $fmt,
                        $left,
                        $stdout, $stderr
                    );
                } elseif ($engine === 'mysql' && ($rc === 65 || $rc === 66)) {
                    $msg = sprintf(
                        "Restore FAILED: %s. Nothing was restored.\n"
                        . "  file: %s (%s, %s)\n"
                        . "\n--- stderr ---\n%s",
                        $rc === 65
                            ? "the $fmt file is truncated or corrupt"
                            : 'the file says it comes from mysqldump or mariadb-dump but does not end with "-- Dump completed": it is incomplete',
                        $_FILES['dump']['name'],
                        fmtBytes($stagedSize),
                        $fmt,
                        $stderr
                    );
                } elseif ($rc === 0 && $engine === 'pgsql' && !$committed) {
                    $msg = sprintf(
                        "Restore FAILED (exit code 0, %.2f s).\n"
                        . "  file: %s (%s, %s)\n"
                        . "  psql finished without confirming the COMMIT: the dump ended inside a COPY block or was truncated. %s\n"
                        . "\n--- $clientName stdout ---\n%s\n--- $clientName stderr ---\n%s",
                        $elapsed,
                        $_FILES['dump']['name'],
                        fmtBytes($stagedSize),
                        $fmt,
                        $commitSent ? 'Check the target before running it again.' : 'Nothing was committed by this page.',
                        $stdout, $stderr
                    );
                } elseif ($rc === 0) {
                    $ok  = true;
                    $msg = sprintf(
                        "Restore completed in %.2f s.\n"
                        . "  file:   %s (%s, %s)\n"
                        . "  target: %s on %s:%d as %s ($engineName)\n",
                        $elapsed,
                        $_FILES['dump']['name'],
                        fmtBytes($stagedSize),
                        $fmt,
                        $db, $host, $port, $user
                    );
                    if (trim($stdout) !== '') {
                        $msg .= "\n--- $clientName stdout ---\n" . $stdout;
                    }
                    if (trim($stderr) !== '') {
                        $msg .= "\n--- $clientName stderr (warnings) ---\n" . $stderr;
                    }
                } else {
                    $msg = sprintf(
                        "Restore FAILED (exit code %d, %.2f s).\n"
                        . "  file: %s (%s, %s)\n"
                        . "  %s\n"
                        . ($fmt !== 'plain SQL' ? "  A truncated or corrupt $fmt file also ends here.\n" : '')
                        . "\n--- $clientName stdout ---\n%s\n--- $clientName stderr ---\n%s",
                        $rc, $elapsed,
                        $_FILES['dump']['name'],
                        fmtBytes($stagedSize),
                        $fmt,
                        $left,
                        $stdout, $stderr
                    );
                }
            }
        }
    }
}

// ---- Sensible defaults for the form (from previous POST or query) -------
$prefill = function (string $key, string $fallback = '') {
    return (string)($_POST[$key] ?? $_GET[$key] ?? $fallback);
};

?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Fast Restore — Adminer</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  :root { color-scheme: light dark; }
  body { font-family: -apple-system, Segoe UI, Roboto, sans-serif; max-width: 760px; margin: 2em auto; padding: 0 1em; }
  h1 { margin: 0; }
  .desc { color: #666; margin: 0.5em 0 1.5em; }
  fieldset { border: 1px solid #ccc; padding: 1em 1.5em; margin: 1em 0; border-radius: 6px; }
  legend { padding: 0 0.5em; font-weight: bold; }
  label { display: block; margin: 0.7em 0 0.2em; font-weight: 500; }
  input[type=text], input[type=password], input[type=number], input[type=file], select {
    width: 100%; padding: 0.45em; box-sizing: border-box;
    border: 1px solid #aaa; border-radius: 4px; font: inherit;
  }
  input[type=file] { padding: 0.4em 0; border: none; }
  button { padding: 0.6em 1.4em; font-size: 1em; cursor: pointer; border: 0; border-radius: 4px; background: #2563eb; color: #fff; }
  button:hover { background: #1d4ed8; }
  .msg { white-space: pre-wrap; font-family: ui-monospace, Consolas, monospace; padding: 1em; border-radius: 6px; margin: 1em 0; font-size: 0.9em; line-height: 1.4; }
  .msg.ok    { background: #ecfdf5; border: 1px solid #10b981; color: #064e3b; }
  .msg.err   { background: #fef2f2; border: 1px solid #ef4444; color: #7f1d1d; }
  .limits { color: #888; font-size: 0.85em; margin-top: 0.3em; }
  .back { float: right; }
  .row { display: flex; gap: 1em; }
  .row > div { flex: 1; }
</style>
</head>
<body>

<a class="back" href="./">← Adminer</a>
<h1>Fast Database Restore</h1>
<p class="desc">
  Pipes the uploaded SQL dump through the native <code>mysql</code> or <code>psql</code> client.
  Bypasses Adminer's PHP row iteration — roughly an order of magnitude faster on multi-GB dumps.
  Detected formats: <code>.sql</code>, <code>.sql.gz</code>, <code>.sql.zst</code>.
</p>

<?php if ($msg): ?>
  <div class="msg <?= $ok ? 'ok' : 'err' ?>"><?= h($msg) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
  <fieldset>
    <legend>Target</legend>
    <div class="row">
      <div>
        <label>Engine</label>
        <select name="engine" id="engine">
          <option value="mysql"<?= $engine === 'mysql' ? ' selected' : '' ?>>MySQL / MariaDB</option>
          <option value="pgsql"<?= $engine === 'pgsql' ? ' selected' : '' ?>>PostgreSQL</option>
        </select>
      </div>
      <div>
        <label>Host</label>
        <input type="text" name="host" required value="<?= h($prefill('host', $engine === 'pgsql' ? 'postgres' : 'mysql-primary')) ?>">
      </div>
      <div>
        <label>Port</label>
        <input type="number" name="port" id="port" required value="<?= h($prefill('port', (string)$defaultPort)) ?>">
      </div>
    </div>
    <label>User</label>
    <input type="text" name="user" required value="<?= h($prefill('user', $engine === 'pgsql' ? 'postgres' : 'root')) ?>">
    <label>Password</label>
    <input type="password" name="password" autocomplete="off">
    <input type="hidden" name="token" value="<?= h($formToken) ?>">
    <label>Database (must already exist)</label>
    <input type="text" name="db" required value="<?= h($prefill('db')) ?>">
  </fieldset>

  <fieldset>
    <legend>SQL dump file</legend>
    <input type="file" name="dump" required>
    <div class="limits">
      Max upload: <code><?= h((string)ini_get('upload_max_filesize')) ?></code> /
      max POST: <code><?= h((string)ini_get('post_max_size')) ?></code>.
      The file is staged to <code>/tmp</code> on the server before the client ingests it.
    </div>
  </fieldset>

  <p><button type="submit">Restore</button></p>
</form>

<script>
  // Follow the engine with its default port, unless the field was edited.
  (function () {
    var engine = document.getElementById('engine'), port = document.getElementById('port');
    var defaults = { mysql: '3306', pgsql: '5432' };
    engine.addEventListener('change', function () {
      if (port.value === '' || port.value === defaults.mysql || port.value === defaults.pgsql) {
        port.value = defaults[engine.value];
      }
    });
  })();
</script>

</body>
</html>
