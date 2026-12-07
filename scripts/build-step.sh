#!/usr/bin/env sh
set -eu

# Run inside Docker, so losing the host client cannot publish completion.
status=0
"$@" || status=$?
rm -- var/build.pending
exit "$status"
