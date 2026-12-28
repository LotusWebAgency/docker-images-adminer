# Adminer 6 — ten database drivers, native parallel dumps

Adminer 6 packaged with the drivers and client binaries it actually needs:
MySQL, MariaDB, PostgreSQL, SQLite, MS SQL, Oracle (amd64), MongoDB, ClickHouse,
Elasticsearch, Redis and SimpleDB, all from one image, for `linux/amd64` and
`linux/arm64`.

Dumps and restores shell out to the native clients instead of crawling
through PHP row by row, and the worker pools size themselves to whatever
CPU the container was given.

## Tags

| Tag | Description |
|---|---|
| `latest`, `nginx` | nginx + php-fpm on port 8080. **Recommended.** |
| `standalone` | PHP's built-in server on port 8080. One process tree, no nginx. |
| `fpm` | Bare php-fpm on port 9000, for an existing web server. |
| `mysql-only-nginx`, `mysql-only-standalone`, `mysql-only-fpm` | MySQL and MariaDB only — the lightest build. |
| `6.3.4-nginx`, `6.3-nginx`, `6.3.4-mysql-only-nginx`, … | The same tags pinned to an Adminer version. |
| `latest-v3`, `nginx-v3`, `standalone-v3`, `fpm-v3`, `mysql-only-*-v3`, `6.3.4-nginx-v3`, … | Every tag above with `-v3` appended: built on the `-v3` PHP images, with nginx compiled for the same level. |

Version tags are read out of the image *after* it is built and tested, so a tag
can never claim an Adminer version the image does not contain.

`mysql-nginx`, `mysql-standalone` and `mysql-fpm` still resolve to the same
digests as the full baseline images — despite the name they carry every driver —
and they'll be dropped once nobody pulls them. The MySQL-only build is
`mysql-only-*`.

**The `-v3` tags are for newer CPUs only.** On amd64 they need x86-64-v3 (Intel
Haswell / AMD Excavator and later) and exit with code 127 and a message on an
older CPU. On arm64 they target armv9-a with SVE2 (Neoverse N2/V2 and later:
Graviton4, Axion, Cobalt 100, Grace), not Graviton2/3, Ampere or Apple silicon.
If you are unsure, use the tags without the suffix.

SBOM, max-mode build provenance and a Cosign keyless signature on every
published digest. Every merge to `main` publishes, plus a rebuild every
Wednesday for package updates.

> Adminer is a database client with a login form. Bind it to loopback or put it
> behind the authentication you already have — a VPN, a proxy with SSO, an IP
> allowlist. Don't publish it.

## Quick start

```bash
docker run -d -p 127.0.0.1:8080:8080 lotuswebagency/adminer
```

```yaml
services:
  adminer:
    image: lotuswebagency/adminer
    ports: ["127.0.0.1:8080:8080"]
    networks: [database]
```

Read-only, no capabilities (the nginx flavor needs `/run` as well):

```yaml
services:
  adminer:
    image: lotuswebagency/adminer
    user: "33:33"
    read_only: true
    cap_drop: [ALL]
    security_opt: ["no-new-privileges:true"]
    tmpfs:
      - /run:uid=33,gid=33
      - /tmp:uid=33,gid=33,size=4g
```

Uploads of up to 3 GB (restore files) and dump buffers land in `/tmp`: size the tmpfs for
the largest file you expect (tmpfs counts against memory), or mount a volume there. The
standalone flavor also holds each upload in RAM while receiving it.

## Databases

| Database | Driver | Provided by |
|---|---|---|
| MySQL, MariaDB | built in | ext-mysqli, ext-pdo_mysql |
| PostgreSQL, CockroachDB | built in | ext-pgsql, ext-pdo_pgsql |
| SQLite | built in | ext-sqlite3, ext-pdo_sqlite |
| MS SQL | built in | ext-pdo_dblib (FreeTDS) |
| Oracle (beta) | built in | ext-oci8, **amd64 only** |
| MongoDB | driver plugin | ext-mongodb |
| ClickHouse | driver plugin | HTTP |
| Elasticsearch, OpenSearch | driver plugin | HTTP |
| Redis, KeyDB | driver plugin | sockets |
| Amazon SimpleDB | driver plugin | HTTP |

