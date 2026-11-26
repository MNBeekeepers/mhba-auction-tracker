<?php
/**
 * The Current Event over REST: who can read it, who can change it, and the
 * Current Event rules from GLOSSARY.md. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Current_Event_REST extends WP_Test_REST_TestCase {

	const ROUTE = '/mhba-auction/v1/current-event';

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

	private function read(): WP_REST_Response {
		return rest_get_server()->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );
	}

	/**
	 * @param mixed $id The Event ID to send.
	 */
	private function choose( $id ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params( array( 'id' => $id ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_manager_makes_another_event_current() {
		$this->make_event( 'Example Banquet 2027' );
		$other = $this->make_event( 'Example Banquet 2028' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->choose( $other );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'id'   => $other,
				'name' => 'Example Banquet 2028',
			),
			$response->get_data()
		);
		$this->assertSame( $other, MHBA_Auction_Events::current_id() );
	}

	/**
	 * @return array<string, array{string, int}>
	 */
	public static function data_non_managers(): array {
		return array(
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER, 403 ),
			'member'            => array( 'subscriber', 403 ),
			'logged out'        => array( '', 401 ),
		);
	}

	/**
	 * @dataProvider data_non_managers
	 */
	public function test_non_managers_cannot_change_the_current_event( string $role, int $status ) {
		$current = $this->make_event( 'Example Banquet 2027' );
		$other   = $this->make_event( 'Example Banquet 2028' );
		if ( $role ) {
			$this->log_in_as( $role );
		} else {
			wp_set_current_user( 0 );
		}

		$this->assertErrorResponse( 'rest_forbidden', $this->choose( $other ), $status );
		$this->assertSame( $current, MHBA_Auction_Events::current_id() );
	}

	/**
	 * @return array<string, array{callable(): int}>
	 */
	public static function data_not_events(): array {
		return array(
			'unknown ID'    => array( fn() => 999999 ),
			'zero'          => array( fn() => 0 ),
			'a category ID' => array( fn() => self::factory()->category->create() ),
		);
	}

	/**
	 * @dataProvider data_not_events
	 *
	 * @param callable(): int $not_an_event Makes the ID to send.
	 */
	public function test_choosing_something_that_is_not_an_event_is_refused( callable $not_an_event ) {
		$current = $this->make_event( 'Example Banquet 2027' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$this->assertErrorResponse( 'rest_invalid_param', $this->choose( $not_an_event() ), 400 );
		$this->assertSame( $current, MHBA_Auction_Events::current_id() );
	}

	public function test_manager_reads_the_current_event() {
		$event_id = $this->make_event( 'Example Banquet 2027' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->read();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'id'   => $event_id,
				'name' => 'Example Banquet 2027',
			),
			$response->get_data()
		);
	}

	public function test_event_name_with_ampersand_and_non_ascii_comes_back_as_typed() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );
		$request = new WP_REST_Request( 'POST', '/wp/v2/' . MHBA_Auction_Events::TAXONOMY );
		$request->set_body_params( array( 'name' => 'Brød & Honning 2027' ) );
		rest_get_server()->dispatch( $request );

		$this->assertSame( 'Brød & Honning 2027', $this->read()->get_data()['name'] );
	}

	public function test_volunteer_reads_the_current_event() {
		$this->make_event( 'Example Banquet 2027' );
		$this->log_in_as( MHBA_Auction_Roles::VOLUNTEER );

		$response = $this->read();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Example Banquet 2027', $response->get_data()['name'] );
	}

	public function test_reading_with_no_event_yet_gives_no_current_event() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$response = $this->read();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'id'   => 0,
				'name' => '',
			),
			$response->get_data()
		);
	}

	public function test_after_the_current_event_is_deleted_no_other_event_is_picked() {
		$this->make_event( 'Example Banquet 2027' );
		$this->make_event( 'Example Banquet 2026' );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );
		wp_delete_term( MHBA_Auction_Events::current_id(), MHBA_Auction_Events::TAXONOMY );

		$this->assertSame( 0, $this->read()->get_data()['id'] );
	}

	public function test_member_without_an_auction_role_cannot_read_the_current_event() {
		$this->make_event( 'Example Banquet 2027' );
		$this->log_in_as( 'subscriber' );

		$this->assertErrorResponse( 'rest_forbidden', $this->read(), 403 );
	}

	public function test_logged_out_visitor_cannot_read_the_current_event() {
		$this->make_event( 'Example Banquet 2027' );
		wp_set_current_user( 0 );

		$this->assertErrorResponse( 'rest_forbidden', $this->read(), 401 );
	}
}
