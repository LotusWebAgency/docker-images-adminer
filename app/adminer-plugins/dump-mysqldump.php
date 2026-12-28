<?php

/** Native mysqldump → zstd export (bypasses Adminer's PHP iteration)
 *
 * Streams `mysqldump … | zstd -T0` to the client. Roughly an order of magnitude faster than
 * Adminer's row-by-row dump: compiled C reads the rows and `zstd -T0` uses every core.
 *
 * The plugin short-circuits Adminer's dump by calling `exit` from `dumpHeaders()` once streaming
 * is done. The checks, the streaming and the failure handling are NativeDump's (dump-pipeline.php).
 *
 * Credentials: written to a 0600 temp file passed as `--defaults-extra-file=…`, so argv and
 * `/proc/<pid>/cmdline` stay free of the password. Unlinked when the request ends.
 *
 * Selection: tables[] selects structure and data[] selects rows. When they differ per table the
 * dump is run in passes (structure and routines, then rows, then triggers and events), all rows in
 * one snapshot.
 *
 * Limitations: MySQL/MariaDB only, one database, table styles none / CREATE / DROP+CREATE, data
 * styles none / INSERT; the database style is ignored.
 *
 * @author Vasilii Dementev
 * @license https://www.apache.org/licenses/LICENSE-2.0
 */

require_once __DIR__ . '/dump-pipeline.php';

class AdminerDumpMysqldumpZstd extends Adminer\Plugin
{
    function dumpOutput()
    {
        if (!NativeDump::offered('server') || !is_executable('/usr/bin/mysqldump')) {
            return array();
        }
        return array('mzst' => 'mysqldump → zstd (fastest, native)');
    }

    function dumpHeaders($identifier, $multi_table = false)
    {
        if (($_POST['output'] ?? '') !== 'mzst') {
            return null;
        }
        list($server, $user, $password) = NativeDump::connection('server', 'mysqldump → zstd');
        list($tableStyle, $structure, $rows, $all, $withRows) = NativeDump::selection(\Adminer\tables_list());

        $cnf = tempnam(sys_get_temp_dir(), 'adminer-my-');
        if ($cnf === false) {
            NativeDump::refuse('mysqldump failed: no temporary file.', 500);
        }
        register_shutdown_function(static function () use ($cnf) {
            @unlink($cnf);
        });
        chmod($cnf, 0600);
        // Quoted values with \ and " escaped, per my.cnf rules.
        $options = '';
        foreach (array(
            'host' => $server['host'],
            'port' => $server['port'],
            'socket' => $server['socket'],
            'user' => $user,
            'password' => $password,
        ) as $name => $value) {
            if ($value !== '' || $name === 'password') {
                $options .= $name . ' = "' . addcslashes($value, "\\\"") . "\"\n";
            }
        }
        file_put_contents($cnf, "[client]\n" . $options);

        // The image ships MariaDB's mysqldump: it dumps MySQL 8.4 but rejects MySQL-only flags
        // such as --set-gtid-purged, so only flags both know.
        $client = array(
            '/usr/bin/mysqldump',
            '--defaults-extra-file=' . $cnf,   // has to come first
            '--quick',                          // stream rows, don't buffer in client
            '--single-transaction',             // InnoDB consistent snapshot, no locks
            '--extended-insert',                // multi-row INSERTs (smaller + faster)
            '--complete-insert',                // column list in INSERT (resilient)
            '--no-tablespaces',                 // skip tablespace info (no PROCESS priv needed)
            '--skip-dump-date',                 // omit volatile comment
            '--hex-blob',                       // binary-safe blob columns
            '--ssl-verify-server-cert=0',       // keep TLS but accept the self-signed server cert
        );
        // mysqldump adds DROP TABLE unless told otherwise.
        $drop = $tableStyle === 'DROP+CREATE' ? '--add-drop-table' : '--skip-add-drop-table';
        $triggers = empty($_POST['triggers']) ? '--skip-triggers' : '--triggers';
        $routines = empty($_POST['routines']) ? array() : array('--routines');
        $events = empty($_POST['events']) ? array() : array('--events');
        // `--` ends the options: a database or table name is never read as one.
        $pass = static function (array $flags, array $tables) use ($client) {
            return array_merge($client, $flags, array('--', \Adminer\DB), $tables);
        };

        $prefix = $suffix = '';
        $structureOnly = array_diff(array_intersect($structure, $withRows), $rows);
        $rowsOnly = array_diff($rows, $structure);
        if (!$rows) {
            $passes = array($pass(array_merge(array($drop, $triggers, '--no-data'), $routines, $events), $structure));
        } elseif (!$structure) {
            $passes = array($pass(array_merge(array('--skip-add-drop-table', '--skip-triggers', '--no-create-info'), $routines, $events), $rows));
        } elseif (!$structureOnly && !$rowsOnly) {
            $selected = array_values(array_intersect($all, array_merge($structure, $rows)));
            $passes = array($pass(array_merge(array($drop, $triggers), $routines, $events), $selected));
        } else {
            $passes = array(
                $pass(array_merge(array($drop, '--skip-triggers', '--no-data', '--skip-comments'), $routines), $structure),
                $pass(array('--skip-add-drop-table', '--skip-triggers', '--no-create-info', '--skip-comments'), $rows),
            );
            // Triggers only now, so that none fires while the rows load.
            if ($triggers === '--triggers' || $events) {
                $passes[] = $pass(array_merge(array($drop, $triggers, '--no-create-info', '--no-data', '--skip-comments'), $events), $structure);
            }
            // One header and one trailer for the whole file: restore.php wants the trailer, and
            // it is written only after every pass succeeded.
            $prefix = "-- MariaDB dump (adminer native export)\n";
            $suffix = "-- Dump completed\n";
        }

        NativeDump::stream('mysqldump', $passes, array('PATH' => '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C.UTF-8'),
            $identifier, $prefix, $suffix);
    }

    protected $translations = array(
        'cs' => array('mysqldump → zstd (fastest, native)' => 'mysqldump → zstd (nejrychlejší, nativní)'),
        'de' => array('mysqldump → zstd (fastest, native)' => 'mysqldump → zstd (am schnellsten, nativ)'),
        'fr' => array('mysqldump → zstd (fastest, native)' => 'mysqldump → zstd (le plus rapide, natif)'),
        'es' => array('mysqldump → zstd (fastest, native)' => 'mysqldump → zstd (el más rápido, nativo)'),
        'ru' => array('mysqldump → zstd (fastest, native)' => 'mysqldump → zstd (самый быстрый, нативный)'),
        'ja' => array('mysqldump → zstd (fastest, native)' => 'mysqldump → zstd（最速、ネイティブ）'),
    );
}
