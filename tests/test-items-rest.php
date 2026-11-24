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
}
