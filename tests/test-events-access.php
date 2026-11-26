<?php
/**
 * Events: who can read and write them over REST, and that they stay off the
 * front end.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Events_Access extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Events::TAXONOMY;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
	}

	private function make_event( string $name ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => MHBA_Auction_Events::TAXONOMY,
				'name'     => $name,
			)
		);
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function create_event_as( string $role, string $name ): WP_REST_Response {
		$this->log_in_as( $role );
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params( array( 'name' => $name ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_administrator_can_create_event_over_rest() {
		$response = $this->create_event_as( 'administrator', '2027' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertInstanceOf( WP_Term::class, MHBA_Auction_Events::current() );
		$this->assertSame( '2027', MHBA_Auction_Events::current()->name );
	}

	public function test_auction_manager_can_create_event_over_rest() {
		$response = $this->create_event_as( MHBA_Auction_Roles::MANAGER, '2027' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( '2027', MHBA_Auction_Events::current()->name );
	}

	public function test_adding_an_event_whose_name_is_taken_says_so_plainly() {
		$this->create_event_as( MHBA_Auction_Roles::MANAGER, 'Example Banquet 2027' );

		$response = $this->create_event_as( MHBA_Auction_Roles::MANAGER, 'Example Banquet 2027' );

		$this->assertErrorResponse( 'term_exists', $response, 400 );
		$this->assertSame( 'There is already an Event with that name.', $response->get_data()['message'] );
	}

	public function test_auction_volunteer_cannot_create_event_over_rest() {
		$response = $this->create_event_as( MHBA_Auction_Roles::VOLUNTEER, '2027' );

		$this->assertErrorResponse( 'rest_cannot_create', $response, 403 );
		$this->assertNull( MHBA_Auction_Events::current() );
	}

	public function test_auction_volunteer_cannot_list_events_over_rest() {
		$this->make_event( '2027' );
		$this->log_in_as( MHBA_Auction_Roles::VOLUNTEER );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );

		$this->assertErrorResponse( 'rest_forbidden_context', $response, 403 );
	}

	public function test_non_ascii_event_name_round_trips_over_rest() {
		$response = $this->create_event_as( 'administrator', 'Café Brød 2027' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'Café Brød 2027', $response->get_data()['name'] );
		$this->assertSame( 'Café Brød 2027', get_term( $response->get_data()['id'] )->name );
	}

	public function test_user_without_manage_capability_cannot_create_event_over_rest() {
		$response = $this->create_event_as( 'editor', '2027' );

		$this->assertErrorResponse( 'rest_cannot_create', $response, 403 );
		$this->assertNull( MHBA_Auction_Events::current() );
	}

	public function test_user_without_manage_capability_cannot_rename_event_over_rest() {
		$event_id = $this->make_event( '2027' );
		$this->log_in_as( 'editor' );

		$request = new WP_REST_Request( 'POST', self::ROUTE . '/' . $event_id );
		$request->set_body_params( array( 'name' => 'Renamed' ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_cannot_update', $response, 403 );
		$this->assertSame( '2027', get_term( $event_id )->name );
	}

	public function test_logged_out_visitor_cannot_list_events_over_rest() {
		$this->make_event( '2027' );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );

		$this->assertErrorResponse( 'rest_forbidden_context', $response, 401 );
	}

	public function test_logged_out_visitor_cannot_read_an_event_over_rest() {
		$event_id = $this->make_event( '2027' );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', self::ROUTE . '/' . $event_id ) );

		$this->assertErrorResponse( 'rest_forbidden_context', $response, 401 );
	}

	public function test_events_are_not_queryable_on_the_front_end() {
		$this->make_event( '2027' );

		$this->go_to( home_url( '/?' . MHBA_Auction_Events::TAXONOMY . '=2027' ) );

		$this->assertFalse( is_tax( MHBA_Auction_Events::TAXONOMY ) );
		$this->assertSame( '', get_query_var( MHBA_Auction_Events::TAXONOMY ) );
	}
}
