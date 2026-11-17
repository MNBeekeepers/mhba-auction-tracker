<?php
/**
 * Events: who can write them over REST, and that they stay off the front end.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Events_Access extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/mhba_auction_event';

	private function create_event_as( string $role, string $name ): WP_REST_Response {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params( array( 'name' => $name ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_administrator_can_create_event_over_rest() {
		$response = $this->create_event_as( 'administrator', '2027' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( '2027', MHBA_Auction_Events::current()->name );
	}

	public function test_user_without_manage_capability_cannot_create_event_over_rest() {
		$response = $this->create_event_as( 'editor', '2027' );

		$this->assertErrorResponse( 'rest_cannot_create', $response, 403 );
		$this->assertNull( MHBA_Auction_Events::current() );
	}

	public function test_user_without_manage_capability_cannot_rename_event_over_rest() {
		$event_id = self::factory()->term->create(
			array(
				'taxonomy' => 'mhba_auction_event',
				'name'     => '2027',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$request = new WP_REST_Request( 'POST', self::ROUTE . '/' . $event_id );
		$request->set_body_params( array( 'name' => 'Renamed' ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_cannot_update', $response, 403 );
		$this->assertSame( '2027', get_term( $event_id )->name );
	}

	public function test_events_are_not_queryable_on_the_front_end() {
		self::factory()->term->create(
			array(
				'taxonomy' => 'mhba_auction_event',
				'name'     => '2027',
			)
		);

		$this->go_to( home_url( '/?mhba_auction_event=2027' ) );

		$this->assertFalse( is_tax( 'mhba_auction_event' ) );
		$this->assertSame( '', get_query_var( 'mhba_auction_event' ) );
	}
}
