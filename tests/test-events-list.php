<?php
/**
 * The Events list (Auction → Events) shows which Event is current.
 *
 * The list is WordPress's own term table; plugins add columns through the
 * manage_edit-{taxonomy}_columns and manage_{taxonomy}_custom_column filters,
 * which is what these tests call.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Events_List extends WP_UnitTestCase {

	private function create_event( string $name ): int {
		$term = wp_insert_term( $name, MHBA_Auction_Events::TAXONOMY );
		$this->assertNotWPError( $term );
		return (int) $term['term_id'];
	}

	/** @return array<string, string> The list's columns, key => heading. */
	private function columns(): array {
		$core = array(
			'cb'   => '<input type="checkbox" />',
			'name' => 'Name',
			'slug' => 'Slug',
		);
		return apply_filters( 'manage_edit-' . MHBA_Auction_Events::TAXONOMY . '_columns', $core );
	}

	private function current_column_key(): string {
		$key = array_search( 'Current', $this->columns(), true );
		$this->assertIsString( $key, 'The Events list has no Current column.' );
		return $key;
	}

	private function cell( int $term_id ): string {
		return (string) apply_filters( 'manage_' . MHBA_Auction_Events::TAXONOMY . '_custom_column', '', $this->current_column_key(), $term_id );
	}

	public function test_events_list_marks_only_the_current_event() {
		$first  = $this->create_event( '2027' );
		$second = $this->create_event( '2028' );
		update_option( MHBA_Auction_Events::CURRENT_OPTION, $second );

		$this->assertStringContainsString( 'Current Event', $this->cell( $second ) );
		$this->assertSame( '', $this->cell( $first ) );
	}

	public function test_events_list_keeps_core_columns() {
		$this->assertArrayHasKey( 'name', $this->columns() );
		$this->assertArrayHasKey( 'slug', $this->columns() );
	}
}
