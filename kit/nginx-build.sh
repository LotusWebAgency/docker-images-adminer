#!/usr/bin/env bash
# Compile nginx mainline or Angie from a sha256-pinned tarball with the kit's flags.
#
#   nginx-build.sh nginx|angie
#
# Everything comes in through the environment; the caller owns every pin.
#   VERSION         required. Must equal the version the tarball carries.
#   TARBALL_URL     required. Fetched with curl (a file:// URL works).
#   TARBALL_SHA256  required. 64 hex characters.
#   UARCH           baseline (default) or v3. Flags come from cflags.sh.
#   ISA_GATE_IMAGE  required for UARCH=v3 on amd64: the image name the gate prints.
#   PROFILE         configure profile, default = the product: nginx or angie.
#   CONFIGURE_EXTRA extra configure arguments, split on whitespace and appended
#                   after the profile, so a repeated option (--pid-path, ...) wins.
#                   The effective --sbin-path (the last one) is where the binary is
#                   looked for; one under /usr/sbin is refused, because Wolfi's
#                   /usr/sbin is a symlink to /usr/bin.
#   PRINT_PROFILE   1: print `bin=<sbin path>` and the effective arguments, then exit
#                   (the unit tests use it).
#   MODULES         dynamic modules, one `name=url@sha256` per line. Each tarball is
#                   sha256-checked and unpacked with its top directory stripped.
#   MODULE_PATCHES  optional, one `name=/abs/path.patch` per line, applied to that
#                   module with `patch -p1 --fuzz=0` before it is built.
#   OUT             output directory, default /out (see below).
#   JOBS            make -j, default nproc.
#   COMPILER        gcc (default) or clang, forwarded to cflags.sh.
# Set GCC_SPEC_FILE=no-hardening.spec (Wolfi's gcc) in the Dockerfile so cflags.sh
# decides every flag; the build image needs build-base, curl, patch and bash, plus
# pcre2-dev, openssl-dev and zlib-dev, and the -dev package of each module's library.
#
# Output:
#   $OUT/rootfs/                   the `make install` tree (binary, modules, default
#                                  conf files); html/ and *.default are removed.
#                                  usr/share/licenses/<product|module name>/ holds the
#                                  license files of the core source and every module; the
#                                  build fails when one has none.
#   $OUT/runtime-dependencies      one `so:libname.so.N` per line, for `apk add`.
# Brotli-style modules that expect a bundled deps/brotli get the system headers
# and libraries linked in. A v3 amd64 build links isa-gate-x86-64-v3.c into the
# main binary only; the dynamic modules stay free of it.
set -euo pipefail

KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PRODUCT="${1:-}"
case "$PRODUCT" in
  nginx|angie) ;;
  *) echo "usage: nginx-build.sh nginx|angie" >&2; exit 1 ;;
esac
PROFILE="${PROFILE:-$PRODUCT}"
UARCH="${UARCH:-baseline}"
OUT="${OUT:-/out}"
JOBS="${JOBS:-$(nproc)}"
MODULES="${MODULES:-}"
MODULE_PATCHES="${MODULE_PATCHES:-}"
CONFIGURE_EXTRA="${CONFIGURE_EXTRA:-}"

die() { echo "nginx-build: $*" >&2; exit 1; }
need() { [ -n "${!1:-}" ] || die "$1 is required"; }
sha_ok() { [[ "$1" =~ ^[0-9a-f]{64}$ ]]; }

need VERSION
need TARBALL_URL
need TARBALL_SHA256
sha_ok "$TARBALL_SHA256" || die "TARBALL_SHA256 must be 64 lowercase hex characters"
case "$UARCH" in baseline|v3) ;; *) die "UARCH must be baseline or v3, got $UARCH" ;; esac

