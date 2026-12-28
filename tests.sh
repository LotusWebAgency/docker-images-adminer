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

# qemu_crash STATUS OUTPUT: the process died of a signal or QEMU says it crashed, and PHP warned of
# nothing. (255 is PHP's own fatal error, not a signal.)
qemu_crash() {
    case "$2" in
        *Warning:*) return 1 ;;
        *"QEMU internal SIG"*|*"qemu: uncaught target signal"*) return 0 ;;
    esac
    [ "$1" -gt 128 ] && [ "$1" -lt 192 ]
}
# check_php DESC NAME CODE [quiet]: `php -r CODE` in the container NAME exits 0, and with "quiet"
# prints nothing. Emulated, a run that QEMU crashed is repeated, at most 3 runs in all.
check_php() {
    _try=1
    while :; do
        _rc=0
        _out="$(docker exec "$2" php -r "$3" 2>&1)" || _rc=$?
        { [ "$EMULATED" = 1 ] && [ "$_try" -lt 3 ] && qemu_crash "$_rc" "$_out"; } || break
        _try=$((_try + 1))
    done
    if [ "$_rc" = 0 ] && { [ "${4:-}" != quiet ] || [ -z "$_out" ]; }; then
        pass "$1"
    else
        fail "$1"
        printf '      exit %s, output: %s\n' "$_rc" "$_out"
    fi
}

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
    check_php "php starts without warnings" "$1" '' quiet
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
# Containers are listed in a file too: the legs run in subshells, whose variables are lost.
STARTED_FILE="$(mktemp "${TMPDIR:-/tmp}/lwa-adminer-started-XXXXXX")"
# start NAME [docker run options...] IMAGE. The probe interval is shortened (and its timeout
# stretched for QEMU) so a run does not wait out the 15 s of the image's HEALTHCHECK.
start() {
    name="$P-$1"; shift
    docker rm -f "$name" > /dev/null 2>&1 || true
    if [ -n "$QEMU_INI" ]; then
        set -- --mount "type=bind,src=$QEMU_INI,dst=/usr/local/etc/php/conf.d/zz-qemu-nojit.ini,readonly" "$@"
    fi
    echo "$name" >> "$STARTED_FILE"
    docker run -d --name "$name" --label claude.adhoc=1 --health-interval 2s --health-timeout 30s "$@" > /dev/null
    # If it never goes healthy the checks below will report the real failure.
    wait_healthy "$name" || true
}

cleanup() {
    printf "\n${BOLD}Cleaning up...${NC}\n"
    STARTED="$(sort -u "$STARTED_FILE" 2>/dev/null | tr '\n' ' ')"
    rm -f "$STARTED_FILE"
    if [ -n "$STARTED" ]; then
        # shellcheck disable=SC2086 # STARTED is a space-separated list of names
        docker rm -f -v $STARTED > /dev/null 2>&1 || true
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

    # Independent legs side by side, each with its own Adminer container. The restore checks below
    # are partly timed, so they run alone, after these.
    leg mysql-exports test_mysql_exports
    [ "$DRIVERS" = all ] && leg pg-exports test_pg_exports
    leg behaviour test_behaviour
    join_legs
    # One at a time: with 150 MB+ dumps they have to fit a 4 vCPU / 16 GB CI runner.
    leg mysql-large test_mysql_large
    join_legs
    [ "$DRIVERS" = all ] && leg pg-large test_pg_large
    join_legs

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
    check "export mysql: a name that is not a table is refused, nothing is dumped" \
        '[ "'"$st"'" = 400 ] && grep -q "Unknown name" "$RT/dump-my-fail.zst"'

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
    check "export pgsql: a name that is not a table is refused, nothing is dumped" \
        '[ "'"$st"'" = 400 ] && grep -q "Unknown name" "$RT/dump-pg-fail.zst"'
}

# ── Legs ────────────────────────────────────────────────────────
# leg NAME COMMAND: run COMMAND in the background with its own counters; join_legs prints the
# output of each and adds them up.
LEGS=""
leg() {
    LEGS="$LEGS $1"
    _leg="$1"; shift
    ( trap - EXIT; PASS=0; FAIL=0; "$@"; echo "$PASS $FAIL" > "$RT/$_leg.counts" ) > "$RT/$_leg.log" 2>&1 &
}
join_legs() {
    wait
    for _leg in $LEGS; do
        cat "$RT/$_leg.log"
        if [ -f "$RT/$_leg.counts" ]; then
            read -r _p _f < "$RT/$_leg.counts"
            PASS=$((PASS + _p)); FAIL=$((FAIL + _f))
        else
            fail "leg $_leg died before the end"
        fi
    done
    LEGS=""
}

# adm NAME [docker run options...]: an Adminer container of the image under test, in $cont, its URL in $url.
adm() {
    _n="$1"; shift
    start "$_n" "$@" -p 127.0.0.1::8080 "$IMAGE"
    cont="$P-$_n"
    url="$(base_of "$cont")"
}
my_sql() { docker exec -i "$MY" mysql -uroot -p"$RESTORE_PW" --default-character-set=utf8mb4 -N "$@" 2>/dev/null; }
pg_sql() { docker exec -i "$PG" psql -U postgres -q -At -v ON_ERROR_STOP=1 "$@"; }
# form_post URL JAR FILE [name=value]...: POST a form of the Adminer page URL with its CSRF token;
# the HTTP status on stdout, the body in FILE.
form_post() {
    _url=$1; _jar=$2; _file=$3; shift 3
    _tok="$(curl -s --max-time 60 -b "$_jar" "$_url" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)"
    _n=$#
    for _f; do set -- "$@" --data-urlencode "$_f"; done
    shift "$_n"
    curl -s --max-time 600 ${RRATE:+--limit-rate "$RRATE"} -o "$_file" -w '%{http_code}' -b "$_jar" \
        --data-urlencode "token=$_tok" "$@" "$_url"
}
# export_post URL JAR OUTPUT FILE [field]...: the export form with both styles on; a later field
# (tables[]=, data[]=, or a style again) wins.
export_post() {
    _u=$1; _j=$2; _o=$3; _out=$4; shift 4
    form_post "$_u" "$_j" "$_out" "output=$_o" format=sql table_style=DROP+CREATE data_style=INSERT "$@"
}
# restore_to URL JAR ENGINE HOST USER DB FILE: Fast Restore, the page on stdout.
restore_to() {
    _port=3306
    [ "$3" = pgsql ] && _port=5432
    RMAX=600 restore_post "$1" "$2" "$3" "$4" "$_port" "$5" "$6" "$7" "$(fresh_token "$1" "$2" "$3")"
}
# The SQL inside a .zst export, by the zstd of the image.
plain() { docker exec -i "$cont" zstd -dqc < "$1"; }
zst_ok() { [ -s "$1" ] && docker exec -i "$cont" zstd -tq < "$1" 2>/dev/null; }
count_re() { plain "$1" | grep -cE -- "$2" || true; }
# refused FILE OUTPUT DB: an export that is not whole. Its own tool refuses a compressed one and Fast
# Restore refuses every one.
refused() {
    case "$2" in
        pigz|gz) [ -s "$1" ] && ! gzip -t "$1" 2>/dev/null || return 1 ;;
        zst|pzst) [ -s "$1" ] && ! zst_ok "$1" || return 1 ;;
        *) grep -q "^EXPORT FAILED" "$1" || return 1 ;;
    esac
    restore_to "$url" "$J" "$4" "$5" "$6" "$3" "$1" | grep -q "Restore FAILED"
}
# kill_dump OUTPUT FILE: export the table killed.big to a slow client, and KILL QUERY the SELECT that
# reads it once it runs. Fails when there was no such query to kill.
kill_dump() {
    ( RRATE=600k export_post "$url/?server=$MYIP&username=root&db=killed&dump=" "$J" "$1" "$2" \
        "tables[]=big" "data[]=big" > "$2.st" ) &
    _curl=$!
    _id=""
    for _ in $(seq 1 300); do
        _id="$(my_sql -e "select id from information_schema.processlist where db = 'killed' and command = 'Query' and info like 'SELECT%big%' limit 1")"
        [ -n "$_id" ] && break
        sleep 0.1
    done
    [ -n "$_id" ] && my_sql -e "kill query $_id"
    wait "$_curl"
    [ -n "$_id" ]
}
# no dump client or compressor is left running in the container, within 30 s.
no_clients() {
    for _ in $(seq 1 30); do
        [ -z "$(docker exec "$1" sh -c 'grep -laE "usr/bin/(mysqldum[p]|pg_dum[p]|zst[d]|pig[z])" /proc/[0-9]*/cmdline 2>/dev/null')" ] && return 0
        sleep 1
    done
    return 1
}

