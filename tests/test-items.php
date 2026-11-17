<?php
/**
 * Items: fields, numbering, the Package of one, REST and the edit screen.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Items extends WP_UnitTestCase {

	/** A non-ASCII text that must survive the latin1 production database. */
	private const NORDIC = 'Brød & Honning — Ærø';

	private int $manager;
	private int $volunteer;
	private int $event;
	private int $donor;

	public function set_up(): void {
		parent::set_up();
		MHBA_Auction_Installer::install();
		// The test library unregisters plugin post types, taxonomies and meta
		// after every test, so register them again and rebuild REST routes.
		MHBA_Auction_Event::register();
		MHBA_Auction_Item::register();
		MHBA_Auction_Donor::register();
		MHBA_Auction_Package::register();
		$GLOBALS['wp_rest_server'] = null;

		$this->manager   = self::factory()->user->create( array( 'role' => 'mhba_auction_manager' ) );
		$this->volunteer = self::factory()->user->create( array( 'role' => 'mhba_auction_volunteer' ) );
		delete_option( 'mhba_auction_current_event' );
		$this->event = $this->create_event( '2027' ); // Becomes current.
		$this->donor = self::factory()->post->create(
			array(
				'post_type'  => 'mhba_auction_donor',
				'post_title' => 'Test Apiary',
			)
		);
	}

	public function tear_down(): void {
		$_POST                     = array();
		$GLOBALS['wp_rest_server'] = null;
		remove_all_filters( 'mhba_auction_sequence_lock_timeout' );
		parent::tear_down();
	}

	private function create_event( string $year ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => 'mhba_auction_event',
				'name'     => $year,
			)
		);
	}

	/**
	 * Create an Item the way an import or MCP ability would: one
	 * wp_insert_post() call, as a manager, with the Event in tax_input.
	 *
	 * @param array $args Post args; 'event' picks the Event.
	 */
	private function create_item( array $args = array() ): int {
		$event = $args['event'] ?? $this->event;
		unset( $args['event'] );

		$user = get_current_user_id();
		wp_set_current_user( $this->manager ); // tax_input needs assign_terms.
		$item = wp_insert_post(
			wp_slash(
				array_merge(
					array(
						'post_type'   => 'mhba_auction_item',
						'post_status' => 'publish',
						'post_title'  => 'Honey basket',
						'tax_input'   => array( 'mhba_auction_event' => array( $event ) ),
						'meta_input'  => array( '_mhba_auction_donor_id' => $this->donor ),
					),
					$args
				)
			),
			true
		);
		wp_set_current_user( $user );
		$this->assertIsInt( $item );

		return $item;
	}

	private function rest( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/mhba-auction/v1/' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function package_number( int $item ): string {
		return (string) MHBA_Auction_Package::get_label( MHBA_Auction_Item::get_package_id( $item ) );
	}

	// Registration and permissions.

	public function test_item_and_package_are_non_public_post_types_in_events(): void {
		foreach ( array( 'mhba_auction_item', 'mhba_auction_package' ) as $type ) {
			$object = get_post_type_object( $type );
			$this->assertInstanceOf( WP_Post_Type::class, $object );
			$this->assertFalse( $object->public );
			$this->assertTrue( $object->show_in_rest );
			$this->assertContains( 'mhba_auction_event', get_object_taxonomies( $type ) );
		}
		$this->assertTrue( post_type_supports( 'mhba_auction_item', 'thumbnail' ) );
	}

	public function test_manager_can_edit_items_and_volunteer_cannot(): void {
		$item = $this->create_item();

		$this->assertTrue( user_can( $this->manager, 'edit_post', $item ) );
		$this->assertTrue( user_can( $this->manager, get_post_type_object( 'mhba_auction_item' )->cap->create_posts ) );
		$this->assertFalse( user_can( $this->volunteer, 'edit_post', $item ) );
		$this->assertFalse( user_can( $this->volunteer, get_post_type_object( 'mhba_auction_item' )->cap->create_posts ) );
	}

	public function test_packages_cannot_be_created_by_hand(): void {
		$this->assertFalse( user_can( $this->manager, get_post_type_object( 'mhba_auction_package' )->cap->create_posts ) );

		wp_set_current_user( $this->manager );
		$this->assertSame( 403, $this->rest( 'POST', 'packages', array( 'title' => 'Nope' ) )->get_status() );
	}

	public function test_rest_items_require_manage(): void {
		$item = $this->create_item();

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', 'items' )->get_status() );
		$this->assertSame( 401, $this->rest( 'GET', 'packages' )->get_status() );

		wp_set_current_user( $this->volunteer );
		$this->assertSame( 403, $this->rest( 'GET', "items/$item" )->get_status() );
		$this->assertSame(
			403,
			$this->rest(
				'POST',
				'items',
				array(
					'title' => 'Nope',
					'meta'  => array( '_mhba_auction_donor_id' => $this->donor ),
				)
			)->get_status()
		);
	}

	// Numbering and the Package of one.

	public function test_items_are_numbered_per_event_with_a_package_of_one_each(): void {
		$first  = $this->create_item( array( 'post_title' => 'Honey basket' ) );
		$second = $this->create_item( array( 'post_title' => 'Smoker' ) );

		$this->assertSame( 1, MHBA_Auction_Item::get_number( $first ) );
		$this->assertSame( 2, MHBA_Auction_Item::get_number( $second ) );
		$this->assertSame( 'P1', $this->package_number( $first ) );
		$this->assertSame( 'P2', $this->package_number( $second ) );

		$package = get_post( MHBA_Auction_Item::get_package_id( $first ) );
		$this->assertSame( 'mhba_auction_package', $package->post_type );
		$this->assertSame( 'Honey basket', $package->post_title );
		$this->assertSame( $this->event, MHBA_Auction_Event::get_post_event_id( $package ) );

		$next_year = $this->create_event( '2028' );
		$third     = $this->create_item( array( 'event' => $next_year ) );
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $third ) );
		$this->assertSame( 'P1', $this->package_number( $third ) );
		$this->assertSame( $next_year, MHBA_Auction_Event::get_post_event_id( MHBA_Auction_Item::get_package_id( $third ) ) );
	}

	public function test_numbers_are_not_reused_after_deleting_an_item(): void {
		$this->create_item();
		$second  = $this->create_item();
		$package = MHBA_Auction_Item::get_package_id( $second );

		wp_delete_post( $second, true );
		$third = $this->create_item();

		$this->assertNull( get_post( $package ), 'The emptied Package of one is deleted with its Item.' );
		$this->assertSame( 3, MHBA_Auction_Item::get_number( $third ) );
		$this->assertSame( 'P3', $this->package_number( $third ) );
	}

	public function test_auto_drafts_are_not_numbered_until_saved(): void {
		$item = $this->create_item( array( 'post_status' => 'auto-draft' ) );
		$this->assertSame( 0, MHBA_Auction_Item::get_number( $item ) );

		wp_update_post(
			array(
				'ID'          => $item,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ) );
	}

	public function test_saving_again_keeps_the_number_and_package(): void {
		$item    = $this->create_item();
		$package = MHBA_Auction_Item::get_package_id( $item );

		wp_update_post(
			array(
				'ID'         => $item,
				'post_title' => 'Renamed',
			)
		);

		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ) );
		$this->assertSame( $package, MHBA_Auction_Item::get_package_id( $item ) );
		$this->assertSame( 1, MHBA_Auction_Sequence::last( $this->event, MHBA_Auction_Sequence::PACKAGE ) );
		$this->assertSame( 'Renamed', get_post( $package )->post_title, 'A Package of one follows its Item\'s title.' );
	}

	public function test_numbers_and_fixed_event_cannot_be_changed_or_deleted(): void {
		$item    = $this->create_item();
		$package = MHBA_Auction_Item::get_package_id( $item );

		$this->assertFalse( update_post_meta( $item, '_mhba_auction_item_number', 99 ) );
		$this->assertFalse( delete_post_meta( $item, '_mhba_auction_item_number' ) );
		$this->assertFalse( update_post_meta( $package, '_mhba_auction_package_number', 99 ) );
		$this->assertFalse( delete_post_meta( $package, '_mhba_auction_package_number' ) );
		$this->assertFalse( delete_post_meta( $item, '_mhba_auction_event_id' ) );
		$this->assertFalse( delete_post_meta( $item, '_mhba_auction_package_id' ) );
		$this->assertFalse( delete_metadata( 'post', 0, '_mhba_auction_item_number', '', true ) );

		wp_update_post( array( 'ID' => $item ) );
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ), 'Not renumbered.' );
		$this->assertSame( 'P1', $this->package_number( $item ) );
		$this->assertSame( 1, MHBA_Auction_Sequence::last( $this->event, MHBA_Auction_Sequence::ITEM ) );
	}

	public function test_item_package_must_be_a_package_in_the_same_event(): void {
		$item      = $this->create_item();
		$other     = $this->create_item( array( 'event' => $this->create_event( '2028' ) ) );
		$donor_ref = $this->donor;

		$this->assertFalse( update_post_meta( $item, '_mhba_auction_package_id', MHBA_Auction_Item::get_package_id( $other ) ) );
		$this->assertFalse( update_post_meta( $item, '_mhba_auction_package_id', $donor_ref ) );
		$this->assertSame( 'P1', $this->package_number( $item ) );
	}

	public function test_numbering_waits_for_a_concurrent_save(): void {
		// Hold this Event's numbering lock from a second connection, as a
		// simultaneous save in another request would.
		global $wpdb;
		$other = mysqli_init();
		$other->real_connect( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
		$name = 'mhba_auction_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 16 ) . '_event_' . $this->event;
		$other->query( "SELECT GET_LOCK('" . $other->real_escape_string( $name ) . "', 0)" );
		add_filter( 'mhba_auction_sequence_lock_timeout', '__return_zero' );

		$item   = $this->create_item();
		$result = MHBA_Auction_Item::assign_numbers( get_post( $item ) );
		$other->close(); // Releases the lock.

		$this->assertWPError( $result );
		$this->assertSame( 'mhba_auction_sequence_busy', $result->get_error_code() );
		$this->assertSame( 0, MHBA_Auction_Item::get_number( $item ) );
		$this->assertSame( 0, MHBA_Auction_Sequence::last( $this->event, MHBA_Auction_Sequence::ITEM ), 'No number was issued.' );

		$this->assertTrue( MHBA_Auction_Item::assign_numbers( get_post( $item ) ) );
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ) );
	}

	public function test_numbering_an_already_numbered_item_issues_nothing(): void {
		$item = $this->create_item();

		$this->assertTrue( MHBA_Auction_Item::assign_numbers( get_post( $item ) ) );
		$this->assertSame( 1, MHBA_Auction_Sequence::last( $this->event, MHBA_Auction_Sequence::ITEM ) );
		$this->assertSame( 1, MHBA_Auction_Sequence::last( $this->event, MHBA_Auction_Sequence::PACKAGE ) );
	}

	public function test_item_and_package_cannot_move_to_another_event_once_numbered(): void {
		$item    = $this->create_item();
		$package = MHBA_Auction_Item::get_package_id( $item );
		$other   = $this->create_event( '2028' );

		wp_set_object_terms( $item, $other, 'mhba_auction_event' );
		wp_set_object_terms( $package, array( $this->event, $other ), 'mhba_auction_event' );
		wp_set_object_terms( $package, array(), 'mhba_auction_event' );

		$this->assertSame( $this->event, MHBA_Auction_Event::get_post_event_id( $item ) );
		$this->assertSame( $this->event, MHBA_Auction_Event::get_post_event_id( $package ) );
	}

	public function test_rest_cannot_move_a_package_to_another_event(): void {
		wp_set_current_user( $this->manager );
		$package = MHBA_Auction_Item::get_package_id( $this->create_item() );
		$other   = $this->create_event( '2028' );

		$response = $this->rest( 'POST', "packages/$package", array( 'events' => array( $other ) ) );

		$this->assertSame( 'mhba_auction_event_fixed', $response->get_data()['code'] );
		$this->assertSame( $this->event, MHBA_Auction_Event::get_post_event_id( $package ) );
	}

	public function test_package_holding_an_item_cannot_be_deleted_or_trashed(): void {
		$item    = $this->create_item();
		$package = MHBA_Auction_Item::get_package_id( $item );

		$this->assertFalse( user_can( $this->manager, 'delete_post', $package ) );
		wp_set_current_user( $this->manager );
		$this->assertSame( 403, $this->rest( 'DELETE', "packages/$package", array( 'force' => true ) )->get_status() );

		$this->assertFalse( wp_trash_post( $package ) );
		$this->assertFalse( wp_delete_post( $package, true ) );
		$this->assertSame( 'publish', get_post_status( $package ) );

		wp_trash_post( $item );
		$this->assertFalse( wp_delete_post( $package, true ), 'A trashed Item still holds its Package.' );
	}

	public function test_item_with_no_event_stays_an_unnumbered_draft(): void {
		delete_option( 'mhba_auction_current_event' );

		$item = $this->create_item( array( 'event' => 0 ) );

		$this->assertSame( 'draft', get_post_status( $item ) );
		$this->assertSame( 0, MHBA_Auction_Item::get_number( $item ) );
		$this->assertSame( 0, MHBA_Auction_Item::get_package_id( $item ) );
	}

	public function test_item_saved_by_code_without_a_donor_stays_a_draft(): void {
		$item = $this->create_item( array( 'meta_input' => array() ) );

		$this->assertSame( 'draft', get_post_status( $item ) );
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ), 'A draft is still numbered.' );

		update_post_meta( $item, '_mhba_auction_donor_id', $this->donor );
		wp_update_post(
			array(
				'ID'          => $item,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( 'publish', get_post_status( $item ) );
	}

	public function test_rest_reports_a_numbering_failure(): void {
		global $wpdb;
		$other = mysqli_init();
		$other->real_connect( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
		$name = 'mhba_auction_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 16 ) . '_event_' . $this->event;
		$other->query( "SELECT GET_LOCK('" . $other->real_escape_string( $name ) . "', 0)" );
		add_filter( 'mhba_auction_sequence_lock_timeout', '__return_zero' );
		wp_set_current_user( $this->manager );

		$response = $this->rest(
			'POST',
			'items',
			array(
				'title'  => 'Busy',
				'status' => 'publish',
				'meta'   => array( '_mhba_auction_donor_id' => $this->donor ),
			)
		);
		$other->close();

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'mhba_auction_sequence_busy', $response->get_data()['code'] );
		$item = $response->get_data()['data']['id'];
		$this->assertSame( 'draft', get_post_status( $item ) );
		$this->assertSame( 0, MHBA_Auction_Item::get_number( $item ) );
	}

	public function test_event_with_items_cannot_be_deleted_but_an_empty_one_can(): void {
		$this->create_item();
		$empty = $this->create_event( '2028' );

		$this->assertFalse( user_can( $this->manager, 'delete_term', $this->event ) );
		$this->assertTrue( user_can( $this->manager, 'delete_term', $empty ) );

		wp_set_current_user( $this->manager );
		$this->assertSame( 403, $this->rest( 'DELETE', "events/{$this->event}", array( 'force' => true ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'DELETE', "events/$empty", array( 'force' => true ) )->get_status() );
	}

	public function test_saving_an_item_whose_event_was_deleted_by_code_does_not_loop(): void {
		$item = $this->create_item();
		wp_delete_term( $this->event, 'mhba_auction_event' ); // Code bypasses the capability.
		$this->create_event( '2028' ); // Becomes current.

		wp_update_post(
			array(
				'ID'         => $item,
				'post_title' => 'Still saves',
			)
		);

		$this->assertSame( 'Still saves', get_post( $item )->post_title );
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ), 'Its number is kept.' );
	}

	/**
	 * DOING_AUTOSAVE can't be undefined again, so this runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_autosave_does_not_number_the_item(): void {
		$item = self::factory()->post->create(
			array(
				'post_type'   => 'mhba_auction_item',
				'post_status' => 'auto-draft',
			)
		);

		define( 'DOING_AUTOSAVE', true );
		wp_update_post(
			array(
				'ID'          => $item,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 0, MHBA_Auction_Item::get_number( $item ) );
		$this->assertSame( 0, MHBA_Auction_Sequence::last( $this->event, MHBA_Auction_Sequence::ITEM ) );
		$this->assertSame( 0, MHBA_Auction_Event::get_fixed_event_id( $item ) );
	}

	public function test_inline_donor_is_created_once_when_the_item_goes_back_to_draft(): void {
		wp_set_current_user( $this->manager );
		delete_option( 'mhba_auction_current_event' ); // No Event: numbering fails, the Item is demoted.
		$item = self::factory()->post->create(
			array(
				'post_type'   => 'mhba_auction_item',
				'post_status' => 'auto-draft',
			)
		);

		$this->post_form( $item, array( 'mhba_auction_new_donor' => 'Once Only Apiary (fake)' ) );
		wp_update_post(
			array(
				'ID'          => $item,
				'post_title'  => 'No Event yet',
				'post_status' => 'publish',
			)
		);

		$this->assertSame( 'draft', get_post_status( $item ) );
		$donors = get_posts(
			array(
				'post_type' => 'mhba_auction_donor',
				'title'     => 'Once Only Apiary (fake)',
				'fields'    => 'ids',
			)
		);
		$this->assertCount( 1, $donors );
	}

	public function test_rest_listing_queries_do_not_grow_per_item(): void {
		wp_set_current_user( $this->manager );
		$this->create_item();
		// Measure from a cold object cache, as on a fresh request.
		$count = static function () {
			global $wpdb;
			wp_cache_flush();
			$before = $wpdb->num_queries;
			rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/mhba-auction/v1/items' ) );
			return $wpdb->num_queries - $before;
		};
		$count(); // Build the REST routes once.
		$one = $count();

		$this->create_item();
		$this->create_item();
		$this->create_item();
		$four = $count();

		$this->assertSame( $one, $four );
	}

	// Field rules.

	public function test_all_fields_are_saved_with_defaults(): void {
		$item = $this->create_item();

		$this->assertSame( 1, (int) get_post_meta( $item, '_mhba_auction_quantity', true ) );
		$this->assertSame( 'pledged', get_post_meta( $item, '_mhba_auction_item_status', true ) );
		$this->assertSame( 0, (int) get_post_meta( $item, '_mhba_auction_estimated_value_cents', true ) );
	}

	public function test_quantity_below_one_and_negative_value_are_rejected(): void {
		$item = $this->create_item(
			array(
				'meta_input' => array(
					'_mhba_auction_donor_id'              => $this->donor,
					'_mhba_auction_quantity'              => 6,
					'_mhba_auction_estimated_value_cents' => 12000,
				),
			)
		);

		$this->assertFalse( update_post_meta( $item, '_mhba_auction_quantity', 0 ) );
		$this->assertFalse( update_post_meta( $item, '_mhba_auction_quantity', -2 ) );
		$this->assertFalse( update_post_meta( $item, '_mhba_auction_quantity', 'lots' ) );
		$this->assertFalse( update_post_meta( $item, '_mhba_auction_estimated_value_cents', -1 ) );
		$this->assertFalse( update_post_meta( $item, '_mhba_auction_item_status', 'lost' ) );

		$this->assertSame( 6, (int) get_post_meta( $item, '_mhba_auction_quantity', true ) );
		$this->assertSame( 12000, (int) get_post_meta( $item, '_mhba_auction_estimated_value_cents', true ) );
		$this->assertSame( 'pledged', get_post_meta( $item, '_mhba_auction_item_status', true ) );
	}

	public function test_rest_rejects_quantity_below_one_and_negative_value(): void {
		wp_set_current_user( $this->manager );
		$item = $this->create_item();

		foreach ( array(
			array( '_mhba_auction_quantity' => 0 ),
			array( '_mhba_auction_estimated_value_cents' => -500 ),
			array( '_mhba_auction_item_status' => 'lost' ),
		) as $meta ) {
			$this->assertSame( 400, $this->rest( 'POST', "items/$item", array( 'meta' => $meta ) )->get_status(), wp_json_encode( $meta ) );
		}
	}

	public function test_money_and_quantity_parsing(): void {
		$this->assertSame( 125050, MHBA_Auction_Item::parse_money( '$1,250.50' ) );
		$this->assertSame( 4050, MHBA_Auction_Item::parse_money( '40.5' ) );
		$this->assertSame( 0, MHBA_Auction_Item::parse_money( '' ) );
		$this->assertWPError( MHBA_Auction_Item::parse_money( '-5' ) );
		$this->assertWPError( MHBA_Auction_Item::parse_money( '1.999' ) );
		$this->assertWPError( MHBA_Auction_Item::parse_money( 'ten' ) );

		$this->assertSame( 6, MHBA_Auction_Item::parse_quantity( ' 6 ' ) );
		$this->assertWPError( MHBA_Auction_Item::parse_quantity( '0' ) );
		$this->assertWPError( MHBA_Auction_Item::parse_quantity( '1.5' ) );
		$this->assertSame( '$1,250.50', MHBA_Auction_Item::format_money( 125050 ) );
	}

	public function test_non_ascii_title_and_description_round_trip(): void {
		wp_set_current_user( $this->manager );
		$item = $this->create_item(
			array(
				'post_title' => self::NORDIC,
				'meta_input' => array(
					'_mhba_auction_donor_id'    => $this->donor,
					'_mhba_auction_description' => self::NORDIC . "\nSecond line",
				),
			)
		);

		clean_post_cache( $item );
		$this->assertSame( self::NORDIC, get_post( $item )->post_title );
		$this->assertSame( self::NORDIC . "\nSecond line", get_post_meta( $item, '_mhba_auction_description', true ) );
		$this->assertSame( self::NORDIC, get_post( MHBA_Auction_Item::get_package_id( $item ) )->post_title );
	}

	// REST.

	public function test_rest_create_numbers_item_in_current_event(): void {
		wp_set_current_user( $this->manager );

		$response = $this->rest(
			'POST',
			'items',
			array(
				'title'  => self::NORDIC,
				'status' => 'publish',
				'meta'   => array(
					'_mhba_auction_donor_id'              => $this->donor,
					'_mhba_auction_quantity'              => 10,
					'_mhba_auction_estimated_value_cents' => 25000,
					'_mhba_auction_item_status'           => 'received',
					'_mhba_auction_description'           => self::NORDIC,
				),
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		$data = $this->rest( 'GET', 'items/' . $response->get_data()['id'], array( 'context' => 'edit' ) )->get_data();
		$this->assertSame( 1, $data['item_number'] );
		$this->assertSame( 'P1', $data['package_number'] );
		$this->assertSame( array( $this->event ), $data['events'] );
		$this->assertSame( self::NORDIC, $data['title']['raw'] );
		$this->assertSame( self::NORDIC, $data['meta']['_mhba_auction_description'] );
		$this->assertSame( 10, $data['meta']['_mhba_auction_quantity'] );
		$this->assertSame( 'received', $data['meta']['_mhba_auction_item_status'] );

		$package = $this->rest( 'GET', 'packages/' . $data['package_id'] )->get_data();
		$this->assertSame( 'P1', $package['package_number'] );
	}

	public function test_rest_create_in_a_chosen_event(): void {
		wp_set_current_user( $this->manager );
		$other = $this->create_event( '2028' );

		$response = $this->rest(
			'POST',
			'items',
			array(
				'title'  => 'Smoker',
				'events' => array( $other ),
				'meta'   => array( '_mhba_auction_donor_id' => $this->donor ),
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( $other ), $response->get_data()['events'] );
		$this->assertSame( 1, $response->get_data()['item_number'] );
	}

	public function test_rest_rejects_missing_or_unknown_donor(): void {
		wp_set_current_user( $this->manager );

		$this->assertSame( 400, $this->rest( 'POST', 'items', array( 'title' => 'No donor' ) )->get_status() );
		$this->assertSame(
			400,
			$this->rest(
				'POST',
				'items',
				array(
					'title' => 'Bad donor',
					'meta'  => array( '_mhba_auction_donor_id' => $this->event ),
				)
			)->get_status()
		);
	}

	public function test_rest_requires_exactly_one_event_that_cannot_change(): void {
		wp_set_current_user( $this->manager );
		$other = $this->create_event( '2028' );
		$meta  = array( '_mhba_auction_donor_id' => $this->donor );

		$two = $this->rest(
			'POST',
			'items',
			array(
				'title'  => 'Two',
				'events' => array( $this->event, $other ),
				'meta'   => $meta,
			)
		);
		$this->assertSame( 'mhba_auction_one_event', $two->get_data()['code'] );

		$item  = $this->create_item();
		$moved = $this->rest( 'POST', "items/$item", array( 'events' => array( $other ) ) );
		$this->assertSame( 'mhba_auction_event_fixed', $moved->get_data()['code'] );

		$same = $this->rest( 'POST', "items/$item", array( 'events' => array( $this->event ) ) );
		$this->assertSame( 200, $same->get_status() );
	}

	public function test_rest_create_needs_an_event_when_none_is_current(): void {
		wp_set_current_user( $this->manager );
		delete_option( 'mhba_auction_current_event' );

		$response = $this->rest(
			'POST',
			'items',
			array(
				'title' => 'Orphan',
				'meta'  => array( '_mhba_auction_donor_id' => $this->donor ),
			)
		);

		$this->assertSame( 'mhba_auction_no_event', $response->get_data()['code'] );
	}

	public function test_rest_item_number_is_read_only(): void {
		wp_set_current_user( $this->manager );
		$item = $this->create_item();

		$this->rest(
			'POST',
			"items/$item",
			array(
				'item_number' => 42,
				'meta'        => array( '_mhba_auction_item_number' => 42 ),
			)
		);

		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ) );
	}

	// Edit screen.

	private function post_form( int $item, array $fields ): void {
		$_POST = wp_slash(
			array_merge(
				array(
					'mhba_auction_item_fields' => wp_create_nonce( 'mhba_auction_item_fields' ),
					'post_ID'                  => $item,
				),
				$fields
			)
		);
	}

	public function test_meta_box_saves_fields_and_creates_a_new_donor(): void {
		wp_set_current_user( $this->manager );
		$item = $this->create_item();

		$this->post_form(
			$item,
			array(
				'mhba_auction_new_donor'              => self::NORDIC,
				'_mhba_auction_quantity'              => '6',
				'_mhba_auction_estimated_value_cents' => '$1,200.50',
				'_mhba_auction_item_status'           => 'received',
				'_mhba_auction_location'              => 'At Pat\'s house',
				'_mhba_auction_description'           => self::NORDIC,
				'_mhba_auction_notes'                 => '<b>Fragile</b>',
			)
		);
		MHBA_Auction_Item::save_meta_box( $item );

		$donor = (int) get_post_meta( $item, '_mhba_auction_donor_id', true );
		$this->assertNotSame( $this->donor, $donor );
		$this->assertSame( self::NORDIC, get_post( $donor )->post_title );
		$this->assertSame( 'mhba_auction_donor', get_post_type( $donor ) );
		$this->assertSame( 6, (int) get_post_meta( $item, '_mhba_auction_quantity', true ) );
		$this->assertSame( 120050, (int) get_post_meta( $item, '_mhba_auction_estimated_value_cents', true ) );
		$this->assertSame( 'received', get_post_meta( $item, '_mhba_auction_item_status', true ) );
		$this->assertSame( 'At Pat\'s house', get_post_meta( $item, '_mhba_auction_location', true ) );
		$this->assertSame( self::NORDIC, get_post_meta( $item, '_mhba_auction_description', true ) );
		$this->assertSame( 'Fragile', get_post_meta( $item, '_mhba_auction_notes', true ) );
	}

	public function test_meta_box_rejects_bad_quantity_and_value_and_keeps_old_ones(): void {
		wp_set_current_user( $this->manager );
		$item = $this->create_item(
			array(
				'meta_input' => array(
					'_mhba_auction_donor_id'              => $this->donor,
					'_mhba_auction_quantity'              => 2,
					'_mhba_auction_estimated_value_cents' => 5000,
				),
			)
		);

		$this->post_form(
			$item,
			array(
				'mhba_auction_donor'                  => $this->donor,
				'_mhba_auction_quantity'              => '0',
				'_mhba_auction_estimated_value_cents' => '-10',
			)
		);
		MHBA_Auction_Item::save_meta_box( $item );

		$this->assertSame( 2, (int) get_post_meta( $item, '_mhba_auction_quantity', true ) );
		$this->assertSame( 5000, (int) get_post_meta( $item, '_mhba_auction_estimated_value_cents', true ) );
		$this->assertCount( 2, get_transient( 'mhba_auction_item_notices_' . $this->manager ) );
	}

	public function test_publishing_without_a_donor_keeps_the_item_a_draft(): void {
		wp_set_current_user( $this->manager );
		$item = self::factory()->post->create(
			array(
				'post_type'   => 'mhba_auction_item',
				'post_status' => 'auto-draft',
			)
		);

		$this->post_form( $item, array( 'mhba_auction_donor' => '0' ) );
		wp_update_post(
			array(
				'ID'          => $item,
				'post_title'  => 'No donor yet',
				'post_status' => 'publish',
			)
		);

		$this->assertSame( 'draft', get_post_status( $item ) );
		$this->assertSame( 1, MHBA_Auction_Item::get_number( $item ), 'A draft is still numbered.' );
	}

	public function test_meta_box_ignores_bad_nonce_and_volunteers(): void {
		$item = $this->create_item( array( 'meta_input' => array( '_mhba_auction_quantity' => 3 ) ) );

		wp_set_current_user( $this->manager );
		$_POST = array(
			'mhba_auction_item_fields' => 'bad',
			'_mhba_auction_quantity'   => '9',
		);
		MHBA_Auction_Item::save_meta_box( $item );

		wp_set_current_user( $this->volunteer );
		$this->post_form( $item, array( '_mhba_auction_quantity' => '9' ) );
		MHBA_Auction_Item::save_meta_box( $item );

		$this->assertSame( 3, (int) get_post_meta( $item, '_mhba_auction_quantity', true ) );
	}

	// List screen.

	public function test_list_columns_render_escaped_values(): void {
		$donor = self::factory()->post->create(
			array(
				'post_type'  => 'mhba_auction_donor',
				'post_title' => 'A & B',
			)
		);
		$item  = $this->create_item(
			array(
				'meta_input' => array(
					'_mhba_auction_donor_id'              => $donor,
					'_mhba_auction_quantity'              => 4,
					'_mhba_auction_estimated_value_cents' => 123450,
					'_mhba_auction_item_status'           => 'received',
				),
			)
		);
		$render = static fn( string $column ) => get_echo( array( MHBA_Auction_Item::class, 'render_list_column' ), array( $column, $item ) );

		$this->assertSame( '1', $render( 'item_number' ) );
		$this->assertStringContainsString( '>A &amp; B</a>', $render( 'donor' ) );
		$this->assertSame( '4', $render( 'quantity' ) );
		$this->assertSame( '$1,234.50', $render( 'estimated_value' ) );
		$this->assertSame( 'Received', $render( 'item_status' ) );
		$this->assertStringContainsString( '>P1</a>', $render( 'package' ) );
	}

	/**
	 * Run the Item list's main query in wp-admin with the given GET filters.
	 *
	 * @param array $get Query string.
	 * @return int[] Item IDs in list order.
	 */
	private function list_items( array $get ): array {
		set_current_screen( 'edit-mhba_auction_item' );
		$_GET = $get;
		$query = new WP_Query();
		$GLOBALS['wp_the_query'] = $query;
		$ids = $query->query(
			array_merge(
				array(
					'post_type'   => 'mhba_auction_item',
					'post_status' => 'any',
					'fields'      => 'ids',
				),
				array_intersect_key( $get, array_flip( array( 'orderby', 'order' ) ) )
			)
		);
		$_GET = array();
		set_current_screen( 'front' );
		return array_map( 'intval', $ids );
	}

	public function test_list_filters_by_event_and_status_and_sorts_by_number(): void {
		$first  = $this->create_item();
		$second = $this->create_item( array( 'meta_input' => array( '_mhba_auction_item_status' => 'received' ) ) );
		$third  = $this->create_item();
		delete_post_meta( $third, '_mhba_auction_item_status' ); // Saved without a status: Pledged.
		$other  = $this->create_item( array( 'event' => $this->create_event( '2028' ) ) );

		$this->assertSame( array( $third, $second, $first ), $this->list_items( array( 'mhba_auction_event' => $this->event, 'orderby' => 'item_number', 'order' => 'desc' ) ) );
		$this->assertSame( array( $first, $third ), $this->list_items( array( 'mhba_auction_event' => $this->event, 'mhba_auction_item_status' => 'pledged', 'orderby' => 'item_number', 'order' => 'asc' ) ) );
		$this->assertSame( array( $second ), $this->list_items( array( 'mhba_auction_item_status' => 'received' ) ) );
		$this->assertContains( $other, $this->list_items( array() ) );
	}
}
