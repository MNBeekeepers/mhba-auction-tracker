<?php
/**
 * Items over REST: creating and editing them, their validation, Current
 * Event defaulting and Item numbering. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Items_REST extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Items::POST_TYPE;

	private int $donor_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		MHBA_Auction_Packages::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		$this->donor_id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
			)
		);
	}

	private function create_event( string $name ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => MHBA_Auction_Events::TAXONOMY,
				'name'     => $name,
			)
		);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function dispatch( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * @param array<string, mixed> $meta  Item details on top of a valid Donor.
	 * @param array<string, mixed> $extra Other request fields (e.g. the Event).
	 */
	private function create_item( string $description, array $meta = array(), array $extra = array() ): WP_REST_Response {
		return $this->dispatch(
			'POST',
			self::ROUTE,
			array_merge(
				array(
					'title'  => $description,
					'status' => 'publish',
					'meta'   => array_merge( array( MHBA_Auction_Items::DONOR => $this->donor_id ), $meta ),
				),
				$extra
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function read_item( int $id ): array {
		$read = $this->dispatch( 'GET', self::ROUTE . '/' . $id, array( 'context' => 'edit' ) );
		$this->assertSame( 200, $read->get_status() );
		return $read->get_data();
	}

	public function test_auction_manager_can_create_an_item_with_all_its_details() {
		$response = $this->create_item(
			'Six pairs of hand-knitted mittens',
			array(
				MHBA_Auction_Items::QUANTITY        => 6,
				MHBA_Auction_Items::ESTIMATED_VALUE => 120.5,
				MHBA_Auction_Items::STATUS          => 'received',
				MHBA_Auction_Items::LOCATION        => "At Pat's house",
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$data = $this->read_item( $response->get_data()['id'] );
		$this->assertSame( 'Six pairs of hand-knitted mittens', $data['title']['raw'] );
		$this->assertSame( $this->donor_id, $data['meta'][ MHBA_Auction_Items::DONOR ] );
		$this->assertSame( 6, $data['meta'][ MHBA_Auction_Items::QUANTITY ] );
		$this->assertSame( 120.5, $data['meta'][ MHBA_Auction_Items::ESTIMATED_VALUE ] );
		$this->assertSame( 'received', $data['meta'][ MHBA_Auction_Items::STATUS ] );
		$this->assertSame( "At Pat's house", $data['meta'][ MHBA_Auction_Items::LOCATION ] );
	}

	public function test_an_item_saved_without_an_event_goes_into_the_current_event() {
		$current = $this->create_event( '2027 Banquet' );
		$this->create_event( '2028 Banquet' );

		$response = $this->create_item( 'Jar of honey' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( $current ), $this->read_item( $response->get_data()['id'] )[ MHBA_Auction_Events::TAXONOMY ] );
	}

	public function test_an_item_saved_with_an_event_stays_in_that_event() {
		$this->create_event( '2027 Banquet' );
		$chosen = $this->create_event( '2028 Banquet' );

		$response = $this->create_item( 'Jar of honey', array(), array( MHBA_Auction_Events::TAXONOMY => array( $chosen ) ) );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( $chosen ), $this->read_item( $response->get_data()['id'] )[ MHBA_Auction_Events::TAXONOMY ] );
	}

	/**
	 * @param array<string, mixed> $extra Other request fields (e.g. the Event).
	 */
	private function number_of_new_item( array $extra = array() ): int {
		$response = $this->create_item( 'Jar of honey', array(), $extra );
		$this->assertSame( 201, $response->get_status() );
		return $this->number( $response->get_data()['id'] );
	}

	private function number( int $item_id ): int {
		return $this->read_item( $item_id )['meta'][ MHBA_Auction_Items::NUMBER ];
	}

	public function test_items_are_numbered_from_1_within_their_event() {
		$this->create_event( '2027 Banquet' );

		$this->assertSame( array( 1, 2, 3 ), array( $this->number_of_new_item(), $this->number_of_new_item(), $this->number_of_new_item() ) );
	}

	public function test_numbering_restarts_in_each_event() {
		$first  = $this->create_event( '2027 Banquet' );
		$second = $this->create_event( '2028 Banquet' );

		$this->number_of_new_item( array( MHBA_Auction_Events::TAXONOMY => array( $first ) ) );
		$this->number_of_new_item( array( MHBA_Auction_Events::TAXONOMY => array( $first ) ) );

		$this->assertSame( 1, $this->number_of_new_item( array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) ) );
		$this->assertSame( 3, $this->number_of_new_item( array( MHBA_Auction_Events::TAXONOMY => array( $first ) ) ) );
	}

	public function test_editing_an_item_keeps_its_number() {
		$this->create_event( '2027 Banquet' );
		$this->number_of_new_item();
		$id = $this->create_item( 'Jar of honey' )->get_data()['id'];

		$this->dispatch( 'POST', self::ROUTE . '/' . $id, array( 'title' => 'Two jars of honey' ) );

		$this->assertSame( 2, $this->number( $id ) );
	}

	public function test_an_item_number_cannot_be_set_by_hand() {
		$this->create_event( '2027 Banquet' );
		$id = $this->create_item( 'Jar of honey' )->get_data()['id'];

		$response = $this->dispatch( 'POST', self::ROUTE . '/' . $id, array( 'meta' => array( MHBA_Auction_Items::NUMBER => 99 ) ) );

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertSame( 1, $this->number( $id ) );
	}

	public function test_a_deleted_items_number_is_not_reused() {
		$this->create_event( '2027 Banquet' );
		$this->number_of_new_item();
		$last = $this->create_item( 'Jar of honey' )->get_data()['id'];

		$this->dispatch( 'DELETE', self::ROUTE . '/' . $last, array( 'force' => true ) );

		$this->assertSame( 3, $this->number_of_new_item() );
	}

	/**
	 * Two Items saved close together: another request numbers an Item after
	 * this one last looked at the Event. Simulated by giving this process's
	 * object cache (Redis on production) the Event's details from before the
	 * other request. The number must still be new.
	 */
	public function test_an_item_saved_just_after_another_request_numbered_one_gets_a_different_number() {
		$event = $this->create_event( '2027 Banquet' );
		$this->number_of_new_item();
		get_term_meta( $event );
		$stale = wp_cache_get( $event, 'term_meta' );

		$this->number_of_new_item(); // The other request.
		wp_cache_set( $event, $stale, 'term_meta' );

		$this->assertSame( 3, $this->number_of_new_item() );
	}

	public function test_an_item_moved_to_another_event_gets_that_events_next_number() {
		$first  = $this->create_event( '2027 Banquet' );
		$second = $this->create_event( '2028 Banquet' );
		$this->number_of_new_item( array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) );
		$id = $this->create_item( 'Jar of honey', array(), array( MHBA_Auction_Events::TAXONOMY => array( $first ) ) )->get_data()['id'];

		$this->dispatch( 'POST', self::ROUTE . '/' . $id, array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) );

		$this->assertSame( 2, $this->number( $id ) );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function invalid_details(): array {
		return array(
			'zero quantity'               => array( array( MHBA_Auction_Items::QUANTITY => 0 ) ),
			'negative quantity'           => array( array( MHBA_Auction_Items::QUANTITY => -2 ) ),
			'fractional quantity'         => array( array( MHBA_Auction_Items::QUANTITY => 1.5 ) ),
			'negative estimated value'    => array( array( MHBA_Auction_Items::ESTIMATED_VALUE => -0.01 ) ),
			'status not pledged/received' => array( array( MHBA_Auction_Items::STATUS => 'sold' ) ),
			'no such donor'               => array( array( MHBA_Auction_Items::DONOR => 999999 ) ),
			'donor is not a donor'        => array( array( MHBA_Auction_Items::DONOR => 'not-a-donor-post' ) ),
		);
	}

	/**
	 * @dataProvider invalid_details
	 * @param array<string, mixed> $meta
	 */
	public function test_an_item_with_invalid_details_is_refused( array $meta ) {
		if ( 'not-a-donor-post' === ( $meta[ MHBA_Auction_Items::DONOR ] ?? null ) ) {
			$meta[ MHBA_Auction_Items::DONOR ] = self::factory()->post->create();
		}

		$response = $this->create_item( 'Jar of honey', $meta );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame(
			0,
			count(
				get_posts(
					array(
						'post_type'   => MHBA_Auction_Items::POST_TYPE,
						'post_status' => 'any',
					)
				)
			)
		);
	}

	public function test_an_item_created_with_donor_0_gets_the_anonymous_donor() {
		$response = $this->create_item( 'Jar of honey', array( MHBA_Auction_Items::DONOR => 0 ) );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( MHBA_Auction_Donors::anonymous()->ID, $this->read_item( $response->get_data()['id'] )['meta'][ MHBA_Auction_Items::DONOR ] );
	}

	public function test_an_item_created_without_a_donor_gets_the_anonymous_donor() {
		$response = $this->dispatch(
			'POST',
			self::ROUTE,
			array(
				'title'  => 'Jar of honey',
				'status' => 'publish',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( MHBA_Auction_Donors::anonymous()->ID, $this->read_item( $response->get_data()['id'] )['meta'][ MHBA_Auction_Items::DONOR ] );
	}

	public function test_an_item_whose_donor_is_emptied_gets_the_anonymous_donor() {
		$id = $this->create_item( 'Jar of honey' )->get_data()['id'];

		$response = $this->dispatch( 'POST', self::ROUTE . '/' . $id, array( 'meta' => array( MHBA_Auction_Items::DONOR => 0 ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( MHBA_Auction_Donors::anonymous()->ID, $this->read_item( $id )['meta'][ MHBA_Auction_Items::DONOR ] );
	}

	public function test_a_trashed_donor_is_refused_not_made_anonymous() {
		wp_trash_post( $this->donor_id );

		$response = $this->create_item( 'Jar of honey' );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	public function test_a_refused_item_lists_every_problem() {
		$response = $this->create_item(
			'Jar of honey',
			array(
				MHBA_Auction_Items::QUANTITY => 0,
				MHBA_Auction_Items::STATUS   => 'sold',
			)
		);

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
		$this->assertSame( 'Quantity must be a whole number, 1 or more.', $response->get_data()['message'] );
		$this->assertSame( array( MHBA_Auction_Items::QUANTITY, MHBA_Auction_Items::STATUS ), array_keys( $response->get_data()['data']['params'] ) );
	}

	public function test_an_item_created_without_a_description_is_refused() {
		$response = $this->dispatch( 'POST', self::ROUTE, array( 'status' => 'publish' ) );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
		$this->assertSame( array( MHBA_Auction_Items::DESCRIPTION => 'Please describe the Item.' ), $response->get_data()['data']['params'] );
	}

	/**
	 * REST takes a title as text or as { raw: text }.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function blank_titles(): array {
		return array(
			'text' => array( ' ' ),
			'raw'  => array( array( 'raw' => '' ) ),
		);
	}

	/**
	 * @dataProvider blank_titles
	 * @param mixed $title
	 */
	public function test_a_refused_edit_lists_every_problem_and_changes_nothing( $title ) {
		$id     = $this->create_item( 'Jar of honey', array( MHBA_Auction_Items::LOCATION => 'Shed' ) )->get_data()['id'];
		$before = $this->read_item( $id );

		$response = $this->dispatch(
			'POST',
			self::ROUTE . '/' . $id,
			array(
				'title' => $title,
				'meta'  => array(
					MHBA_Auction_Items::DONOR           => -1,
					MHBA_Auction_Items::QUANTITY        => '',
					MHBA_Auction_Items::ESTIMATED_VALUE => 'lots',
					MHBA_Auction_Items::STATUS          => 'received',
					MHBA_Auction_Items::LOCATION        => 'Garage',
				),
			)
		);

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
		$this->assertSame(
			array(
				MHBA_Auction_Items::DESCRIPTION     => 'Please describe the Item.',
				MHBA_Auction_Items::DONOR           => 'Please choose one of the Donors.',
				MHBA_Auction_Items::QUANTITY        => 'Quantity must be a whole number, 1 or more.',
				MHBA_Auction_Items::ESTIMATED_VALUE => 'Estimated value must be an amount of 0 or more.',
			),
			$response->get_data()['data']['params']
		);
		$this->assertSame( $before, $this->read_item( $id ) );
	}

	public function test_a_successful_edits_response_carries_what_the_list_shows() {
		$this->create_event( '2027 Banquet' ); // The first Event is the Current Event.
		$id        = $this->create_item( 'Jar of honey' )->get_data()['id'];
		$new_donor = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Café Zoë',
				'post_status' => 'publish',
			)
		);

		// Numbers as text, as a form's boxes hold them.
		$response = $this->dispatch(
			'POST',
			self::ROUTE . '/' . $id,
			array(
				'context' => 'edit',
				'title'   => 'Two jars of honey',
				'meta'    => array(
					MHBA_Auction_Items::DONOR           => $new_donor,
					MHBA_Auction_Items::QUANTITY        => '2',
					MHBA_Auction_Items::ESTIMATED_VALUE => '24.50',
					MHBA_Auction_Items::STATUS          => 'received',
					MHBA_Auction_Items::LOCATION        => 'Shed',
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'Two jars of honey', $data['title']['raw'] );
		$this->assertSame( 'Café Zoë', $data['mhba_auction_donor_name'] );
		$this->assertSame( 'P1', $data['mhba_auction_package_label'] );
		$this->assertSame( $new_donor, $data['meta'][ MHBA_Auction_Items::DONOR ] );
		$this->assertSame( 1, $data['meta'][ MHBA_Auction_Items::NUMBER ] );
		$this->assertSame( 2, $data['meta'][ MHBA_Auction_Items::QUANTITY ] );
		$this->assertSame( 24.5, $data['meta'][ MHBA_Auction_Items::ESTIMATED_VALUE ] );
		$this->assertSame( 'received', $data['meta'][ MHBA_Auction_Items::STATUS ] );
		$this->assertSame( 'Shed', $data['meta'][ MHBA_Auction_Items::LOCATION ] );
	}

	public function test_an_edit_that_empties_the_donor_answers_with_the_anonymous_donor() {
		$id = $this->create_item( 'Jar of honey' )->get_data()['id'];

		$response = $this->dispatch( 'POST', self::ROUTE . '/' . $id, array( 'meta' => array( MHBA_Auction_Items::DONOR => 0 ) ) );

		$this->assertSame( 'Anonymous', $response->get_data()['mhba_auction_donor_name'] );
		$this->assertSame( MHBA_Auction_Donors::anonymous()->ID, $response->get_data()['meta'][ MHBA_Auction_Items::DONOR ] );
	}

	public function test_non_ascii_text_and_ampersands_survive_an_edit_and_reload() {
		$id = $this->create_item( 'Jar of honey' )->get_data()['id'];

		$this->dispatch(
			'POST',
			self::ROUTE . '/' . $id,
			array(
				'title' => 'Brød & Honning — 2 krukker',
				'meta'  => array( MHBA_Auction_Items::LOCATION => 'Hos Åse & Bjørn' ),
			)
		);

		$data = $this->read_item( $id );
		$this->assertSame( 'Brød & Honning — 2 krukker', $data['title']['raw'] );
		$this->assertSame( 'Hos Åse & Bjørn', $data['meta'][ MHBA_Auction_Items::LOCATION ] );
	}

	public function test_zero_estimated_value_is_allowed() {
		$response = $this->create_item( 'Jar of honey', array( MHBA_Auction_Items::ESTIMATED_VALUE => 0 ) );

		$this->assertSame( 201, $response->get_status() );
	}

	public function test_a_non_ascii_description_and_location_round_trip_intact() {
		$response = $this->create_item( 'Brød & Honning — 2 krukker', array( MHBA_Auction_Items::LOCATION => 'Hos Åse på Søndre' ) );

		$data = $this->read_item( $response->get_data()['id'] );
		$this->assertSame( 'Brød & Honning — 2 krukker', $data['title']['raw'] );
		$this->assertSame( 'Hos Åse på Søndre', $data['meta'][ MHBA_Auction_Items::LOCATION ] );
	}

	public function test_markup_is_stripped_from_the_description_and_location() {
		$response = $this->create_item( '<b>Jar</b> of honey', array( MHBA_Auction_Items::LOCATION => '<script>x</script>Shed' ) );

		$data = $this->read_item( $response->get_data()['id'] );
		$this->assertSame( 'Jar of honey', $data['title']['raw'] );
		$this->assertSame( 'Shed', $data['meta'][ MHBA_Auction_Items::LOCATION ] );
	}

	public function test_an_item_cannot_be_in_two_events() {
		$first  = $this->create_event( '2027 Banquet' );
		$second = $this->create_event( '2028 Banquet' );

		$response = $this->create_item( 'Jar of honey', array(), array( MHBA_Auction_Events::TAXONOMY => array( $first, $second ) ) );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_auction_volunteer_cannot_read_or_create_items() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::VOLUNTEER ) ) );

		$this->assertSame( 403, $this->create_item( 'Jar of honey' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'GET', self::ROUTE )->get_status() );
	}

	public function test_an_item_with_no_event_has_no_number_until_it_gets_one() {
		$id = $this->create_item( 'Jar of honey' )->get_data()['id'];
		$this->assertSame( 0, $this->number( $id ) );

		$event = $this->create_event( '2027 Banquet' );
		$this->dispatch( 'POST', self::ROUTE . '/' . $id, array( MHBA_Auction_Events::TAXONOMY => array( $event ) ) );

		$this->assertSame( 1, $this->number( $id ) );
	}

	public function test_a_refused_read_talks_about_items() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::VOLUNTEER ) ) );

		$this->assertStringContainsString( 'Items', $this->dispatch( 'GET', self::ROUTE )->as_error()->get_error_message() );
	}

	/**
	 * Quick edit and bulk edit save Events as typed tags, so they could put
	 * an Item in several. An Item keeps only the Event it's numbered in.
	 */
	public function test_an_item_given_a_second_event_outside_rest_stays_in_the_event_it_is_numbered_in() {
		$first  = $this->create_event( '2027 Banquet' );
		$second = $this->create_event( '2028 Banquet' );
		$id     = $this->create_item( 'Jar of honey', array(), array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) )->get_data()['id'];

		wp_update_post(
			array(
				'ID'        => $id,
				'tax_input' => array( MHBA_Auction_Events::TAXONOMY => array( $first, $second ) ),
			)
		);

		$this->assertSame( array( $second ), wp_get_object_terms( $id, MHBA_Auction_Events::TAXONOMY, array( 'fields' => 'ids' ) ) );
		$this->assertSame( 1, $this->number( $id ) );
	}

	public function test_events_are_not_offered_in_quick_edit() {
		$this->assertFalse( get_taxonomy( MHBA_Auction_Events::TAXONOMY )->show_in_quick_edit );
	}

	/**
	 * An Event made before Items existed (plugin 0.1.0 before this release)
	 * has no Item counter yet; its Items are still numbered from 1.
	 */
	public function test_items_in_an_event_made_before_items_existed_are_numbered_from_1() {
		remove_action( 'created_' . MHBA_Auction_Events::TAXONOMY, array( 'MHBA_Auction_Items', 'start_numbering' ) );
		$this->create_event( '2027 Banquet' );
		add_action( 'created_' . MHBA_Auction_Events::TAXONOMY, array( 'MHBA_Auction_Items', 'start_numbering' ) );

		$this->assertSame( array( 1, 2 ), array( $this->number_of_new_item(), $this->number_of_new_item() ) );
	}
}