# shellcheck disable=SC2034 # variables are read by the evals in check()
test_mysql_exports() {
    printf "\n${BOLD}MySQL exports: pages, selection, names, styles, failures${NC}\n"
    adm exp-my
    J="$RT/xm.jar"
    adminer_login "$url" "$J" server "$MYIP" root
    Q="$url/?server=$MYIP&username=root&db=exp"
    my_sql <<'SQL'
create database exp; use exp;
create table `a-b` (id int primary key, v text); insert into `a-b` values (1, 'a-b'), (2, 'second');
create table `with space` (v text); insert into `with space` values ('with space');
create table `dot.name` (v text); insert into `dot.name` values ('dot.name');
create table `q"uote` (v text); insert into `q"uote` values ('q');
create table `bt``ick` (v text); insert into `bt``ick` values ('bt');
create table `it's $x` (v text); insert into `it's $x` values ('it');
create table `ünï ☃` (v text); insert into `ünï ☃` values ('u');
create table `MixedCase` (v text); insert into `MixedCase` values ('upper');
create table `mixedcase` (v text); insert into `mixedcase` values ('lower');
create table `-lead` (v text); insert into `-lead` values ('lead');
create view `v-view` as select v from `a-b`;
create trigger tr_ab before insert on `a-b` for each row set new.v = concat(new.v, '!');
create procedure p_one() select 1;
create database `--help`; create table `--help`.`t` (v text); insert into `--help`.`t` values ('db');
create database exp_r1;
create database exp_rows; create table exp_rows.mixedcase (v text);
SQL
    my_sql -e "select table_name from information_schema.tables where table_schema='exp' and table_type='BASE TABLE' order by binary table_name" > "$RT/xm.tables"
    set --
    while IFS= read -r t; do set -- "$@" "tables[]=$t" "data[]=$t"; done < "$RT/xm.tables"

    # Every name the form offers is exported and restores.
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/xm-all.zst" "$@" "tables[]=v-view" triggers=1 routines=1)"
    out="$(restore_to "$url" "$J" mysql "$MYIP" root exp_r1 "$RT/xm-all.zst")"
    my_sql -e "select table_name from information_schema.tables where table_schema='exp_r1' and table_type='BASE TABLE' order by binary table_name" > "$RT/xm.restored"
    check "export mysql: every odd table name (hyphen, space, dot, quotes, unicode, case, leading dash) is exported and restores" \
        '[ "$st" = 200 ] && zst_ok "$RT/xm-all.zst" && printf "%s" "$out" | grep -q "Restore completed" && cmp -s "$RT/xm.tables" "$RT/xm.restored" && [ "$(wc -l < "$RT/xm.tables")" -eq 10 ]'
    check "export mysql: view, trigger, routine and rows come with the selection" \
        '[ "$(my_sql -e "select concat((select count(*) from information_schema.views where table_schema=\"exp_r1\"), (select count(*) from information_schema.triggers where trigger_schema=\"exp_r1\"), (select count(*) from information_schema.routines where routine_schema=\"exp_r1\"), (select count(*) from exp_r1.\`a-b\`))")" = 1112 ]'

    st="$(export_post "$Q&dump=" "$J" mzst "$RT/xm-one.zst" "tables[]=-lead" "data[]=-lead")"
    check "export mysql: one oddly named table exports that table and nothing else" \
        '[ "$st" = 200 ] && [ "$(count_re "$RT/xm-one.zst" "^CREATE TABLE")" = 1 ] && [ "$(count_re "$RT/xm-one.zst" "^INSERT INTO")" = 1 ] && plain "$RT/xm-one.zst" | grep -q "lead"'
    st="$(export_post "$url/?server=$MYIP&username=root&db=--help&dump=" "$J" mzst "$RT/xm-help.zst" "tables[]=t" "data[]=t")"
    check "export mysql: a database named --help is a database name" \
        '[ "$st" = 200 ] && plain "$RT/xm-help.zst" | grep -q "INSERT INTO .t."'

    # Styles, per table.
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/s.zst" "tables[]=a-b" "data[]=a-b" table_style=CREATE)"
    check "export mysql: table style CREATE writes no DROP TABLE" \
        '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "DROP TABLE")" = 0 ] && [ "$(count_re "$RT/s.zst" "^CREATE TABLE")" = 1 ]'
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/s.zst" "tables[]=a-b" "data[]=a-b" table_style=)"
    check "export mysql: no table style writes rows only" \
        '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "CREATE|DROP TABLE")" = 0 ] && [ "$(count_re "$RT/s.zst" "^INSERT INTO")" = 1 ]'
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/s.zst" "tables[]=a-b" "data[]=a-b" data_style=)"
    check "export mysql: no data style writes no rows" \
        '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "^INSERT INTO")" = 0 ] && [ "$(count_re "$RT/s.zst" "^CREATE TABLE")" = 1 ]'
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/s-mix.zst" "tables[]=a-b" "tables[]=MixedCase" "data[]=MixedCase" "data[]=mixedcase" triggers=1)"
    out="$(restore_to "$url" "$J" mysql "$MYIP" root exp_rows "$RT/s-mix.zst")"
    check "export mysql: tables[] and data[] that differ give structure and rows per table" \
        '[ "$st" = 200 ] && printf "%s" "$out" | grep -q "Restore completed" && [ "$(my_sql -e "select concat((select count(*) from exp_rows.\`a-b\`), (select count(*) from exp_rows.\`MixedCase\`), (select count(*) from exp_rows.mixedcase))")" = 011 ] && [ "$(my_sql -e "select count(*) from information_schema.triggers where trigger_schema=\"exp_rows\"")" = 1 ]'

    # Refusals: never more than what is selected.
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/r")"
    check "export mysql: an empty selection is refused" '[ "$st" = 400 ] && grep -q "Nothing to export" "$RT/r"'
    st="$(export_post "$Q&dump=" "$J" mzst "$RT/r" "tables[]=a-b" "data[]=a-b" table_style= data_style=)"
    check "export mysql: a selection the styles empty is refused" '[ "$st" = 400 ] && grep -q "Nothing to export" "$RT/r"'
    for style in data_style=TRUNCATE+INSERT data_style=INSERT+UPDATE table_style=bogus; do
        st="$(export_post "$Q&dump=" "$J" mzst "$RT/r" "tables[]=a-b" "data[]=a-b" "$style")"
        check "export mysql: $style is refused" '[ "$st" = 400 ] && grep -qE "style" "$RT/r"'
    done
    check "export mysql: offered on the Export page of a database" 'curl -s -b "$J" "$Q&dump=" | grep -q "value=.mzst"'
    check "export mysql: not offered on the server-wide Export page" \
        'curl -s -b "$J" "$url/?server=$MYIP&username=root&dump=" | grep -q "value=.pzst" && ! curl -s -b "$J" "$url/?server=$MYIP&username=root&dump=" | grep -q "value=.mzst"'
    st="$(export_post "$url/?server=$MYIP&username=root&dump=" "$J" mzst "$RT/r" "databases[]=exp")"
    check "export mysql: a server-wide native request is refused" '[ "$st" = 400 ] && grep -q "Export page" "$RT/r"'
    check "export mysql: not offered on the table-data page" \
        'curl -s -b "$J" "$Q&select=a-b" | grep -q "value=.pzst" && ! curl -s -b "$J" "$Q&select=a-b" | grep -q "value=.mzst"'
    st="$(form_post "$Q&select=a-b" "$J" "$RT/r" export=Export output=mzst format=sql 'check[]=where%5Bid%5D=2')"
    check "export mysql: a native export of selected rows is refused" '[ "$st" = 400 ] && grep -q "Export page" "$RT/r"'
    st="$(form_post "$Q&sql=" "$J" "$RT/r" 'query=select v from `a-b`' export=Export output=mzst format=sql)"
    check "export mysql: a native export of a query result is refused" '[ "$st" = 400 ] && grep -q "Export page" "$RT/r"'
    st="$(form_post "$Q&select=a-b" "$J" "$RT/row.zst" export=Export output=pzst format=sql 'check[]=where%5Bid%5D=2')"
    check "export mysql: a selected row through zstd CLI holds that row only" \
        '[ "$st" = 200 ] && zst_ok "$RT/row.zst" && plain "$RT/row.zst" | grep -q second && ! plain "$RT/row.zst" | grep -q "a-b.)"'
    st="$(form_post "$Q&sql=" "$J" "$RT/query.zst" 'query=select v from `a-b` where id = 2' export=Export output=pzst format=csv)"
    check "export mysql: a query result through zstd CLI holds the result only" \
        '[ "$st" = 200 ] && zst_ok "$RT/query.zst" && [ "$(plain "$RT/query.zst" | grep -c .)" = 2 ] && plain "$RT/query.zst" | grep -q second'

    # The native export leaves no file with the password, not even for a worker that is killed.
    my_sql -e "create database pwdb; create table pwdb.t (v text); insert into pwdb.t values (repeat('p', 100)); create user pw identified by 'p\"w\\\\ #;x'; grant select on pwdb.* to pw"
    adminer_login "$url" "$RT/pw.jar" server "$MYIP" pw 'p"w\ #;x'
    st="$(export_post "$url/?server=$MYIP&username=pw&db=pwdb&dump=" "$RT/pw.jar" mzst "$RT/pw.zst" "tables[]=t" "data[]=t")"
    check "export mysql: mysqldump gets a password with quotes, a backslash and spaces" \
        '[ "$st" = 200 ] && plain "$RT/pw.zst" | grep -q pppp'
    check "export mysql: no credential file in /tmp after a native export" '! docker exec '"$cont"' sh -c "ls /tmp/adminer-my-* 2>/dev/null | grep -q ."'

    # A dump that fails midway is never a complete frame.
    my_sql <<SQL
create database fail; create database fail_r; use fail;
set session cte_max_recursion_depth = 300000;
create table aa_big (v text);
-- zstd -T0 emits nothing before its first 8 MB job is full.
insert into aa_big with recursive s(n) as (select 1 union all select n + 1 from s where n < 250000) select sha2(rand(), 512) from s;
create table zz_base (a int); create view zz_broken as select a from zz_base; drop table zz_base;
create table zz_nosel (a int);
create user part identified by '$RESTORE_PW';
grant select on fail.aa_big to part; grant insert on fail.zz_nosel to part;
SQL
    F="$url/?server=$MYIP&username=root&db=fail&dump="
    st="$(export_post "$F" "$J" mzst "$RT/broken.zst" "tables[]=aa_big" "data[]=aa_big" "tables[]=zz_broken")"
    out="$(restore_to "$url" "$J" mysql "$MYIP" root fail_r "$RT/broken.zst")"
    check "export mysql: a mysqldump that fails after the first bytes leaves a file that zstd refuses" \
        '[ "$st" = 200 ] && [ "$(wc -c < "$RT/broken.zst")" -gt 65536 ] && ! zst_ok "$RT/broken.zst"'
    check "export mysql: ... and Fast Restore refuses it without running anything" \
        'printf "%s" "$out" | grep -q "Nothing was restored" && [ -z "$(my_sql -e "show tables from fail_r")" ]'
    st="$(export_post "$F" "$J" mzst "$RT/r" "tables[]=zz_broken")"
    check "export mysql: a mysqldump that fails before the first byte is an error page" \
        '[ "$st" = 500 ] && grep -q "mysqldump failed" "$RT/r"'
    adminer_login "$url" "$RT/part.jar" server "$MYIP" part
    for o in pzst zst pigz; do
        export_post "$url/?server=$MYIP&username=part&db=fail&dump=" "$RT/part.jar" "$o" "$RT/nosel.$o" \
            "tables[]=aa_big" "data[]=aa_big" "tables[]=zz_nosel" "data[]=zz_nosel" > /dev/null
    done
    check "export mysql: a table that cannot be read fails the zstd outputs" \
        '[ -s "$RT/nosel.pzst" ] && [ -s "$RT/nosel.zst" ] && ! zst_ok "$RT/nosel.pzst" && ! zst_ok "$RT/nosel.zst"'
    check "export mysql: a table that cannot be read fails the pigz output" '[ -s "$RT/nosel.pigz" ] && ! gzip -t "$RT/nosel.pigz"'

    # A query killed midway, the connection kept: the unbuffered result just ends early.
    my_sql <<'SQL'
create database killed; create database killed_r; use killed;
set session cte_max_recursion_depth = 300000;
create table big (v text);
insert into big with recursive s(n) as (select 1 union all select n + 1 from s where n < 200000) select sha2(rand(), 512) from s;
SQL
    for o in pigz pzst zst gz text file; do
        check "export mysql: KILL QUERY during a $o export: the SELECT was killed" 'kill_dump '"$o"' "$RT/kill.'"$o"'"'
        check "export mysql: ... and the $o file is refused by its tool and by Fast Restore" \
            'refused "$RT/kill.'"$o"'" '"$o"' killed_r mysql "$MYIP" root'
    done

    # Every export option at once, with every kind of object: nothing may look like a failure.
    my_sql -e "create event exp.ev on schedule every 1 day do select 1"
    for o in pzst gz text; do
        st="$(export_post "$Q&dump=" "$J" "$o" "$RT/all.$o" "$@" "tables[]=v-view" triggers=1 routines=1 events=1 auto_increment=1 db_style=CREATE)"
    done
    check "export mysql: a dump of every kind of object with every option is complete (zstd, gzip, text)" \
        'zst_ok "$RT/all.pzst" && gzip -t "$RT/all.gz" && ! grep -q "^EXPORT FAILED" "$RT/all.text" && grep -q "CREATE.*EVENT" "$RT/all.text" && grep -q "PROCEDURE" "$RT/all.text"'

    # A fatal error never reaches the end of the dump. The row of fatal does not fit in memory_limit
    # once escaped; the one of killed_mem is so far over it that PHP ends the worker on the spot, with
    # nothing run after it. The first table is large enough for output to have left the server by then.
    printf 'memory_limit = 32M\n' > "$RT/mem.ini"
    chmod 644 "$RT/mem.ini"
    for db in fatal:12000000 killed_mem:40000000; do
        my_sql -e "create database ${db%:*}; create table ${db%:*}.aa (v varchar(128)); insert into ${db%:*}.aa with recursive s(n) as (select 1 union all select n + 1 from s where n < 1000) select sha2(rand(), 512) from s; insert into ${db%:*}.aa select sha2(rand(), 512) from ${db%:*}.aa; insert into ${db%:*}.aa select sha2(rand(), 512) from ${db%:*}.aa; create table ${db%:*}.zz (v longtext); insert into ${db%:*}.zz values (repeat('x', ${db#*:}))"
    done
    for db in fatal killed_mem; do
        for o in gz text pigz zst; do
            [ "$db:$o" = killed_mem:text ] && continue # nothing can mark a text file then
            # A server of its own each time: php -S does not outlive its first process, which serves too.
            adm exp-mem -v "$RT/mem.ini:/usr/local/etc/php/conf.d/zz-mem.ini:ro"
            rm -f "$RT/mem.jar"
            adminer_login "$url" "$RT/mem.jar" server "$MYIP" root
            st="$(export_post "$url/?server=$MYIP&username=root&db=$db&dump=" "$RT/mem.jar" "$o" "$RT/$db.$o" \
                "tables[]=aa" "data[]=aa" "tables[]=zz" "data[]=zz")" || true
            if [ "$o" = text ]; then
                check "export mysql: a fatal error during the dump marks the SQL text" \
                    'docker logs "$cont" 2>&1 | grep -q "Allowed memory size" && grep -q "^EXPORT FAILED" "$RT/fatal.text"'
            else
                check "export mysql: $db: the $o output of a dump that died is refused by its tool" \
                    '[ "$st" = 200 ] && case '"$o"' in zst) ! zst_ok "$RT/'"$db.$o"'" ;; *) ! gzip -t "$RT/'"$db.$o"'" ;; esac'
            fi
        done
    done
}

