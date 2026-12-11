#!/usr/bin/env bash
# Run the PHPUnit suite in the wp-env tests container (npm run test).
#
# Starts wp-env first if it isn't running, and prints only PHPUnit's own
# output: wp-env's status lines and the WordPress test library's
# "Not running ajax tests…" notices are dropped, so failures are easy to read.
# Arguments go straight to PHPUnit, e.g. npm run test -- --filter Donors
#
# Exits non-zero when a test fails, and also when no test matched the
# filter (PHPUnit itself exits 0 then, so a mistyped --filter looks green).
set -euo pipefail

cd "$(dirname "$0")/.."

bin/env-up.sh

out=$(mktemp)
trap 'rm -f "$out"' EXIT

set +e
npx wp-env run tests-cli --env-cwd=wp-content/plugins/mhba-auction-tracker \
	vendor/bin/phpunit "$@" </dev/null 2>&1 | tee "$out" |
	grep -vE '^(ℹ|✔|✖) |^Command failed with exit code |^Installing\.\.\.$|^Running as single site|^Not running .* tests\.|^PHPUnit .* by Sebastian Bergmann'
status=${PIPESTATUS[0]}
set -e

if [[ $status -eq 0 ]] && grep -q 'No tests executed!' "$out"; then
	echo "No test matched the arguments: $*" >&2
	exit 1
fi
exit "$status"
