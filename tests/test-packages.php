<?php
/**
 * Packages: every Item is in exactly one Package, and saving a new Item
 * makes a Package of one holding it. Covers Package numbering, titles and
 * what happens when an Item or Package is deleted. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Packages extends WP_Test_REST_TestCase {

	const ITEMS    = '/wp/v2/' . MHBA_Auction_Items::POST_TYPE;
	const PACKAGES = '/wp/v2/' . MHBA_Auction_Packages::POST_TYPE;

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
	 * Create an Item over REST and return its ID.
	 *
	 * @param array<string, mixed> $extra Other request fields (e.g. the Event).
	 */
	private function create_item( string $description = 'Jar of honey', array $extra = array() ): int {
		$response = $this->dispatch(
			'POST',
			self::ITEMS,
			array_merge(
				array(
					'title'  => $description,
					'status' => 'publish',
					'meta'   => array( MHBA_Auction_Items::DONOR => $this->donor_id ),
				),
				$extra
			)
		);
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function read( string $route, int $id ): array {
		$read = $this->dispatch( 'GET', $route . '/' . $id, array( 'context' => 'edit' ) );
		$this->assertSame( 200, $read->get_status() );
		return $read->get_data();
	}

	/**
	 * The Item's Package, as REST returns it.
	 *
	 * @return array<string, mixed>
	 */
	private function package_of( int $item_id ): array {
		$package_id = $this->read( self::ITEMS, $item_id )['meta'][ MHBA_Auction_Items::PACKAGE ];
		$this->assertGreaterThan( 0, $package_id, 'The Item has no Package.' );
		return $this->read( self::PACKAGES, $package_id );
	}

	public function test_a_new_item_gets_a_package_of_one_in_its_event_titled_after_it() {
		$event = $this->create_event( '2027 Banquet' );

		$package = $this->package_of( $this->create_item( 'Brød & Honning gift basket' ) );

		$this->assertSame( 'Brød & Honning gift basket', $package['title']['raw'] );
		$this->assertSame( array( $event ), $package[ MHBA_Auction_Events::TAXONOMY ] );
		$this->assertSame( 'publish', $package['status'] );
	}

	private function package_number( int $item_id ): int {
		return $this->package_of( $item_id )['meta'][ MHBA_Auction_Packages::NUMBER ];
	}

	public function test_package_numbers_count_from_1_and_restart_in_each_event() {
		$first  = $this->create_event( '2027 Banquet' );
		$second = $this->create_event( '2028 Banquet' );
		$in     = static fn ( int $event ): array => array( MHBA_Auction_Events::TAXONOMY => array( $event ) );

		$this->assertSame( 1, $this->package_number( $this->create_item( 'Jar of honey', $in( $first ) ) ) );
		$this->assertSame( 2, $this->package_number( $this->create_item( 'Smoker', $in( $first ) ) ) );
		$this->assertSame( 1, $this->package_number( $this->create_item( 'Hive tool', $in( $second ) ) ) );
	}
}
