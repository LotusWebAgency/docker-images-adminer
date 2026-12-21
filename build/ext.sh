#!/bin/sh
# Builds what Adminer needs on top of lotuswebagency/php, run in its ext-builder
# stage. Everything lands under /out laid out like the runtime root filesystem,
# so the runtime stage takes it with a single `COPY --from=ext /out/ /`.
#
#   pdo_dblib  MS SQL through FreeTDS. Bundled with php-src rather than PECL,
#              so it is built from the source tarball of the exact PHP release
#              in the base image, checksum from php.net.
#   oci8       Oracle, against Oracle Instant Client (skipped when the first
#              argument is `false`; the Dockerfiles pass `false` on arm64: the image
#              ships the Oracle driver for amd64 only). Instant Client and the PECL
#              oci8 release are pinned below with sha256; bump a version and its
#              checksums together.
#
# Microsoft's sqlsrv/pdo_sqlsrv are not built: they need msodbcsql18, which is
# linked against OpenSSL 3, and the base carries only OpenSSL 4. Adminer's
# MS SQL driver falls back to pdo_dblib on its own.
set -eux

WITH_ORACLE="${1:-true}"
EXT_DIR=$(php -r 'echo ini_get("extension_dir");')
CONF_DIR=/usr/local/etc/php/conf.d
OUT=/out
IC=/opt/oracle/instantclient

# Oracle Instant Client 23.26.2.0.0 (Basic and SDK) and PECL oci8 3.4.1.
IC_URL=https://download.oracle.com/otn_software/linux/instantclient/2326200
IC_BASIC="instantclient-basic-linux.x64-23.26.2.0.0.zip"
IC_BASIC_SHA256=ef89a019219b5c40e8e79d8c17f431bcd46ec1e7323f0ab7958fcc0616b13d65
IC_SDK="instantclient-sdk-linux.x64-23.26.2.0.0.zip"
IC_SDK_SHA256=b49ce017cb1c8035b0506289f95cd6ee69173632e2795e4520fd2a38b51fbedb
OCI8_URL=https://pecl.php.net/get/oci8-3.4.1.tgz
OCI8_SHA256=c6d612bc750d551dfc15b969346f6a67167f4441f08943adaa3e7fda5d90dd2b

mkdir -p "$OUT$EXT_DIR" "$OUT$CONF_DIR" /src
apk add --no-cache freetds-dev

install_ext() {
    cp "modules/$1.so" "$OUT$EXT_DIR/"
    echo "extension=$1.so" > "$OUT$CONF_DIR/20-$1.ini"
}

php_version=$(php -r 'echo PHP_VERSION;')
php_sha256=$(curl -fsSL "https://www.php.net/releases/index.php?json=1&version=$php_version" \
    | php -r 'foreach (json_decode(stream_get_contents(STDIN), true)["source"] as $s) { if (str_ends_with($s["filename"], ".tar.gz")) { echo $s["sha256"]; } }')
curl -fsSLo /src/php.tar.gz "https://www.php.net/distributions/php-$php_version.tar.gz"
echo "$php_sha256  /src/php.tar.gz" | sha256sum -c -
tar -xzf /src/php.tar.gz -C /src
cd "/src/php-$php_version/ext/pdo_dblib"
phpize
./configure --with-pdo-dblib=/usr
make -j"$(nproc)"
install_ext pdo_dblib

if [ "$WITH_ORACLE" = "true" ]; then
    apk add --no-cache libaio unzip patchelf
    curl -fsSLo /src/ic-basic.zip "$IC_URL/$IC_BASIC"
    curl -fsSLo /src/ic-sdk.zip "$IC_URL/$IC_SDK"
    printf '%s  %s\n' "$IC_BASIC_SHA256" /src/ic-basic.zip "$IC_SDK_SHA256" /src/ic-sdk.zip | sha256sum -c -
    unzip -q -o /src/ic-basic.zip -d /src/ic
    unzip -q -o /src/ic-sdk.zip -d /src/ic
    mkdir -p "$(dirname "$IC")"
    mv /src/ic/instantclient_* "$IC"

    curl -fsSLo /src/oci8.tgz "$OCI8_URL"
    echo "$OCI8_SHA256  /src/oci8.tgz" | sha256sum -c -
    mkdir /src/oci8
    tar -xzf /src/oci8.tgz -C /src/oci8 --strip-components=1
    cd /src/oci8
    phpize
    ./configure --with-oci8="instantclient,$IC"
    make -j"$(nproc)"
    install_ext oci8
    # configure bakes the Instant Client directory in as an RPATH; the runtime finds it through
    # /etc/ld.so.conf.d instead, and the kit's ELF audit allows no RPATH outside $ORIGIN.
    patchelf --remove-rpath "$OUT$EXT_DIR/oci8.so"

    # The runtime needs the shared libraries only: no SDK, JDBC or tools.
    rm -rf "$IC/sdk" "$IC"/*.jar "$IC/adrci" "$IC/genezi" "$IC/uidrvci" "$IC"/libocijdbc*
    mkdir -p "$OUT$IC" "$OUT/etc/ld.so.conf.d"
    cp -a "$IC/." "$OUT$IC/"
    echo "$IC" > "$OUT/etc/ld.so.conf.d/oracle-instantclient.conf"
fi
