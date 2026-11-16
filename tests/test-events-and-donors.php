<?php
/**
 * Events (taxonomy + current-Event setting) and Donors (post type).
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Events_And_Donors extends WP_UnitTestCase {

	/** A non-ASCII name that must survive the latin1 production database. */
	private const NORDIC_NAME = 'Brød & Honning — Ærø';

	private int $manager;
	private int $volunteer;

	public function set_up(): void {
		parent::set_up();
		MHBA_Auction_Installer::install();
		// The test library unregisters plugin post types, taxonomies and meta
		// after every test, so register them again and rebuild REST routes.
		MHBA_Auction_Event::register();
		MHBA_Auction_Donor::register();
		$GLOBALS['wp_rest_server'] = null;
		$this->manager   = self::factory()->user->create( array( 'role' => 'mhba_auction_manager' ) );
		$this->volunteer = self::factory()->user->create( array( 'role' => 'mhba_auction_volunteer' ) );
	}

	public function tear_down(): void {
		_unregister_post_type( 'mhba_test_item' );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	private function create_donor( array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'mhba_auction_donor',
				'post_title'  => 'Test Apiary',
				'post_status' => 'publish',
				'meta_input'  => $meta,
			)
		);
	}

	private function create_event( string $year ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => 'mhba_auction_event',
				'name'     => $year,
			)
		);
	}

	private function rest( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/mhba-auction/v1/' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	// Registration.

	public function test_event_is_a_non_public_taxonomy_in_rest(): void {
		$tax = get_taxonomy( 'mhba_auction_event' );

		$this->assertInstanceOf( WP_Taxonomy::class, $tax );
		$this->assertFalse( $tax->public );
		$this->assertTrue( $tax->show_in_rest );
		$this->assertSame( 'mhba_auction_manage', $tax->cap->manage_terms );
		$this->assertSame( 'mhba_auction_manage', $tax->cap->assign_terms );
	}

	public function test_donor_is_a_non_public_post_type_without_events(): void {
		$type = get_post_type_object( 'mhba_auction_donor' );

		$this->assertInstanceOf( WP_Post_Type::class, $type );
		$this->assertFalse( $type->public );
		$this->assertFalse( $type->publicly_queryable );
		$this->assertTrue( $type->show_in_rest );
		$this->assertNotContains( 'mhba_auction_event', get_object_taxonomies( 'mhba_auction_donor' ) );
	}

	// Creating records.

	public function test_create_event_and_donor_with_all_fields(): void {
		$event = $this->create_event( '2027' );
		$donor = $this->create_donor(
			array(
				'_mhba_auction_organisation'   => 'Example Honey Co',
				'_mhba_auction_contact_person' => 'Pat Example',
				'_mhba_auction_email'          => 'pat@example.com',
				'_mhba_auction_phone'          => '555-0100',
				'_mhba_auction_address'        => "1 Hive Lane\nAnytown MN",
				'_mhba_auction_notes'          => 'Prefers email.',
			)
		);

		$this->assertSame( '2027', get_term( $event )->name );
		$this->assertSame( 'Example Honey Co', get_post_meta( $donor, '_mhba_auction_organisation', true ) );
		$this->assertSame( "1 Hive Lane\nAnytown MN", get_post_meta( $donor, '_mhba_auction_address', true ) );
		$this->assertSame( array(), wp_get_object_terms( $donor, 'mhba_auction_event' ) );
	}

	public function test_donor_fields_are_sanitized(): void {
		$donor = $this->create_donor(
			array(
				'_mhba_auction_email'        => 'not an email<script>',
				'_mhba_auction_organisation' => '<b>Bold</b> Bees',
			)
		);

		$this->assertSame( '', get_post_meta( $donor, '_mhba_auction_email', true ) );
		$this->assertSame( 'Bold Bees', get_post_meta( $donor, '_mhba_auction_organisation', true ) );
	}

	public function test_non_ascii_donor_round_trips_for_a_manager(): void {
		wp_set_current_user( $this->manager );

		$donor = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'mhba_auction_donor',
					'post_title'  => self::NORDIC_NAME,
					'post_status' => 'publish',
					'meta_input'  => array( '_mhba_auction_organisation' => self::NORDIC_NAME ),
				)
			)
		);

		clean_post_cache( $donor );
		$this->assertSame( self::NORDIC_NAME, get_post( $donor )->post_title );
		$this->assertSame( self::NORDIC_NAME, get_post_meta( $donor, '_mhba_auction_organisation', true ) );
	}

	public function test_non_ascii_donor_round_trips_through_rest(): void {
		wp_set_current_user( $this->manager );

		$created = $this->rest(
			'POST',
			'donors',
			array(
				'title'  => self::NORDIC_NAME,
				'status' => 'publish',
				'meta'   => array( '_mhba_auction_organisation' => self::NORDIC_NAME ),
			)
		);
		$this->assertSame( 201, $created->get_status() );

		$read = $this->rest( 'GET', 'donors/' . $created->get_data()['id'], array( 'context' => 'edit' ) )->get_data();
		$this->assertSame( self::NORDIC_NAME, $read['title']['raw'] );
		$this->assertSame( self::NORDIC_NAME, $read['meta']['_mhba_auction_organisation'] );
	}

	public function test_percent_sequences_survive_sanitizing(): void {
		wp_set_current_user( $this->manager );

		$donor = wp_insert_post(
			array(
				'post_type'  => 'mhba_auction_donor',
				'post_title' => 'Bee%20Co',
				'meta_input' => array( '_mhba_auction_organisation' => '100%AB Farm' ),
			)
		);

		$this->assertSame( 'Bee%20Co', get_post( $donor )->post_title );
		$this->assertSame( '100%AB Farm', get_post_meta( $donor, '_mhba_auction_organisation', true ) );
	}

	public function test_multiline_fields_keep_line_breaks_and_strip_tags(): void {
		$donor = $this->create_donor( array( '_mhba_auction_address' => "  1 Hive Lane <b>x</b> \r\n Anytown MN  " ) );

		$this->assertSame( "1 Hive Lane x\nAnytown MN", get_post_meta( $donor, '_mhba_auction_address', true ) );
	}

	public function test_list_column_links_email_and_escapes_values(): void {
		$donor = $this->create_donor(
			array(
				'_mhba_auction_email'        => 'pat@example.com',
				'_mhba_auction_organisation' => 'A & B',
			)
		);

		$this->assertSame( '<a href="mailto:pat@example.com">pat@example.com</a>', get_echo( array( MHBA_Auction_Donor::class, 'render_list_column' ), array( '_mhba_auction_email', $donor ) ) );
		$this->assertSame( 'A &amp; B', get_echo( array( MHBA_Auction_Donor::class, 'render_list_column' ), array( '_mhba_auction_organisation', $donor ) ) );
		$this->assertSame( '', get_echo( array( MHBA_Auction_Donor::class, 'render_list_column' ), array( '_mhba_auction_notes', $donor ) ) );
	}

	public function test_donor_title_has_tags_stripped(): void {
		wp_set_current_user( $this->manager );

		$donor = wp_insert_post(
			array(
				'post_type'  => 'mhba_auction_donor',
				'post_title' => 'Hive <script>alert(1)</script>Co',
			)
		);

		$this->assertSame( 'Hive Co', get_post( $donor )->post_title );
	}

	// Permissions.

	public function test_manager_can_edit_donor_and_volunteer_cannot(): void {
		$donor = $this->create_donor();

		$this->assertTrue( user_can( $this->manager, 'edit_post', $donor ) );
		$this->assertTrue( user_can( $this->manager, 'delete_post', $donor ) );
		$this->assertFalse( user_can( $this->volunteer, 'edit_post', $donor ) );
		$this->assertFalse( user_can( $this->volunteer, 'delete_post', $donor ) );
		$this->assertFalse( user_can( $this->volunteer, get_post_type_object( 'mhba_auction_donor' )->cap->create_posts ) );
	}

	public function test_volunteer_cannot_manage_events(): void {
		$tax = get_taxonomy( 'mhba_auction_event' );

		$this->assertTrue( user_can( $this->manager, $tax->cap->edit_terms ) );
		$this->assertFalse( user_can( $this->volunteer, $tax->cap->edit_terms ) );
	}

	public function test_rest_donors_require_manage_to_read(): void {
		$donor = $this->create_donor( array( '_mhba_auction_email' => 'pat@example.com' ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', 'donors' )->get_status() );
		$this->assertSame( 401, $this->rest( 'GET', "donors/$donor" )->get_status() );

		wp_set_current_user( $this->volunteer );
		$this->assertSame( 403, $this->rest( 'GET', 'donors' )->get_status() );
		$this->assertSame( 403, $this->rest( 'GET', "donors/$donor" )->get_status() );

		wp_set_current_user( $this->manager );
		$response = $this->rest( 'GET', "donors/$donor" );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'pat@example.com', $response->get_data()['meta']['_mhba_auction_email'] );
	}

	public function test_rest_volunteer_cannot_create_or_update_donor(): void {
		$donor = $this->create_donor();
		wp_set_current_user( $this->volunteer );

		$this->assertSame( 403, $this->rest( 'POST', 'donors', array( 'title' => 'Nope' ) )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', "donors/$donor", array( 'title' => 'Nope' ) )->get_status() );
	}

	public function test_rest_events_require_manage(): void {
		$this->create_event( '2027' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', 'events' )->get_status() );

		wp_set_current_user( $this->volunteer );
		$this->assertSame( 403, $this->rest( 'GET', 'events' )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', 'events', array( 'name' => '2028' ) )->get_status() );

		wp_set_current_user( $this->manager );
		$this->assertSame( 200, $this->rest( 'GET', 'events' )->get_status() );
		$this->assertSame( 201, $this->rest( 'POST', 'events', array( 'name' => '2028' ) )->get_status() );
	}

	// Current Event.

	public function test_first_event_becomes_current(): void {
		delete_option( 'mhba_auction_current_event' );

		$first = $this->create_event( '2027' );
		$this->create_event( '2028' );

		$this->assertSame( $first, MHBA_Auction_Event::get_current()->term_id );
	}

	public function test_deleted_current_event_is_not_returned(): void {
		$event = $this->create_event( '2027' );
		update_option( 'mhba_auction_current_event', $event );

		wp_delete_term( $event, 'mhba_auction_event' );

		$this->assertNull( MHBA_Auction_Event::get_current() );
	}

	public function test_current_event_setting_rejects_unknown_terms(): void {
		$event = $this->create_event( '2027' );
		$tag   = self::factory()->term->create( array( 'taxonomy' => 'post_tag' ) );
		update_option( 'mhba_auction_current_event', $event );

		$this->assertSame( $event, MHBA_Auction_Event::sanitize_current( (string) $event ) );
		$this->assertSame( 0, MHBA_Auction_Event::sanitize_current( '' ) );
		$this->assertSame( $event, MHBA_Auction_Event::sanitize_current( $tag ), 'A non-Event term keeps the old value.' );
	}

	public function test_new_records_default_to_current_event(): void {
		register_post_type( 'mhba_test_item', array( 'taxonomies' => array( 'mhba_auction_event' ) ) );
		$this->create_event( '2027' );
		$current = $this->create_event( '2028' );
		update_option( 'mhba_auction_current_event', $current );

		$item = self::factory()->post->create( array( 'post_type' => 'mhba_test_item' ) );

		$this->assertSame( array( $current ), wp_get_object_terms( $item, 'mhba_auction_event', array( 'fields' => 'ids' ) ) );
	}

	public function test_explicit_event_is_kept(): void {
		wp_set_current_user( $this->manager ); // tax_input needs assign_terms.
		register_post_type( 'mhba_test_item', array( 'taxonomies' => array( 'mhba_auction_event' ) ) );
		$other   = $this->create_event( '2027' );
		$current = $this->create_event( '2028' );
		update_option( 'mhba_auction_current_event', $current );

		$item = self::factory()->post->create(
			array(
				'post_type' => 'mhba_test_item',
				'tax_input' => array( 'mhba_auction_event' => array( $other ) ),
			)
		);

		$this->assertSame( array( $other ), wp_get_object_terms( $item, 'mhba_auction_event', array( 'fields' => 'ids' ) ) );
	}

	// Search.

	public function test_donor_search_matches_name_organisation_and_email(): void {
		$by_name  = self::factory()->post->create(
			array(
				'post_type'  => 'mhba_auction_donor',
				'post_title' => 'Waxworks Farm',
			)
		);
		$by_org   = $this->create_donor( array( '_mhba_auction_organisation' => 'Waxworks Cooperative' ) );
		$by_email = $this->create_donor( array( '_mhba_auction_email' => 'hello@waxworks.example' ) );
		$this->create_donor( array( '_mhba_auction_organisation' => 'Unrelated' ) );

		$ids = ( new WP_Query(
			array(
				'post_type' => 'mhba_auction_donor',
				's'         => 'waxworks',
				'fields'    => 'ids',
			)
		) )->posts;

		$this->assertEqualsCanonicalizing( array( $by_name, $by_org, $by_email ), $ids );
	}

	public function test_donor_search_requires_every_word_to_match(): void {
		$match = $this->create_donor( array( '_mhba_auction_organisation' => 'Waxworks Cooperative' ) );
		$this->create_donor( array( '_mhba_auction_organisation' => 'Waxworks Farm' ) );

		$ids = ( new WP_Query(
			array(
				'post_type' => 'mhba_auction_donor',
				's'         => 'waxworks cooperative',
				'fields'    => 'ids',
			)
		) )->posts;

		$this->assertSame( array( $match ), $ids );
	}

	// Meta box.

	public function test_meta_box_saves_fields_with_valid_nonce(): void {
		wp_set_current_user( $this->manager );
		$donor = $this->create_donor();

		$_POST = wp_slash(
			array(
				'mhba_auction_donor_fields'  => wp_create_nonce( 'mhba_auction_donor_fields' ),
				'_mhba_auction_organisation' => self::NORDIC_NAME,
				'_mhba_auction_email'        => 'pat@example.com',
			)
		);
		MHBA_Auction_Donor::save_meta_box( $donor );
		$_POST = array();

		$this->assertSame( self::NORDIC_NAME, get_post_meta( $donor, '_mhba_auction_organisation', true ) );
		$this->assertSame( 'pat@example.com', get_post_meta( $donor, '_mhba_auction_email', true ) );
	}

	public function test_meta_box_ignores_bad_nonce_and_volunteers(): void {
		$donor = $this->create_donor( array( '_mhba_auction_organisation' => 'Original' ) );

		wp_set_current_user( $this->manager );
		$_POST = array(
			'mhba_auction_donor_fields'  => 'bad',
			'_mhba_auction_organisation' => 'Changed',
		);
		MHBA_Auction_Donor::save_meta_box( $donor );

		wp_set_current_user( $this->volunteer );
		$_POST['mhba_auction_donor_fields'] = wp_create_nonce( 'mhba_auction_donor_fields' );
		MHBA_Auction_Donor::save_meta_box( $donor );
		$_POST = array();

		$this->assertSame( 'Original', get_post_meta( $donor, '_mhba_auction_organisation', true ) );
	}
}
