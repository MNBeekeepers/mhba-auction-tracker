<?php
/**
 * Auction → Settings: choosing the Current Event.
 *
 * The screen saves through WordPress's options.php (Settings API), which
 * checks the nonce and the option page's capability, then runs the setting's
 * sanitize callback. These tests drive that same path through update_option().
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Settings extends WP_UnitTestCase {

	private function create_event( string $name ): int {
		$term = wp_insert_term( $name, MHBA_Auction_Events::TAXONOMY );
		$this->assertNotWPError( $term );
		return (int) $term['term_id'];
	}

	public function test_manager_can_choose_another_event_as_current() {
		$this->create_event( '2027' );
		$second = $this->create_event( '2028' );

		update_option( MHBA_Auction_Events::CURRENT_OPTION, (string) $second );

		$this->assertSame( $second, MHBA_Auction_Events::current()->term_id );
	}

	/**
	 * @dataProvider not_events
	 */
	public function test_saving_something_that_is_not_an_event_keeps_current_event( $value ) {
		$first = $this->create_event( '2027' );
		if ( 'category' === $value ) {
			$value = (string) self::factory()->category->create();
		}

		update_option( MHBA_Auction_Events::CURRENT_OPTION, $value );

		$this->assertSame( $first, MHBA_Auction_Events::current()->term_id );
	}

	public static function not_events(): array {
		return array(
			'unknown ID'      => array( '999999' ),
			'empty'           => array( '' ),
			'not a number'    => array( 'abc' ),
			'a category term' => array( 'category' ),
		);
	}

	public function test_saving_a_non_event_with_no_current_event_reports_the_error_once() {
		$this->create_event( '2027' );
		delete_option( MHBA_Auction_Events::CURRENT_OPTION );
		$GLOBALS['wp_settings_errors'] = array();

		update_option( MHBA_Auction_Events::CURRENT_OPTION, '' );

		$this->assertCount( 1, get_settings_errors( MHBA_Auction_Events::CURRENT_OPTION ) );
		$this->assertNull( MHBA_Auction_Events::current() );
	}
}