Firebird is the one Adminer driver missing: since 6.2 it needs pdo_firebird,
and Wolfi packages no Firebird client library to build it against.

MS SQL goes through pdo_dblib and FreeTDS: Microsoft's sqlsrv extensions need
its ODBC driver, which links OpenSSL 3, and the base carries only OpenSSL 4.

Oracle is amd64-only: the Oracle Instant Client and ext-oci8 are in the amd64
images only. On arm64 the login page does not offer Oracle; the
other nine drivers are identical. Building from source with
`--build-arg WITH_ORACLE=false` drops the Instant Client (roughly a third of
the amd64 image) along with ext-oci8.

## MySQL-only build

The `mysql-only-*` tags carry upstream's MySQL-only Adminer and nothing on top
of the base for other databases: no driver plugins, no FreeTDS, no Oracle
Instant Client, no MongoDB extension. Same dump modes, Fast Restore, tuning and
flavors as the full build.

## Faster dumps and restores

The export page grows extra output modes, all of which keep the data out of
PHP's row-by-row loop:

- **mysqldump → zstd** and **pg_dump → zstd** — the native client piped
  straight into `zstd -T0`. An order of magnitude quicker than Adminer's own
  dump on a large database. Each one appears on the export page of one database
  of its own driver, writes SQL, and exports exactly the selected tables with
  table style `CREATE`, `DROP+CREATE` or none and data style `INSERT` or none
  (other styles are refused). `pg_dump` brings types, functions and extensions
  only when every table of the schema is selected.
- **gzip (pigz)** and **Zstandard (zstd CLI)**, on every driver — Adminer
  generates the dump, the CLI compressor uses all cores instead of PHP's
  single-threaded zlib.

**Fast Restore** in the sidebar takes an uploaded `.sql`, `.sql.gz` or
`.sql.zst` and pipes it into `mysql` or `psql`. The PostgreSQL side runs in a
single transaction with `ON_ERROR_STOP`, so a bad dump (or a truncated `.gz` or
`.zst`) rolls back instead of leaving half a database behind; a failure after
the `COMMIT` was sent is reported as unknown. A mysqldump file without its
`-- Dump completed` line is refused. Plain `pg_dump`
output with large objects carries its own `BEGIN;` / `COMMIT;`, so a later
failure can leave what came before it committed, and `CREATE INDEX CONCURRENTLY`
or `VACUUM` in a dump fail inside the transaction. MySQL has no such option
(DDL commits implicitly), so a failed MySQL restore can be partial. The
wall-clock limit is `max_execution_time` (14400 s) minus 60 s, counted from the
start of the request (upload included), with a 30 s connect timeout; for larger
restores raise `max_execution_time` together with nginx `fastcgi_read_timeout` /
`fastcgi_send_timeout` and FPM `request_terminate_timeout` (nginx and fpm
flavors).
It needs a connection Adminer has actually made to
the target server and user in the same browser session, checks Adminer's CSRF token,
passes host, user and database to the clients as options
and variables that can't be read as other options, and runs them sandboxed
(`mysql --sandbox --local-infile=0`, `psql -X` in restricted mode), so `\!`, `system`
and the other client-side commands in a dump are refused.

The PostgreSQL client is version 19 in the all-drivers build: it dumps every
older server too. A native export that fails before 64 KiB of compressed output
is an error page; later the file is left unfinished, so `zstd -t` / `gzip -t` and
Fast Restore reject it. Adminer's own compressed exports from MySQL, MariaDB and
PostgreSQL are left unfinished the same way when a query fails or is cancelled,
and its plain SQL export ends with an `EXPORT FAILED` line that fails a restore.

## Tuning

The entrypoint reads the container's CPU allowance — cgroup quota included,
so `--cpus=2` is respected rather than the host's core count — and sizes the
worker pools from it. Everything it picks can be overridden:

