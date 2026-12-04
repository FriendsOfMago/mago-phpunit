#!/bin/sh
# Runs Mago with the extension on the corpus, for the benchmarks in
# codspeed.yml. Mago exits with 1 when it reports issues, which is normal for
# the corpus. The benchmark fails on a higher status, such as a worker that
# doesn't start. It also fails on a warning or an error in Mago's log, such as
# a file that doesn't exist or a worker request that failed, since the time of
# such a run isn't the time of a full check.
#
# Usage: benchmarks/mago.sh <mago arguments>

cd "$(dirname "$0")/.." || exit 2

log=$("${MAGO:-vendor/bin/mago}" --workspace tests/corpus --colors never "$@" 2>&1 > /dev/null)
status=$?

if [ "$status" -gt 1 ] || printf '%s\n' "$log" | grep -q -E '^ *(WARN|ERROR) '; then
    printf '%s\n' "$log" >&2
    exit 2
fi