# shellcheck disable=SC2034 # variables are read by the evals in check()
test_pg_exports() {
    printf "\n${BOLD}PostgreSQL exports: selection, names, styles, schemas, failures${NC}\n"
    adm exp-pg
    J="$RT/xp.jar"
    adminer_login "$url" "$J" pgsql "$PGIP" postgres
    for db in expdb r_all r_mix r_ns pfail pfail_r '"conn=info"'; do pg_sql -c "create database $db"; done
    pg_sql -d "dbname='conn=info'" -c "create table t (v text)" -c "insert into t values ('conninfo')"
    pg_sql -d expdb <<'SQL'
create extension pg_trgm;
create type mood as enum ('calm', 'loud');
create function dbl(int) returns int language sql as 'select $1 * 2';
create sequence loose_seq start 41;
create table "a-b" (id serial primary key, m mood, v text); insert into "a-b" (m, v) values ('calm', 'a-b'), ('loud', 'second');
create table "with space" (v text); insert into "with space" values ('with space');
create table "dot.name" (v text); insert into "dot.name" values ('dot');
create table "q""uote" (v text); insert into "q""uote" values ('q');
create table "it's *?|$x" (v text); insert into "it's *?|$x" values ('it');
create table "ünï ☃" (v text); insert into "ünï ☃" values ('u');
create table "Mixed" (v text); insert into "Mixed" values ('upper');
create table mixed (v text); insert into mixed values ('lower');
create table "-lead" (v text); insert into "-lead" values ('lead');
create table par (a int) partition by range (a); create table par1 partition of par for values from (0) to (10); insert into par values (1);
create view "v-view" as select v from "a-b";
create schema "Other Schema"; create table "Other Schema".o (v text); insert into "Other Schema".o values ('other');
SQL
    Q="$url/?pgsql=$PGIP&username=postgres&db=expdb&ns=public&dump="
    pg_sql -d expdb -c "select tablename from pg_tables where schemaname = 'public' order by tablename collate \"C\"" > "$RT/xp.tables"
    set --
    while IFS= read -r t; do set -- "$@" "tables[]=$t" "data[]=$t"; done < "$RT/xp.tables"

    st="$(export_post "$Q" "$J" pgzst "$RT/xp-all.zst" "$@" "tables[]=v-view")"
    out="$(restore_to "$url" "$J" pgsql "$PGIP" postgres r_all "$RT/xp-all.zst")"
    pg_sql -d r_all -c "select tablename from pg_tables where schemaname = 'public' order by tablename collate \"C\"" > "$RT/xp.restored"
    check "export pgsql: every table with every odd name restores, into a database that has public" \
        '[ "$st" = 200 ] && zst_ok "$RT/xp-all.zst" && printf "%s" "$out" | grep -q "Restore completed" && cmp -s "$RT/xp.tables" "$RT/xp.restored" && [ "$(wc -l < "$RT/xp.tables")" -eq 11 ]'
    check "export pgsql: every table selected brings types, functions, sequences and extensions" \
        '[ "$(pg_sql -d r_all -c "select dbl(21), nextval(\$\$loose_seq\$\$), (select count(*) from pg_extension where extname = \$\$pg_trgm\$\$), (select count(*) from \"v-view\"), (select count(*) from par)")" = "42|41|1|2|1" ]'
    out="$(restore_to "$url" "$J" pgsql "$PGIP" postgres r_all "$RT/xp-all.zst")"
    check "export pgsql: the DROP+CREATE export restores over its own copy" \
        'printf "%s" "$out" | grep -q "Restore completed" && [ "$(pg_sql -d r_all -c "select count(*) from \"a-b\"")" = 2 ]'

    st="$(export_post "$Q" "$J" pgzst "$RT/xp-one.zst" "tables[]=-lead" "data[]=-lead")"
    check "export pgsql: one oddly named table exports that table and nothing else" \
        '[ "$st" = 200 ] && [ "$(count_re "$RT/xp-one.zst" "^CREATE TABLE")" = 1 ] && [ "$(count_re "$RT/xp-one.zst" "^COPY")" = 1 ] && [ "$(count_re "$RT/xp-one.zst" "CREATE (TYPE|FUNCTION)")" = 0 ]'
    st="$(export_post "$url/?pgsql=$PGIP&username=postgres&db=conn%3Dinfo&ns=public&dump=" "$J" pgzst "$RT/ci.zst" "tables[]=t" "data[]=t")"
    check "export pgsql: a database name with = is not a connection string" \
        '[ "$st" = 200 ] && plain "$RT/ci.zst" | grep -qx conninfo'

    st="$(export_post "$Q" "$J" pgzst "$RT/s.zst" "tables[]=a-b" "data[]=a-b" table_style=CREATE)"
    check "export pgsql: table style CREATE writes no DROP" '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "^DROP")" = 0 ] && [ "$(count_re "$RT/s.zst" "^CREATE TABLE")" = 1 ]'
    st="$(export_post "$Q" "$J" pgzst "$RT/s.zst" "tables[]=a-b" "data[]=a-b" table_style=)"
    check "export pgsql: no table style writes rows only" '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "^(CREATE|DROP)")" = 0 ] && [ "$(count_re "$RT/s.zst" "^COPY")" = 1 ]'
    st="$(export_post "$Q" "$J" pgzst "$RT/s.zst" "tables[]=a-b" "data[]=a-b" data_style=)"
    check "export pgsql: no data style writes no rows" '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "^COPY")" = 0 ] && [ "$(count_re "$RT/s.zst" "^CREATE TABLE")" = 1 ]'
    set --
    while IFS= read -r t; do set -- "$@" "data[]=$t"; done < "$RT/xp.tables"
    st="$(export_post "$Q" "$J" pgzst "$RT/s.zst" "$@" table_style=)"
    check "export pgsql: all rows without structure" '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "^(CREATE|DROP)")" = 0 ] && [ "$(count_re "$RT/s.zst" "^COPY")" = 10 ]'
    st="$(export_post "$Q" "$J" pgzst "$RT/s-mix.zst" "tables[]=a-b" "tables[]=Mixed" "data[]=Mixed" "data[]=mixed")"
    pg_sql -d r_mix -c "create table mixed (v text)" -c "create type mood as enum ('calm', 'loud')"
    out="$(restore_to "$url" "$J" pgsql "$PGIP" postgres r_mix "$RT/s-mix.zst")"
    check "export pgsql: tables[] and data[] that differ give structure and rows per table" \
        '[ "$st" = 200 ] && printf "%s" "$out" | grep -q "Restore completed" && [ "$(pg_sql -d r_mix -c "select (select count(*) from \"a-b\"), (select count(*) from \"Mixed\"), (select count(*) from mixed)")" = "0|1|1" ]'

    st="$(export_post "$Q" "$J" pgzst "$RT/r" "tables[]=par" "data[]=par")"
    check "export pgsql: a partitioned table without its partitions is refused, not exported empty" \
        '[ "$st" = 400 ] && grep -q "partition" "$RT/r"'
    st="$(export_post "$Q" "$J" pgzst "$RT/s.zst" "tables[]=par" "tables[]=par1" "data[]=par" "data[]=par1")"
    check "export pgsql: a partitioned table with its partition exports the rows" '[ "$st" = 200 ] && [ "$(count_re "$RT/s.zst" "^COPY")" = 1 ]'
    st="$(export_post "$Q" "$J" pgzst "$RT/r")"
    check "export pgsql: an empty selection is refused" '[ "$st" = 400 ] && grep -q "Nothing to export" "$RT/r"'
    st="$(export_post "$Q" "$J" pgzst "$RT/r" "tables[]=a-b" data_style=TRUNCATE+INSERT)"
    check "export pgsql: TRUNCATE+INSERT is refused" '[ "$st" = 400 ] && grep -q "data style" "$RT/r"'
    st="$(export_post "$Q" "$J" mzst "$RT/r" "tables[]=a-b")"
    check "export pgsql: the mysqldump output is refused" '[ "$st" = 400 ] && grep -q "Export page" "$RT/r"'
    st="$(form_post "$url/?pgsql=$PGIP&username=postgres&db=expdb&ns=public&select=a-b" "$J" "$RT/r" export=Export output=pgzst format=sql 'check[]=where%5Bid%5D=2')"
    check "export pgsql: a native export of selected rows is refused" '[ "$st" = 400 ] && grep -q "Export page" "$RT/r"'

    # The all-schemas page selects schemas.
    st="$(export_post "$url/?pgsql=$PGIP&username=postgres&db=expdb&ns=&dump=" "$J" pgzst "$RT/ns.zst" "schemas[]=Other Schema")"
    out="$(restore_to "$url" "$J" pgsql "$PGIP" postgres r_ns "$RT/ns.zst")"
    check "export pgsql: a selected schema exports that schema only" \
        '[ "$st" = 200 ] && printf "%s" "$out" | grep -q "Restore completed" && [ "$(pg_sql -d r_ns -c "select (select count(*) from \"Other Schema\".o), (select count(*) from pg_tables where schemaname = \$\$public\$\$)")" = "1|0" ]'
    st="$(export_post "$url/?pgsql=$PGIP&username=postgres&db=expdb&ns=&dump=" "$J" pgzst "$RT/r")"
    check "export pgsql: no selected schema is refused" '[ "$st" = 400 ] && grep -q "Nothing to export" "$RT/r"'

    # A pg_dump that fails at the second table: row level security stops a non-owner's COPY.
    pg_sql -d pfail <<SQL
create table aa_big (v text); insert into aa_big select md5(random()::text) || md5(random()::text) from generate_series(1, 500000);
create table zz_rls (a int); alter table zz_rls enable row level security; create policy p on zz_rls using (true);
create table zz_nosel (a int);
create role limited login password '$RESTORE_PW';
grant select on aa_big, zz_rls to limited; grant insert on zz_nosel to limited;
SQL
    adminer_login "$url" "$RT/lim.jar" pgsql "$PGIP" limited
    F="$url/?pgsql=$PGIP&username=limited&db=pfail&ns=public&dump="
    st="$(export_post "$F" "$RT/lim.jar" pgzst "$RT/rls.zst" "data[]=aa_big" "data[]=zz_rls" table_style=)"
    out="$(restore_to "$url" "$J" pgsql "$PGIP" postgres pfail_r "$RT/rls.zst")"
    check "export pgsql: a pg_dump that fails after the first bytes leaves a file that zstd and restore refuse" \
        '[ "$st" = 200 ] && [ "$(wc -c < "$RT/rls.zst")" -gt 65536 ] && ! zst_ok "$RT/rls.zst" && printf "%s" "$out" | grep -q "Restore FAILED"'
    st="$(export_post "$F" "$RT/lim.jar" pgzst "$RT/r" "data[]=zz_rls" table_style=)"
    check "export pgsql: a pg_dump that fails before the first byte is an error page" '[ "$st" = 500 ] && grep -q "pg_dump failed" "$RT/r"'
    export_post "$F" "$RT/lim.jar" pzst "$RT/nosel.zst" "data[]=zz_nosel" table_style= > /dev/null
    check "export pgsql: a table that cannot be read fails the zstd output" '[ -s "$RT/nosel.zst" ] && ! zst_ok "$RT/nosel.zst"'

    # A SELECT that the server cancels, the connection kept: statement_timeout on the second table.
    pg_sql -c "create database pto" -c "create database pto_r"
    pg_sql -d pto <<SQL
create table aa_big (v text); insert into aa_big select md5(random()::text) from generate_series(1, 20000);
create table zz_slow (a int); insert into zz_slow select generate_series(1, 10);
alter table zz_slow enable row level security; create policy p on zz_slow using (pg_sleep(1)::text = '');
create role slow login password '$RESTORE_PW'; alter role slow set statement_timeout = '3s';
grant select on aa_big, zz_slow to slow;
SQL
    adminer_login "$url" "$RT/slow.jar" pgsql "$PGIP" slow
    for o in pigz pzst zst gz text file; do
        export_post "$url/?pgsql=$PGIP&username=slow&db=pto&ns=public&dump=" "$RT/slow.jar" "$o" "$RT/st.$o" \
            "tables[]=aa_big" "data[]=aa_big" "tables[]=zz_slow" "data[]=zz_slow" table_style=CREATE > /dev/null
        check "export pgsql: statement_timeout during a $o export: the file is refused by its tool and by Fast Restore" \
            'refused "$RT/st.'"$o"'" '"$o"' pto_r pgsql "$PGIP" postgres'
    done
    # lock_timeout while Adminer lists the tables: without the check the dump is complete and empty.
    pg_sql -c "alter role slow set lock_timeout = '500ms'"
    docker exec -d "$PG" psql -U postgres -d pto -c "begin; lock table aa_big in access exclusive mode; select pg_sleep(60); rollback"
    for _ in $(seq 1 100); do
        [ "$(pg_sql -d pto -c "select count(*) from pg_locks where mode = 'AccessExclusiveLock' and granted and relation = 'aa_big'::regclass")" = 1 ] && break
        sleep 0.1
    done
    export_post "$url/?pgsql=$PGIP&username=slow&db=pto&ns=public&dump=" "$RT/slow.jar" pzst "$RT/lt.zst" \
        "tables[]=aa_big" "data[]=aa_big" table_style=CREATE > /dev/null
    check "export pgsql: lock_timeout during an export leaves a file that zstd refuses" '[ -s "$RT/lt.zst" ] && ! zst_ok "$RT/lt.zst"'
    pg_sql -c "select pg_terminate_backend(pid) from pg_stat_activity where datname = 'pto'" > /dev/null

    # Every export option at once, with every kind of object: nothing may look like a failure.
    set --
    while IFS= read -r t; do set -- "$@" "tables[]=$t" "data[]=$t"; done < "$RT/xp.tables"
    pg_sql -d expdb -c 'create function touch() returns trigger language plpgsql as $$begin return new; end$$' \
        -c 'create trigger tr before insert on "a-b" for each row execute function touch()' \
        -c 'create domain posint as int check (value > 0)'
    for o in pzst gz text; do
        export_post "$Q" "$J" "$o" "$RT/all.$o" "$@" "tables[]=v-view" triggers=1 types=1 routines=1 auto_increment=1 db_style=CREATE > /dev/null
    done
    check "export pgsql: a dump of every kind of object with every option is complete (zstd, gzip, text)" \
        'zst_ok "$RT/all.pzst" && gzip -t "$RT/all.gz" && ! grep -q "^EXPORT FAILED" "$RT/all.text" && grep -q "CREATE TYPE" "$RT/all.text" && grep -q "CREATE TRIGGER" "$RT/all.text"'
}

