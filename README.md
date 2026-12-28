# adminer

Adminer 6 with ten database drivers (nine on arm64: Oracle is amd64-only; Firebird is
not included), native parallel dumps, a fast restore path, and a worker pool that sizes
itself to the container's CPU allowance.

Published as [`lotuswebagency/adminer`](https://hub.docker.com/r/lotuswebagency/adminer)
for `linux/amd64` and `linux/arm64`, built on
[`lotuswebagency/php`](https://hub.docker.com/r/lotuswebagency/php) 8.5 (Wolfi, PHP
compiled from source with PGO). The nginx flavor's nginx is compiled from source
with the family's hardening flags. Coming from `dementev/adminer`? See
[Migrating from `dementev/adminer`](#migrating-from-dementevadminer).

```yaml
services:
  adminer:
    image: lotuswebagency/adminer:latest
    ports: ["127.0.0.1:8080:8080"]
```

Bind it to loopback or put it behind the authentication you already have — this
is a database client with a login form, not something to publish.

## Tags

| Tag | What it is |
|---|---|
| `latest`, `nginx` | nginx + php-fpm on `:8080`. Use this one unless you have a reason not to. |
| `standalone` | PHP's built-in server on `:8080`. Fewer moving parts. |
| `fpm` | Bare php-fpm on `:9000`, for an existing web server in front. |
| `mysql-only-nginx`, `mysql-only-standalone`, `mysql-only-fpm` | MySQL and MariaDB only — the lightest build. See [MySQL-only build](#mysql-only-build). |
| `6.3.4-nginx`, `6.3-nginx`, `6.3.4-mysql-only-nginx`, … | The same tags, pinned to an Adminer version. |
| `latest-v3`, `nginx-v3`, `standalone-v3`, `fpm-v3`, `mysql-only-*-v3`, `6.3.4-nginx-v3`, … | Every tag above with `-v3` appended: the same builds on the `-v3` PHP images, and the nginx flavor's nginx compiled for the same level. |

Version tags are read out of the image *after* it is built and tested, so a tag
can never claim an Adminer version the image does not contain. Lifecycle and
pinning: [SUPPORT.md](SUPPORT.md).

The old `mysql-nginx` / `mysql-standalone` / `mysql-fpm` tags still point at the
same digests as the full baseline images so nothing breaks — despite the name they
carry every driver. The MySQL-only build is `mysql-only-*`.

**The `-v3` tags are for newer CPUs only.** On amd64 they need x86-64-v3 (AVX2, BMI1/2,
FMA: Intel Haswell / AMD Excavator and later) and exit with code 127 and a message on an
older CPU instead of dying with `SIGILL` later. On arm64 they target armv9-a with SVE2
(Neoverse N2/V2 and later: Graviton4, Axion, Cobalt 100, Grace), not Graviton2/3, Ampere or
Apple silicon. If you are unsure, use the tags without the suffix.

## Databases

| Database | Driver | Provided by |
|---|---|---|
| MySQL, MariaDB | built in | ext-mysqli, ext-pdo_mysql |
| PostgreSQL, CockroachDB | built in | ext-pgsql, ext-pdo_pgsql |
| SQLite | built in | ext-sqlite3, ext-pdo_sqlite |
| MS SQL | built in | ext-pdo_dblib (FreeTDS) |
| Oracle (beta) | built in | ext-oci8, **amd64 only** |
| MongoDB | `adminer-drivers/mongo.php` | ext-mongodb |
| ClickHouse | `adminer-drivers/clickhouse.php` | HTTP |
| Elasticsearch, OpenSearch | `adminer-drivers/elastic.php` | HTTP |
| Redis, KeyDB | `adminer-drivers/redis.php` | sockets |
| Amazon SimpleDB | `adminer-drivers/simpledb.php` | HTTP |

Firebird is the one Adminer driver missing: since 6.2 it needs pdo_firebird,
and Wolfi packages no Firebird client library to build it against.

MS SQL goes through pdo_dblib and FreeTDS. Microsoft's sqlsrv extensions need
its ODBC driver, which links OpenSSL 3, and the base image carries only
OpenSSL 4; Adminer's MS SQL driver uses pdo_dblib on its own when sqlsrv is
absent.

**Oracle is amd64-only.** The Oracle Instant Client and ext-oci8 are installed only
in the `linux/amd64` images; the arm64 build sets `WITH_ORACLE=false` by itself. On
arm64 the login page does not offer Oracle. Every other driver is the same on both
architectures.

The Oracle Instant Client is roughly a third of the amd64 image. Build with
`--build-arg WITH_ORACLE=false` to drop it along with ext-oci8.

## MySQL-only build

The `mysql-only-*` tags carry upstream's MySQL-only Adminer
(`adminer-<version>-mysql-en.php`) and nothing on top of the base for other
databases: no driver plugins, no FreeTDS, no Oracle Instant Client, no MongoDB
extension. The login page offers MySQL alone. The dump modes, Fast Restore,
tuning and flavors are the same as in the full build.

Build it from source with `--build-arg DRIVERS=mysql`.

## Faster dumps

The export page picks up extra output modes, all of which keep the data out of
PHP's row-by-row loop:

- **mysqldump → zstd** (MySQL) and **pg_dump → zstd** (PostgreSQL) — native
  client piped into `zstd -T0`, an order of magnitude quicker than Adminer's
  own dump on a large database. SQL format, on the export page of one database
  only; see [Native exports](#native-exports).
- **gzip (pigz, parallel)** and **Zstandard (zstd CLI, parallel)** — available
  on every driver; Adminer generates the dump, the CLI compressor uses all
  cores instead of PHP's single-threaded zlib.

**Fast Restore** in the sidebar pipes an uploaded `.sql` / `.sql.gz` /
`.sql.zst` straight into the `mysql` or `psql` client — the PostgreSQL side
runs inside a single transaction with `ON_ERROR_STOP`, so a bad dump (or a
truncated or corrupt `.gz` / `.zst`) rolls back instead of leaving half a
database. Two limits of that promise: plain `pg_dump` output that contains
large objects carries its own `BEGIN;` / `COMMIT;` around them, so a later
failure can leave what came before that `COMMIT` committed; and statements that
cannot run inside a transaction (`CREATE INDEX CONCURRENTLY`, `VACUUM`) fail the
restore. MySQL/MariaDB has no such option, since DDL commits implicitly: a
restore that fails halfway leaves what ran before the failure, so restore into
an empty database. Before anything reaches MySQL the file is read once for what
can be checked: a truncated or corrupt `.gz` / `.zst`, and a mysqldump or
mariadb-dump file without its `-- Dump completed` line, are refused with nothing
run; a dump from another tool without that line runs, with a warning that its
completeness cannot be verified. A PostgreSQL restore that fails after the
`COMMIT` was sent is reported as unknown, not as rolled back. CockroachDB commits before DDL,
so a failed restore there can be partial. A restore runs under a wall-clock limit counted from the start
of the request, upload included: `max_execution_time` (14400 s) minus a
60 s margin, so the client is killed and the "Restore STOPPED" page is shown
before nginx and FPM give up. For a bigger restore raise `max_execution_time`
together with the limits above it: in the nginx flavor `fastcgi_read_timeout` and
`fastcgi_send_timeout` in `nginx.conf` (keep them at or above it) and
`request_terminate_timeout` in the FPM pool (`www.conf`, keep it above them); in
the fpm flavor `max_execution_time` and `request_terminate_timeout` in its pool,
plus the timeouts of whatever proxy sits in front; standalone has only
`max_execution_time`. The connect timeout is 30 s, and the page shows up on
MySQL and PostgreSQL.
The page needs a login: the target has to be a server and user Adminer has connected to
in the same browser session (a login form that was posted but never completed does not count; the
password is typed again and has to be the one that worked), and the form carries Adminer's CSRF
token. Anyone can point
Adminer at a database server they run, so the clients are hardened whatever the target says:
host, port, user and database reach `mysql` as `--option=value` and `psql` as `PG*` variables,
never as bare arguments or a connection string, in a fixed environment with a private `HOME`.
A dump is untrusted input for the client that reads it, so `mysql` runs with `--sandbox` and
`--local-infile=0` (and `EDITOR` set to `/bin/false`, because the sandbox still allows `\e`) and
`psql` with `-X` in restricted mode (`\restrict`): `\!`, `system`, `source`, `\copy` and the
other client-side commands in a dump are refused. pg_dump's own `\restrict` / `\unrestrict`
lines are dropped from the stream first. The dump and the password file live in a private
directory that is removed when the restore ends, fails or is abandoned.

### Native exports

They dump what is selected on the export page and nothing more; the table-data and SQL
command pages offer the other outputs. Tables and data are selected per table. Table style
`CREATE`, `DROP+CREATE` or none and data style `INSERT` (pg_dump writes `COPY`) or none are
applied; `TRUNCATE+INSERT` and `INSERT+UPDATE` are refused. The database style is ignored,
and a whole-server export needs one of the other outputs. `mysqldump` adds `DROP VIEW IF
EXISTS` before a view also with `CREATE`.

`pg_dump` brings types, functions, sequences and the extensions of a schema only when every
table and view of it is selected (or whole schemas, on the all-schemas page); a partial
selection holds just the selected tables. A partitioned table has to be selected together
with its partitions. Foreign tables export their definition only. The PostgreSQL client is
version 19 in the all-drivers build, which dumps every older server too.

### A dump that fails

If `mysqldump` or `pg_dump` fails before 64 KiB of compressed output, the export is an error
page (HTTP 500) with the client's message. After that the download has already started, so
the stream is left unfinished: `zstd -t` (or `gzip -t`) and Fast Restore reject the file.
On MySQL, MariaDB and PostgreSQL, Adminer's own export is checked too. A table that cannot be
read, a query that fails or is cancelled (`KILL QUERY`, `statement_timeout`, `lock_timeout`), a
lost connection or a PHP fatal error leaves the `gzip`, `gzip (pigz, parallel)` and both
`Zstandard` files unfinished, so `zstd -t` / `gzip -t` and Fast Restore reject them. A plain
SQL export (saved or shown in the browser) cannot be left unfinished: it ends with an
`EXPORT FAILED` line, a syntax error that makes a restore fail when it gets there, so on
MySQL the statements before it have run by then. A PHP worker that is killed outright cannot
add that line, and plain CSV and TSV hold only the error text Adminer writes. On the other
databases row errors are written into the dump as comments; only a fatal error or a killed
worker leaves the compressed files unfinished.
A client that goes away stops the dump.

nginx serves HTML, CSS and JS with gzip; the export streams are left alone
(their content types aren't in the filter's list), so a dump is never
compressed twice. This nginx has no brotli or zstd modules: it only gzips.

## Tuning

`docker-entrypoint.sh` reads the container's CPU allowance (cgroup quota
included, so `--cpus=2` is respected) and sizes the worker pools from it.
Everything it sets can be overridden:

| Variable | Default | Applies to |
|---|---|---|
| `PHP_FPM_PM` | `dynamic` | nginx, fpm |
| `PHP_FPM_MAX_CHILDREN` | `cpus × 4`, 8–64 | nginx, fpm |
| `PHP_FPM_START_SERVERS` | `max_children / 4` | nginx, fpm |
| `PHP_FPM_MIN_SPARE_SERVERS` | `max_children / 8` | nginx, fpm |
| `PHP_FPM_MAX_SPARE_SERVERS` | `max_children / 2` | nginx, fpm |
| `PHP_FPM_MAX_REQUESTS` | `1000` | nginx, fpm |
| `PHP_CLI_SERVER_WORKERS` | `cpus`, 4–32 | standalone |
| `ADMINER_PORT` | `8080` | standalone |
| `MONGO_AUTH_SOURCE` | — | the MongoDB driver |
| `ADMINER_QUERY_LOG` | unset (no log) | all |
| `ADMINER_COOKIE_SECURE` | `1` | all |

The query log is off unless `ADMINER_QUERY_LOG` names a file under `/tmp`. It holds every
statement run in Adminer as typed, passwords included.

Cookies are `Secure`: browsers keep them over HTTPS and on `localhost`, so a login over plain
HTTP from another host does not stick. `ADMINER_COOKIE_SECURE=0` drops the flag, and the
session then crosses the network unencrypted.

Sessions idle for 4 hours expire.

A small `PHP_FPM_MAX_CHILDREN` also bounds the derived start and spare values. The nginx
flavor exits when nginx or php-fpm dies, so give it a restart policy.

## Behind a proxy

Adminer locks out an address after 30 failed logins. The nginx and standalone flavors take
the client address from the last `X-Forwarded-For` entry when the request comes from a
loopback, RFC 1918 or ULA address, so the proxy has to set or append that header. The same
rule means that with the port published directly, a client on such an address (every client,
where Docker's userland proxy relays IPv6) can name any address and escape the lockout.

The fpm flavor takes `REMOTE_ADDR` from the web server in front, which has to set it to the
real client. Port 9000 speaks FastCGI without any authentication and lets whoever reaches it
run PHP in the container: keep it on a private network and never publish it.

The official `adminer` image's `ADMINER_DEFAULT_SERVER`, `ADMINER_DESIGN` and
`ADMINER_PLUGINS` are not read here: the server is typed on the login page, the dark-mode
switcher is built in, and the plugins are the ones in `app/adminer-plugins/`.

## Read-only root filesystem, no capabilities

`standalone` and `fpm` already run as `www-data` (33:33); the nginx flavor starts as root
and hands its workers and the php-fpm pool to `www-data`. All three run read-only with
every capability dropped. Only `/tmp` (dump and upload buffers) needs to be writable, and
the nginx flavor also needs `/run` (pid file and the php-fpm socket):

```yaml
services:
  adminer:
    image: lotuswebagency/adminer:latest
    user: "33:33"
    read_only: true
    cap_drop: [ALL]
    security_opt: ["no-new-privileges:true"]
    tmpfs:
      - /run:uid=33,gid=33
      - /tmp:uid=33,gid=33,size=4g
    ports: ["127.0.0.1:8080:8080"]
```

Uploads of up to 3 GB (restore files) and dump buffers land in `/tmp`, so size the tmpfs
for the largest file you expect (`size=4g` above; tmpfs counts against memory), or mount a
volume at `/tmp` instead. In the standalone flavor PHP's built-in server also holds each
upload in memory while receiving it, so a restore needs about the file's size in RAM on top
of the copy in `/tmp`; use the nginx flavor for large files.

Started as `33:33`, nginx logs one `[warn]` that the `user` directive is ignored (the master is not root); the same goes for the php-fpm pool's `user` and `group` notices. They are harmless.

Without `user:` the nginx flavor's root master needs `cap_add: [CHOWN, SETUID, SETGID]` (it
chowns the php-fpm socket and the nginx temp dirs, and switches the workers to
`www-data`); use plain `tmpfs` mounts there. The entrypoint creates `/tmp/nginx` for the
temp paths. `tests.sh` runs both variants for the nginx flavor and the capability-less one
for `standalone` and `fpm`.

## Tests

`IMAGE=lotuswebagency/adminer:latest FLAVOR=nginx [DRIVERS=mysql] ./tests.sh` tests an
image you already built (it never builds one) and asserts what the image promises: the
kit-ref label, no setuid files (scanned as root), it runs as `www-data` 33:33, tini is PID 1,
every database extension and client binary is present (the PostgreSQL client is 19) and PHP
starts without warnings, the shipped `open_basedir` lets the dump plugins run `pg_dump`, all ten
drivers are offered on the login page (nine on arm64, only MySQL on the MySQL-only build), the pool
sizes itself, the standalone healthcheck follows `ADMINER_PORT`, and the nginx flavor sends its
hardening headers and compresses HTML but not the export streams. Every flavor then runs
read-only with `--cap-drop ALL`. On the native architecture it also starts a MySQL 8.4 and (for
the all-drivers build) a PostgreSQL 19 container and drives Adminer over HTTP: `restore.php`
redirects without an Adminer login (also for a login that was posted and never completed), refuses
a POST without the CSRF token or for a server, user or password the session has not logged in with,
restores plain, gzip and `pg_dump` 19 output (a PostgreSQL dump that fails halfway leaves nothing, a
truncated `.gz` / `.zst` is a failure, a dump with hundreds of KiB of NOTICEs completes, a restore past
its time limit is killed), and does not run `\!`,
`system`, `\e` or the other client commands from a dump, nor take option-looking database names or
connection strings as options (the tests assert the files the dump or the option would create are
absent), and leaves no work files behind;
the native mysqldump / pg_dump exports are valid zstd that restores, export exactly the
selection under odd names and every style, and a failing dump is an error page or a file that
is refused, also for a query that is killed or times out midway, on each of Adminer's outputs; 150 MB exports match the plain dump byte for byte; restore on PostgreSQL 12 and 19;
the lockout behind a proxy, the query log switch, and the nginx flavor ending when either of its
daemons exits, crashes or is killed. The kit's ELF audit and microarchitecture gate are CI steps of their own, not part of
`tests.sh`. `TESTS=smoke` runs the subset CI repeats for arm64 under QEMU: health, the login page
and extensions, and the read-only run.

## CI

`.github/workflows/ci.yml` calls the shared reusable workflow in
[LotusWebAgency/docker-images-workflows](https://github.com/LotusWebAgency/docker-images-workflows) for
twelve legs: six images (three flavors, each with every driver or MySQL only), each at
`baseline` and `v3`. A PR builds `linux/amd64`, runs `tests.sh`, the microarchitecture
check (`kit/uarch.sh` on nginx, or on php for the other flavors), the ELF audit
(`kit/elf-audit.sh`: `/usr/bin/nginx` on the nginx flavors and the PHP extension directory on
every flavor, which holds the pdo_dblib and oci8 this repository compiles next to the
base's extensions) and the Trivy, CISA KEV and AGPL license gates, all on the
`linux/amd64` image, without publishing, plus a `linux/arm64` build that runs the smoke
subset and the ELF audit under QEMU (the arm64 image is not scanned by Trivy);
merging to `main` publishes the `linux/amd64` + `linux/arm64` manifests with the version
tags derived from the built image, SBOM, max-mode provenance and Cosign keyless signing. A
weekly cron (Wednesday, after the PHP base images) rebuilds to pick up base-image and
package updates.

## Migrating from `dementev/adminer`

`dementev/adminer` stays available as it is; new work happens in `lotuswebagency/adminer`.
Change the image name; the tag names, ports (`:8080`, `:9000`), the user (`www-data`, 33:33),
the environment variables, `/app` and `ADMINER_PORT` are the same. What differs:

| | `dementev/adminer` | `lotuswebagency/adminer` |
|---|---|---|
| Platforms | `linux/amd64` | `linux/amd64` and `linux/arm64`; Oracle (ext-oci8, Instant Client) is amd64-only |
| Tags | `latest`, `nginx`, `standalone`, `fpm`, `mysql-only-*`, versioned, legacy `mysql-*` | the same, plus `-v3` on every tag |
| nginx | Wolfi's `nginx-mainline` package | mainline 1.31 compiled from a pinned source tarball with the family's hardening flags (PIE, full RELRO, CET / BTI, fortify 3); gzip only, as before |
| nginx binary and paths | `/usr/sbin/nginx` | `/usr/bin/nginx` (Wolfi merges `/usr/sbin`; it is on `PATH` either way); error and access logs compiled in as `/dev/stderr` and `/dev/stdout`; temp files under `/tmp/nginx` |
| Hardening | setuid bits stripped by the base | the kit's final-stage pass as well; ELF audit of what is compiled here; read-only, `--cap-drop ALL` runs in the tests |
| Signature | `vdementev/docker-workflows`, `vdementev/adminer-docker` | `LotusWebAgency/docker-images-workflows`, `LotusWebAgency/docker-images-adminer` |

Things to check on the way over:

- A custom `nginx.conf` that includes `/etc/nginx/mime.types` and `fastcgi_params` keeps
  working, as do `/run/www.sock` and `/run/nginx.pid`. A config that loaded packaged
  nginx modules (`nginx-mainline-*` subpackages) has none to load: this nginx ships only
  the stream and mail modules, built dynamically and never loaded by default.
- On arm64 there is no Oracle driver (not offered on the login page); the other nine work.
- The official image's `ADMINER_DEFAULT_SERVER`, `ADMINER_DESIGN` and `ADMINER_PLUGINS` are
  ignored (see [Tuning](#tuning)).
- The `-v3` tags are new: they refuse to start on a CPU without x86-64-v3 (amd64).

## Security and provenance

Every published digest is built by the shared pipeline in
[LotusWebAgency/docker-images-workflows](https://github.com/LotusWebAgency/docker-images-workflows).
Pull requests build, test and scan without publishing; `main` is
branch-protected, so nothing reaches Docker Hub without a green check behind it.
A Trivy gate fails the build on any *fixable* CRITICAL or HIGH finding of the amd64
image (the arm64 image is built and smoke-tested, not scanned), and each
published digest carries an SBOM, max-mode SLSA provenance and a keyless Cosign
signature.

Verify what you pulled:

```sh
cosign verify \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  --certificate-identity-regexp '^https://github\.com/LotusWebAgency/docker-images-workflows/\.github/workflows/build-image\.yml@' \
  --certificate-github-workflow-repository LotusWebAgency/docker-images-adminer \
  --certificate-github-workflow-ref refs/heads/main \
  lotuswebagency/adminer:latest
```

nginx is compiled from a pinned source tarball, so Trivy cannot see its CVEs: it moves
only when the pin in `Dockerfile.nginx` is bumped by hand. The PHP runtime, its libraries
and the extensions come from `lotuswebagency/php` and Wolfi packages and arrive with the
weekly rebuild.

[SECURITY.md](SECURITY.md) is the reporting channel and the response
targets; [SUPPORT.md](SUPPORT.md) covers tag lifecycle, pinning and
patch cadence.

Issues and pull requests:
[github.com/LotusWebAgency/docker-images-adminer](https://github.com/LotusWebAgency/docker-images-adminer).
Need this kind of infrastructure built or maintained for your own stack?
[lotuswebagency.com](https://lotuswebagency.com).

Packaging, the plugins under `app/adminer-plugins/` and the configuration in
this repository are MIT licensed — see [LICENSE](LICENSE). Adminer itself is
vendored from [adminer.org](https://www.adminer.org/) and keeps its own license
(Apache 2.0 or GPL 2), as do the upstream driver plugins, nginx and the Wolfi packages. The
nginx flavor ships nginx's license notice under `/usr/share/licenses/nginx/`.

## Related images

The Lotus Web Agency image family on Docker Hub:

| Image | What it does |
|---|---|
| [`lotuswebagency/php`](https://hub.docker.com/r/lotuswebagency/php) — [source](https://github.com/LotusWebAgency/docker-images-php) | PHP 7.0 to 8.5 compiled from source on Wolfi, hardened and signed |
| [`lotuswebagency/mysql-percona`](https://hub.docker.com/r/lotuswebagency/mysql-percona) — [source](https://github.com/LotusWebAgency/docker-images-mysql-percona) | Percona Server for MySQL 8.4 and 9.7 LTS with XtraBackup, compiled from source with PGO and hardened |
| [`lotuswebagency/nginx-nodejs`](https://hub.docker.com/r/lotuswebagency/nginx-nodejs) — [source](https://github.com/LotusWebAgency/docker-images-nginx-nodejs) | Rootless Node.js runtime behind Nginx, with sanitized logs and optional Loki delivery |
| [`lotuswebagency/angie`](https://hub.docker.com/r/lotuswebagency/angie) — [source](https://github.com/LotusWebAgency/docker-images-angie) | Public-facing reverse proxy and TLS terminator: Angie, the nginx fork, with brotli, zstd and cache-purge |
| [`lotuswebagency/nginx`](https://hub.docker.com/r/lotuswebagency/nginx) — [source](https://github.com/LotusWebAgency/docker-images-nginx) | nginx mainline for static sites and SPAs behind that proxy |
| [`lotuswebagency/adminer`](https://hub.docker.com/r/lotuswebagency/adminer) — [source](https://github.com/LotusWebAgency/docker-images-adminer) | Adminer 6 with ten database drivers and native dumps and restores, for reaching the databases above |
| [`lotuswebagency/deploy`](https://hub.docker.com/r/lotuswebagency/deploy) — [source](https://github.com/LotusWebAgency/docker-images-deploy) | Docker CLI, buildx, compose, ssh, rsync and friends for CI and deploy jobs, with an sshd sidecar mode |
| [`lotuswebagency/postgres`](https://hub.docker.com/r/lotuswebagency/postgres) — [source](https://github.com/LotusWebAgency/docker-images-postgres) | Percona Server for PostgreSQL 19 compiled from source on Wolfi, with pgvector, pg_cron and pg_tde, a drop-in for the official image |

Built by [Lotus Web Agency](https://lotuswebagency.com) and [Vasilii Dementev](https://vasiliidementev.com).