| Variable | Default | Applies to |
|---|---|---|
| `PHP_FPM_PM` | `dynamic` | nginx, fpm |
| `PHP_FPM_MAX_CHILDREN` | `cpus × 4`, clamped 8–64 | nginx, fpm |
| `PHP_FPM_START_SERVERS` | `max_children / 4` | nginx, fpm |
| `PHP_FPM_MIN_SPARE_SERVERS` | `max_children / 8` | nginx, fpm |
| `PHP_FPM_MAX_SPARE_SERVERS` | `max_children / 2` | nginx, fpm |
| `PHP_FPM_MAX_REQUESTS` | `1000` | nginx, fpm |
| `PHP_CLI_SERVER_WORKERS` | `cpus`, clamped 4–32 | standalone |
| `ADMINER_PORT` | `8080` | standalone |
| `MONGO_AUTH_SOURCE` | — | the MongoDB driver |
| `ADMINER_QUERY_LOG` | unset (no log) | all |
| `ADMINER_COOKIE_SECURE` | `1` | all |

The query log is off unless `ADMINER_QUERY_LOG` names a file under `/tmp`; it
holds statements as typed, passwords included. Cookies are `Secure`, so a login
over plain HTTP from a host other than `localhost` needs
`ADMINER_COOKIE_SECURE=0` (which sends the session unencrypted).

Behind a proxy on a private address, the nginx and standalone flavors count the
last `X-Forwarded-For` entry as the client for the login lockout; with the port
published directly such a client can forge it. The fpm flavor's port 9000 runs
PHP for anyone who reaches it: never publish it.

The official `adminer` image's `ADMINER_DEFAULT_SERVER`, `ADMINER_DESIGN` and
`ADMINER_PLUGINS` are not read: the server is typed on the login page, the
dark-mode switcher is built in, and the plugins are fixed.

## What's inside

- **[`lotuswebagency/php`](https://hub.docker.com/r/lotuswebagency/php)** `8.5-fpm` / `8.5-cli` (`-v3` for the `-v3` tags): PHP 8.5 compiled from source with PGO on Wolfi (glibc).
- Adminer 6 (the full build), plugins for parallel dumps, fast restore and a
  dark-mode switcher.
- Client binaries: `mysql`, `mysqldump` (MariaDB client), `psql`, `pg_dump`,
  `sqlite3`, `zstd`, `pigz`. The MySQL-only build has no `sqlite3`.
- Runs as **www-data** (33:33; the nginx flavor's master starts as root and
  hands over), `tini` as PID 1, healthcheck on every flavor.
- `server_tokens off`, `X-Robots-Tag` on every response, `open_basedir`
  confined to what the app and the clients actually touch.
- nginx (mainline, compiled from source with the family's hardening flags)
  serves HTML, CSS and JS with **gzip**. The export content types are not in its
  list, so a dump is never compressed twice or buffered on its way out.

## Migrating from `dementev/adminer`

Change the image name; tags, ports, user and variables are the same. The nginx flavor is now built from source on Wolfi, arm64 is added (without Oracle), and the `-v3` tags are new. The README lists every difference and what to check: [Migrating from `dementev/adminer`](https://github.com/LotusWebAgency/docker-images-adminer#migrating-from-dementevadminer).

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

[SECURITY.md](https://github.com/LotusWebAgency/docker-images-adminer/blob/main/SECURITY.md) is the reporting channel and the response
targets; [SUPPORT.md](https://github.com/LotusWebAgency/docker-images-adminer/blob/main/SUPPORT.md) covers tag lifecycle, pinning and
patch cadence.

Issues and pull requests:
[github.com/LotusWebAgency/docker-images-adminer](https://github.com/LotusWebAgency/docker-images-adminer).
Need this kind of infrastructure built or maintained for your own stack?
[lotuswebagency.com](https://lotuswebagency.com).

Packaging, the bundled plugins and the configuration are MIT licensed — see
[LICENSE](https://github.com/LotusWebAgency/docker-images-adminer/blob/main/LICENSE).
Adminer itself is vendored from [adminer.org](https://www.adminer.org/) and
keeps its own license (Apache 2.0 or GPL 2), as do the upstream driver plugins.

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