# Profiles: the configure arguments `nginx -V` / `angie -V` report in the current
# dementev/nginx and dementev/angie images (golden copies in tests/parity/, deliberate
# drops in tests/parity/drops.txt), plus --with-pcre-jit.
# The binary lives in /usr/bin because Wolfi merges /usr/sbin into it.
case "$PROFILE" in
  nginx)
    PROFILE_ARGS=(
      --prefix=/var/lib/nginx
      --sbin-path=/usr/bin/nginx
      --modules-path=/usr/lib/nginx/modules
      --conf-path=/etc/nginx/nginx.conf
      --pid-path=/run/nginx/nginx.pid
      --lock-path=/run/nginx/nginx.lock
      --http-client-body-temp-path=/var/lib/nginx/tmp/client_body
      --http-proxy-temp-path=/var/lib/nginx/tmp/proxy
      --http-fastcgi-temp-path=/var/lib/nginx/tmp/fastcgi
      --http-uwsgi-temp-path=/var/lib/nginx/tmp/uwsgi
      --http-scgi-temp-path=/var/lib/nginx/tmp/scgi
      --user=nginx --group=nginx
      --with-threads --with-file-aio --with-compat --with-pcre-jit
      --with-http_ssl_module --with-http_v2_module --with-http_v3_module
      --with-http_realip_module --with-http_addition_module --with-http_sub_module
      --with-http_dav_module --with-http_flv_module --with-http_mp4_module
      --with-http_gunzip_module --with-http_gzip_static_module
      --with-http_auth_request_module --with-http_random_index_module
      --with-http_secure_link_module --with-http_degradation_module
      --with-http_slice_module --with-http_stub_status_module
      --with-mail=dynamic --with-mail_ssl_module
      --with-stream=dynamic --with-stream_ssl_module --with-stream_realip_module
      --with-stream_ssl_preread_module
    )
    ;;
  angie)
    PROFILE_ARGS=(
      --prefix=/etc/angie
      --conf-path=/etc/angie/angie.conf
      --error-log-path=/var/log/angie/error.log
      --http-log-path=/var/log/angie/access.log
      --lock-path=/run/angie.lock
      --modules-path=/usr/lib/angie/modules
      --pid-path=/run/angie.pid
      --sbin-path=/usr/bin/angie
      --http-acme-client-path=/var/lib/angie/acme
      --http-client-body-temp-path=/var/cache/angie/client_temp
      --http-fastcgi-temp-path=/var/cache/angie/fastcgi_temp
      --http-proxy-temp-path=/var/cache/angie/proxy_temp
      --http-scgi-temp-path=/var/cache/angie/scgi_temp
      --http-uwsgi-temp-path=/var/cache/angie/uwsgi_temp
      --user=angie --group=angie
      --with-threads --with-file-aio --with-pcre-jit
      --with-http_acme_module --with-http_addition_module --with-http_auth_request_module
      --with-http_dav_module --with-http_flv_module --with-http_gunzip_module
      --with-http_gzip_static_module --with-http_mp4_module --with-http_random_index_module
      --with-http_realip_module --with-http_secure_link_module --with-http_slice_module
      --with-http_ssl_module --with-http_stub_status_module --with-http_sub_module
      --with-http_v2_module --with-http_v3_module
      --with-mail --with-mail_ssl_module
      --with-stream --with-stream_acme_module --with-stream_mqtt_preread_module
      --with-stream_rdp_preread_module --with-stream_realip_module --with-stream_ssl_module
      --with-stream_ssl_preread_module
    )
    ;;
  *) die "PROFILE must be nginx or angie, got $PROFILE" ;;
esac

# CONFIGURE_EXTRA is split on whitespace on purpose, without globbing.
set -f
# shellcheck disable=SC2206
EXTRA_ARGS=($CONFIGURE_EXTRA)
set +f

# profile_opt --name: the value configure ends up with (the last occurrence wins).
profile_opt() {
  printf '%s\n' "${PROFILE_ARGS[@]}" "${EXTRA_ARGS[@]}" | sed -n "s|^$1=||p" | tail -1
}

