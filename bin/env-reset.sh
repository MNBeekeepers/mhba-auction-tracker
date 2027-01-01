#!/usr/bin/env bash
# Put this folder's local site back to fresh demo data (npm run env:reset): empties its database,
# turns the plugin on, sets the permalinks the Auction pages need, and runs the demo seed.
# Everything added on that site by hand is lost.
#   bash bin/env-reset.sh [tests]    ("tests": the tests site instead, as bin/test-browser.sh does)
set -euo pipefail

cd "$(dirname "$0")/.."

site=${1:-development}
case $site in
	development) container=cli ;;
	tests) container=tests-cli ;;
	*)
		echo "env-reset: no such site: $site (development or tests)" >&2
		exit 2
		;;
esac

bin/env-up.sh
npx wp-env reset "$site"
npx wp-env run "$container" wp plugin activate mhba-auction-tracker
npx wp-env run "$container" wp rewrite structure '/%postname%/'
npx wp-env run "$container" wp eval-file wp-content/plugins/mhba-auction-tracker/bin/seed-demo.php --user=admin
