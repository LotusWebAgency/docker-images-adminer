# Security policy

## Reporting a vulnerability

Please report privately rather than opening a public issue.

- [GitHub private vulnerability reporting](https://github.com/LotusWebAgency/docker-images-adminer/security/advisories/new) (preferred)
- `security@lotuswebagency.com`

Useful in a report: the tag or digest you found it in, the CVE or a
reproduction, and what an attacker gets out of it. If you have a fix, a pull
request is welcome, but send the report first.

## Response targets

Business days, Asia/Bangkok.

| Stage | Target |
|---|---|
| Acknowledgement | 2 business days |
| Triage and severity call | 5 business days |
| Published fix — fixable CRITICAL or HIGH | 7 days from triage |
| Published fix — everything else | the next weekly rebuild |

Fixes ship as a rebuild of the current tags, so `docker pull` is the upgrade
path. Tag lifecycle and rebuild cadence are described in [SUPPORT.md](SUPPORT.md).

## What is already automated

Every build — pull request, merge, or the weekly rebuild — runs a Trivy scan of the
`linux/amd64` image (the arm64 image is built and smoke-tested but not scanned) and
fails on any *fixable* CRITICAL or HIGH finding before the image can be
published, so a known-vulnerable image cannot ship silently. `main` is
branch-protected: publishing requires a green pull request. Published digests
carry an SBOM, max-mode SLSA provenance and a keyless Cosign signature, all
produced by the shared pipeline in
[LotusWebAgency/docker-images-workflows](https://github.com/LotusWebAgency/docker-images-workflows).

Verify what you pulled:

```sh
cosign verify \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  --certificate-identity-regexp '^https://github\.com/LotusWebAgency/docker-images-workflows/\.github/workflows/build-image\.yml@' \
  --certificate-github-workflow-repository LotusWebAgency/docker-images-adminer \
  --certificate-github-workflow-ref refs/heads/main \
  lotuswebagency/adminer:latest
```

**nginx is compiled from a pinned source tarball** (the nginx flavors), so the Trivy scan,
which reads package databases, cannot see it. It moves only when someone bumps the pin in
`Dockerfile.nginx`: watch [nginx.org's security advisories](https://nginx.org/en/security_advisories.html)
and report a missed one here. Adminer and its driver plugins are vendored here. pdo_dblib is
built from the PHP source tarball of the base's exact version (checksum from php.net); the
Oracle Instant Client (23.26.4.0.0) and PECL oci8 (3.4.1) are pinned by version and sha256 in
`build/ext.sh`, so they move only when someone bumps those pins. PHP itself and the Wolfi
libraries arrive with `lotuswebagency/php` and the weekly rebuild.

Findings that are accepted rather than fixed (no upstream fix available, or not
reachable in this image) are recorded in a `.trivyignore` file in this
repository together with the reason, so the gate stays meaningful instead
of being switched off.

## Fast Restore: trust the dump

`restore.php` runs an uploaded dump through the `mysql` or `psql` client with the logged-in
credentials. The clients are sandboxed (no shell, no local files, restricted `psql`), but one
thing is not blocked: a `mysql` dump can contain `connect`, which reconnects the session to
another host with the same user and password. Blocking it would need a filter that parses the
stream, and a parser the dump can outwit is worse than none, so restore only dumps you trust,
and give the account used for a restore the least privilege it needs. A dump is checked for
truncation where its format allows it (`.gz` / `.zst` streams, mysqldump's completion line);
that is no check of what it does. `/app` is owned by root
and read-only to the web user, so a bug in a page cannot rewrite the code.

## Exposure

The login lockout trusts `X-Forwarded-For` from loopback, RFC 1918 and ULA peers (nginx and
standalone flavors), so publish the port behind a proxy, not directly. The fpm flavor's port
9000 is unauthenticated FastCGI and must stay on a private network. `ADMINER_QUERY_LOG`,
off by default, records statements with any passwords in them.

## Scope

In scope: anything shipped from this repository, and anything in a published
`lotuswebagency/adminer` image.

Out of scope: vulnerabilities in upstream projects that we only package — report
those upstream, and tell us so we can pin or patch around them; findings that
require an already-compromised host or Docker daemon; and unfixable CVEs already
listed in `.trivyignore` with a reason.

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
