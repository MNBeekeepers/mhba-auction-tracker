<?php
/**
 * Donors over REST: who can create, read, edit and delete them, and that
 * their details are sanitised and round-trip exactly. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Donors_REST extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Donors::POST_TYPE;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test (but
		// keeps plugin post types), so register the Donor meta again.
		MHBA_Auction_Donors::register();
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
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
	 * @param array<string, string> $meta
	 */
	private function create_donor( string $name, array $meta = array() ): WP_REST_Response {
		return $this->dispatch(
			'POST',
			self::ROUTE,
			array(
				'title'  => $name,
				'status' => 'publish',
				'meta'   => $meta,
			)
		);
	}

	public function test_auction_manager_can_create_a_donor_with_contact_details() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->create_donor(
			'Example Apiary',
			array(
				'mhba_auction_organisation'   => 'Example Apiary LLC',
				'mhba_auction_contact_person' => 'Pat Example',
				'mhba_auction_email'          => 'pat@example.com',
				'mhba_auction_phone'          => '555-0100',
				'mhba_auction_address'        => "1 Hive Lane\nAnytown, MN 55555",
				'mhba_auction_notes'          => 'Gives honey every year.',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$read = $this->dispatch( 'GET', self::ROUTE . '/' . $response->get_data()['id'], array( 'context' => 'edit' ) );
		$this->assertSame( 200, $read->get_status() );
		$data = $read->get_data();
		$this->assertSame( 'Example Apiary', $data['title']['raw'] );
		$this->assertSame( 'Example Apiary LLC', $data['meta']['mhba_auction_organisation'] );
		$this->assertSame( 'Pat Example', $data['meta']['mhba_auction_contact_person'] );
		$this->assertSame( 'pat@example.com', $data['meta']['mhba_auction_email'] );
		$this->assertSame( '555-0100', $data['meta']['mhba_auction_phone'] );
		$this->assertSame( "1 Hive Lane\nAnytown, MN 55555", $data['meta']['mhba_auction_address'] );
		$this->assertSame( 'Gives honey every year.', $data['meta']['mhba_auction_notes'] );
	}

	public function test_non_ascii_name_with_ampersand_round_trips_exactly() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->create_donor(
			'Brød & Honning',
			array(
				'mhba_auction_organisation'   => 'Brød & Honning Café',
				'mhba_auction_contact_person' => 'Søren Ærø',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$donor = get_post( $response->get_data()['id'] );
		$this->assertSame( 'Brød & Honning', $donor->post_title );
		$this->assertSame( 'Brød & Honning Café', get_post_meta( $donor->ID, 'mhba_auction_organisation', true ) );
		$this->assertSame( 'Søren Ærø', get_post_meta( $donor->ID, 'mhba_auction_contact_person', true ) );
	}

	public function test_non_ascii_contact_details_survive_an_edit_and_reload() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );
		$donor_id = $this->create_donor( 'Example Apiary' )->get_data()['id'];
		$details  = array(
			'mhba_auction_contact_person' => 'Zoë Ærø',
			'mhba_auction_address'        => "Storgata 5 & 7\nTromsø",
			'mhba_auction_notes'          => 'Brød & Honning, "every year"',
		);

		$this->dispatch( 'POST', self::ROUTE . '/' . $donor_id, array( 'meta' => $details ) );
		$reloaded = $this->dispatch( 'GET', self::ROUTE . '/' . $donor_id, array( 'context' => 'edit' ) );

		$this->assertSame( $details, array_intersect_key( $reloaded->get_data()['meta'], $details ) );
	}

	public function test_invalid_email_is_rejected() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->create_donor( 'Example Apiary', array( 'mhba_auction_email' => 'not-an-email' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 0, (int) wp_count_posts( MHBA_Auction_Donors::POST_TYPE )->publish );
	}

	public function test_invalid_email_error_names_the_email_field_so_the_form_can_show_it_there() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->create_donor( 'Example Apiary', array( 'mhba_auction_email' => 'not-an-email' ) );

		$error = $response->as_error();
		$this->assertSame( 'rest_invalid_param', $error->get_error_code() );
		$this->assertSame(
			array( 'mhba_auction_email' => 'The Donor email is not a valid email address.' ),
			$error->get_error_data()['params']
		);
	}

	public function test_email_can_be_left_empty() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->create_donor( 'Example Apiary', array( 'mhba_auction_email' => '' ) );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( '', $response->get_data()['meta']['mhba_auction_email'] );
	}

	private function make_donor( string $name = 'Example Apiary' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => $name,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * @dataProvider readers_without_manage_capability
	 */
	public function test_cannot_list_donors_without_manage_capability( string $role, int $status ) {
		$this->make_donor();
		if ( $role ) {
			$this->log_in_as( $role );
		}

		$response = $this->dispatch( 'GET', self::ROUTE );

		$this->assertErrorResponse( 'rest_forbidden_context', $response, $status );
	}

	/**
	 * @dataProvider readers_without_manage_capability
	 */
	public function test_cannot_read_a_donor_without_manage_capability( string $role, int $status ) {
		$donor_id = $this->make_donor();
		if ( $role ) {
			$this->log_in_as( $role );
		}

		$response = $this->dispatch( 'GET', self::ROUTE . '/' . $donor_id );

		$this->assertErrorResponse( 'rest_forbidden_context', $response, $status );
	}

	public static function readers_without_manage_capability(): array {
		return array(
			'logged out'        => array( '', 401 ),
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER, 403 ),
			'editor'            => array( 'editor', 403 ),
		);
	}

	public function test_auction_manager_can_list_donors() {
		$this->make_donor( 'Example Apiary' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->dispatch( 'GET', self::ROUTE );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'Example Apiary' ), wp_list_pluck( wp_list_pluck( $response->get_data(), 'title' ), 'rendered' ) );
	}

	public function test_rest_search_matches_contact_details() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );
		$this->create_donor( 'Example Apiary', array( MHBA_Auction_Donors::CONTACT_PERSON => 'Pat Sample' ) );
		$this->create_donor( 'Another Apiary' );

		$response = $this->dispatch( 'GET', self::ROUTE, array( 'search' => 'Pat Sample' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'Example Apiary' ), wp_list_pluck( wp_list_pluck( $response->get_data(), 'title' ), 'rendered' ) );
	}

	public function test_auction_manager_can_edit_and_delete_a_donor() {
		$donor_id = $this->make_donor( 'Example Apiary' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$edit = $this->dispatch(
			'POST',
			self::ROUTE . '/' . $donor_id,
			array(
				'title' => 'Example Apiary Two',
				'meta'  => array( MHBA_Auction_Donors::PHONE => '555-0199' ),
			)
		);
		$this->assertSame( 200, $edit->get_status() );
		$this->assertSame( 'Example Apiary Two', get_post( $donor_id )->post_title );
		$this->assertSame( '555-0199', get_post_meta( $donor_id, MHBA_Auction_Donors::PHONE, true ) );

		$delete = $this->dispatch( 'DELETE', self::ROUTE . '/' . $donor_id, array( 'force' => true ) );
		$this->assertSame( 200, $delete->get_status() );
		$this->assertNull( get_post( $donor_id ) );
	}

	public function test_editing_a_donor_with_an_invalid_email_changes_nothing() {
		$donor_id = $this->make_donor( 'Example Apiary' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->dispatch(
			'POST',
			self::ROUTE . '/' . $donor_id,
			array(
				'title' => 'Renamed',
				'meta'  => array( MHBA_Auction_Donors::EMAIL => 'not-an-email' ),
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Example Apiary', get_post( $donor_id )->post_title );
	}

	/**
	 * @dataProvider writers_without_manage_capability
	 */
	public function test_cannot_create_edit_or_delete_donors_without_manage_capability( string $role ) {
		$donor_id = $this->make_donor( 'Example Apiary' );
		$this->log_in_as( $role );

		$this->assertErrorResponse( 'rest_cannot_create', $this->create_donor( 'Another Apiary' ), 403 );
		$this->assertErrorResponse(
			'rest_cannot_edit',
			$this->dispatch( 'POST', self::ROUTE . '/' . $donor_id, array( 'title' => 'Renamed' ) ),
			403
		);
		$this->assertErrorResponse(
			'rest_cannot_delete',
			$this->dispatch( 'DELETE', self::ROUTE . '/' . $donor_id, array( 'force' => true ) ),
			403
		);
		$this->assertSame( 'Example Apiary', get_post( $donor_id )->post_title );
	}

	public static function writers_without_manage_capability(): array {
		return array(
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER ),
			'editor'            => array( 'editor' ),
		);
	}

	public function test_donors_are_not_queryable_on_the_front_end() {
		$this->make_donor( 'Example Apiary' );

		$this->go_to( home_url( '/?' . MHBA_Auction_Donors::POST_TYPE . '=example-apiary' ) );
		$this->assertFalse( is_singular( MHBA_Auction_Donors::POST_TYPE ) );
		$this->assertSame( array(), $GLOBALS['wp_query']->posts );

		$this->go_to( home_url( '/?s=Apiary' ) );
		$this->assertSame( array(), $GLOBALS['wp_query']->posts );
	}

	public function test_front_end_requests_cannot_ask_for_the_donor_post_type() {
		// Parsed the way a real request is: go_to() passes the query string
		// as extra query vars, which core lets set post_type unchecked.
		$_GET = array( 'post_type' => MHBA_Auction_Donors::POST_TYPE );
		$wp   = new WP();

		$wp->parse_request();

		$this->assertArrayNotHasKey( 'post_type', $wp->query_vars );
	}

	public function test_contact_details_are_stripped_of_markup() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->create_donor(
			'<script>alert(1)</script>Example Apiary',
			array(
				'mhba_auction_organisation' => '<b>Example</b> Apiary LLC',
				'mhba_auction_notes'        => "Line one <img src=x onerror=alert(1)>\nLine two",
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$donor_id = $response->get_data()['id'];
		$this->assertSame( 'Example Apiary', get_post( $donor_id )->post_title );
		$this->assertSame( 'Example Apiary LLC', get_post_meta( $donor_id, 'mhba_auction_organisation', true ) );
		$this->assertSame( "Line one \nLine two", get_post_meta( $donor_id, 'mhba_auction_notes', true ) );
	}
}
