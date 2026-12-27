#!/bin/sh
# Whether the message worker still works: it writes its metrics file at least once a second between
# two messages. Usage: worker-healthcheck <metrics file>
set -eu

modified="$(stat -c %Y "$1")"
[ "$(($(date +%s) - modified))" -lt 120 ]
