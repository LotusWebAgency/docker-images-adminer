#!/bin/sh
# Tests for one adminer image.
#
#   IMAGE=<ref> FLAVOR=<nginx|standalone|fpm> [DRIVERS=<all|mysql>] [TESTS=<full|smoke>] ./tests.sh
#
# IMAGE is required: the image is built by CI, or on the build host, never here.
# FLAVOR picks the suite, DRIVERS says which driver set the image was built with
# (all is the default, mysql is the MySQL-only build).
# TESTS=smoke is the subset CI repeats for arm64 under QEMU: the container comes up
# healthy, serves Adminer with the right drivers and extensions, and survives the
# read-only / cap-drop run. TESTS=full (default) adds the clients, pool sizing, the
# runtime checks (use full on the native architecture; smoke is the one that runs emulated).
# The full run also pulls mysql:8.4 (and postgres:19 for DRIVERS=all) to drive restore.php and the
# native exports; nginx and standalone only, the fpm flavor has no HTTP front.
# The kit's ELF audit and microarchitecture gate are CI steps of their own, not part of this suite.
# Oracle (oci8) is amd64-only: on arm64 the suite asserts the extension is absent and Oracle is
# not offered on the login page.
set -eu

GREEN='\033[0;32m'
RED='\033[0;31m'
BOLD='\033[1m'
NC='\033[0m'

PASS=0
FAIL=0

pass() { PASS=$((PASS + 1)); printf "  ${GREEN}✓${NC} %s\n" "$1"; }
fail() { FAIL=$((FAIL + 1)); printf "  ${RED}✗${NC} %s\n" "$1"; }

check() {
    desc="$1"; shift
    if eval "$*" > /dev/null 2>&1; then
        pass "$desc"
    else
        fail "$desc"
    fi
}

IMAGE="${IMAGE:?set IMAGE to the image under test}"
FLAVOR="${FLAVOR:-}"
DRIVERS="${DRIVERS:-all}"
TESTS="${TESTS:-full}"
case "$FLAVOR" in
    standalone|nginx|fpm) ;;
    *) echo "FLAVOR must be one of: standalone, nginx, fpm (got '${FLAVOR:-<unset>}')" >&2; exit 2 ;;
esac
case "$DRIVERS" in all|mysql) ;; *) echo "DRIVERS must be all or mysql, got $DRIVERS" >&2; exit 2 ;; esac
case "$TESTS" in full|smoke) ;; *) echo "TESTS must be full or smoke, got $TESTS" >&2; exit 2 ;; esac

cd "$(dirname "$0")"
# shellcheck disable=SC2034 # HERE is read by the eval in check()
HERE="$(pwd)"
# Unique per run: other containers (and parallel CI jobs) share the Docker host.
P="lwa-adminer-$$"
ARCH="$(docker inspect -f '{{.Architecture}}' "$IMAGE")"
UARCH="$(docker inspect -f '{{index .Config.Labels "com.lotuswebagency.uarch"}}' "$IMAGE")"
# php-fpm and the CLI server are slow to come up under QEMU.
if [ "$ARCH" = amd64 ]; then WAIT=60; else WAIT=300; fi
# Under QEMU user-mode emulation (an image of the other architecture) the kernel lacks io_setup
# for nginx's file-aio, which nginx logs as an [emerg] and carries on, and a process cannot
# rename itself, so "nginx: worker process" and "php-fpm: pool www" are not in its command line.
# shellcheck disable=SC2034 # QEMU_NOISE is read by the eval in check()
case "$(docker info -f '{{.Architecture}}')-$ARCH" in
    x86_64-amd64|aarch64-arm64) EMULATED=0; QEMU_NOISE='^$' ;;
    *) EMULATED=1; QEMU_NOISE='io_setup\(\) failed' ;;
esac
# QEMU user-mode crashes in about half of the starts once PHP's JIT is on ("QEMU internal
# SIGSEGV {code=ACCERR}", exit 139), so emulated runs mount an ini that turns the JIT off.
QEMU_INI=""
if [ "$EMULATED" = 1 ]; then
    QEMU_INI="$(mktemp "${TMPDIR:-/tmp}/lwa-adminer-qemu-XXXXXX.ini")"
    printf 'opcache.jit = disable\n' > "$QEMU_INI"
    chmod 644 "$QEMU_INI"
fi
echo "Testing image: $IMAGE ($FLAVOR, DRIVERS=$DRIVERS, $ARCH, uarch=${UARCH:-none}, TESTS=$TESTS)"

# Every database Adminer can reach needs either a PHP extension or, for the
# HTTP/socket drivers, just the vendored driver plugin. MS SQL goes through
# pdo_dblib (FreeTDS); see build/ext.sh for why there is no sqlsrv.
ALL_EXTENSIONS="mysqli pdo_mysql pgsql pdo_pgsql sqlite3 pdo_sqlite pdo_dblib mongodb zip zstd"
MYSQL_EXTENSIONS="mysqli pdo_mysql zip zstd"
ALL_DRIVERS="MySQL PostgreSQL SQLite MS_SQL Oracle ClickHouse Elasticsearch MongoDB Redis SimpleDB"

has_ext() { printf '%s\n' "$MODS" | grep -qix "$1"; }
has_bin() { docker exec "$1" test -x "$2"; }
# Only the amd64 build with every driver carries the oci8 extension.
oracle_expected() { [ "$DRIVERS" = all ] && [ "$ARCH" = amd64 ]; }

check_extensions() {
    MODS="$(docker exec "$1" php -m 2>/dev/null || true)"
    # Under QEMU php -m now and then dies and prints nothing; one empty answer is not a verdict.
    _try=1
    while [ "$EMULATED" = 1 ] && [ -z "$MODS" ] && [ "$_try" -lt 3 ]; do
        _try=$((_try + 1))
        MODS="$(docker exec "$1" php -m 2>/dev/null || true)"
    done
    if [ "$DRIVERS" = "mysql" ]; then exts=$MYSQL_EXTENSIONS; else exts=$ALL_EXTENSIONS; fi
    if oracle_expected; then exts="$exts oci8"; fi
    for ext in $exts; do
        check "ext $ext" "has_ext $ext"
    done
    if ! oracle_expected; then
        check "ext oci8 absent" '! has_ext oci8'
    fi
    # The PHP side has to load cleanly: a missing shared library behind
    # pdo_dblib or oci8 shows up as a startup warning, not as a missing module.
    check "php starts without warnings" '[ -z "$(docker exec '"$1"' php -r "" 2>&1)" ]'
}

check_clients() {
    check "client mysql"      "has_bin $1 /usr/bin/mysql"
    check "client mysqldump"  "has_bin $1 /usr/bin/mysqldump"
    check "client zstd/pigz"  "has_bin $1 /usr/bin/zstd && has_bin $1 /usr/bin/pigz"
    # MySQL 8 accounts default to caching_sha2_password; the client loads it
    # as a plugin, and a missing one only shows up at login.
    check "mysql auth plugin caching_sha2_password" \
        "docker exec $1 test -f /usr/lib/mariadb/plugin/caching_sha2_password.so && docker exec $1 grep -q plugin-dir=/usr/lib/mariadb/plugin /etc/my.cnf"
    [ "$DRIVERS" = "mysql" ] && return
    check "client psql"       "has_bin $1 /usr/bin/psql"
    check "client pg_dump"    "has_bin $1 /usr/bin/pg_dump"
    check "client sqlite3"    "has_bin $1 /usr/bin/sqlite3"
    # The PostgreSQL 19 client dumps every older server too, a 18 one refuses a 19 server.
    check "pg_dump and psql are version 19" \
        'docker exec '"$1"' pg_dump --version | grep -q "PostgreSQL) 19\." && docker exec '"$1"' psql --version | grep -q "PostgreSQL) 19\."'
    # The shipped php.ini, no -d override: pg_dump is a symlink into /usr/libexec/postgresql19.
    check "pg_dump allowed by the shipped open_basedir" \
        'docker exec '"$1"' php -r "exit(ini_get(\"open_basedir\") !== \"\" && is_executable(\"/usr/bin/pg_dump\") ? 0 : 1);"'
}

