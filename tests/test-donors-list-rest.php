<?php
/**
 * The Donors list over REST, as the Donors block reads it: each Donor with
 * how many Items they've given in the Current Event, in a fixed number of
 * queries. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Donors_List_REST extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Donors::POST_TYPE;

	const COUNT = 'mhba_auction_current_event_items';

	private int $event_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		MHBA_Auction_Packages::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		$this->event_id = $this->create_event( 'Example Banquet 2027' );
		update_option( MHBA_Auction_Events::CURRENT_OPTION, $this->event_id );
	}

	private function create_event( string $name ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => MHBA_Auction_Events::TAXONOMY,
				'name'     => $name,
			)
		);
	}

	private function create_donor( string $name ): int {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params(
			array(
				'title'  => $name,
				'status' => 'publish',
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	/**
	 * @param array<string, mixed> $extra Other request fields (e.g. the Event or status).
	 */
	private function create_item( int $donor_id, array $extra = array() ): int {
		$request = new WP_REST_Request( 'POST', '/wp/v2/' . MHBA_Auction_Items::POST_TYPE );
		$request->set_body_params(
			array_merge(
				array(
					'title'  => 'Example honey',
					'status' => 'publish',
					'meta'   => array( MHBA_Auction_Items::DONOR => $donor_id ),
				),
				$extra
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	/**
	 * The list the Donors block asks for.
	 */
	private function list_donors(): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params(
			array(
				'context'  => 'edit',
				'per_page' => 100,
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * @return array<int, int> Each listed Donor's Current Event Item count, by Donor ID.
	 */
	private function counts_by_donor(): array {
		$response = $this->list_donors();
		$this->assertSame( 200, $response->get_status() );
		$counts = array_column( $response->get_data(), self::COUNT, 'id' );
		ksort( $counts );
		return $counts;
	}

	public function test_each_listed_donor_shows_how_many_items_they_gave_in_the_current_event() {
		$busy  = $this->create_donor( 'Example Apiary' );
		$quiet = $this->create_donor( 'Example Candle Co.' );
		$this->create_item( $busy );
		$this->create_item( $busy, array( 'status' => 'draft' ) );
		$this->create_item( $busy, array( MHBA_Auction_Events::TAXONOMY => array( $this->create_event( 'Example Banquet 2026' ) ) ) );
		wp_trash_post( $this->create_item( $busy ) );

		$this->assertSame(
			array(
				$busy  => 2,
				$quiet => 0,
			),
			$this->counts_by_donor()
		);
	}

	/**
	 * Asking for only the count, from the list or one Donor, still needs the
	 * manage capability.
	 *
	 * @dataProvider readers_without_manage_capability
	 */
	public function test_item_count_is_hidden_from_readers_without_manage_capability( string $role, int $status ) {
		$donor_id = $this->create_donor( 'Example Apiary' );
		$this->create_item( $donor_id );
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );

		foreach ( array( self::ROUTE, self::ROUTE . '/' . $donor_id ) as $route ) {
			$request = new WP_REST_Request( 'GET', $route );
			$request->set_query_params( array( '_fields' => 'id,' . self::COUNT ) );
			$response = rest_get_server()->dispatch( $request );

			$this->assertErrorResponse( 'rest_forbidden_context', $response, $status );
			$this->assertStringNotContainsString( self::COUNT, wp_json_encode( $response->get_data() ) );
		}
	}

	public static function readers_without_manage_capability(): array {
		return array(
			'logged out'        => array( '', 401 ),
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER, 403 ),
			'editor'            => array( 'editor', 403 ),
		);
	}

	public function test_with_no_current_event_every_donor_shows_none() {
		$donor_id = $this->create_donor( 'Example Apiary' );
		$this->create_item( $donor_id );
		delete_option( MHBA_Auction_Events::CURRENT_OPTION );

		$this->assertSame( array( $donor_id => 0 ), $this->counts_by_donor() );
	}

	/**
	 * Database queries one list request makes from a cold object cache.
	 */
	private function queries_to_list(): int {
		global $wpdb;
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->assertSame( 200, $this->list_donors()->get_status() );
		return $wpdb->num_queries - $before;
	}

	private function add_donors_with_an_item( int $count ): void {
		for ( $i = 1; $i <= $count; $i++ ) {
			$this->create_item( $this->create_donor( "Example Apiary {$i}" ) );
		}
	}

	public function test_listing_more_donors_takes_no_more_queries() {
		$this->add_donors_with_an_item( 2 );
		$for_two = $this->queries_to_list();

		$this->add_donors_with_an_item( 4 );
		$for_six = $this->queries_to_list();

		$this->assertSame( $for_two, $for_six );
	}
}
