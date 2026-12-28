<?php

/** Native pg_dump → zstd export (bypasses Adminer's PHP iteration)
 *
 * The PostgreSQL counterpart of `dump-mysqldump.php`: streams `pg_dump … | zstd -T0` to the client
 * instead of letting Adminer walk every row in PHP. Works for anything that speaks the PostgreSQL
 * wire protocol and answers pg_dump's catalog queries (CockroachDB with the usual caveats).
 *
 * Connection parameters go into PG* variables, never into argv: the password stays out of
 * `/proc/<pid>/cmdline`, and PGDATABASE is taken literally, where a database argument containing
 * `=` would be parsed as a connection string.
 *
 * Selection: with every table of the schema selected the schema is dumped (`--schema`), so types,
 * functions, sequences and the extensions installed in it come along. A partial selection dumps
 * the selected tables only (`--table`, exact quoted names). tables[] selects structure and data[]
 * rows. On the all-schemas page the selected schemas are dumped.
 *
 * Limitations: one database, table styles none / CREATE / DROP+CREATE, data styles none / INSERT
 * (pg_dump writes COPY); the database and schema styles are ignored; foreign tables export their
 * definition only; `--no-owner --no-privileges`, like Adminer's own dump.
 *
 * @author Vasilii Dementev
 * @license https://www.apache.org/licenses/LICENSE-2.0
 */

require_once __DIR__ . '/dump-pipeline.php';

class AdminerDumpPgdumpZstd extends Adminer\Plugin
{
    function dumpOutput()
    {
        if (!NativeDump::offered('pgsql') || !is_executable('/usr/bin/pg_dump')) {
            return array();
        }
        return array('pgzst' => 'pg_dump → zstd (fastest, native)');
    }

    function dumpHeaders($identifier, $multi_table = false)
    {
        if (($_POST['output'] ?? '') !== 'pgzst') {
            return null;
        }
        list($server, $user, $password) = NativeDump::connection('pgsql', 'pg_dump → zstd');

        $env = array(
            'PGHOST' => $server['host'] !== '' ? $server['host'] : ($server['socket'] ?: 'localhost'),
            'PGUSER' => $user,
            'PGPASSWORD' => $password,
            'PGDATABASE' => \Adminer\DB,
            'PGCONNECT_TIMEOUT' => '30',
            'PATH' => '/usr/local/bin:/usr/bin:/bin',
            'LANG' => 'C.UTF-8',
        );
        if ($server['port'] !== '') {
            $env['PGPORT'] = $server['port'];
        }
        $client = array(
            '/usr/bin/pg_dump',
            '--no-password',
            '--format=plain',
            '--no-owner',
            '--no-privileges',
            '--quote-all-identifiers',
            '--strict-names',                   // a selected name that matches nothing is an error
        );

        $schema = (string)($_GET['ns'] ?? '');
        if ($schema === '') {
            list($passes, $schemas) = $this->wholeSchemas($client);
        } else {
            list($passes, $schemas) = $this->oneSchema($client, $schema);
        }
        $prefix = $suffix = '';
        $filter = $schemas ? self::schemaFilter($schemas) : null;
        if (count($passes) > 1) {
            // Each run wraps its output in \restrict / \unrestrict. One file gets one pair, which
            // is also what Fast Restore expects: give every run the same key and move the pair out.
            $key = bin2hex(random_bytes(16));
            foreach ($passes as &$pass) {
                $pass[] = '--restrict-key=' . $key;
            }
            unset($pass);
            $prefix = "\\restrict $key\n";
            $suffix = "\\unrestrict $key\n";
            $filter = self::dropLines(array($prefix, $suffix));
        }
        NativeDump::stream('pg_dump', $passes, $env, $identifier, $prefix, $suffix, $filter);
    }