# The login page lists one <option> per registered driver, so a single fetch
# proves the compiled-in drivers AND the vendored driver plugins loaded. The
# MySQL-only build must offer MySQL and nothing else. Oracle is offered only where oci8 is
# installed (amd64, driver set all); on arm64 adminer_object() hides it.
check_drivers() {
    body=$(curl -s --max-time 30 "$1")
    for driver in $ALL_DRIVERS; do
        driver=$(printf '%s' "$driver" | tr _ ' ')
        if { [ "$DRIVERS" = "mysql" ] && [ "$driver" != "MySQL" ]; } || { [ "$driver" = Oracle ] && ! oracle_expected; }; then
            if printf '%s' "$body" | grep -q ">$driver<"; then
                fail "driver $driver not offered"
            else
                pass "driver $driver not offered"
            fi
        elif printf '%s' "$body" | grep -q "$driver"; then
            pass "driver $driver offered"
        else
            fail "driver $driver offered"
        fi
    done
}

# /app belongs to root: nothing in the image writes there, so www-data (the web user) must not either.
check_app_readonly() {
    check "/app and its pages are owned by root, not writable" \
        '[ "$(docker exec '"$1"' stat -c %U:%a /app)" = root:755 ] && [ "$(docker exec '"$1"' stat -c %U:%a /app/restore.php)" = root:644 ]'
    check "www-data cannot create or change a file in /app" \
        '! docker exec -u 33 '"$1"' sh -c "touch /app/new.php || mkdir /app/newdir || echo x >> /app/restore.php"'
}

# The entrypoint removes restore work directories older than the longest restore (a worker that was
# killed cannot clean up after itself) and leaves younger ones and everything else alone.
test_sweep() {
    swname="$P-sweep"; keepname="$name"
    start sweep "$1"
    docker exec -u 33 "$swname" php -r 'mkdir("/tmp/restore-stale", 0700); file_put_contents("/tmp/restore-stale/dump", "x"); touch("/tmp/restore-stale", time() - 6 * 3600); mkdir("/tmp/restore-fresh", 0700); mkdir("/tmp/other-stale"); touch("/tmp/other-stale", time() - 6 * 3600);'
    docker restart "$swname" > /dev/null
    wait_healthy "$swname" || true
    check "entrypoint: a stale restore work directory is removed at startup" '! docker exec '"$swname"' test -e /tmp/restore-stale'
    check "entrypoint: a recent restore directory and other old ones are kept" 'docker exec '"$swname"' test -d /tmp/restore-fresh && docker exec '"$swname"' test -d /tmp/other-stale'
    name="$keepname"
}

check_runtime() {
    check "runs as 33:33 (www-data)"   '[ "$(docker exec '"$1"' id -u):$(docker exec '"$1"' id -g)" = "33:33" ]'
    check "tini PID 1"                 'docker exec '"$1"' cat /proc/1/cmdline | tr "\0" " " | grep -q tini'
    check "no build toolchain"         '! docker exec '"$1"' sh -c "command -v gcc || command -v phpize"'
    check "no stray adminer-mysql.php" '! docker exec '"$1"' test -e /app/adminer-mysql.php'
    check_app_readonly "$1"
}

# Every flavor ships a Docker HEALTHCHECK; wait on it instead of a fixed
# sleep so a slow-starting (or CPU-starved CI) container doesn't produce
# spurious failures.
wait_healthy() {
    n=0
    while [ "$n" -lt "$WAIT" ]; do
        [ "$(docker inspect -f '{{.State.Health.Status}}' "$1" 2>/dev/null)" = "healthy" ] && return 0
        n=$((n + 1))
        sleep 1
    done
    return 1
}

STARTED=""
RESTORE_TMP=""
# start NAME [docker run options...] IMAGE. The probe interval is shortened (and its timeout
# stretched for QEMU) so a run does not wait out the 15 s of the image's HEALTHCHECK.
start() {
    name="$P-$1"; shift
    docker rm -f "$name" > /dev/null 2>&1 || true
    if [ -n "$QEMU_INI" ]; then
        set -- --mount "type=bind,src=$QEMU_INI,dst=/usr/local/etc/php/conf.d/zz-qemu-nojit.ini,readonly" "$@"
    fi
    docker run -d --name "$name" --label claude.adhoc=1 --health-interval 2s --health-timeout 30s "$@" > /dev/null
    STARTED="$STARTED $name"
    # If it never goes healthy the checks below will report the real failure.
    wait_healthy "$name" || true
}

cleanup() {
    printf "\n${BOLD}Cleaning up...${NC}\n"
    if [ -n "$STARTED" ]; then
        # shellcheck disable=SC2086 # STARTED is a space-separated list of names
        docker rm -f $STARTED > /dev/null 2>&1 || true
    fi
    if [ -n "${RESTORE_TMP:-}" ]; then
        rm -rf "$RESTORE_TMP"
    fi
    if [ -n "$QEMU_INI" ]; then
        rm -f "$QEMU_INI"
    fi
}
trap cleanup EXIT

# workers_as_www_data NAME: the nginx workers run as 33. Emulated, the command lines carry no
# process titles: all that can be said is that something runs as 33.
workers_as_www_data() {
    if [ "$EMULATED" = 0 ]; then
        [ "$(proc_uids "$1" "worker process")" = "33 " ]
    else
        proc_uids "$1" "nginx|php-fpm" | grep -qw 33
    fi
}

capeff() { docker exec "$1" sh -c 'grep CapEff /proc/1/status' | awk '{print $2}'; }
# proc_uids NAME PATTERN: sorted unique UIDs of the processes whose command line matches the
# egrep pattern. Read from /proc: the image's ps does not list other users' processes.
proc_uids() {
    docker exec "$1" sh -c 'for p in /proc/[0-9]*; do printf "%s\t%s\n" "$(awk "/^Uid:/{print \$2}" "$p/status" 2>/dev/null)" "$(tr "\0" " " < "$p/cmdline" 2>/dev/null)"; done' \
        | grep -E "$2" | cut -f1 | sort -u | tr '\n' ' '
}

# The checks every read-only, cap-dropped run has to pass.
ro_checks() {
    check "healthy"                    '[ "$(docker inspect -f "{{.State.Health.Status}}" '"$1"')" = "healthy" ]'
    check "root filesystem is mounted read-only" '[ "$(docker exec '"$1"' awk '"'"'$2 == "/" { print $4 }'"'"' /proc/mounts | tail -1 | cut -d, -f1)" = ro ]'
    check "no alerts or errors in the log" '[ "$(docker logs '"$1"' 2>&1 | grep -Ev "$QEMU_NOISE" | grep -Ec "\[(alert|emerg|crit)\]|Permission denied")" = 0 ]'
}

base_of() { echo "http://$(docker port "$1" 8080/tcp | head -1)"; }