# A 160 MB dump of hardly compressible rows through each compressing output, byte for byte against
# the plain one, and a client that leaves midway.
# shellcheck disable=SC2034 # variables are read by the evals in check()
test_mysql_large() {
    printf "\n${BOLD}MySQL: 150 MB+ exports${NC}\n"
    adm big-my
    J="$RT/bm.jar"
    adminer_login "$url" "$J" server "$MYIP" root
    my_sql <<'SQL'
create database big; create database big_r; use big;
set session cte_max_recursion_depth = 2000000;
create table t (id int primary key, v varchar(128));
insert into t with recursive s(n) as (select 1 union all select n + 1 from s where n < 1150000) select n, sha2(rand(), 512) from s;
SQL
    Q="$url/?server=$MYIP&username=root&db=big&dump="
    # Two exports at a time (see above).
    for pair in "text pigz" "pzst zst" "gz mzst"; do
        for o in $pair; do
            export_post "$Q" "$J" "$o" "$RT/big.$o" "tables[]=t" "data[]=t" > "$RT/big.$o.st" &
        done
        wait
    done
    # Adminer ends its dumps with the time: compare without the last line.
    ref="$(sed '$d' "$RT/big.text" | sha256sum)"
    check "export mysql: the plain dump is over 150 MB" '[ "$(wc -c < "$RT/big.text")" -gt 150000000 ]'
    check "export mysql: pigz output of 150 MB+ is byte for byte the plain dump" \
        '[ "$(cat "$RT/big.pigz.st")" = 200 ] && gzip -t "$RT/big.pigz" && [ "$(gzip -dc "$RT/big.pigz" | sed "\$d" | sha256sum)" = "$ref" ]'
    check "export mysql: Adminer's own gzip output of 150 MB+ is byte for byte the plain dump" \
        '[ "$(cat "$RT/big.gz.st")" = 200 ] && gzip -t "$RT/big.gz" && [ "$(gzip -dc "$RT/big.gz" | sed "\$d" | sha256sum)" = "$ref" ]'
    for o in pzst zst; do
        check "export mysql: $o output of 150 MB+ is byte for byte the plain dump" \
            '[ "$(cat "$RT/big.'$o'.st")" = 200 ] && zst_ok "$RT/big.'$o'" && [ "$(plain "$RT/big.'$o'" | sed "\$d" | sha256sum)" = "$ref" ]'
    done
    out="$(restore_to "$url" "$J" mysql "$MYIP" root big_r "$RT/big.mzst")"
    check "export mysql: mysqldump output of 150 MB+ restores with every row" \
        '[ "$(cat "$RT/big.mzst.st")" = 200 ] && zst_ok "$RT/big.mzst" && [ "$(plain "$RT/big.mzst" | wc -c)" -gt 150000000 ] && printf "%s" "$out" | grep -q "Restore completed" && [ "$(my_sql -e "select count(*), sum(crc32(v)) from big_r.t")" = "$(my_sql -e "select count(*), sum(crc32(v)) from big.t")" ]'
    for o in mzst pzst; do
        tok="$(curl -s -b "$J" "$Q" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)"
        curl -s --max-time 4 --limit-rate 200k -o /dev/null -b "$J" --data-urlencode "token=$tok" -d "output=$o" \
            -d format=sql -d table_style=CREATE -d data_style=INSERT -d 'tables[]=t' -d 'data[]=t' "$Q" || true
        check "export mysql: a client that leaves a $o download stops its processes" 'no_clients "$cont"'
    done
}

