#!/usr/bin/env bash
# Build the release zip for wp-admin → Plugins → Upload Plugin.
#
# Uses `git archive`, so only committed files go in, and anything marked
# export-ignore in .gitattributes (tests, docs, dev config) is left out.
# Untracked files such as CSV exports or vendor/ can never slip into the zip.
set -euo pipefail

cd "$(dirname "$0")/.."

version=$(sed -n 's/^ \* Version: *//p' mhba-auction-tracker.php | tr -d '[:space:]')
if [[ -z "$version" ]]; then
	echo "Could not read Version from the plugin header." >&2
	exit 1
fi

if [[ -n "$(git status --porcelain)" ]]; then
	echo "Warning: uncommitted changes are NOT included; the zip is built from HEAD." >&2
fi

mkdir -p build
out="build/mhba-auction-tracker-v${version}.zip"
git archive --format=zip --prefix=mhba-auction-tracker/ -o "$out" HEAD
echo "Built $out"