# ── Fast restore (restore.php) ──────────────────────────────────
# The page pipes an uploaded dump into the mysql and psql clients, so it must refuse anyone without
# an Adminer login and must not let the dump run client-side commands.
RESTORE_PW=restore-test-pw
db_ip() { docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$1"; }
# page_token HTML: the hidden CSRF token of restore.php's form.
page_token() { sed -n "s/.*name=\"token\" value=\"\([^\"]*\)\".*/\1/p" | head -1; }
# adminer_login BASE JAR DRIVER SERVER USER [PASSWORD]: log in to a database through Adminer's own login form and
# follow the redirect that makes Adminer connect. adminer_login_pending is the same POST without following it:
# Adminer stores the credentials in the session but never tries them.
_adminer_login() {
    tok=$(curl -s --max-time 30 -b "$2" -c "$2" "$1/" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)
    curl -s --max-time 60 -o /dev/null -b "$2" -c "$2" $7 \
        --data-urlencode "auth[driver]=$3" --data-urlencode "auth[server]=$4" \
        --data-urlencode "auth[username]=$5" --data-urlencode "auth[password]=$6" \
        --data-urlencode "auth[db]=" --data-urlencode "token=$tok" "$1/"
}
adminer_login() { _adminer_login "$1" "$2" "$3" "$4" "$5" "${6:-$RESTORE_PW}" -L; }
adminer_login_pending() { _adminer_login "$1" "$2" "$3" "$4" "$5" "${6:-$RESTORE_PW}" ""; }
# restore_post BASE JAR ENGINE HOST PORT USER DB FILE TOKEN: the form POST, body on stdout. RPW overrides the
# posted password, RMAX the curl timeout, RRATE the upload speed (curl --limit-rate).
restore_post() {
    curl -s --max-time "${RMAX:-120}" ${RRATE:+--limit-rate "$RRATE"} -b "$2" -w '\nHTTP %{http_code} %{redirect_url}\n' \
        --form-string "engine=$3" --form-string "host=$4" --form-string "port=$5" --form-string "user=$6" \
        --form-string "password=${RPW:-$RESTORE_PW}" --form-string "db=$7" --form-string "token=$9" \
        -F "dump=@$8" "$1/restore.php"
}
# fresh_token BASE JAR ENGINE: a CSRF token from the restore page as this session sees it.
fresh_token() { curl -s --max-time 30 -b "$2" "$1/restore.php?engine=$3" | page_token; }
# adminer_export BASE JAR QUERY OUTPUT TABLE FILE: Adminer's export form with the native output
# mode; the HTTP status on stdout, the body in FILE.
adminer_export() {
    tok="$(curl -s --max-time 60 -b "$2" "$1/?$3&dump=" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)"
    curl -s --max-time 120 -o "$6" -w '%{http_code}' -b "$2" \
        --data-urlencode "token=$tok" --data-urlencode "output=$4" --data-urlencode "format=sql" \
        --data-urlencode "table_style=DROP+CREATE" --data-urlencode "data_style=INSERT" \
        --data-urlencode "tables[]=$5" --data-urlencode "data[]=$5" "$1/?$3&dump="
}
# trunc_file FILE BYTES: FILE without its last BYTES bytes, as a new file FILE.cut.
trunc_file() { head -c "$(( $(wc -c < "$1") - $2 ))" "$1" > "$1.cut"; }
# restore_dirs_gone ADM: no restore work directory is left in /tmp, within 30 s.
restore_dirs_gone() {
    for _ in $(seq 1 30); do
        [ -z "$(docker exec "$1" sh -c 'ls -d /tmp/restore-* 2>/dev/null')" ] && return 0
        sleep 1
    done
    return 1
}
pg_count() { docker exec "$PG" psql -U postgres -d "${2:-restoredb}" -tAc "select count(*) from $1" 2>/dev/null; }
my_count() { docker exec "$MY" mysql -uroot -p"$RESTORE_PW" "${2:-restoredb}" -N -e "select count(*) from $1" 2>/dev/null; }

# shellcheck disable=SC2034 # out is read by the evals in check()
test_restore() {
    adm="$1"; base="$2"
    RESTORE_ADM="$adm"; RESTORE_BASE="$base"
    printf "\n${BOLD}restore.php and the native exports: login, CSRF, client sandbox, dump errors${NC}\n"
    RT="$(mktemp -d "${TMPDIR:-/tmp}/lwa-adminer-restore-XXXXXX")"
    RESTORE_TMP="$RT"
    PG="$P-pg"; MY="$P-my"
    start my -e MYSQL_ROOT_PASSWORD="$RESTORE_PW" -e MYSQL_DATABASE=restoredb \
        --health-cmd "mysqladmin ping -h 127.0.0.1 -p$RESTORE_PW" mysql:8.4
    MYIP="$(db_ip "$MY")"
    if [ "$DRIVERS" = all ]; then
        start pg -e POSTGRES_PASSWORD="$RESTORE_PW" -e POSTGRES_DB=restoredb \
            --health-cmd "pg_isready -h 127.0.0.1 -U postgres -d restoredb" postgres:19
        PGIP="$(db_ip "$PG")"
    fi

    # What a dump with client-side commands in it looks like; every one of them would run as www-data.
    printf '\\! echo pwned > /tmp/pwned\nSELECT 1;\n' > "$RT/evil-pg.sql"
    printf 'SELECT 1;\n\\! echo pwned > /tmp/pwned\nsystem echo pwned > /tmp/pwned\n\\. /etc/passwd\nSELECT 2;\n' > "$RT/evil-my.sql"
    printf 'CREATE TABLE evil_pg (a int);\n\\! echo pwned > /tmp/pwned\n' > "$RT/evil-pg-table.sql"
    printf 'CREATE TABLE evil_my (a int);\nsystem echo pwned > /tmp/pwned\n' > "$RT/evil-my-table.sql"
    printf 'CREATE TABLE csrf_pg (a int);\n' > "$RT/csrf-pg.sql"
    printf 'CREATE TABLE csrf_my (a int);\n' > "$RT/csrf-my.sql"
    printf 'CREATE TABLE ok_my (a int);\nINSERT INTO ok_my VALUES (1), (2);\n' > "$RT/ok-my.sql"
    # pg_dump 17.6+ brackets its output in \restrict / \unrestrict, and writes data rows with COPY.
    printf -- '--\n-- PostgreSQL database dump\n--\n\n\\restrict kT3sGvQ0wzX\n\nCREATE TABLE ok_pg (a int, b text);\nCOPY ok_pg (a, b) FROM stdin;\n1\tone\n2\tt\\\\wo\n\\.\n\n--\n-- PostgreSQL database dump complete\n--\n\n\\unrestrict kT3sGvQ0wzX\n\n' > "$RT/ok-pg.sql"
    gzip -k "$RT/ok-pg.sql"

    # (a) no login: a bare cookie, or a session that never logged in, is sent to the login page.
    for engine in mysql pgsql; do
        [ "$engine" = pgsql ] && [ "$DRIVERS" != all ] && continue
        if [ "$engine" = pgsql ]; then h=$PGIP; port=5432; u=postgres; f=$RT/evil-pg-table.sql; else h=$MYIP; port=3306; u=root; f=$RT/evil-my-table.sql; fi
        check "restore $engine: forged cookie is redirected, nothing runs" \
            '[ "$(curl -s --max-time 60 -o /dev/null -b adminer_sid=forged -w "%{http_code}" -F engine='"$engine"' -F host='"$h"' -F port='"$port"' -F user='"$u"' -F password='"$RESTORE_PW"' -F db=restoredb -F "dump=@'"$f"'" "'"$base"'/restore.php")" = 302 ] && ! docker exec '"$adm"' test -e /tmp/pwned'
    done
    check "restore: no cookie is redirected to the login page" \
        '[ "$(curl -s --max-time 30 -o /dev/null -w "%{http_code} %{redirect_url}" "'"$base"'/restore.php")" = "302 '"$base"'/" ]'
    : > "$RT/anon.jar"
    curl -s --max-time 30 -o /dev/null -c "$RT/anon.jar" "$base/"
    check "restore: an Adminer session without a login is redirected" \
        '[ "$(curl -s --max-time 30 -o /dev/null -b '"$RT"'/anon.jar -w "%{http_code}" "'"$base"'/restore.php")" = 302 ]'

    adminer_login "$base" "$RT/my.jar" server "$MYIP" root
    check "restore mysql: a logged-in session gets the form with a CSRF token" \
        '[ -n "$(fresh_token '"$base"' '"$RT"'/my.jar mysql)" ]'
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/ok-my.sql" "$MYTOK")"
    check "restore mysql: a logged-in session restores a dump" 'printf "%s" "$out" | grep -q "Restore completed" && [ "$(my_count ok_my)" = 2 ]'

    # (c) client-side commands in the dump do not run (the dump itself may fail or not).
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    docker exec "$adm" rm -f /tmp/pwned
    restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/evil-my.sql" "$MYTOK" > /dev/null
    check "restore mysql: \\! and system in the dump do not execute" '! docker exec '"$adm"' test -e /tmp/pwned'

    # (d) CSRF: the POST needs Adminer's token.
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/csrf-my.sql" "")"
    check "restore mysql: a POST without a CSRF token is refused" 'printf "%s" "$out" | grep -q "Invalid CSRF token" && [ -z "$(my_count csrf_my)" ]'
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/csrf-my.sql" "$MYTOK:x")"
    check "restore mysql: a forged CSRF token is refused" 'printf "%s" "$out" | grep -q "Invalid CSRF token" && [ -z "$(my_count csrf_my)" ]'

    # (e) the target has to be a server and user the session is logged in to.
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 other restoredb "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: another user than the logged-in one is refused" 'printf "%s" "$out" | grep -q "No Adminer login" && [ -z "$(my_count csrf_my)" ]'
    out="$(restore_post "$base" "$RT/my.jar" mysql 127.0.0.1 3306 root restoredb "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: another server than the logged-in one is refused" 'printf "%s" "$out" | grep -q "No Adminer login" && [ -z "$(my_count csrf_my)" ]'
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3307 root restoredb "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: another port than the logged-in one is refused" 'printf "%s" "$out" | grep -q "No Adminer login"'

    # (f) a login that was only POSTed proves nothing: Adminer keeps the credentials in the session when the
    # form is submitted and checks them when the redirect is followed. Such a session has to be treated as
    # logged out (its CSRF token, the one on Adminer's login page, is valid for restore.php too).
    docker exec "$adm" rm -f /tmp/pwned
    adminer_login_pending "$base" "$RT/pend.jar" server "$MYIP" root
    PENDTOK="$(curl -s --max-time 30 -b "$RT/pend.jar" "$base/" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)"
    check "restore mysql: a login that was posted but never completed is redirected" \
        '[ -n "$PENDTOK" ] && [ "$(curl -s --max-time 30 -o /dev/null -b "$RT/pend.jar" -w "%{http_code}" "'"$base"'/restore.php")" = 302 ]'
    out="$(restore_post "$base" "$RT/pend.jar" mysql "$MYIP" 3306 root restoredb "$RT/evil-my-table.sql" "$PENDTOK")"
    check "restore mysql: a POST on a login that was never completed runs nothing" \
        'printf "%s" "$out" | grep -q "HTTP 302" && [ -z "$(my_count evil_my)" ] && ! docker exec '"$adm"' test -e /tmp/pwned'
    # A completed login for root does not cover a later POSTed (unverified) password for root.
    cp "$RT/my.jar" "$RT/my-wrong.jar"
    adminer_login_pending "$base" "$RT/my-wrong.jar" server "$MYIP" root wrong-pw
    MYTOK="$(fresh_token "$base" "$RT/my-wrong.jar" mysql)"
    out="$(RPW=wrong-pw restore_post "$base" "$RT/my-wrong.jar" mysql "$MYIP" 3306 root restoredb "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: a password Adminer never accepted for that login is refused" \
        'printf "%s" "$out" | grep -q "No Adminer login" && [ -z "$(my_count csrf_my)" ]'

    # (g) a database, user or host name is never an option: the old command line took the database name as a
    # bare argument, so `--skip-sandbox` switched the sandbox off and `--local-infile=1` let the server read
    # a local file.
    docker exec "$MY" mysql -uroot -p"$RESTORE_PW" restoredb -e "create table lf (line text); set global local_infile=1" 2>/dev/null
    printf 'LOAD DATA LOCAL INFILE '"'"'/etc/passwd'"'"' INTO TABLE restoredb.lf;\n' > "$RT/infile-my.sql"
    for dbname in --skip-sandbox --local-infile=1 '--sandbox=0'; do
        docker exec "$adm" rm -f /tmp/pwned
        MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
        restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root "$dbname" "$RT/evil-my.sql" "$MYTOK" > /dev/null
        check "restore mysql: database name $dbname does not switch the sandbox off" '! docker exec '"$adm"' test -e /tmp/pwned'
        MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
        restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root "$dbname" "$RT/infile-my.sql" "$MYTOK" > /dev/null
        check "restore mysql: database name $dbname does not let the server read a local file" '[ "$(my_count lf)" = 0 ]'
    done
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/infile-my.sql" "$MYTOK")"
    check "restore mysql: LOAD DATA LOCAL INFILE in the dump is refused by the client" '[ "$(my_count lf)" = 0 ]'
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 --user=root restoredb "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: a user name starting with a dash is refused" 'printf "%s" "$out" | grep -q "must not start with a dash"'
    out="$(restore_post "$base" "$RT/my.jar" mysql --host=x 3306 root restoredb "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: a host name starting with a dash is refused" 'printf "%s" "$out" | grep -q "must not start with a dash"'

    # (h) the client commands the sandbox lets through. --sandbox refuses \! system source \. tee \T (and
    # pager is ignored in batch mode); \e / edit are allowed by it and would start $EDITOR (vi in this image),
    # so the pipeline's EDITOR and VISUAL are /bin/false.
    docker exec "$adm" sh -c 'rm -f /tmp/pwned-*; printf "CREATE TABLE src_my (a int);\n" > /tmp/lwa-inc.sql'
    for c in '\! echo x > /tmp/pwned-bang' 'system echo x > /tmp/pwned-system' '\T /tmp/pwned-tee-short' \
             'tee /tmp/pwned-tee' 'pager cat > /tmp/pwned-pager' '\P cat > /tmp/pwned-p' \
             'source /tmp/lwa-inc.sql' '\. /tmp/lwa-inc.sql'; do
        printf 'select 1;\n%s\nselect 2;\n' "$c" > "$RT/cmd-my.sql"
        MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
        restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/cmd-my.sql" "$MYTOK" > /dev/null
    done
    check "restore mysql: \\! system \\T tee pager \\P source and \\. in a dump do nothing" \
        '! docker exec '"$adm"' sh -c "ls /tmp/pwned-* 2>/dev/null | grep -q ." && [ -z "$(my_count src_my)" ]'
    for c in '\e' 'edit' '\edit'; do
        printf 'select 1;\n%s\nselect 2;\n' "$c" > "$RT/cmd-my.sql"
        MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
        out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/cmd-my.sql" "$MYTOK")"
        check "restore mysql: $c in a dump starts /bin/false, not an editor" \
            'printf "%s" "$out" | grep -q "/bin/false"'
    done

    # (i) the work files: a private 0700 directory while the client runs (the dump sleeps, and curl hangs
    # up on the page after 3 s), nothing left behind when the client is done, failed, or the browser left.
    printf 'select sleep(10);\n' > "$RT/sleep-my.sql"
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    ( RMAX=3; restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/sleep-my.sql" "$MYTOK" ) > /dev/null 2>&1 || true
    check "restore mysql: the work directory and its files are private while the client runs" \
        '[ "$(docker exec '"$adm"' sh -c "stat -c %a /tmp/restore-*; stat -c %a /tmp/restore-*/*" | sort -u | tr "\n" " ")" = "600 700 " ]'
    check "restore mysql: nothing is left in /tmp once the client finished after the browser left" \
        'restore_dirs_gone '"$adm"
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root no_such_db "$RT/csrf-my.sql" "$MYTOK")"
    check "restore mysql: a failed restore leaves no work files" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && [ -z "$(docker exec '"$adm"' sh -c "ls -d /tmp/restore-* 2>/dev/null")" ]'

    # (j) one --database= token: a name with a space and an option in it is a database name, not two
    # arguments (it names an existing database here, so the restore has to land in it).
    docker exec "$MY" mysql -uroot -p"$RESTORE_PW" -e 'create database `x --skip-sandbox`' 2>/dev/null
    printf 'CREATE TABLE sp_my (a int);\n' > "$RT/sp-my.sql"
    docker exec "$adm" rm -f /tmp/pwned
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root 'x --skip-sandbox' "$RT/sp-my.sql" "$MYTOK")"
    check "restore mysql: database name 'x --skip-sandbox' is one argument, the restore lands in that database" \
        'printf "%s" "$out" | grep -q "Restore completed" && [ "$(docker exec '"$MY"' mysql -uroot -p'"$RESTORE_PW"' -N -e "select count(*) from information_schema.tables where table_schema = '"'"'x --skip-sandbox'"'"' and table_name = '"'"'sp_my'"'"'" 2>/dev/null)" = 1 ]'
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root 'x --skip-sandbox' "$RT/evil-my.sql" "$MYTOK" > /dev/null
    check "restore mysql: that name does not switch the sandbox off either" '! docker exec '"$adm"' test -e /tmp/pwned'

    # (k) a compressed dump that is cut short is a failure, though the client sees a clean end of input.
    { printf 'CREATE TABLE trunc_my (a int, b text);\n'; seq 1 3000 | awk '{ printf "INSERT INTO trunc_my VALUES (%d, '"'"'%d'"'"');\n", $1, $1 * 7919 }'; } > "$RT/trunc-my.sql"
    gzip -c "$RT/trunc-my.sql" > "$RT/trunc-my.sql.gz"
    docker exec -i "$adm" zstd -c < "$RT/trunc-my.sql" > "$RT/trunc-my.sql.zst"
    trunc_file "$RT/trunc-my.sql.gz" 8
    trunc_file "$RT/trunc-my.sql.zst" 6
    for fmt in gz zst; do
        docker exec "$MY" mysql -uroot -p"$RESTORE_PW" restoredb -e "drop table if exists trunc_my" 2>/dev/null
        MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
        out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/trunc-my.sql.$fmt.cut" "$MYTOK")"
        check "restore mysql: a truncated .$fmt is reported as a failure" \
            'printf "%s" "$out" | grep -q "Restore FAILED" && ! printf "%s" "$out" | grep -q "Restore completed"'
    done
    docker exec "$MY" mysql -uroot -p"$RESTORE_PW" restoredb -e "drop table if exists trunc_my" 2>/dev/null
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restoredb "$RT/trunc-my.sql.gz" "$MYTOK")"
    check "restore mysql: a complete .gz of the same dump restores" \
        'printf "%s" "$out" | grep -q "Restore completed" && [ "$(my_count trunc_my)" = 3000 ]'

    # The base's /etc/my.cnf prefers TLS without verifying the certificate; a manual `mysql` in the
    # container has to keep reaching a server with a self-signed one.
    check "mysql client reaches a server with a self-signed certificate" \
        'docker exec '"$adm"' mysql -h '"$MYIP"' -uroot -p'"$RESTORE_PW"' -N -e "select 1" | grep -qx 1'

    # Native export: the export is non-empty zstd that restores, and a failing mysqldump is an error.
    adminer_login "$base" "$RT/my2.jar" server "$MYIP" root
    st="$(adminer_export "$base" "$RT/my2.jar" "server=$MYIP&username=root&db=restoredb" mzst ok_my "$RT/dump-my.zst")"
    check "export mysql: mysqldump → zstd is 200 and a valid zstd stream with the rows" \
        '[ "'"$st"'" = 200 ] && [ -s "$RT/dump-my.zst" ] && docker exec -i '"$adm"' zstd -dc < "$RT/dump-my.zst" | grep -q "INSERT INTO .ok_my."'
    docker exec "$MY" mysql -uroot -p"$RESTORE_PW" -e "create database restored2" 2>/dev/null
    MYTOK="$(fresh_token "$base" "$RT/my.jar" mysql)"
    out="$(restore_post "$base" "$RT/my.jar" mysql "$MYIP" 3306 root restored2 "$RT/dump-my.zst" "$MYTOK")"
    check "export mysql: the export restores" 'printf "%s" "$out" | grep -q "Restore completed" && [ "$(my_count ok_my restored2)" = 2 ]'
    st="$(adminer_export "$base" "$RT/my2.jar" "server=$MYIP&username=root&db=restoredb" mzst no_such_table "$RT/dump-my-fail.zst")"
    check "export mysql: a failing mysqldump is an error page, not an empty file" \
        '[ "'"$st"'" = 500 ] && grep -q "mysqldump failed" "$RT/dump-my-fail.zst"'

    # (l) the wall-clock limit: a second container with max_execution_time = 4 (the limit follows it); a
    # dump that sleeps for a minute is stopped, the client and its pipeline are gone, nothing is left in /tmp.
    printf 'max_execution_time = 4\n' > "$RT/short.ini"
    start short -v "$RT/short.ini:/usr/local/etc/php/conf.d/zz-short.ini:ro" -p 127.0.0.1::8080 "$IMAGE"
    sbase="$(base_of "$P-short")"
    adminer_login "$sbase" "$RT/short.jar" server "$MYIP" root
    printf 'select sleep(60);\n' > "$RT/long-my.sql"
    STOK="$(fresh_token "$sbase" "$RT/short.jar" mysql)"
    t0=$(date +%s)
    out="$(RMAX=50 restore_post "$sbase" "$RT/short.jar" mysql "$MYIP" 3306 root restoredb "$RT/long-my.sql" "$STOK")"
    t1=$(date +%s)
    check "restore mysql: a restore past the time limit is stopped and reported" \
        'printf "%s" "$out" | grep -q "Restore STOPPED" && [ $((t1 - t0)) -lt 30 ]'
    check "restore mysql: the stopped client and its pipeline are gone" \
        '[ -z "$(docker exec '"$P"'-short sh -c "grep -l \"[d]efaults-extra-file\" /proc/[0-9]*/cmdline 2>/dev/null")" ]'
    check "restore mysql: a stopped restore leaves no work files" 'restore_dirs_gone '"$P"'-short'

    # (m) the limit counts from the start of the request, upload included, and acts before the outer limits
    # do. max_execution_time = 16 stops the restore 12 s into the request (60 s off a real 14400, here a
    # quarter of the limit); the upload takes about 9 s, the dump then sleeps. In the nginx flavor nginx's
    # fastcgi timeouts are 16 s and FPM's request_terminate_timeout 19 s: a limit counted from the end of
    # the upload would hit FPM's SIGTERM first (a 502, a work directory left behind) instead of the page.
    printf 'max_execution_time = 16\n' > "$RT/slow.ini"
    slow_mounts="-v $RT/slow.ini:/usr/local/etc/php/conf.d/zz-slow.ini:ro"
    if [ "$FLAVOR" = nginx ]; then
        sed -e '/fastcgi_read_timeout/s/14400s/16s/' -e '/fastcgi_send_timeout/s/14400s/16s/' conf/nginx.conf > "$RT/slow-nginx.conf"
        sed -e 's/^request_terminate_timeout = 14430s/request_terminate_timeout = 19s/' conf/www.conf > "$RT/slow-www.conf"
        slow_mounts="$slow_mounts -v $RT/slow-nginx.conf:/etc/nginx/nginx.conf:ro -v $RT/slow-www.conf:/usr/local/etc/php-fpm.conf:ro"
    fi
    # shellcheck disable=SC2086 # slow_mounts is a list of docker options
    start slow $slow_mounts -p 127.0.0.1::8080 "$IMAGE"
    lbase="$(base_of "$P-slow")"
    adminer_login "$lbase" "$RT/slow.jar" server "$MYIP" root
    { awk 'BEGIN { for (i = 0; i < 1700; i++) print "-- padding padding padding padding padding padding padding" }'; printf 'select sleep(60);\n'; } > "$RT/slow-my.sql"
    LTOK="$(fresh_token "$lbase" "$RT/slow.jar" mysql)"
    t0=$(date +%s)
    out="$(RRATE=11k RMAX=60 restore_post "$lbase" "$RT/slow.jar" mysql "$MYIP" 3306 root restoredb "$RT/slow-my.sql" "$LTOK")"
    t1=$(date +%s)
    check "restore mysql: a slow upload counts against the limit, the STOPPED page is returned" \
        'printf "%s" "$out" | grep -q "Restore STOPPED" && printf "%s" "$out" | grep -q "HTTP 200"'
    if [ "$FLAVOR" = nginx ]; then
        check "restore mysql: it stops before FPM's request_terminate_timeout (19 s), at 12 s into the request" '[ $((t1 - t0)) -lt 17 ]'
    fi
    check "restore mysql: a stopped slow upload leaves no work files" 'restore_dirs_gone '"$P"'-slow'

    [ "$DRIVERS" = all ] || return 0
    adminer_login "$base" "$RT/pg.jar" pgsql "$PGIP" postgres
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    check "restore pgsql: a logged-in session gets the form with a CSRF token" '[ -n "$PGTOK" ]'
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/ok-pg.sql.gz" "$PGTOK")"
    check "restore pgsql: a logged-in session restores a pg_dump-style gzip dump" 'printf "%s" "$out" | grep -q "Restore completed" && ! printf "%s" "$out" | grep -q "restore-ok-" && [ "$(pg_count ok_pg)" = 2 ]'

    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    docker exec "$adm" rm -f /tmp/pwned
    restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/evil-pg.sql" "$PGTOK" > /dev/null
    check "restore pgsql: \\! in the dump does not execute" '! docker exec '"$adm"' test -e /tmp/pwned'
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    docker exec "$adm" rm -f /tmp/pwned
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/evil-pg-table.sql" "$PGTOK")"
    check "restore pgsql: a dump with a backslash command is refused as a whole" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && [ -z "$(pg_count evil_pg)" ] && ! docker exec '"$adm"' test -e /tmp/pwned'

    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/csrf-pg.sql" "")"
    check "restore pgsql: a POST without a CSRF token is refused" 'printf "%s" "$out" | grep -q "Invalid CSRF token" && [ -z "$(pg_count csrf_pg)" ]'
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 other restoredb "$RT/csrf-pg.sql" "$PGTOK")"
    check "restore pgsql: another user than the logged-in one is refused" 'printf "%s" "$out" | grep -q "No Adminer login" && [ -z "$(pg_count csrf_pg)" ]'
    out="$(restore_post "$base" "$RT/pg.jar" mysql "$MYIP" 3306 root restoredb "$RT/csrf-my.sql" "$PGTOK")"
    check "restore: a pgsql login does not authorize a mysql target" 'printf "%s" "$out" | grep -q "No Adminer login"'

    # A connection string in the database name must stay a database name: it used to reach psql as
    # --dbname=, where libpq reads host=... (another server) and sslkeylogfile=<path> (appends to any
    # file www-data can write, /app/*.php included).
    for dbname in "host=$MYIP port=3306 dbname=restoredb sslkeylogfile=/app/x.php" \
                  "postgresql://$MYIP:3306/restoredb?sslkeylogfile=/app/x.php" "--help"; do
        PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
        out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres "$dbname" "$RT/csrf-pg.sql" "$PGTOK")"
        check "restore pgsql: database name $dbname is not a connection string" \
            '! printf "%s" "$out" | grep -q "port 3306" && ! printf "%s" "$out" | grep -q "Restore completed"'
    done
    # psql reads ~/.psqlrc before anything else unless it is told not to.
    whome="$(docker exec "$adm" awk -F: '$1 == "www-data" { print $6 }' /etc/passwd)"
    docker exec "$adm" rm -f /tmp/pwned
    docker exec "$adm" sh -c 'mkdir -p "$1" && printf "%s\n" "\\! echo x > /tmp/pwned" > "$1/.psqlrc"' sh "$whome"
    printf 'SELECT 1;\n' > "$RT/select1.sql"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/select1.sql" "$PGTOK")"
    check "restore pgsql: a psqlrc in the home directory does not run" \
        'printf "%s" "$out" | grep -q "Restore completed" && ! docker exec '"$adm"' test -e /tmp/pwned'
    docker exec "$adm" rm -f "$whome/.psqlrc"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres no_such_db "$RT/csrf-pg.sql" "$PGTOK")"
    check "restore pgsql: a failed restore leaves no work files" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && [ -z "$(docker exec '"$adm"' sh -c "ls -d /tmp/restore-* 2>/dev/null")" ]'

    # A dump that writes hundreds of KiB of NOTICEs (a --clean --if-exists dump of a big schema) used to
    # fill the stderr pipe while PHP waited for stdout.
    { for i in $(seq 1 4000); do printf 'DROP TABLE IF EXISTS notice_t%d;\n' "$i"; done; printf 'SELECT 1;\n'; } > "$RT/notices-pg.sql"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(RMAX=60 restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/notices-pg.sql" "$PGTOK")"
    check "restore pgsql: a dump with more than 200 KiB of NOTICEs completes, the page keeps the tail" \
        'printf "%s" "$out" | grep -q "Restore completed" && printf "%s" "$out" | grep -q "of earlier output not shown" && printf "%s" "$out" | grep -q "notice_t4000"'

    # One transaction: a dump that fails halfway leaves nothing of its first half.
    printf 'CREATE TABLE half_a (a int);\nINSERT INTO half_a VALUES (1), (2);\nSELECT * FROM no_such_table;\nCREATE TABLE half_b (a int);\n' > "$RT/half-pg.sql"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/half-pg.sql" "$PGTOK")"
    check "restore pgsql: a dump that fails halfway is rolled back, no table of its first half is left" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && [ -z "$(pg_count half_a)" ] && [ -z "$(pg_count half_b)" ]'

    # A compressed dump that is cut short: the client sees a clean end of input, the pipeline status says
    # otherwise, and what was read is rolled back instead of committed.
    { printf 'CREATE TABLE trunc_pg (a int, b text);\n'; seq 1 20000 | awk '{ printf "INSERT INTO trunc_pg VALUES (%d, '"'"'%d'"'"');\n", $1, $1 * 7919 }'; } > "$RT/trunc-pg.sql"
    gzip -c "$RT/trunc-pg.sql" > "$RT/trunc-pg.sql.gz"
    docker exec -i "$adm" zstd -c < "$RT/trunc-pg.sql" > "$RT/trunc-pg.sql.zst"
    trunc_file "$RT/trunc-pg.sql.gz" 8
    trunc_file "$RT/trunc-pg.sql.zst" 6
    for fmt in gz zst; do
        PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
        out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/trunc-pg.sql.$fmt.cut" "$PGTOK")"
        check "restore pgsql: a truncated .$fmt is a failure and nothing is committed" \
            'printf "%s" "$out" | grep -q "Restore FAILED" && ! printf "%s" "$out" | grep -q "Restore completed" && [ -z "$(pg_count trunc_pg)" ]'
    done
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/trunc-pg.sql.gz" "$PGTOK")"
    check "restore pgsql: a complete .gz of the same dump restores" \
        'printf "%s" "$out" | grep -q "Restore completed" && [ "$(pg_count trunc_pg)" = 20000 ]'

    # A compressed dump cut inside a COPY block: psql reads the end of the stream as the end of the COPY data
    # and, with -1, would commit what it got. A single text column takes any line, a stray ROLLBACK; included.
    { printf 'CREATE TABLE copy_pg (v text);\nCOPY copy_pg (v) FROM stdin;\n'; seq 1 30000 | awk '{ printf "row-%d-%d\n", $1, $1 * 7919 }'; printf '\\.\n'; } > "$RT/copy-pg.sql"
    gzip -c "$RT/copy-pg.sql" > "$RT/copy-pg.sql.gz"
    trunc_file "$RT/copy-pg.sql.gz" "$(( $(wc -c < "$RT/copy-pg.sql.gz") / 2 ))"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/copy-pg.sql.gz.cut" "$PGTOK")"
    check "restore pgsql: a .gz cut inside a COPY block is a failure, the table and its rows are not committed" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && [ -z "$(pg_count copy_pg)" ]'

    # A plain dump cut inside a COPY block, no \. : psql swallows the trailing COMMIT; as COPY rows and exits 0.
    # Only the sentinel after the COMMIT tells it apart from a restore.
    { printf 'CREATE TABLE cut_copy_pg (v text);\nCOPY cut_copy_pg (v) FROM stdin;\n'; seq 1 30000 | awk '{ printf "row-%d-%d\n", $1, $1 * 7919 }'; } > "$RT/cut-copy-pg.sql"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/cut-copy-pg.sql" "$PGTOK")"
    check "restore pgsql: a plain .sql cut inside a COPY block is a failure, the table is not committed" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && ! printf "%s" "$out" | grep -q "Restore completed" && [ -z "$(pg_count cut_copy_pg)" ]'

    # A plain dump cut after `AS`: the appended COMMIT; parses as an alias and the sentinel SELECT runs
    # inside the still-open transaction, where it returns no row.
    printf 'CREATE TABLE cut_as_pg (v int);\nINSERT INTO cut_as_pg VALUES (1);\nSELECT v FROM cut_as_pg AS' > "$RT/cut-as-pg.sql"
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restoredb "$RT/cut-as-pg.sql" "$PGTOK")"
    check "restore pgsql: a plain .sql cut so that COMMIT; becomes an alias is a failure, nothing is committed" \
        'printf "%s" "$out" | grep -q "Restore FAILED" && ! printf "%s" "$out" | grep -q "Restore completed" && [ -z "$(pg_count cut_as_pg)" ]'

    # What the client is handed: psql goes through a wrapper (root, test container only) that dumps its
    # environment. A database name that looks like conninfo is one value of one variable, and no variable
    # beyond the fixed set (PGSSLKEYLOGFILE, PGSERVICE, PGOPTIONS, ...) exists.
    docker exec -u 0 "$adm" sh -c 'mv /usr/bin/psql /usr/bin/psql.real && printf "%s\n" "#!/bin/sh" "cat /proc/self/environ > /tmp/client-env" "exec /usr/bin/psql.real \"\$@\"" > /usr/bin/psql && chmod 755 /usr/bin/psql'
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres "x sslkeylogfile=/tmp/k PGSSLKEYLOGFILE=/tmp/k" "$RT/csrf-pg.sql" "$PGTOK" > /dev/null
    docker exec "$adm" sh -c 'tr "\0" "\n" < /tmp/client-env' > "$RT/client-env" 2>/dev/null || true
    docker exec -u 0 "$adm" sh -c 'rm -f /usr/bin/psql /tmp/client-env && mv /usr/bin/psql.real /usr/bin/psql'
    check "restore pgsql: the client environment is the fixed set (no PGSSLKEYLOGFILE, PGSERVICE, PGOPTIONS, ...)" \
        '[ -s "$RT/client-env" ] && [ -z "$(cut -d= -f1 "$RT/client-env" | grep -vxE "PATH|LANG|HOME|TMPDIR|EDITOR|VISUAL|PGHOST|PGPORT|PGUSER|PGDATABASE|PGPASSWORD|PGCONNECT_TIMEOUT|PWD|OLDPWD|SHLVL|_")" ]'
    check "restore pgsql: a conninfo-looking database name is the value of PGDATABASE" \
        'grep -qxF "PGDATABASE=x sslkeylogfile=/tmp/k PGSSLKEYLOGFILE=/tmp/k" "$RT/client-env" && ! grep -q "^PGSSLKEYLOGFILE=" "$RT/client-env" && grep -qx "PGCONNECT_TIMEOUT=30" "$RT/client-env"'

    # PHP's pgsql extension talks to the 19 server through the libpq that came with the client.
    check "adminer lists the databases of a PostgreSQL 19 server" \
        'curl -s --max-time 60 -b "$RT/pg.jar" "'"$base"'/?pgsql='"$PGIP"'&username=postgres" | grep -q restoredb'

    # Native export from a PostgreSQL 19 server: the 18 client refused it, with an empty file as the result.
    st="$(adminer_export "$base" "$RT/pg.jar" "pgsql=$PGIP&username=postgres&db=restoredb&ns=public" pgzst ok_pg "$RT/dump-pg.zst")"
    check "export pgsql: pg_dump → zstd of a PostgreSQL 19 database is 200 and a valid zstd stream with the rows" \
        '[ "'"$st"'" = 200 ] && [ -s "$RT/dump-pg.zst" ] && docker exec -i '"$adm"' zstd -dc < "$RT/dump-pg.zst" | grep -q "ok_pg"'
    docker exec "$PG" createdb -U postgres restored2
    PGTOK="$(fresh_token "$base" "$RT/pg.jar" pgsql)"
    out="$(restore_post "$base" "$RT/pg.jar" pgsql "$PGIP" 5432 postgres restored2 "$RT/dump-pg.zst" "$PGTOK")"
    check "export pgsql: the pg_dump 19 export (with its own restrict lines) restores" \
        'printf "%s" "$out" | grep -q "Restore completed" && [ "$(pg_count ok_pg restored2)" = 2 ]'
    st="$(adminer_export "$base" "$RT/pg.jar" "pgsql=$PGIP&username=postgres&db=restoredb&ns=public" pgzst no_such_table "$RT/dump-pg-fail.zst")"
    check "export pgsql: a failing pg_dump is an error page, not an empty file" \
        '[ "'"$st"'" = 500 ] && grep -q "pg_dump failed" "$RT/dump-pg-fail.zst"'
}

