#!/usr/bin/env bash
# Syntax-check every block script (npm run lint:js, also part of npm run lint
# and so of CI). The block JavaScript has no build step, so this is
# what stops a typo reaching a page the browser tests don't open.
#
# Uses Node's own parser (node --check): no packages, nothing to install.
set -euo pipefail

cd "$(dirname "$0")/.."

shopt -s nullglob
files=(blocks/*/*.js bin/*.cjs tests/browser/*.cjs)
if [ ${#files[@]} -eq 0 ]; then
	echo "lint:js: no block scripts found under blocks/*/" >&2
	exit 1
fi

status=0
for file in "${files[@]}"; do
	node --check "$file" || status=1
done

if [ "$status" -eq 0 ]; then
	echo "lint:js: ${#files[@]} scripts parse."
fi
exit "$status"
