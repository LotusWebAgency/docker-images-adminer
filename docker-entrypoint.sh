#!/bin/sh
# Shared entrypoint for all three image flavors.
#
#   docker-entrypoint.sh nginx        php-fpm behind nginx on :8080
#   docker-entrypoint.sh fpm          bare php-fpm on :9000
#   docker-entrypoint.sh standalone   php -S on :8080
#   docker-entrypoint.sh <anything>   exec'd verbatim (so `docker run … php -v` works)
#
# Its job before handing over is sizing the worker pools to the CPU the
# container actually got. Both php-fpm and the CLI server are process-per-
# request: a pool of 2 on a 16-core host serializes everything, a pool of 64
# in a 0.5-CPU container just thrashes. php-fpm.conf reads the PHP_FPM_*
# values through ${ENV} interpolation, `php -S` reads PHP_CLI_SERVER_WORKERS.
# Anything already set in the environment wins — we only fill in blanks.
set -eu

# Online CPUs, capped by the cgroup CPU quota when one is set (nproc reports
# the host's core count inside a quota-limited container).
cpu_count() {
    _cpus=$(nproc 2>/dev/null || echo 1)
    _quota=""

    if [ -r /sys/fs/cgroup/cpu.max ]; then                        # cgroup v2
        read -r _q _p < /sys/fs/cgroup/cpu.max || true
        if [ "${_q:-max}" != "max" ] && [ "${_p:-0}" -gt 0 ]; then
            _quota=$(( (_q + _p - 1) / _p ))
        fi
    elif [ -r /sys/fs/cgroup/cpu/cpu.cfs_quota_us ]; then         # cgroup v1
        _q=$(cat /sys/fs/cgroup/cpu/cpu.cfs_quota_us)
        _p=$(cat /sys/fs/cgroup/cpu/cpu.cfs_period_us)
        if [ "$_q" -gt 0 ] && [ "$_p" -gt 0 ]; then
            _quota=$(( (_q + _p - 1) / _p ))
        fi
    fi

    if [ -n "$_quota" ] && [ "$_quota" -ge 1 ] && [ "$_quota" -lt "$_cpus" ]; then
        _cpus=$_quota
    fi
    echo "$_cpus"
}

clamp() {
    if [ "$1" -lt "$2" ]; then echo "$2"; elif [ "$1" -gt "$3" ]; then echo "$3"; else echo "$1"; fi
}

CPUS=$(cpu_count)

# php-fpm children are the unit of concurrency. Adminer spends most of a
# request waiting on the database, so oversubscribing cores pays off; the
# ceiling keeps memory_limit * children from running the container out of RAM.
: "${PHP_FPM_PM:=dynamic}"
: "${PHP_FPM_MAX_CHILDREN:=$(clamp $((CPUS * 4)) 8 64)}"
# FPM refuses to start unless min spare <= start <= max spare <= max children, so the derived
# values stay inside what is already set.
: "${PHP_FPM_MIN_SPARE_SERVERS:=$(clamp $((PHP_FPM_MAX_CHILDREN / 8)) 1 8)}"
: "${PHP_FPM_MAX_SPARE_SERVERS:=$(clamp "$(clamp $((PHP_FPM_MAX_CHILDREN / 2)) 2 32)" "$PHP_FPM_MIN_SPARE_SERVERS" "$PHP_FPM_MAX_CHILDREN")}"
: "${PHP_FPM_START_SERVERS:=$(clamp "$(clamp $((PHP_FPM_MAX_CHILDREN / 4)) 2 16)" "$PHP_FPM_MIN_SPARE_SERVERS" "$PHP_FPM_MAX_SPARE_SERVERS")}"
: "${PHP_FPM_MAX_REQUESTS:=1000}"
: "${PHP_FPM_PROCESS_IDLE_TIMEOUT:=30s}"

# php -S is single-process unless told otherwise: without this a running dump
# blocks every other tab.
: "${PHP_CLI_SERVER_WORKERS:=$(clamp "$CPUS" 4 32)}"

export PHP_FPM_PM PHP_FPM_MAX_CHILDREN PHP_FPM_START_SERVERS \
    PHP_FPM_MIN_SPARE_SERVERS PHP_FPM_MAX_SPARE_SERVERS PHP_FPM_MAX_REQUESTS \
    PHP_FPM_PROCESS_IDLE_TIMEOUT PHP_CLI_SERVER_WORKERS

# restore.php removes its private work directory (/tmp/restore-*) when a restore ends, but a worker
# that was SIGKILLed (or a container killed mid-restore) cannot. Sweep what is older than the longest
# restore (14400 s, php.ini max_execution_time, plus its 5 s kill grace and a margin).
find /tmp -maxdepth 1 -type d -name 'restore-*' -mmin +245 -exec rm -rf {} + 2>/dev/null || true

case "${1:-nginx}" in
    nginx)
        # nginx creates its temp dirs inside /tmp/nginx but not /tmp/nginx itself, and /tmp is
        # empty (a tmpfs) when the root filesystem is read-only.
        mkdir -p /tmp/nginx
        php-fpm -F &
        fpm=$!
        nginx -g 'daemon off;' &
        web=$!
        # The container lives as long as both do. A stop signal goes to nginx, which needs
        # php-fpm until it is done; php-fpm follows.
        stopping=""
        trap 'stopping=1; kill -s TERM "$web" 2>/dev/null || :' TERM
        trap 'stopping=1; kill -s QUIT "$web" 2>/dev/null || :' QUIT
        trap 'stopping=1; kill -s INT "$web" 2>/dev/null || :' INT
        # Polled, not `wait -n`: busybox's returns only for a job that ends with status 0, so a
        # master that crashes or is killed would go unnoticed. Waiting for the sleep reaps it.
        while kill -0 "$web" 2>/dev/null && kill -0 "$fpm" 2>/dev/null; do
            sleep 1 || :
        done
        if ! kill -0 "$web" 2>/dev/null; then
            kill -s TERM "$fpm" 2>/dev/null || :
            status=0
            wait "$web" || status=$?
            wait "$fpm" || :
        else
            status=1
            [ -n "$stopping" ] || echo "docker-entrypoint: php-fpm exited, stopping nginx" >&2
            kill -s TERM "$web" 2>/dev/null || :
            wait "$web" || :
        fi
        [ -z "$stopping" ] || status=0
        exit "$status"
        ;;
    fpm)
        exec php-fpm -F
        ;;
    standalone)
        exec php -S "[::]:${ADMINER_PORT:-8080}" -t /app
        ;;
    *)
        exec "$@"
        ;;
esac