# ── Image metadata ──────────────────────────────────────────────
test_metadata() {
    printf "\n${BOLD}image metadata${NC}\n"
    check "kit-ref label matches kit/KIT_REF" \
        '[ "$(docker inspect -f "{{index .Config.Labels \"com.lotuswebagency.kit-ref\"}}" "$IMAGE")" = "$(cat "$HERE/kit/KIT_REF")" ]'
    if [ "$FLAVOR" = nginx ]; then
        check "nginx's upstream license notice ships with the binary" \
            'docker run --rm --label claude.adhoc=1 --network none --entrypoint sh "$IMAGE" -c "cat /usr/share/licenses/nginx/LICENSE*" | grep -qE "Igor Sysoev|NGINX"'
    fi
    check "uarch label is baseline or v3" '[ "$UARCH" = baseline ] || [ "$UARCH" = v3 ]'
    check "no setuid/setgid files" \
        '[ "$(docker run --rm --user 0 --label claude.adhoc=1 --network none --entrypoint sh "$IMAGE" -c "find / -xdev -type f -perm /6000 | wc -l")" = 0 ]'
    check "base is Wolfi" 'docker run --rm --label claude.adhoc=1 --network none --entrypoint cat "$IMAGE" /etc/os-release | grep -q "^ID=wolfi$"'
}

