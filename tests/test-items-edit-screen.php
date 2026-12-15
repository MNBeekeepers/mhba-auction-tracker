<?php
/**
 * Saving an Item from its edit screen (post.php): the Item details box.
 * Goes through edit_post(), which post.php calls with the submitted form.
 * All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

require_once ABSPATH . 'wp-admin/includes/post.php';
require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
require_once ABSPATH . 'wp-admin/includes/template.php';

class Test_MHBA_Auction_Items_Edit_Screen extends WP_UnitTestCase {

	private int $item_id;
	private int $donor_id;
	private int $current_event;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		$this->current_event = self::factory()->term->create(
			array(
				'taxonomy' => MHBA_Auction_Events::TAXONOMY,
				'name'     => '2027 Banquet',
			)
		);
		$this->donor_id      = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
			)
		);
		// A new Item, as post-new.php creates it before the form is submitted.
		$this->item_id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_status' => 'auto-draft',
			)
		);
	}

	public function tear_down() {
		$_POST = array();
		remove_all_filters( 'redirect_post_location' );
		parent::tear_down();
	}

	/**
	 * Submit the edit form for the Item, as post.php does.
	 *
	 * @param array<string, string> $fields Item details box fields.
	 * @param bool                  $nonce  Whether the Item details nonce is included.
	 */
	private function submit_edit_form( array $fields, bool $nonce = true ): void {
		$_POST = array_merge(
			array(
				'post_ID'     => (string) $this->item_id,
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_title'  => 'Jar of honey',
				'post_status' => 'publish',
			),
			$nonce ? array( MHBA_Auction_Items_Admin::NONCE_FIELD => wp_create_nonce( MHBA_Auction_Items_Admin::NONCE_ACTION ) ) : array(),
			$fields
		);
		edit_post();
	}

	/**
	 * @return array<string, string> A valid Item details box submission.
	 */
	private function valid_fields(): array {
		return array(
			MHBA_Auction_Items::DONOR           => (string) $this->donor_id,
			MHBA_Auction_Items::QUANTITY        => '6',
			MHBA_Auction_Items::ESTIMATED_VALUE => '120.50',
			MHBA_Auction_Items::STATUS          => 'received',
			MHBA_Auction_Items::LOCATION        => "At Pat's house",
		);
	}

	private function meta( string $key ): string {
		return (string) get_post_meta( $this->item_id, $key, true );
	}

	public function test_manager_saves_an_items_details_and_it_is_numbered_in_the_current_event() {
		$this->submit_edit_form( $this->valid_fields() );

		$this->assertSame( (string) $this->donor_id, $this->meta( MHBA_Auction_Items::DONOR ) );
		$this->assertSame( '6', $this->meta( MHBA_Auction_Items::QUANTITY ) );
		$this->assertSame( '120.5', $this->meta( MHBA_Auction_Items::ESTIMATED_VALUE ) );
		$this->assertSame( 'received', $this->meta( MHBA_Auction_Items::STATUS ) );
		$this->assertSame( "At Pat's house", $this->meta( MHBA_Auction_Items::LOCATION ) );
		$this->assertSame( $this->current_event, MHBA_Auction_Items::event_id( $this->item_id ) );
		$this->assertSame( '1', $this->meta( MHBA_Auction_Items::NUMBER ) );
	}

	public function test_manager_can_choose_the_event() {
		$other = self::factory()->term->create(
			array(
				'taxonomy' => MHBA_Auction_Events::TAXONOMY,
				'name'     => '2028 Banquet',
			)
		);

		$this->submit_edit_form( $this->valid_fields() + array( MHBA_Auction_Items_Admin::EVENT_FIELD => (string) $other ) );

		$this->assertSame( $other, MHBA_Auction_Items::event_id( $this->item_id ) );
	}

	public function test_invalid_details_are_not_saved_and_the_rest_are() {
		$fields                                        = $this->valid_fields();
		$fields[ MHBA_Auction_Items::QUANTITY ]        = '0';
		$fields[ MHBA_Auction_Items::ESTIMATED_VALUE ] = '-5';

		$this->submit_edit_form( $fields );

		$this->assertSame( '1', $this->meta( MHBA_Auction_Items::QUANTITY ) );
		$this->assertSame( '0', $this->meta( MHBA_Auction_Items::ESTIMATED_VALUE ) );
		$this->assertSame( 'received', $this->meta( MHBA_Auction_Items::STATUS ) );
		// post.php redirects through this filter; the flag drives the notice.
		$redirect = apply_filters( 'redirect_post_location', 'post.php', $this->item_id );
		$this->assertStringContainsString( MHBA_Auction_Items_Admin::INVALID_ARG . '=', $redirect );
	}

	public function test_a_blank_description_keeps_the_old_one_saves_the_rest_and_is_named_in_the_notice() {
		$this->submit_edit_form( array( 'post_title' => 'Brød & Honning' ) + $this->valid_fields() );

		$this->submit_edit_form(
			array(
				'post_title'                 => ' ',
				MHBA_Auction_Items::QUANTITY => '3',
			) + $this->valid_fields()
		);

		$this->assertSame( 'Brød & Honning', get_post( $this->item_id )->post_title );
		$this->assertSame( '3', $this->meta( MHBA_Auction_Items::QUANTITY ) );
		$this->assertStringContainsString( 'saved: Description.', $this->notice_after_redirect() );
	}

	public function test_a_new_item_with_a_blank_description_is_not_added_to_the_catalogue_until_it_has_one() {
		$this->submit_edit_form( array( 'post_title' => '' ) + $this->valid_fields() );

		$this->assertSame( 'auto-draft', get_post_status( $this->item_id ) );
		$this->assertSame( '0', $this->meta( MHBA_Auction_Items::NUMBER ) );
		$this->assertStringContainsString( 'saved: Description.', $this->notice_after_redirect() );
		// Core would say "Item saved." beside it.
		$this->assertStringNotContainsString( 'message=', apply_filters( 'redirect_post_location', 'post.php?message=6' ) );

		$this->submit_edit_form( $this->valid_fields() );

		$this->assertSame( 'publish', get_post_status( $this->item_id ) );
		$this->assertSame( 'Jar of honey', get_post( $this->item_id )->post_title );
		$this->assertSame( '1', $this->meta( MHBA_Auction_Items::NUMBER ) );
	}

	/**
	 * The notice on the screen post.php redirects to after a save.
	 */
	private function notice_after_redirect(): string {
		$query = wp_parse_args( wp_parse_url( apply_filters( 'redirect_post_location', 'post.php' ), PHP_URL_QUERY ) );
		$_GET[ MHBA_Auction_Items_Admin::INVALID_ARG ] = $query[ MHBA_Auction_Items_Admin::INVALID_ARG ] ?? '';
		set_current_screen( 'edit-' . MHBA_Auction_Items::POST_TYPE );
		ob_start();
		MHBA_Auction_Items_Admin::invalid_details_notice();
		unset( $_GET[ MHBA_Auction_Items_Admin::INVALID_ARG ] );
		return (string) ob_get_clean();
	}

	public function test_an_event_that_does_not_exist_is_not_saved_and_is_named_in_the_notice() {
		$this->submit_edit_form( $this->valid_fields() + array( MHBA_Auction_Items_Admin::EVENT_FIELD => '999999' ) );

		$this->assertSame( $this->current_event, MHBA_Auction_Items::event_id( $this->item_id ) );
		$this->assertStringContainsString( 'saved: Event.', $this->notice_after_redirect() );
	}

	public function test_an_item_saved_with_no_donor_gets_the_anonymous_donor() {
		$this->submit_edit_form( array( MHBA_Auction_Items::DONOR => '' ) + $this->valid_fields() );
		$this->submit_edit_form( array( MHBA_Auction_Items::DONOR => '' ) + $this->valid_fields() );

		$this->assertSame( (string) MHBA_Auction_Donors::anonymous()->ID, $this->meta( MHBA_Auction_Items::DONOR ) );
		$this->assertStringNotContainsString( MHBA_Auction_Items_Admin::INVALID_ARG, apply_filters( 'redirect_post_location', 'post.php' ) );
	}

	public function test_a_trashed_donor_is_not_saved_and_is_flagged() {
		$this->submit_edit_form( $this->valid_fields() );
		$trashed = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_status' => 'trash',
			)
		);

		$this->submit_edit_form( array( MHBA_Auction_Items::DONOR => (string) $trashed ) + $this->valid_fields() );

		$this->assertSame( (string) $this->donor_id, $this->meta( MHBA_Auction_Items::DONOR ) );
		$this->assertStringContainsString( MHBA_Auction_Items_Admin::INVALID_ARG . '=' . MHBA_Auction_Items::DONOR, apply_filters( 'redirect_post_location', 'post.php' ) );
	}

	public function test_the_empty_donor_choice_reads_anonymous() {
		$this->assertStringContainsString( '<option value="">— Anonymous —</option>', $this->details_box() );
	}

	public function test_nothing_is_saved_without_the_nonce() {
		$this->submit_edit_form( $this->valid_fields(), false );

		$this->assertSame( '', $this->meta( MHBA_Auction_Items::LOCATION ) );
		// The Item itself is saved, with no Donor from the form: it gets the Anonymous Donor.
		$this->assertSame( (string) MHBA_Auction_Donors::anonymous()->ID, $this->meta( MHBA_Auction_Items::DONOR ) );
	}

	public function test_a_hand_typed_number_is_ignored() {
		$this->submit_edit_form( $this->valid_fields() + array( MHBA_Auction_Items::NUMBER => '42' ) );

		$this->assertSame( '1', $this->meta( MHBA_Auction_Items::NUMBER ) );
	}

	public function test_the_details_box_shows_the_item_number_but_no_field_to_change_it() {
		$this->submit_edit_form( $this->valid_fields() );

		ob_start();
		MHBA_Auction_Items_Admin::render_meta_box( get_post( $this->item_id ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Item number', $html );
		$this->assertMatchesRegularExpression( '/<strong>1<\/strong>/', $html );
		$this->assertStringNotContainsString( 'name="' . MHBA_Auction_Items::NUMBER . '"', $html );
		$this->assertStringContainsString( 'Example Apiary', $html );
	}

	/**
	 * Another Item, saved in an Event, and its Package of one.
	 */
	private function package_in( int $event_id, string $description = 'Smoker' ): int {
		$item = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_title'  => $description,
				'post_status' => 'publish',
				'tax_input'   => array( MHBA_Auction_Events::TAXONOMY => array( $event_id ) ),
				'meta_input'  => array( MHBA_Auction_Items::DONOR => $this->donor_id ),
			)
		);
		return MHBA_Auction_Packages::package_id( $item );
	}

	private function details_box(): string {
		ob_start();
		MHBA_Auction_Items_Admin::render_meta_box( get_post( $this->item_id ) );
		return (string) ob_get_clean();
	}

	public function test_the_details_box_offers_the_packages_in_the_items_event_to_move_it_into() {
		$basket = $this->package_in( $this->current_event, 'Brød & Honning basket' );
		$this->submit_edit_form( $this->valid_fields() );
		$own   = MHBA_Auction_Packages::package_id( $this->item_id );
		$other = $this->package_in(
			self::factory()->term->create(
				array(
					'taxonomy' => MHBA_Auction_Events::TAXONOMY,
					'name'     => '2028 Banquet',
				)
			),
			'Hive tool'
		);

		$html = $this->details_box();

		$this->assertStringContainsString( 'name="' . MHBA_Auction_Items::PACKAGE . '"', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $own . '" selected=\'selected\'>P2 · Jar of honey<\/option>/', $html );
		$this->assertStringContainsString( '<option value="' . $basket . '">P1 · Brød &amp; Honning basket</option>', $html );
		$this->assertStringContainsString( '<option value="0">', $html, 'No way to leave for a Package of its own.' );
		$this->assertStringNotContainsString( 'value="' . $other . '"', $html, 'A Package in another Event is offered.' );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*post=' . $own . '[^"]*">/', $html );
	}

	public function test_manager_moves_the_item_into_another_package_in_its_event() {
		$basket = $this->package_in( $this->current_event );
		$this->submit_edit_form( $this->valid_fields() );
		$left = MHBA_Auction_Packages::package_id( $this->item_id );

		$this->submit_edit_form( array_merge( $this->valid_fields(), array( MHBA_Auction_Items::PACKAGE => (string) $basket ) ) );

		$this->assertSame( $basket, MHBA_Auction_Packages::package_id( $this->item_id ) );
		$this->assertNull( get_post( $left ) );
	}

	public function test_a_package_in_another_event_is_not_saved_and_the_rest_is() {
		$other = $this->package_in(
			self::factory()->term->create(
				array(
					'taxonomy' => MHBA_Auction_Events::TAXONOMY,
					'name'     => '2028 Banquet',
				)
			)
		);
		$this->submit_edit_form( $this->valid_fields() );
		$own = MHBA_Auction_Packages::package_id( $this->item_id );

		$this->submit_edit_form(
			array_merge(
				$this->valid_fields(),
				array(
					MHBA_Auction_Items::PACKAGE  => (string) $other,
					MHBA_Auction_Items::LOCATION => 'At the hall',
				)
			)
		);

		$this->assertSame( $own, MHBA_Auction_Packages::package_id( $this->item_id ) );
		$this->assertSame( 'At the hall', $this->meta( MHBA_Auction_Items::LOCATION ) );
		$this->assertStringContainsString( MHBA_Auction_Items_Admin::INVALID_ARG . '=' . MHBA_Auction_Items::PACKAGE, apply_filters( 'redirect_post_location', 'post.php' ) );
	}

	public function test_an_item_can_have_a_photo() {
		$photo = self::factory()->attachment->create_object( 'mittens.jpg', $this->item_id, array( 'post_mime_type' => 'image/jpeg' ) );

		$this->submit_edit_form( $this->valid_fields() + array( '_thumbnail_id' => (string) $photo ) );

		$this->assertSame( $photo, get_post_thumbnail_id( $this->item_id ) );
		$this->assertTrue( current_theme_supports( 'post-thumbnails', MHBA_Auction_Items::POST_TYPE ) );
	}

	public function test_photos_are_offered_on_a_theme_with_thumbnails_only_for_some_post_types_without_dropping_them() {
		$before = get_theme_support( 'post-thumbnails' );
		remove_theme_support( 'post-thumbnails' );
		add_theme_support( 'post-thumbnails', array( 'post' ) );

		MHBA_Auction_Items::support_photos();

		$this->assertTrue( current_theme_supports( 'post-thumbnails', MHBA_Auction_Items::POST_TYPE ) );
		$this->assertTrue( current_theme_supports( 'post-thumbnails', 'post' ) );
		$this->assertFalse( current_theme_supports( 'post-thumbnails', 'page' ) );
		remove_theme_support( 'post-thumbnails' );
		if ( $before ) {
			add_theme_support( 'post-thumbnails', ...( true === $before ? array() : $before ) );
		}
	}

	/**
	 * The Event select in the Item details box is the only way to choose an
	 * Event: core's Events tag box would let an Item be put in several.
	 */
	public function test_the_edit_screen_offers_one_way_to_choose_the_event() {
		global $wp_meta_boxes;
		set_current_screen( MHBA_Auction_Items::POST_TYPE );

		register_and_do_post_meta_boxes( get_post( $this->item_id ) );

		$boxes = array();
		foreach ( $wp_meta_boxes[ MHBA_Auction_Items::POST_TYPE ] ?? array() as $by_priority ) {
			foreach ( $by_priority as $by_id ) {
				$boxes = array_merge( $boxes, array_keys( array_filter( (array) $by_id ) ) );
			}
		}
		$this->assertContains( 'mhba_auction_item_details', $boxes );
		$this->assertNotContains( 'tagsdiv-' . MHBA_Auction_Events::TAXONOMY, $boxes );
		set_current_screen( 'front' );
	}
}