# The binary path configure ends up with. Wolfi's /usr/sbin is a symlink to /usr/bin,
# so a real /usr/sbin directory in the rootfs would clobber it on `COPY --from=... /`.
SBIN="$(profile_opt --sbin-path)"
case "$SBIN" in
  /usr/sbin/*) die "--sbin-path=$SBIN: /usr/sbin is a symlink to /usr/bin on Wolfi, use /usr/bin/${SBIN##*/}" ;;
  /*) ;;
  *) die "--sbin-path must be absolute, got '$SBIN'" ;;
esac

if [ "${PRINT_PROFILE:-}" = 1 ]; then
  echo "bin=$SBIN"
  printf '%s\n' "${PROFILE_ARGS[@]}" "${EXTRA_ARGS[@]}"
  exit 0
fi

ARCH="$("$KIT/arch.sh")"
CFLAGS_KIT="$("$KIT/cflags.sh" "$UARCH" c)"
LDFLAGS_KIT="$("$KIT/cflags.sh" "$UARCH" ld)"
GATE=0
if [ "$ARCH" = amd64 ] && [ "$UARCH" = v3 ]; then
  GATE=1
  need ISA_GATE_IMAGE
fi

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# fetch URL SHA256 DEST: download, verify, unpack with the top directory stripped.
fetch() {
  local url="$1" sha="$2" dest="$3"
  curl -fsSL --proto '=https,file' --retry 3 -o "$WORK/dl.tar" -- "$url"
  echo "$sha  $WORK/dl.tar" | sha256sum -c - >/dev/null || die "sha256 mismatch for $url"
  mkdir -p "$dest"
  tar -xf "$WORK/dl.tar" -C "$dest" --strip-components=1
  rm -f "$WORK/dl.tar"
}

SRC="$WORK/src"
fetch "$TARBALL_URL" "$TARBALL_SHA256" "$SRC"
case "$PRODUCT" in
  nginx) have="$(sed -n 's/^#define NGINX_VERSION *"\(.*\)"/\1/p' "$SRC/src/core/nginx.h")" ;;
  angie) have="$(sed -n 's/^#define ANGIE_VERSION *"\(.*\)"/\1/p' "$SRC/src/core/angie.h")" ;;
esac
[ "$have" = "$VERSION" ] || die "tarball carries $PRODUCT $have, VERSION says $VERSION"


# Modules: fetch, patch, wire in.
MODULE_ARGS=()
declare -A MODULE_DIRS=()
while IFS= read -r spec; do
  [ -n "$spec" ] || continue
  name="${spec%%=*}"
  rest="${spec#*=}"
  if [ "$name" = "$spec" ] || ! [[ "$name" =~ ^[A-Za-z0-9][A-Za-z0-9._-]*$ ]]; then die "module spec must be name=url@sha256: $spec"; fi
  url="${rest%@*}"
  sha="${rest##*@}"
  if [ "$url" = "$rest" ] || [ -z "$url" ] || ! sha_ok "$sha"; then die "module spec must be name=url@sha256: $spec"; fi
  [ -z "${MODULE_DIRS[$name]:-}" ] || die "module $name given twice"
  dir="$WORK/modules/$name"
  fetch "$url" "$sha" "$dir"
  MODULE_DIRS[$name]="$dir"
  MODULE_ARGS+=("--add-dynamic-module=$dir")
done <<<"$MODULES"

while IFS= read -r spec; do
  [ -n "$spec" ] || continue
  name="${spec%%=*}"
  patchfile="${spec#*=}"
  if [ "$name" = "$spec" ] || [ -z "${MODULE_DIRS[$name]:-}" ]; then die "patch for unknown module: $spec"; fi
  [ -f "$patchfile" ] || die "patch file not found: $patchfile"
  (cd "${MODULE_DIRS[$name]}" && patch -p1 --fuzz=0 <"$patchfile") || die "patch failed for $name"
done <<<"$MODULE_PATCHES"

# ngx_brotli's config insists on a bundled brotli checkout (a git submodule the
# tarball lacks) and links -L<deps/brotli/out>; point both at the system -dev package.
for dir in "${MODULE_DIRS[@]}"; do
  if grep -qs 'deps/brotli/c' "$dir/filter/config" 2>/dev/null && [ ! -f "$dir/deps/brotli/c/include/brotli/encode.h" ]; then
    mkdir -p "$dir/deps/brotli/c"
    ln -sfn /usr/include "$dir/deps/brotli/c/include"
    ln -sfn /usr/lib "$dir/deps/brotli/out"
  fi
done


unset CFLAGS CXXFLAGS CPPFLAGS LDFLAGS
cd "$SRC"
./configure \
  "${PROFILE_ARGS[@]}" \
  "${MODULE_ARGS[@]}" \
  "${EXTRA_ARGS[@]}" \
  --with-cc-opt="$CFLAGS_KIT" \
  --with-ld-opt="$LDFLAGS_KIT"

if [ "$GATE" = 1 ]; then
  read -r -a gate_flags <<<"$("$KIT/cflags.sh" baseline c)"
  "${CC:-gcc}" "${gate_flags[@]}" -DISA_GATE_IMAGE="\"$ISA_GATE_IMAGE\"" \
    -c "$KIT/isa-gate-x86-64-v3.c" -o "$WORK/isa-gate.o"
  # Only the main binary links the gate; `make modules` below links the .so files without it.
  make -f objs/Makefile -j"$JOBS" binary LINK="\$(CC) $WORK/isa-gate.o"
else
  make -f objs/Makefile -j"$JOBS" binary
fi
make -f objs/Makefile -j"$JOBS" modules
ROOT="$OUT/rootfs"
rm -rf "${ROOT:?}"
make install DESTDIR="$ROOT" >/dev/null

# license_files DIR: the top-level license/notice files of a source tree, one per line.
license_files() {
  find "$1" -maxdepth 1 -type f \( -iname 'LICENSE*' -o -iname 'COPYING*' -o -iname 'COPYRIGHT*' -o -iname 'NOTICE*' \) | sort
}

# ship_licenses NAME DIR: copy DIR's license files to usr/share/licenses/NAME/; fail when it has none.
ship_licenses() {
  local name="$1" dir="$2" f found=0
  while IFS= read -r f; do
    [ -n "$f" ] || continue
    install -D -m 0644 "$f" "$ROOT/usr/share/licenses/$name/${f##*/}"
    found=1
  done < <(license_files "$dir")
  [ "$found" = 1 ] || die "no license file (LICENSE*, COPYING*, COPYRIGHT*, NOTICE*) in $name sources"
}