test_standalone() {
    image="$1"
    name="$P-standalone"
    printf "\n${BOLD}standalone (php -S :8080)${NC}\n"
    # Ephemeral host port: a fixed one collides with a parallel CI matrix job.
    start standalone -p 127.0.0.1::8080 "$image"
    base="$(base_of "$name")"

    check "container running"          '[ "$(docker inspect -f "{{.State.Running}}" '"$name"')" = "true" ]'
    check "healthy"                    '[ "$(docker inspect -f "{{.State.Health.Status}}" '"$name"')" = "healthy" ]'
    check "HTTP 200"                   'curl -sf --max-time 30 '"$base"'/'
    if [ "$EMULATED" = 0 ]; then
        check "forks CLI server workers" '[ "$(docker top '"$name"' | grep -c "php -S")" -gt 1 ]'
    fi
    check "opcache on in CLI SAPI"     'docker exec '"$name"' php -r "exit(is_array(opcache_get_status(false)) ? 0 : 1);"'
    check_extensions "$name"
    check_drivers "$base/"
    if [ "$TESTS" = full ]; then
        check_clients "$name"
        check_runtime "$name"
        test_sweep "$image"
        test_restore "$name" "$base"
    fi

    # ADMINER_PORT moves the server; the healthcheck follows it instead of probing 8080.
    start standalone-port -e ADMINER_PORT=9191 "$image"
    check "healthy on a custom ADMINER_PORT" '[ "$(docker inspect -f "{{.State.Health.Status}}" '"$P"'-standalone-port)" = "healthy" ]'

    printf "\n${BOLD}standalone: read-only, --cap-drop ALL${NC}\n"
    ro="$P-standalone-ro"
    start standalone-ro --read-only --cap-drop ALL --security-opt no-new-privileges \
        --tmpfs /tmp:uid=33,gid=33 -p 127.0.0.1::8080 "$image"
    ro_checks "$ro"
    check "HTTP 200"                   'curl -sf --max-time 30 '"$(base_of "$ro")"'/'
    check "runs as www-data"           '[ "$(docker exec '"$ro"' id -u)" = 33 ]'
    check "no effective capabilities"  '[ "$(capeff '"$ro"')" = 0000000000000000 ]'
    check_drivers "$(base_of "$ro")/"
}