    /** The tables selected in the current schema. @return array{0: list<list<string>>, 1: string[]} */
    private function oneSchema(array $client, string $schema): array
    {
        list($tableStyle, $structure, $rows, $all, $withRows) = NativeDump::selection(\Adminer\tables_list());
        $this->checkPartitions(array($schema), $rows, $all);

        $clean = $tableStyle === 'DROP+CREATE' ? array('--clean', '--if-exists') : array();
        $qualified = static function (string $option, array $names) use ($schema) {
            $flags = array();
            foreach ($names as $name) {
                $flags[] = $option . '=' . self::pattern($schema) . '.' . self::pattern($name);
            }
            return $flags;
        };
        $structureRows = array_intersect($structure, $withRows);

        if ($structure && count($structure) === count($all)) {
            $flags = array_merge($clean, array('--schema=' . self::pattern($schema)), $this->extensions(array($schema)),
                $rows ? $qualified('--exclude-table-data', array_diff($withRows, $rows)) : array('--schema-only'));
            return array(array(array_merge($client, $flags)), array($schema));
        }
        if (!$structure) {
            $flags = count($rows) === count($withRows) ? array('--schema=' . self::pattern($schema)) : $qualified('--table', $rows);
            return array(array(array_merge($client, array('--data-only'), $flags)), array());
        }
        $tables = $qualified('--table', $structure);
        $withoutRows = $qualified('--exclude-table-data', array_diff($structureRows, $rows));
        $rowsOnly = array_values(array_diff($rows, $structure));
        if (!$rowsOnly) {
            $flags = array_merge($clean, $tables, $rows ? $withoutRows : array('--schema-only'));
            return array(array(array_merge($client, $flags)), array());
        }
        // Tables without their structure load between the CREATEs and the constraints.
        return array(array(
            array_merge($client, $clean, array('--section=pre-data', '--section=data'), $tables, $withoutRows),
            array_merge($client, array('--data-only'), $qualified('--table', $rowsOnly)),
            array_merge($client, array('--section=post-data'), $tables),
        ), array());
    }

    /** The all-schemas page: the selected schemas with every table. */
    private function wholeSchemas(array $client): array
    {
        if (isset($_POST['tables']) || isset($_POST['data'])) {
            NativeDump::refuse('Tables cannot be selected while every schema is shown. Nothing was exported.');
        }
        $known = array();
        foreach (\Adminer\adminer()->schemas() as $name) {
            if (!\Adminer\information_schema(\Adminer\DB, $name)) {
                $known[] = (string)$name;
            }
        }
        $schemas = NativeDump::posted('schemas', $known);
        $tableStyle = NativeDump::tableStyle();
        $dataStyle = NativeDump::dataStyle();
        if (!$schemas || ($tableStyle === '' && $dataStyle === '')) {
            NativeDump::refuse('Nothing to export: select at least one schema together with a table or data style.');
        }
        if ($dataStyle !== '') {
            $this->checkPartitions($schemas, null, null);
        }
        $flags = array();
        foreach ($schemas as $name) {
            $flags[] = '--schema=' . self::pattern($name);
        }
        if ($tableStyle === '') {
            $flags[] = '--data-only';
        } else {
            $flags = array_merge($flags, $this->extensions($schemas),
                $tableStyle === 'DROP+CREATE' ? array('--clean', '--if-exists') : array(),
                $dataStyle === '' ? array('--schema-only') : array());
        }
        return array(array(array_merge($client, $flags)), $tableStyle === '' ? array() : $schemas);
    }

    /** A partitioned table holds no rows of its own: refuse what would silently leave some out.
     *
     * @param string[]|null $rows   the tables selected for data, null = all of the schemas
     * @param string[]|null $listed the tables the user sees in the schema
     */
    private function checkPartitions(array $schemas, ?array $rows, ?array $listed): void
    {
        $in = implode(', ', array_map('Adminer\\q', $schemas));
        $result = \Adminer\connection()->query("WITH RECURSIVE tree(root, relid) AS (
            SELECT c.oid, c.oid FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                WHERE c.relkind = 'p' AND n.nspname IN ($in)
            UNION ALL SELECT t.root, i.inhrelid FROM tree t JOIN pg_catalog.pg_inherits i ON i.inhparent = t.relid)
            SELECT r.relname AS parent, n.nspname AS schema, c.relname AS leaf, c.relkind AS kind
            FROM tree t JOIN pg_catalog.pg_class r ON r.oid = t.root JOIN pg_catalog.pg_class c ON c.oid = t.relid
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind <> 'p'");
        if (!$result) {
            NativeDump::refuse('pg_dump failed: cannot read the partition tree: ' . \Adminer\connection()->error, 500);
        }
        $selectedLeaf = array();
        $parents = array();
        while ($row = $result->fetch_assoc()) {
            $parent = $row['parent'];
            if ($rows !== null && !in_array($parent, $rows, true)) {
                continue;
            }
            if ($row['kind'] === 'f' || !in_array($row['schema'], $schemas, true)
                || ($listed !== null && !in_array($row['leaf'], $listed, true))
            ) {
                NativeDump::refuse("$parent has a partition ({$row['schema']}.{$row['leaf']}) whose rows this export would leave out: choose another output. Nothing was exported.");
            }
            $parents[$parent] = true;
            if ($rows !== null && in_array($row['leaf'], $rows, true)) {
                $selectedLeaf[$parent] = true;
            }
        }
        foreach ($rows === null ? array() : array_keys($parents) as $parent) {
            if (!isset($selectedLeaf[$parent])) {
                NativeDump::refuse("$parent is partitioned and none of its partitions is selected for data: select them, or choose another output. Nothing was exported.");
            }
        }
    }