# shellcheck disable=SC2034 # variables are read by the evals in check()
test_pg_large() {
    printf "\n${BOLD}PostgreSQL: 150 MB+ exports${NC}\n"
    adm big-pg
    J="$RT/bp.jar"
    adminer_login "$url" "$J" pgsql "$PGIP" postgres
    pg_sql -c "create database bigdb"
    pg_sql -c "create database bigdb_r"
    pg_sql -d bigdb -c "create table t (id int primary key, v text)" \
        -c "insert into t select g, md5(random()::text) || md5(random()::text) || md5(random()::text) || md5(random()::text) from generate_series(1, 1150000) g"
    Q="$url/?pgsql=$PGIP&username=postgres&db=bigdb&ns=public&dump="
    st="$(export_post "$Q" "$J" pgzst "$RT/big.pgzst" "tables[]=t" "data[]=t")"
    out="$(restore_to "$url" "$J" pgsql "$PGIP" postgres bigdb_r "$RT/big.pgzst")"
    check "export pgsql: pg_dump output of 150 MB+ restores with every row" \
        '[ "$st" = 200 ] && zst_ok "$RT/big.pgzst" && [ "$(plain "$RT/big.pgzst" | wc -c)" -gt 150000000 ] && printf "%s" "$out" | grep -q "Restore completed" && [ "$(pg_sql -d bigdb_r -c "select count(*), sum(hashtext(v)::bigint) from t")" = "$(pg_sql -d bigdb -c "select count(*), sum(hashtext(v)::bigint) from t")" ]'
    tok="$(curl -s -b "$J" "$Q" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)"
    curl -s --max-time 4 --limit-rate 200k -o /dev/null -b "$J" --data-urlencode "token=$tok" -d output=pgzst \
        -d format=sql -d table_style=CREATE -d data_style=INSERT -d 'tables[]=t' -d 'data[]=t' "$Q" || true
    check "export pgsql: a client that leaves a pg_dump download stops its processes" 'no_clients "$cont"'
}

