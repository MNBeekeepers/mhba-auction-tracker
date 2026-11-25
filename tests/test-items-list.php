<?php
/**
 * The Item list (Auction → Items, edit.php): its columns and the Event
 * filter. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

require_once ABSPATH . 'wp-admin/includes/post.php';

class Test_MHBA_Auction_Items_List extends WP_UnitTestCase {

	private int $donor_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		// The list is in wp-admin, where the Event filter's query var exists.
		set_current_screen( 'edit-' . MHBA_Auction_Items::POST_TYPE );
		MHBA_Auction_Events::register();
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		$this->donor_id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Brød & Honning',
				'post_status' => 'publish',
			)
		);
	}

	public function tear_down() {
		$_GET = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function create_event( string $name ): WP_Term {
		return get_term(
			self::factory()->term->create(
				array(
					'taxonomy' => MHBA_Auction_Events::TAXONOMY,
					'name'     => $name,
				)
			)
		);
	}

	private function create_item( string $description, WP_Term $event ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_title'  => $description,
				'post_status' => 'publish',
				'tax_input'   => array( MHBA_Auction_Events::TAXONOMY => array( $event->term_id ) ),
				'meta_input'  => array(
					MHBA_Auction_Items::DONOR           => $this->donor_id,
					MHBA_Auction_Items::QUANTITY        => 6,
					MHBA_Auction_Items::ESTIMATED_VALUE => 1234.5,
					MHBA_Auction_Items::STATUS          => MHBA_Auction_Items::RECEIVED,
				),
			)
		);
		return $id;
	}

	private function cell( string $column, int $item_id ): string {
		ob_start();
		do_action( 'manage_' . MHBA_Auction_Items::POST_TYPE . '_posts_custom_column', $column, $item_id );
		return (string) ob_get_clean();
	}

	public function test_the_list_shows_number_description_donor_quantity_value_status_and_event() {
		$columns = apply_filters(
			'manage_' . MHBA_Auction_Items::POST_TYPE . '_posts_columns',
			array(
				'cb'    => '<input type="checkbox" />',
				'title' => 'Title',
				'date'  => 'Date',
			)
		);

		$this->assertSame(
			array( 'cb', MHBA_Auction_Items::NUMBER, 'title', MHBA_Auction_Items::DONOR, MHBA_Auction_Items::QUANTITY, MHBA_Auction_Items::ESTIMATED_VALUE, MHBA_Auction_Items::STATUS, MHBA_Auction_Events::TAXONOMY ),
			array_keys( $columns )
		);
		$this->assertSame( 'Description', $columns['title'] );
	}

	public function test_the_list_cells_show_the_items_details() {
		$event = $this->create_event( '2027 Banquet' );
		$this->create_item( 'Jar of honey', $event );
		$id = $this->create_item( 'Six pairs of mittens', $event );

		$this->assertSame( '2', $this->cell( MHBA_Auction_Items::NUMBER, $id ) );
		$this->assertStringContainsString( 'Brød &amp; Honning', $this->cell( MHBA_Auction_Items::DONOR, $id ) );
		$this->assertSame( '6', $this->cell( MHBA_Auction_Items::QUANTITY, $id ) );
		$this->assertSame( '$1,234.50', $this->cell( MHBA_Auction_Items::ESTIMATED_VALUE, $id ) );
		$this->assertSame( 'Received', $this->cell( MHBA_Auction_Items::STATUS, $id ) );
		$this->assertSame( '2027 Banquet', $this->cell( MHBA_Auction_Events::TAXONOMY, $id ) );
	}

	public function test_the_list_can_be_filtered_by_event() {
		$this_year = $this->create_event( '2027 Banquet' );
		$next_year = $this->create_event( '2028 Banquet' );
		$wanted    = $this->create_item( 'Jar of honey', $this_year );
		$this->create_item( 'Smoker', $next_year );

		$_GET = array(
			'post_type'                   => MHBA_Auction_Items::POST_TYPE,
			MHBA_Auction_Events::TAXONOMY => $this_year->slug,
		);
		wp_edit_posts_query( $_GET );

		$this->assertSame( array( $wanted ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_the_list_has_an_event_dropdown_with_the_chosen_event_selected() {
		$this->create_event( '2027 Banquet' );
		$chosen                                = $this->create_event( '2028 Banquet' );
		$_GET[ MHBA_Auction_Events::TAXONOMY ] = $chosen->slug;

		ob_start();
		do_action( 'restrict_manage_posts', MHBA_Auction_Items::POST_TYPE, 'top' );
		$html = (string) ob_get_clean();

		// Core's dropdown quotes attributes either way.
		$this->assertMatchesRegularExpression( '/name=["\']' . MHBA_Auction_Events::TAXONOMY . '["\']/', $html );
		$this->assertStringContainsString( 'All Events', $html );
		$this->assertMatchesRegularExpression( '/value=["\']' . $chosen->slug . '["\']\s+selected/', $html );
	}
}
