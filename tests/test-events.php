<?php
/**
 * Events: the Current Event rules.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Events extends WP_UnitTestCase {

	private function create_event( string $name ): int {
		$term = wp_insert_term( $name, 'mhba_auction_event' );
		$this->assertNotWPError( $term );
		return (int) $term['term_id'];
	}

	public function test_first_event_created_becomes_current_event() {
		$this->assertNull( MHBA_Auction_Events::current() );

		$event_id = $this->create_event( '2027' );

		$this->assertSame( $event_id, MHBA_Auction_Events::current()->term_id );
	}
}
