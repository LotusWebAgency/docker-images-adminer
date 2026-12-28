# Support and lifecycle

Image: [`lotuswebagency/adminer`](https://hub.docker.com/r/lotuswebagency/adminer).
Platforms: `linux/amd64`, `linux/arm64` (Oracle is amd64-only). Usage and configuration are in [README.md](README.md).

## Tags

Three flavors of the same Adminer build, each in two driver sets: every
database, or MySQL/MariaDB only. Pick by how you want it served.

| Tag | What it is |
|---|---|
| `latest`, `nginx` | nginx + php-fpm on `:8080`. The one to use unless you have a reason not to. |
| `standalone` | PHP's built-in server on `:8080`. No nginx, smallest moving parts. |
| `fpm` | Bare php-fpm on `:9000`, for an existing web server in front. |
| `mysql-only-nginx`, `mysql-only-standalone`, `mysql-only-fpm` | The same flavors, MySQL and MariaDB only. The lightest build. |
| `6.3.4-nginx`, `6.3-nginx`, `6.3.4-mysql-only-nginx`, … | Any of the above, pinned to an Adminer version. |
| `latest-v3`, `nginx-v3`, `standalone-v3`, `fpm-v3`, `mysql-only-*-v3`, `6.3.4-nginx-v3`, … | Every tag above with `-v3` appended: built on the `-v3` PHP images, with nginx compiled for x86-64-v3 (amd64) or armv9-a (arm64). Newer CPUs only; see the [README](README.md#tags). |
| `mysql-nginx`, `mysql-standalone`, `mysql-fpm` | Deprecated aliases of the baseline full images (no `-v3` form). |

Version tags are read out of the image *after* it is built and tested, so a tag
can never claim an Adminer version the image does not contain.

Published for `linux/amd64` and `linux/arm64`. The Oracle driver (ext-oci8 and the
Instant Client) is in the amd64 images only; on arm64 the other nine drivers work and Oracle
is not offered on the login page.

`dementev/adminer` stays available as it is; new work happens in `lotuswebagency/adminer`.
The [README](README.md#migrating-from-dementevadminer) lists what changed.

## Deprecated tags

`mysql-nginx`, `mysql-standalone` and `mysql-fpm` date from when these images
carried only the MySQL build of Adminer. They now point at exactly the same
digests as the unprefixed tags, with every driver, and are kept so nothing
breaks. They will stop being published once they stop being pulled; move to
`nginx`, `standalone` or `fpm`, or to `mysql-only-*` if MySQL is all you need.

## What "supported" means

`latest` and the flavor tags are rebuilt on every merge and weekly (Wednesday,
~03:40 UTC), which is what picks up base-image and PHP security updates. Older
Adminer version tags stay pullable but are frozen — no rebuilds.

Adminer itself is vendored into the image rather than pulled at build time, so
an Adminer release is a commit here (the app plus the compiled driver plugins),
reviewed and merged like any other change.

## Pinning

```yaml
services:
  adminer:
    image: lotuswebagency/adminer:6.3-nginx@sha256:...
```

## Exposure

This is a database client with a login form. It is meant to sit behind
authentication you already have — a VPN, a proxy with SSO, an IP allowlist — not
on the public internet. The image sets `X-Robots-Tag`, turns off
`server_tokens`, and restricts `security.limit_extensions`, but none of that is
a substitute for not publishing it.

## Patch cadence

| Trigger | What happens |
|---|---|
| Merge to `main` | All twelve legs (three flavors, two driver sets, baseline and `-v3`) build for amd64 and arm64, each runs its own suite from `tests.sh`, the ELF audit, the Trivy, KEV and license gates (on the amd64 image), publish, sign |
| Weekly cron | Same pipeline, no source change — picks up base-image and package updates |
| Fixable CRITICAL/HIGH CVE | The build fails and nothing is published until it is fixed or explicitly accepted in `.trivyignore` |
| Adminer release | A version-bump commit replacing the vendored app and driver plugins |

## Getting help

Open an issue at
[github.com/LotusWebAgency/docker-images-adminer/issues](https://github.com/LotusWebAgency/docker-images-adminer/issues).
Security reports go through [SECURITY.md](SECURITY.md) instead.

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