# wrong_login URL XFF: one failed Adminer login as the client XFF behind a proxy, the page on stdout.
wrong_login() {
    _jar="$RT/wrong.jar"
    rm -f "$_jar"
    _tok=$(curl -s --max-time 30 -H "X-Forwarded-For: $2" -c "$_jar" "$1/" | sed -n "s/.*name='token' value='\([^']*\)'.*/\1/p" | head -1)
    curl -s --max-time 60 -L -H "X-Forwarded-For: $2" -b "$_jar" -c "$_jar" --data-urlencode "auth[driver]=server" \
        --data-urlencode "auth[server]=$MYIP" --data-urlencode "auth[username]=nobody" \
        --data-urlencode "auth[password]=wrong" --data-urlencode "token=$_tok" "$1/"
}

# run_query URL JAR SERVERQUERY SQL: run SQL on Adminer's SQL command page.
run_query() { form_post "$1/?$3&sql=" "$2" /dev/null "query=$4" > /dev/null; }

# shellcheck disable=SC2034 # variables are read by the evals in check()
test_behaviour() {
    printf "\n${BOLD}Restore checks, lockout, query log, cookies, uploads${NC}\n"
    my_sql -e "create database beh; create user other identified by '$RESTORE_PW'; grant all on beh.* to other"
    adm beh
    J="$RT/beh.jar"
    adminer_login "$url" "$J" server "$MYIP" root
    printf -- '-- MariaDB dump 10.19\n--\nCREATE TABLE trailer_my (a int);\n' > "$RT/no-trailer.sql"
    out="$(restore_to "$url" "$J" mysql "$MYIP" root beh "$RT/no-trailer.sql")"
    check "restore mysql: a mysqldump file without its completion line is refused before anything runs" \
        'printf "%s" "$out" | grep -q "Nothing was restored" && [ -z "$(my_sql -e "show tables from beh")" ]'
    printf -- '-- Dump completed on 2026-12-28 12:00:00\n' >> "$RT/no-trailer.sql"
    out="$(restore_to "$url" "$J" mysql "$MYIP" root beh "$RT/no-trailer.sql")"
    check "restore mysql: with the completion line it restores, without a warning" \
        'printf "%s" "$out" | grep -q "Restore completed" && ! printf "%s" "$out" | grep -q "cannot be checked"'
    printf 'CREATE TABLE foreign_my (a int);\n' > "$RT/foreign.sql"
    out="$(restore_to "$url" "$J" mysql "$MYIP" root beh "$RT/foreign.sql")"
    check "restore mysql: another tool's dump restores with a warning that it cannot be verified" \
        'printf "%s" "$out" | grep -q "Restore completed" && printf "%s" "$out" | grep -q "cannot be checked"'

    adminer_login "$url" "$J" server "$MYIP" other
    check "restore link: carries the user of the connection shown, not another login of the session" \
        'curl -s -b "$J" "$url/?server=$MYIP&username=other" | grep -q "restore.php?[^\"]*user=other" && curl -s -b "$J" "$url/?server=$MYIP&username=root" | grep -q "restore.php?[^\"]*user=root"'

    run_query "$url" "$J" "server=$MYIP&username=root&db=beh" "select 'not-logged'"
    check "query log: off by default, nothing is written" '[ -z "$(docker exec "$cont" sh -c "grep -rl not-logge[d] /tmp 2>/dev/null | grep -v /sess_")" ]'
    check "sessions expire: garbage collection is on" \
        '[ "$(docker exec "$cont" php -r "echo ini_get(\"session.gc_probability\"), ini_get(\"session.gc_maxlifetime\");")" = 114400 ]'
    check "cookies are Secure by default" 'curl -sD - -o /dev/null "$url/" | grep -i "^set-cookie: adminer_sid" | grep -qi "; secure"'

    adm qlog -e ADMINER_QUERY_LOG=/tmp/q.log -e ADMINER_COOKIE_SECURE=0
    adminer_login "$url" "$RT/q.jar" server "$MYIP" root
    run_query "$url" "$RT/q.jar" "server=$MYIP&username=root&db=beh" "select 'logged-query'"
    check "query log: ADMINER_QUERY_LOG switches it on" 'docker exec "$cont" grep -q logged-query /tmp/q.log'
    check "ADMINER_COOKIE_SECURE=0 drops the Secure flag" \
        'curl -sD - -o /dev/null "$url/" | grep -qi "^set-cookie: adminer_sid" && ! curl -sD - -o /dev/null "$url/" | grep -i "^set-cookie" | grep -qi "; secure"'

    printf 'upload_max_filesize = 1K\npost_max_size = 8K\n' > "$RT/small.ini"
    chmod 644 "$RT/small.ini"
    adm upl -v "$RT/small.ini:/usr/local/etc/php/conf.d/zz-small.ini:ro"
    adminer_login "$url" "$RT/upl.jar" server "$MYIP" root
    awk 'BEGIN { for (i = 0; i < 40; i++) print "-- padding padding padding padding padding padding padding" }' > "$RT/4k.sql"
    out="$(restore_to "$url" "$RT/upl.jar" mysql "$MYIP" root beh "$RT/4k.sql")"
    check "restore: a file over upload_max_filesize is reported" 'printf "%s" "$out" | grep -q "Upload failed.*upload_max_filesize"'
    cat "$RT/4k.sql" "$RT/4k.sql" "$RT/4k.sql" "$RT/4k.sql" "$RT/4k.sql" > "$RT/12k.sql"
    out="$(restore_to "$url" "$RT/upl.jar" mysql "$MYIP" root beh "$RT/12k.sql")"
    check "restore: a request over post_max_size is reported as that" 'printf "%s" "$out" | grep -q "Upload failed.*post_max_size"'

    adm lock
    for _ in $(seq 1 30); do wrong_login "$url" 203.0.113.1 > /dev/null; done
    check "lockout: a client behind a proxy is locked out after 30 failures" \
        'wrong_login "$url" 203.0.113.1 | grep -q "Too many unsuccessful logins"'
    check "lockout: another client behind the same proxy is not" \
        '! wrong_login "$url" 203.0.113.2 | grep -q "Too many unsuccessful logins"'
    check "lockout: an address the client puts in front of the proxy's entry changes nothing" \
        'wrong_login "$url" "198.51.100.9, 203.0.113.1" | grep -q "Too many unsuccessful logins"'

    [ "$DRIVERS" = all ] || return 0
    start pg12 -e POSTGRES_PASSWORD="$RESTORE_PW" -e POSTGRES_DB=restoredb \
        --health-cmd "pg_isready -h 127.0.0.1 -U postgres -d restoredb" postgres:12-alpine
    OLDIP="$(db_ip "$P-pg12")"
    adm old
    printf 'CREATE TABLE old_ok (a int);\nINSERT INTO old_ok VALUES (1);\n' > "$RT/old-ok.sql"
    printf 'CREATE TABLE old_half (a int);\nSELECT * FROM no_such_table;\n' > "$RT/old-half.sql"
    printf 'CREATE TABLE deferred (a int UNIQUE DEFERRABLE INITIALLY DEFERRED);\nINSERT INTO deferred VALUES (1), (1);\n' > "$RT/deferred.sql"
    pg_sql -c "create database beh"
    for v in 12 19; do
        server="$PGIP"; db=beh
        [ "$v" = 12 ] && { server="$OLDIP"; db=restoredb; }
        jar="$RT/pg$v.jar"
        adminer_login "$url" "$jar" pgsql "$server" postgres
        out="$(restore_to "$url" "$jar" pgsql "$server" postgres "$db" "$RT/old-ok.sql")"
        check "restore pgsql $v: a committed restore is reported as completed" 'printf "%s" "$out" | grep -q "Restore completed"'
        out="$(restore_to "$url" "$jar" pgsql "$server" postgres "$db" "$RT/old-half.sql")"
        check "restore pgsql $v: a failure before the COMMIT says it was not committed" \
            'printf "%s" "$out" | grep -q "Restore FAILED" && printf "%s" "$out" | grep -q "was not committed"'
        out="$(restore_to "$url" "$jar" pgsql "$server" postgres "$db" "$RT/deferred.sql")"
        check "restore pgsql $v: a failure at the COMMIT says the outcome is unknown, never rolled back" \
            'printf "%s" "$out" | grep -q "Restore FAILED" && printf "%s" "$out" | grep -q "is unknown" && ! printf "%s" "$out" | grep -qi "rolled back"'
    done
}

