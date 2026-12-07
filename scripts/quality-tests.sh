#!/usr/bin/env sh
set -eu

suite() {
    name=$1
    shift
    printf '[quality] %s PHPUnit\n' "$name"
    php vendor/bin/phpunit --testsuite "$name" --fail-on-skipped --fail-on-empty-test-suite "$@"
}

case "${1:-}" in
    unit)
        export TMPDIR="$2"
        unset FIGHT_COMMON_MYSQL_DSN FIGHT_COMMON_POSTGRESQL_DSN
        rm -f var/reports/coverage/clover.xml
        suite Unit
        printf '[quality] Exact coverage\n'
        ./bin/coverage
        exit
        ;;
    boundary)
        export TMPDIR="$2"
        suite Integration --no-coverage --cache-directory var/cache/phpunit-boundary
        suite Functional --no-coverage --cache-directory var/cache/phpunit-boundary
        exit
        ;;
    serial|parallel) ;;
    *) exit 2 ;;
esac

scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
mkdir "$scratch/unit" "$scratch/boundary"

unit_pid= boundary_pid=
stop() {
    trap '' HUP INT TERM
    for worker in "$unit_pid" "$boundary_pid"; do
        test -z "$worker" || kill -TERM "$worker" 2>/dev/null || :
    done
    wait
    exit "$1"
}
trap 'stop 129' HUP
trap 'stop 130' INT
trap 'stop 143' TERM

# Each timeout supervises one process group, including its fixture processes.
if [ "$1" = serial ]; then
    timeout --kill-after=10s 20m sh "$0" unit "$scratch/unit" &
    unit_pid=$!
    wait "$unit_pid"
    unit_pid=
    timeout --kill-after=10s 20m sh "$0" boundary "$scratch/boundary" &
    boundary_pid=$!
    wait "$boundary_pid"
    exit
fi

printf '[quality] Starting Unit and boundary lanes (Unit output follows boundary output)\n'
timeout --kill-after=10s 20m sh "$0" unit "$scratch/unit" > "$scratch/unit.log" 2>&1 &
unit_pid=$!
timeout --kill-after=10s 20m sh "$0" boundary "$scratch/boundary" &
boundary_pid=$!

boundary_exit=0
wait "$boundary_pid" || boundary_exit=$?
boundary_pid=
printf '[quality] Boundary lane exit: %s\n' "$boundary_exit"

unit_exit=0
wait "$unit_pid" || unit_exit=$?
unit_pid=
cat "$scratch/unit.log"
printf '[quality] Unit lane exit: %s\n' "$unit_exit"

if [ "$unit_exit" -ne 0 ]; then
    exit "$unit_exit"
fi
exit "$boundary_exit"
