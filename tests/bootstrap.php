<?php
/**
 * PHPUnit bootstrap. Runs inside the wp-env tests container, which provides
 * the WordPress test library at WP_TESTS_DIR (/wordpress-phpunit).
 *
 * @package MHBA_Auction_Tracker
 */

$mhba_auction_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $mhba_auction_tests_dir || ! file_exists( $mhba_auction_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library not found. Run the tests with `npm run test` (inside wp-env).\n" );
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $mhba_auction_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/mhba-auction-tracker.php';
	}
);

require $mhba_auction_tests_dir . '/includes/bootstrap.php';
