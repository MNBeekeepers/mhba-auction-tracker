#!/usr/bin/env bash
# Prove a test can fail: break the code on purpose, run the tests, put it back.
#
#   npm run test:mutate -- <file> '<sed expression>' [phpunit args…]
#   npm run test:mutate -- includes/class-mhba-auction-events.php \
#       "s/'public' *=> false/'public' => true/" --filter front_end
#
# 1. Runs the tests unchanged: they must be green, or the check proves nothing.
# 2. Applies the sed expression to <file> (it must change the file).
# 3. Runs the tests again: they must go red.
# The file is always restored, even on failure or Ctrl-C, from a copy taken
# before the edit, so uncommitted work in it is kept.
#
# Exits 0 when the tests caught the mutation, 1 when they stayed green,
# 2 on bad usage or when the baseline run isn't green.
set -euo pipefail

cd "$(dirname "$0")/.."

if [[ $# -lt 2 ]]; then
	sed -n '4,6p' "$0" >&2
	exit 2
fi
file=$1
expr=$2
shift 2

if [[ ! -f "$file" ]]; then
	echo "No such file: $file" >&2
	exit 2
fi
if sed -e "$expr" "$file" | cmp -s - "$file"; then
	echo "The sed expression changes nothing in $file." >&2
	exit 2
fi

echo "== Baseline: tests must pass before the mutation"
if ! bin/test.sh "$@"; then
	echo "Baseline is not green, so the mutation check would prove nothing." >&2
	exit 2
fi

backup=$(mktemp)
cp -p "$file" "$backup"
restore() {
	cp -p "$backup" "$file"
	rm -f "$backup"
}
trap restore EXIT
trap 'exit 130' INT TERM

sed -i -e "$expr" "$file"
echo "== Mutation applied to $file:"
diff "$backup" "$file" || true

echo "== Mutated run: tests must fail"
if bin/test.sh "$@"; then
	echo "STILL GREEN: no test caught this mutation. $file restored." >&2
	exit 1
fi
echo "RED as expected: the tests caught the mutation. $file restored."
