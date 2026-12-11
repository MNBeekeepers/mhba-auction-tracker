#!/usr/bin/env bash
# Runs shellcheck on every tracked shell file: one ending in .sh, or whose first line is a bash or sh shebang.
# With --staged, only the staged ones (added, copied, modified or renamed), and nothing when none is staged.
#   bash bin/lint-shell.sh [--staged]
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

if [ "${1:-}" = --staged ]; then
	list=(git diff --cached --name-only --diff-filter=ACMR -z)
else
	list=(git ls-files -z)
fi

shebang='^#!.*/(env[[:space:]]+)?(ba)?sh([[:space:]]|$)'
files=()
while IFS= read -r -d '' f; do
	[ -f "$f" ] || continue
	first=
	IFS= read -r first < "$f" || true
	if [[ "$f" == *.sh || "$first" =~ $shebang ]]; then
		files+=("$f")
	fi
done < <("${list[@]}")

[ "${#files[@]}" -eq 0 ] || shellcheck "${files[@]}"
