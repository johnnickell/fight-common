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
    serial|parallel) exec quality-supervisor 0 sh "$0" run "$1" ;;
    run) mode=$2 ;;
    *) exit 2 ;;
esac

scratch=$TMPDIR
mkdir "$scratch/unit" "$scratch/boundary"

lane() {
    quality-supervisor 1200 sh "$0" "$1" "$scratch/$1"
}

if [ "$mode" = serial ]; then
    lane unit
    lane boundary
    exit
fi

printf '[quality] Starting Unit and boundary lanes (Unit output follows boundary output)\n'
lane unit > "$scratch/unit.log" 2>&1 &
unit_pid=$!
lane boundary &
boundary_pid=$!

boundary_exit=0
wait "$boundary_pid" || boundary_exit=$?
printf '[quality] Boundary lane exit: %s\n' "$boundary_exit"

unit_exit=0
wait "$unit_pid" || unit_exit=$?
cat "$scratch/unit.log"
printf '[quality] Unit lane exit: %s\n' "$unit_exit"

if [ "$unit_exit" -ne 0 ]; then
    exit "$unit_exit"
fi
exit "$boundary_exit"