ship_licenses "$PRODUCT" "$SRC"
for name in "${!MODULE_DIRS[@]}"; do
  ship_licenses "$name" "${MODULE_DIRS[$name]}"
  # A bundled deps/brotli checkout is compiled in; the system one linked in above is not (its package ships its notice).
  if [ -d "${MODULE_DIRS[$name]}/deps/brotli" ] && [ ! -L "${MODULE_DIRS[$name]}/deps/brotli/c/include" ] && [ -n "$(license_files "${MODULE_DIRS[$name]}/deps/brotli")" ]; then
    ship_licenses brotli "${MODULE_DIRS[$name]}/deps/brotli"
  fi
done

BIN="$ROOT$SBIN"
[ -x "$BIN" ] || die "expected $BIN after install"
rm -rf "${ROOT:?}$(profile_opt --prefix)/html"
find "$ROOT" -name '*.default' -delete
find "$ROOT" -type f \( -name '*.so' -o -path "$BIN" \) -exec strip --strip-unneeded '{}' +

modules_dir="$ROOT$(profile_opt --modules-path)"
shopt -s nullglob
built=("$modules_dir"/*.so)
shopt -u nullglob
if [ "${#MODULE_DIRS[@]}" -gt 0 ] && [ "${#built[@]}" -eq 0 ]; then die "no .so files in $modules_dir"; fi

find "$ROOT" -type f \( -name '*.so' -o -path "$BIN" \) -exec readelf -d '{}' + 2>/dev/null |
  sed -n 's/.*(NEEDED).*\[\([^]]*\)\].*/so:\1/p' | sort -u >"$OUT/runtime-dependencies"
[ -s "$OUT/runtime-dependencies" ] || die "no runtime dependencies found"

echo "nginx-build: $PRODUCT $VERSION ($UARCH, $ARCH) installed in $ROOT"
echo "nginx-build: modules in $modules_dir:"
for f in "${built[@]}"; do echo "  ${f##*/}"; done
