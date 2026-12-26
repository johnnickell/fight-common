#!/bin/sh
set -eu

# Standalone preparation creates its own output and does not receive a Compose prefix.
[ "$#" -gt 0 ] || exit 0
output=${FIGHT_COMMON_RUNTIME_OUTPUT:?Select the output with fight-project}
for directory in "$output" "$output/cache" "$output/cache/composer" "$output/reports" \
    var var/cache var/cache/composer var/reports; do
    if [ -L "$directory" ] || { [ -e "$directory" ] && [ ! -d "$directory" ]; }; then
        printf 'Unsafe managed output directory: %s\n' "$directory" >&2
        exit 1
    fi
done
mkdir -p "$output/cache/composer" "$output/reports"
