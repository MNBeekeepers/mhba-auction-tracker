#!/usr/bin/env bash
# Fails when a version heading in CHANGELOG.md isn't Keep a Changelog's: `## [Unreleased]` or
# `## [X.Y.Z] - YYYY-MM-DD` (pre-release versions and a ` [YANKED]` suffix allowed).
#   bash bin/lint-changelog.sh [file]    (default: CHANGELOG.md at the repo root)
set -euo pipefail
file="${1:-$(git rev-parse --show-toplevel)/CHANGELOG.md}"

if [ ! -f "$file" ]; then
	echo "lint-changelog: $file not found." >&2
	exit 1
fi

version='[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?'
heading_re="^## (\[Unreleased\]|\[$version\] - [0-9]{4}-[0-9]{2}-[0-9]{2}( \[YANKED\])?)$"
failed=0
while IFS= read -r line; do
	n="${line%%:*}"
	heading="${line#*:}"
	if ! [[ "$heading" =~ $heading_re ]]; then
		echo "$file:$n: not a Keep a Changelog heading: $heading" >&2
		failed=1
	fi
done < <(grep -n '^## ' "$file" || true)
exit "$failed"