# The fpm flavor has no HTTP front: put one there, to see that the workers (clear_env = yes) get
# ADMINER_QUERY_LOG.
# shellcheck disable=SC2034 # variables are read by the evals in check()
test_fpm_query_log() {
    RT="$(mktemp -d "${TMPDIR:-/tmp}/lwa-adminer-restore-XXXXXX")"
    RESTORE_TMP="$RT"
    MY="$P-my"
    start my -e MYSQL_ROOT_PASSWORD="$RESTORE_PW" --health-cmd "mysqladmin ping -h 127.0.0.1 -p$RESTORE_PW" mysql:8.4
    MYIP="$(db_ip "$MY")"
    start qlog -e ADMINER_QUERY_LOG=/tmp/q.log "$1"
    printf 'server { listen 8080; location / { include fastcgi_params; fastcgi_param SCRIPT_FILENAME /app/index.php; fastcgi_pass %s:9000; } }\n' \
        "$(db_ip "$P-qlog")" > "$RT/front.conf"
    chmod 644 "$RT/front.conf"
    start front -v "$RT/front.conf:/etc/nginx/conf.d/default.conf:ro" -p 127.0.0.1::8080 \
        --health-cmd "wget -q -O /dev/null http://127.0.0.1:8080/" nginx:alpine
    base="$(base_of "$P-front")"
    adminer_login "$base" "$RT/q.jar" server "$MYIP" root
    run_query "$base" "$RT/q.jar" "server=$MYIP&username=root" "select 'logged-query'"
    check "query log: ADMINER_QUERY_LOG reaches the FPM workers" 'docker exec '"$P-qlog"' grep -q logged-query /tmp/q.log'
}

