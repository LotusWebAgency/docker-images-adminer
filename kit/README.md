# kit

Shared build kit for the image family. Edit only in docker-workflows; image repos run `kit/sync.sh` to vendor it.

| File | Interface |
|---|---|
| `arch.sh` | Prints `amd64` or `arm64`. `KIT_ARCH` overrides it, for tests. |
| `cflags.sh` | `cflags.sh [baseline\|v3] [c\|cxx\|ld]`. Prints compiler flags (`c`, `cxx`) or linker flags (`ld`); any other level or language exits 1. `COMPILER=gcc\|clang` selects the compiler. |
| `wolfi-base.digest` | One line: the family Wolfi base reference, pinned by digest. |
| `isa-gate-x86-64-v3.c` | `.preinit_array` gate for v3 executables: exits 127 with a message on a CPU without x86-64-v3. Set the image name with `-DISA_GATE_IMAGE='"name"'`. |
| `harden.sh` | Final-stage hardening, run as root and last: strips setuid/setgid, removes login/privilege/namespace/network busybox applets (only links that point at busybox; `HARDEN_KEEP_APPLETS="a b"` exempts), clears apk cache, docs, `/tmp`. |
| `elf-audit.sh` | `elf-audit.sh IMAGE [PATH...]`. ELF hardening audit; Wolfi-packaged files are reported, not failed, and an `$ORIGIN` RPATH is allowed. On arm64, more than half of a file's exported functions need a BTI or PAC landing pad, and an executable that exports none needs at least one. Fails when an explicit `PATH` cannot be copied or no ELF file is found. `ELF_AUDIT_PAC_ONLY="<glob>..."` accepts PAC-only landing pads on arm64. |
| `uarch.sh` | `uarch.sh IMAGE baseline\|v3 BINARY [ARGS...]`. Runs under `qemu-x86_64-static -cpu Nehalem`, then natively. `QEMU` overrides the path. |
| `nginx-build.sh` | `nginx-build.sh nginx\|angie`. Compiles nginx mainline or Angie from a sha256-pinned tarball with `cflags.sh` flags; everything comes in through the environment (below). Installs a `make install` tree under `$OUT/rootfs` and writes `$OUT/runtime-dependencies`. |
| `KIT_REF` | Written by `sync.sh` into the vendoring repo only: the kit commit (40-hex) the copy was taken from. Not part of the kit source. |
| `sync.sh` | `sync.sh REPO_DIR`. Run from a clean docker-workflows checkout whose `HEAD` is on `main`: copies every kit file except `tests/` into `REPO_DIR/kit/`, deletes vendored files no longer in the kit, writes `kit/KIT_REF` (the checkout's `HEAD`). Refuses when `kit/` has uncommitted changes or `HEAD` is not an ancestor of `main`/`origin/main`. |
| `check.sh` | `check.sh REPO_DIR KIT_SRC_DIR`. CI check; `KIT_SRC_DIR` is a docker-workflows clone with `KIT_REF` and `v1`. Skips when `REPO_DIR/kit` is absent; fails when it exists without `kit/KIT_REF`, when `KIT_REF` is not a 40-hex commit on the kit repo's `main`, on vendored files that differ from `KIT_REF` (symlinks included), extra or missing files, any `wolfi-base@sha256:` pin outside the top-level `kit/` (Markdown files excluded) that is not the family digest, and any Dockerfile reference to `wolfi-base` without it (comments and stage names excluded). Warns when `KIT_REF` is behind `v1` or differs from it. |

## nginx-build.sh

Run it in a Wolfi build stage that has `build-base bash curl patch pcre2-dev openssl-4.0-dev zlib-dev` plus the `-dev` package of each module's library (`brotli-dev`, `zstd-dev`), with `GCC_SPEC_FILE=no-hardening.spec COMPILER=gcc` set so `cflags.sh` decides every flag. Use `openssl-4.0-dev`: it matches the `libssl.so.4` Wolfi's own `nginx-mainline` links; `openssl-dev` is the 3.x line.

| Variable | Meaning |
|---|---|
| `VERSION`, `TARBALL_URL`, `TARBALL_SHA256` | Required. The tarball is checked against the sha256 and the version it carries (`NGINX_VERSION` / `ANGIE_VERSION`). A `file://` URL works. |
| `UARCH` | `baseline` (default) or `v3`. `v3` on amd64 also needs `ISA_GATE_IMAGE`; the gate is linked into the main binary only, never into the modules. |
| `PROFILE` | Configure profile, default = the product (`nginx` or `angie`). |
| `CONFIGURE_EXTRA` | More configure arguments, whitespace-separated, appended after the profile: a repeated option such as `--pid-path` or `--sbin-path` overrides the profile's. The binary is taken from the effective (last) `--sbin-path`; one under `/usr/sbin` is refused, because `/usr/sbin` is a symlink to `/usr/bin` on Wolfi and a real directory there would clobber it on `COPY --from=... /`. |
| `PRINT_PROFILE` | `1` prints `bin=<sbin path>` and the effective configure arguments, then exits (used by the unit tests). |
| `MODULES` | Dynamic modules, one `name=url@sha256` per line (a codeload tag or commit tarball). Each becomes `--add-dynamic-module`. A module that expects a bundled `deps/brotli` gets the system headers and libraries linked in. |
| `MODULE_PATCHES` | Optional, one `name=/abs/path.patch` per line, applied with `patch -p1 --fuzz=0` before the build. |
| `OUT` | Output directory, default `/out`. `JOBS`: `make -j`, default `nproc`. |

Output: `$OUT/rootfs/` (copy it to `/` in the final stage; the profile's default `html/` and `*.default` files are already removed, binaries and modules stripped), with the upstream license files of the core source and of every module under `usr/share/licenses/<product>/` and `usr/share/licenses/<module name>/` (`LICENSE*`, `COPYING*`, `COPYRIGHT*`, `NOTICE*` from the top of each source tree, plus a bundled `deps/brotli` if one is compiled in; the build fails when a source has none). Also `$OUT/runtime-dependencies`, one `so:libname.so.N` per line for `apk add $(cat ...)`. Module file names are the upstream ones (`ngx_http_brotli_filter_module.so`, ...), at the profile's modules path. An image that copies its own license to `usr/share/licenses/<product>/LICENSE` after the rootfs overwrites the upstream one, so give it another file name.

Profiles (the `nginx -V` / `angie -V` of the current `dementev/nginx` and `dementev/angie`, minus build-tree paths and the options that need libraries those images do not ship):

| | `nginx` | `angie` |
|---|---|---|
| Binary | `/usr/bin/nginx` | `/usr/bin/angie` |
| Prefix, config | `/var/lib/nginx`, `/etc/nginx/nginx.conf` | `/etc/angie`, `/etc/angie/angie.conf` |
| Modules | `/usr/lib/nginx/modules` | `/usr/lib/angie/modules` |
| pid, lock | `/run/nginx/nginx.pid`, `/run/nginx/nginx.lock` | `/run/angie.pid`, `/run/angie.lock` |
| Logs | compiled defaults (the image adds `--error-log-path=/dev/stderr --http-log-path=/dev/stdout`) | `/var/log/angie/{error,access}.log` |
| Temp | `/var/lib/nginx/tmp/*` | `/var/cache/angie/*_temp` |
| User, group | `nginx`, `nginx` | `angie`, `angie` |
| Features | threads, file-aio, pcre-jit, compat, ssl, v2, v3, realip, addition, sub, dav, flv, mp4, gunzip, gzip_static, auth_request, random_index, secure_link, degradation, slice, stub_status; mail and stream (with ssl, realip, ssl_preread) as dynamic modules | threads, file-aio, pcre-jit, ssl, v2, v3, acme (http and stream), realip, addition, sub, dav, flv, mp4, gunzip, gzip_static, auth_request, random_index, secure_link, slice, stub_status, mail, stream (with ssl, realip, ssl_preread, mqtt_preread, rdp_preread) |

Dropped from the nginx profile: `xslt`, `image_filter`, `geoip` and `perl` (their packages were never in the image). `--with-pcre-jit` is added to both profiles (the `-V` of the current images lacks it). The golden `-V` argument lists are in `tests/parity/{nginx,angie}.args`; `unit.sh` fails when an option of theirs is neither in the profile nor in `tests/parity/drops.txt` with its reason. `/usr/sbin` is `/usr/bin` on Wolfi, hence the binary path. `load_module "modules/x.so"` resolves against the prefix, so the image links `<prefix>/modules` to the modules path.

Runtime packages for callers, as `so:` names from `runtime-dependencies`: `libssl.so.4`, `libcrypto.so.4` (openssl 4.0), `libpcre2-8.so.0` (pcre2), `libz.so.1` (zlib), `libcrypt.so.1` (libxcrypt), plus `libbrotlienc.so.1` and `libbrotlicommon.so.1` (brotli) or `libzstd.so.1` (zstd) for those modules; the glibc names are in the base already.
