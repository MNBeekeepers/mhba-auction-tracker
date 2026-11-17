<?php
/**
 * Events: the Current Event rules.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Events extends WP_UnitTestCase {

	private function create_event( string $name ): int {
		$term = wp_insert_term( $name, MHBA_Auction_Events::TAXONOMY );
		$this->assertNotWPError( $term );
		return (int) $term['term_id'];
	}

	public function test_first_event_created_becomes_current_event() {
		$this->assertNull( MHBA_Auction_Events::current() );

		$event_id = $this->create_event( '2027' );

		$this->assertInstanceOf( WP_Term::class, MHBA_Auction_Events::current() );
		$this->assertSame( $event_id, MHBA_Auction_Events::current()->term_id );
	}

	public function test_creating_later_events_does_not_change_current_event() {
		$first = $this->create_event( '2027' );

		$this->create_event( '2028' );

		$this->assertSame( $first, MHBA_Auction_Events::current()->term_id );
	}

	public function test_after_deleting_current_event_next_event_created_becomes_current() {
		$first = $this->create_event( '2027' );
		wp_delete_term( $first, MHBA_Auction_Events::TAXONOMY );

		$this->assertNull( MHBA_Auction_Events::current() );

		$next = $this->create_event( '2028' );

		$this->assertSame( $next, MHBA_Auction_Events::current()->term_id );
	}

	public function test_deleting_current_event_clears_the_setting() {
		$first = $this->create_event( '2027' );
		$this->create_event( '2028' );

		wp_delete_term( $first, MHBA_Auction_Events::TAXONOMY );

		$this->assertFalse( get_option( MHBA_Auction_Events::CURRENT_OPTION ) );
		$this->assertNull( MHBA_Auction_Events::current() );
	}

	public function test_deleting_another_event_keeps_current_event() {
		$first  = $this->create_event( '2027' );
		$second = $this->create_event( '2028' );

		wp_delete_term( $second, MHBA_Auction_Events::TAXONOMY );

		$this->assertSame( $first, MHBA_Auction_Events::current()->term_id );
	}
}