    /** --extension for every extension installed in one of $schemas. */
    private function extensions(array $schemas): array
    {
        $in = implode(', ', array_map('Adminer\\q', $schemas));
        $result = \Adminer\connection()->query("SELECT e.extname FROM pg_catalog.pg_extension e
            JOIN pg_catalog.pg_namespace n ON n.oid = e.extnamespace WHERE n.nspname IN ($in) AND e.extname <> 'plpgsql'");
        if (!$result) {
            NativeDump::refuse('pg_dump failed: cannot list the extensions: ' . \Adminer\connection()->error, 500);
        }
        $flags = array();
        while ($row = $result->fetch_row()) {
            $flags[] = '--extension=' . self::pattern($row[0]);
        }
        return $flags;
    }

    /** Remove these exact lines (they carry a random key, so no row is one of them). */
    private static function dropLines(array $lines): Closure
    {
        $buffer = '';
        return static function (string $chunk, bool $end) use (&$buffer, $lines): string {
            $buffer .= $chunk;
            $cut = $end ? strlen($buffer) : strrpos($buffer, "\n");
            if ($cut === false) {
                return '';
            }
            $cut += $end ? 0 : 1;
            $out = str_replace($lines, '', substr($buffer, 0, $cut));
            $buffer = (string)substr($buffer, $cut);
            return $out;
        };
    }

    /** A pg_dump pattern that matches exactly this name. */
    private static function pattern(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /** With --schema, pg_dump writes CREATE (and DROP) SCHEMA, which makes the file fail on any
     *  database that has the schema, public above all. Take the DROP out and make the CREATE
     *  conditional (public: remove it). Only the lines before the first object of another type are
     *  touched, so no row data is. */
    private static function schemaFilter(array $schemas): Closure
    {
        $replace = array("COMMENT ON SCHEMA \"public\" IS 'standard public schema';" => '');
        foreach ($schemas as $schema) {
            $quoted = self::pattern($schema);
            $replace["DROP SCHEMA IF EXISTS $quoted;"] = '';
            $replace["CREATE SCHEMA $quoted;"] = $schema === 'public' ? '' : "CREATE SCHEMA IF NOT EXISTS $quoted;";
        }
        $buffer = '';
        $done = false;
        return static function (string $chunk, bool $end) use (&$buffer, &$done, $replace): string {
            if ($done) {
                return $chunk;
            }
            $buffer .= $chunk;
            $out = '';
            $offset = 0;
            while (($newline = strpos($buffer, "\n", $offset)) !== false) {
                $line = substr($buffer, $offset, $newline - $offset);
                if (str_starts_with($line, '-- Name: ') && !str_contains($line, '; Type: SCHEMA;')
                    && !str_starts_with($line, '-- Name: SCHEMA ')
                ) {
                    $done = true;
                    break;
                }
                $out .= ($replace[$line] ?? $line) . "\n";
                $offset = $newline + 1;
            }
            $buffer = (string)substr($buffer, $offset);
            if ($done || $end) {
                $out .= $buffer;
                $buffer = '';
            }
            return $out;
        };
    }

    protected $translations = array(
        'cs' => array('pg_dump → zstd (fastest, native)' => 'pg_dump → zstd (nejrychlejší, nativní)'),
        'de' => array('pg_dump → zstd (fastest, native)' => 'pg_dump → zstd (am schnellsten, nativ)'),
        'fr' => array('pg_dump → zstd (fastest, native)' => 'pg_dump → zstd (le plus rapide, natif)'),
        'es' => array('pg_dump → zstd (fastest, native)' => 'pg_dump → zstd (el más rápido, nativo)'),
        'ru' => array('pg_dump → zstd (fastest, native)' => 'pg_dump → zstd (самый быстрый, нативный)'),
        'ja' => array('pg_dump → zstd (fastest, native)' => 'pg_dump → zstd（最速、ネイティブ）'),
    );
}
