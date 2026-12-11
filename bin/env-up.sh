#!/usr/bin/env bash
# Start this folder's wp-env if it isn't running, quietly: its log prints only when the start fails.
# bin/test.sh and scripts/check run it first.
set -euo pipefail

cd "$(dirname "$0")/.."

# This folder's own environment: each worktree has its own. Read whole first: grep -q stopping
# the pipe early would fail it under pipefail and look like "not running".
env_status=$(npx wp-env status --json 2>/dev/null || true)
if [[ $env_status != *'"status":"running"'* ]]; then
	echo "Starting wp-env…" >&2
	log=$(mktemp)
	if ! npx wp-env start >"$log" 2>&1; then
		cat "$log" >&2
		rm -f "$log"
		exit 1
	fi
	rm -f "$log"
fi