# stopped NAME SECONDS: the container has exited, within that many seconds.
stopped() {
    for _ in $(seq 1 "$2"); do
        [ "$(docker inspect -f '{{.State.Running}}' "$1")" = false ] && return 0
        sleep 1
    done
    return 1
}

# The nginx flavor runs two daemons: it has to end with either, and stop cleanly.
# shellcheck disable=SC2034 # variables are read by the evals in check()
test_processes() {
    printf "\n${BOLD}nginx: pool sizes and process supervision${NC}\n"
    for mc in 1 2; do
        start "children-$mc" -e PHP_FPM_MAX_CHILDREN="$mc" -p 127.0.0.1::8080 "$1"
        check "PHP_FPM_MAX_CHILDREN=$mc serves" 'curl -sf --max-time 30 '"$(base_of "$P-children-$mc")"'/'
    done
    # A killed or crashed master has to end the container with a failure, whatever its workers do;
    # TERM is an orderly exit, which only for php-fpm (nginx keeps the container) is a failure.
    mc=0
    for victim in "php-fpm: maste[r]" "nginx: maste[r]"; do
        for sig in TERM KILL SEGV; do
            mc=$((mc + 1))
            start "death-$mc" "$1"
            docker exec "$P-death-$mc" sh -c 'for p in /proc/[0-9]*; do grep -qa "$1" $p/cmdline 2>/dev/null && kill -s "$2" ${p#/proc/}; done' sh "$victim" "$sig" || true
            check "the container exits within 10 s when ${victim%%:*} gets SIG$sig" 'stopped "$P-death-'"$mc"'" 10'
            if [ "$sig" != TERM ] || [ "${victim%%:*}" = php-fpm ]; then
                check "... with a failure status" '[ "$(docker inspect -f "{{.State.ExitCode}}" "$P-death-'"$mc"'")" != 0 ]'
            fi
        done
    done
    start stop "$1"
    t0=$(date +%s)
    docker stop -t 20 "$P-stop" > /dev/null
    check "docker stop ends it cleanly and at once" \
        '[ "$(docker inspect -f "{{.State.ExitCode}}" "$P-stop")" = 0 ] && [ $(($(date +%s) - t0)) -lt 15 ]'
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
    check_php "opcache on in CLI SAPI" "$name" 'exit(is_array(opcache_get_status(false)) ? 0 : 1);'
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

    check "X-Robots-Tag on PHP pages"  'curl -sI '"$base"'/ | grep -qi X-Robots-Tag'

    if [ "$TESTS" = full ]; then
        test_processes "$image"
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
    check_php "php-fpm on :9000"       "$name" '@fsockopen("127.0.0.1",9000) or exit(1);'
    check_extensions "$name"
    if [ "$TESTS" = full ]; then
        check_clients "$name"
        check_runtime "$name"
        test_sweep "$image"

        printf "\n${BOLD}pool sizing${NC}\n"
        start scale -e PHP_FPM_PM=static -e PHP_FPM_MAX_CHILDREN=3 "$image"
        check "PHP_FPM_MAX_CHILDREN honored" '[ "$(docker top '"$P-scale"' | grep -c "pool www")" -eq 3 ]'
        start scale-one -e PHP_FPM_MAX_CHILDREN=1 "$image"
        check "PHP_FPM_MAX_CHILDREN=1 starts" '[ "$(docker inspect -f "{{.State.Health.Status}}" '"$P-scale-one"')" = healthy ]'
        test_fpm_query_log "$image"
    fi

    printf "\n${BOLD}fpm: read-only, --cap-drop ALL${NC}\n"
    ro="$P-fpm-ro"
    start fpm-ro --read-only --cap-drop ALL --security-opt no-new-privileges \
        --tmpfs /tmp:uid=33,gid=33 "$image"
    ro_checks "$ro"
    check_php "php-fpm on :9000"       "$ro" '@fsockopen("127.0.0.1",9000) or exit(1);'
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