test_nginx() {
    image="$1"
    name="$P-nginx"
    printf "\n${BOLD}nginx (php-fpm + nginx :8080)${NC}\n"
    # nginx.conf asks for worker_rlimit_nofile 65536; a lower hard limit of the host only
    # earns an alert in the log.
    start nginx -p 127.0.0.1::8080 "$image"
    base="$(base_of "$name")"

    check "container running"          '[ "$(docker inspect -f "{{.State.Running}}" '"$name"')" = "true" ]'
    check "healthy"                    '[ "$(docker inspect -f "{{.State.Health.Status}}" '"$name"')" = "healthy" ]'
    check "HTTP 200"                   'curl -sf --max-time 30 '"$base"'/'
    check "healthcheck ping"           'docker exec '"$name"' curl -sf http://127.0.0.1:8080/ping.php | grep -q pong'
    check "server_tokens off"          '! curl -sI '"$base"'/ 2>&1 | grep -q "nginx/"'
    check "X-Robots-Tag header"        'curl -sI '"$base"'/robots.txt 2>&1 | grep -qi X-Robots-Tag'
    if [ "$EMULATED" = 0 ]; then
        check "fpm pool scaled to CPUs" '[ "$(docker top '"$name"' | grep -c "pool www")" -gt 1 ]'
    fi
    check "gzip on html"               'curl -s --max-time 30 -H "Accept-Encoding: gzip" -D - -o /dev/null '"$base"'/ | grep -qi "content-encoding: gzip"'
    check "Vary: Accept-Encoding"      'curl -s --max-time 30 -H "Accept-Encoding: gzip" -D - -o /dev/null '"$base"'/ | grep -qi "vary:.*accept-encoding"'
    check "workers run as www-data"    'workers_as_www_data '"$name"
    check "nginx mainline 1.31 or newer" 'docker exec '"$name"' nginx -v 2>&1 | grep -Eq "nginx/1\.(3[1-9]|[4-9][0-9])\."'
    check "nginx is the kit build"     'docker exec '"$name"' nginx -V 2>&1 | grep -q -- "-fstack-protector-strong"'
    check "nginx is not an apk package" '[ -z "$(docker exec '"$name"' apk info -e nginx nginx-mainline 2>/dev/null)" ]'
    check "no alerts in the log"       '[ "$(docker logs '"$name"' 2>&1 | grep -Ev "$QEMU_NOISE" | grep -Ec "\[(alert|emerg|crit)\]")" = 0 ]'
    check_extensions "$name"
    check_drivers "$base/"
    if [ "$TESTS" = full ]; then
        check_clients "$name"
        check "no build toolchain"         '! docker exec '"$name"' sh -c "command -v gcc || command -v phpize"'
        check "tini PID 1"                 'docker exec '"$name"' cat /proc/1/cmdline | tr "\0" " " | grep -q tini'
        check "no stray adminer-mysql.php" '! docker exec '"$name"' test -e /app/adminer-mysql.php'
        check "www-data is 33:33"          '[ "$(docker exec '"$name"' id -u www-data):$(docker exec '"$name"' id -g www-data)" = "33:33" ]'
        check_app_readonly "$name"
        test_sweep "$image"
        test_restore "$name" "$base"
    fi

    # Recommended: non-root from the start and no capability at all.
    printf "\n${BOLD}nginx: read-only, --cap-drop ALL, --user 33:33${NC}\n"
    ro="$P-nginx-ro"
    start nginx-ro --read-only --cap-drop ALL --security-opt no-new-privileges --user 33:33 \
        --tmpfs /run:uid=33,gid=33 --tmpfs /tmp:uid=33,gid=33 \
        -p 127.0.0.1::8080 "$image"
    ro_checks "$ro"
    check "HTTP 200"                   'curl -sf --max-time 30 '"$(base_of "$ro")"'/'
    check "nginx and php-fpm run as 33" '[ "$(proc_uids '"$ro"' "nginx|php-fpm")" = "33 " ]'
    check "no effective capabilities"  '[ "$(capeff '"$ro"')" = 0000000000000000 ]'
    check_drivers "$(base_of "$ro")/"

    # The default root master hands the workers to www-data, chowns the php-fpm socket and the
    # temp dirs: CHOWN, SETUID and SETGID, nothing else.
    printf "\n${BOLD}nginx: read-only, --cap-drop ALL + CHOWN SETUID SETGID (root master, default user)${NC}\n"
    root="$P-nginx-root"
    start nginx-root --read-only --cap-drop ALL --cap-add CHOWN --cap-add SETUID --cap-add SETGID \
        --security-opt no-new-privileges \
        --tmpfs /run --tmpfs /tmp -p 127.0.0.1::8080 "$image"
    ro_checks "$root"
    check "HTTP 200"                   'curl -sf --max-time 30 '"$(base_of "$root")"'/'
    check "workers run as www-data"    'workers_as_www_data '"$root"
    check "only CHOWN, SETGID and SETUID are effective" '[ "$(capeff '"$root"')" = 00000000000000c1 ]'
    check_drivers "$(base_of "$root")/"
}

