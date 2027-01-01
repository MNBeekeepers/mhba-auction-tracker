#!/usr/bin/env bash
# Run the browser tests (npm run test:browser): the catalogue's main flows, clicked through in headless
# Chrome, and the page checker they rely on. They use the tests site, so the demo data on the local
# site stays as it is.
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

# One file at a time: two logging in at once as the same user can lose a login (WordPress keeps a user's
# logins as one list), and two wp-env commands at once can garble its settings.
node --test --test-concurrency=1 "$@" tests/browser/*.test.cjs
