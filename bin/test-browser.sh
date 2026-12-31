#!/usr/bin/env bash
# Run the browser tests (npm run test:browser): the catalogue's main flows, clicked through in headless
# Chrome on the tests site, so the demo data on the local site stays as it is.
#
# Starts wp-env first if it isn't running, and the tests site from fresh: the PHPUnit suite uses the same
# database, and leaves it with no pages and an empty theme.
# Arguments go to Node's test runner, e.g. npm run test:browser -- --test-name-pattern=import
set -euo pipefail

cd "$(dirname "$0")/.."

log=$(mktemp)
trap 'rm -f "$log"' EXIT
if ! bash bin/env-reset.sh tests </dev/null >"$log" 2>&1; then
	cat "$log" >&2
	exit 1
fi

node --test "$@" tests/browser/*.test.cjs