test_fpm() {
    image="$1"
    name="$P-fpm"
    printf "\n${BOLD}fpm (php-fpm :9000)${NC}\n"
    start fpm "$image"

    check "container running"          '[ "$(docker inspect -f "{{.State.Running}}" '"$name"')" = "true" ]'
    check "healthy"                    '[ "$(docker inspect -f "{{.State.Health.Status}}" '"$name"')" = "healthy" ]'
    check "php-fpm on :9000"           'docker exec '"$name"' php -r "@fsockopen(\"127.0.0.1\",9000) or exit(1);"'
    check_extensions "$name"
    if [ "$TESTS" = full ]; then
        check_clients "$name"
        check_runtime "$name"
        test_sweep "$image"

        printf "\n${BOLD}pool sizing${NC}\n"
        start scale -e PHP_FPM_PM=static -e PHP_FPM_MAX_CHILDREN=3 "$image"
        check "PHP_FPM_MAX_CHILDREN honored" '[ "$(docker top '"$P-scale"' | grep -c "pool www")" -eq 3 ]'
    fi

    printf "\n${BOLD}fpm: read-only, --cap-drop ALL${NC}\n"
    ro="$P-fpm-ro"
    start fpm-ro --read-only --cap-drop ALL --security-opt no-new-privileges \
        --tmpfs /tmp:uid=33,gid=33 "$image"
    ro_checks "$ro"
    check "php-fpm on :9000"           'docker exec '"$ro"' php -r "@fsockopen(\"127.0.0.1\",9000) or exit(1);"'
    check "runs as www-data"           '[ "$(docker exec '"$ro"' id -u)" = 33 ]'
    check "no effective capabilities"  '[ "$(capeff '"$ro"')" = 0000000000000000 ]'
}

test_metadata
case "$FLAVOR" in
    standalone) test_standalone "$IMAGE" ;;
    nginx)      test_nginx "$IMAGE" ;;
    fpm)        test_fpm "$IMAGE" ;;
esac

# Results
printf "\n${BOLD}Results: ${GREEN}%d passed${NC}" "$PASS"
if [ "$FAIL" -gt 0 ]; then
    printf ", ${RED}%d failed${NC}\n" "$FAIL"
    exit 1
else
    printf ", %d failed${NC}\n" "$FAIL"
fi
