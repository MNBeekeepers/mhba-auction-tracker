<?php
/**
 * The Package list (Auction → Packages, edit.php): its columns and the
 * Event filter. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

require_once ABSPATH . 'wp-admin/includes/post.php';

class Test_MHBA_Auction_Packages_List extends WP_UnitTestCase {

	private int $donor_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		// The list is in wp-admin, where the Event filter's query var exists.
		set_current_screen( 'edit-' . MHBA_Auction_Packages::POST_TYPE );
		MHBA_Auction_Events::register();
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		MHBA_Auction_Packages::register();
		$this->donor_id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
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

	/**
	 * Create an Item and return its Package's ID.
	 */
	private function create_package( string $description, WP_Term $event, int $quantity = 1, float $value = 1234.5 ): int {
		return MHBA_Auction_Packages::package_id( $this->create_item( $description, $event, $quantity, $value ) );
	}

	private function create_item( string $description, WP_Term $event, int $quantity = 1, float $value = 1234.5 ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_title'  => $description,
				'post_status' => 'publish',
				'tax_input'   => array( MHBA_Auction_Events::TAXONOMY => array( $event->term_id ) ),
				'meta_input'  => array(
					MHBA_Auction_Items::DONOR           => $this->donor_id,
					MHBA_Auction_Items::QUANTITY        => $quantity,
					MHBA_Auction_Items::ESTIMATED_VALUE => $value,
				),
			)
		);
	}

	private function cell( string $column, int $package_id ): string {
		ob_start();
		do_action( 'manage_' . MHBA_Auction_Packages::POST_TYPE . '_posts_custom_column', $column, $package_id );
		return (string) ob_get_clean();
	}

	public function test_the_list_shows_number_title_items_total_value_and_event() {
		$columns = apply_filters(
			'manage_' . MHBA_Auction_Packages::POST_TYPE . '_posts_columns',
			array(
				'cb'    => '<input type="checkbox" />',
				'title' => 'Title',
				'date'  => 'Date',
			)
		);

		$this->assertSame(
			array( 'cb', MHBA_Auction_Packages::NUMBER, 'title', 'mhba_auction_items', 'mhba_auction_total_value', 'mhba_auction_sold_in_parts', MHBA_Auction_Events::TAXONOMY ),
			array_keys( $columns )
		);
		$this->assertSame( 'Items', $columns['mhba_auction_items'] );
		$this->assertSame( 'Total estimated value', $columns['mhba_auction_total_value'] );
		$this->assertSame( 'Sold in parts', $columns['mhba_auction_sold_in_parts'] );
	}

	public function test_only_a_package_of_one_item_with_quantity_above_one_is_sold_in_parts() {
		$event = $this->create_event( '2027 Banquet' );

		$this->assertSame( 'Yes', $this->cell( 'mhba_auction_sold_in_parts', $this->create_package( 'Pair of mittens', $event, 6 ) ) );
		$this->assertSame( 'No', $this->cell( 'mhba_auction_sold_in_parts', $this->create_package( 'Smoker', $event, 1 ) ) );
	}

	public function test_the_packages_details_box_shows_its_total_and_whether_it_is_sold_in_parts() {
		$package_id = $this->create_package( 'Pair of mittens', $this->create_event( '2027 Banquet' ), 6, 60 );

		ob_start();
		MHBA_Auction_Packages_Admin::render_meta_box( get_post( $package_id ) );
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/Total estimated value<\/th><td>\$60\.00</', $html );
		$this->assertMatchesRegularExpression( '/Sold in parts<\/th><td>Yes</', $html );
	}

	public function test_the_total_and_sold_in_parts_follow_items_moving_in_and_out() {
		$event   = $this->create_event( '2027 Banquet' );
		$mittens = $this->create_package( 'Pair of mittens', $event, 6, 60 );
		$smoker  = $this->create_item( 'Smoker', $event, 1, 45.25 );
		$sold    = fn (): string => $this->cell( 'mhba_auction_sold_in_parts', $mittens );
		$total   = fn (): string => $this->cell( 'mhba_auction_total_value', $mittens );
		$move    = static function ( int $item_id, int $package_id ): void {
			update_post_meta( $item_id, MHBA_Auction_Items::PACKAGE, $package_id );
			wp_update_post( array( 'ID' => $item_id ) );
		};

		$move( $smoker, $mittens );
		$this->assertSame( 'No', $sold(), 'A Package of two Items sells whole.' );
		$this->assertSame( '$105.25', $total() );

		$move( $smoker, 0 );
		$this->assertSame( 'Yes', $sold() );
		$this->assertSame( '$60.00', $total() );
	}

	public function test_the_list_cells_show_the_packages_number_items_value_and_event() {
		$event = $this->create_event( '2027 Banquet' );
		$this->create_package( 'Jar of honey', $event );
		$package_id = $this->create_package( 'Brød & Honning basket', $event );

		$this->assertSame( 'P2', $this->cell( MHBA_Auction_Packages::NUMBER, $package_id ) );
		$items = $this->cell( 'mhba_auction_items', $package_id );
		$this->assertStringContainsString( '2', $items );
		$this->assertStringContainsString( 'Brød &amp; Honning basket', $items );
		$this->assertSame( '$1,234.50', $this->cell( 'mhba_auction_total_value', $package_id ) );
		$this->assertSame( '2027 Banquet', $this->cell( MHBA_Auction_Events::TAXONOMY, $package_id ) );
	}

	public function test_the_list_can_be_filtered_by_event() {
		$this_year = $this->create_event( '2027 Banquet' );
		$next_year = $this->create_event( '2028 Banquet' );
		$wanted    = $this->create_package( 'Jar of honey', $this_year );
		$this->create_package( 'Smoker', $next_year );

		$_GET = array(
			'post_type'                   => MHBA_Auction_Packages::POST_TYPE,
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
		do_action( 'restrict_manage_posts', MHBA_Auction_Packages::POST_TYPE, 'top' );
		$html = (string) ob_get_clean();

		// Core's dropdown quotes attributes either way.
		$this->assertMatchesRegularExpression( '/name=["\']' . MHBA_Auction_Events::TAXONOMY . '["\']/', $html );
		$this->assertMatchesRegularExpression( '/value=["\']' . $chosen->slug . '["\']\s+selected/', $html );
	}

	/**
	 * Submits the edit screen as post.php does.
	 */
	private function submit_title( int $package_id, string $title ): void {
		$_POST = array(
			'post_ID'     => (string) $package_id,
			'post_type'   => MHBA_Auction_Packages::POST_TYPE,
			'post_title'  => wp_slash( $title ),
			'post_status' => 'publish',
		);
		edit_post();
		$_POST = array();
	}

	/**
	 * The notice on the screen post.php redirects to after a save.
	 */
	private function notice_after_redirect(): string {
		wp_parse_str( (string) wp_parse_url( apply_filters( 'redirect_post_location', 'post.php?message=1' ), PHP_URL_QUERY ), $_GET );
		set_current_screen( 'edit-' . MHBA_Auction_Packages::POST_TYPE );
		ob_start();
		MHBA_Auction_Packages_Admin::blank_title_notice();
		$_GET = array();
		return (string) ob_get_clean();
	}

	public function test_the_edit_screen_keeps_the_old_title_when_the_new_one_is_blank_and_says_so() {
		$package_id = $this->create_package( 'Jar of honey', $this->create_event( '2027 Banquet' ) );

		$this->submit_title( $package_id, 'Brød & Honning kit' );
		$this->assertSame( 'Brød & Honning kit', get_post( $package_id )->post_title );
		$this->assertSame( '', $this->notice_after_redirect() );

		$this->submit_title( $package_id, ' ' );
		$this->assertSame( 'Brød & Honning kit', get_post( $package_id )->post_title );
		$this->assertStringContainsString( 'Please give the Package a title.', $this->notice_after_redirect() );
	}
}
