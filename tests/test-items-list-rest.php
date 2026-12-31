<?php
/**
 * The Items list over REST, as the catalogue block reads it: one Event's
 * Items, each with its Donor's name, Package number and photo, in a fixed
 * number of queries. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Items_List_REST extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Items::POST_TYPE;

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
		$request = new WP_REST_Request( 'POST', '/wp/v2/' . MHBA_Auction_Donors::POST_TYPE );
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
	 * @param array<string, mixed> $extra Other request fields (e.g. the Event).
	 */
	private function create_item( string $description, int $donor_id, array $extra = array() ): int {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params(
			array_merge(
				array(
					'title'  => $description,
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
	 * The list the catalogue block asks for: one Event's Items.
	 */
	private function list_items( int $event_id ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params(
			array(
				'context'                     => 'edit',
				'per_page'                    => 100,
				MHBA_Auction_Events::TAXONOMY => $event_id,
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * @return array<int, array<string, mixed>> The listed Items, by ID.
	 */
	private function listed_by_id( int $event_id ): array {
		$response = $this->list_items( $event_id );
		$this->assertSame( 200, $response->get_status() );
		return array_column( $response->get_data(), null, 'id' );
	}

	public function test_each_listed_item_shows_its_donors_name_and_package_number() {
		$item_id = $this->create_item( 'Brød & Honning basket', $this->create_donor( 'Café Zoë' ) );

		$listed = $this->listed_by_id( $this->event_id )[ $item_id ];

		$this->assertSame( 'Brød & Honning basket', $listed['title']['raw'] );
		$this->assertSame( 'Café Zoë', $listed['mhba_auction_donor_name'] );
		$this->assertSame( 'P1', $listed['mhba_auction_package_label'] );
	}

	public function test_the_list_holds_only_the_chosen_events_items() {
		$donor_id   = $this->create_donor( 'Example Apiary' );
		$this_year  = $this->create_item( 'Example honey', $donor_id );
		$other_year = $this->create_item(
			'Example candles',
			$donor_id,
			array( MHBA_Auction_Events::TAXONOMY => array( $this->create_event( 'Example Banquet 2026' ) ) )
		);

		$listed = array_keys( $this->listed_by_id( $this->event_id ) );

		$this->assertSame( array( $this_year ), $listed );
		$this->assertNotContains( $other_year, $listed );
	}

	/**
	 * Database queries one list request makes from a cold object cache.
	 */
	private function queries_to_list(): int {
		global $wpdb;
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->assertSame( 200, $this->list_items( $this->event_id )->get_status() );
		return $wpdb->num_queries - $before;
	}

	private function add_items_with_new_donors_and_photos( int $count ): void {
		for ( $i = 1; $i <= $count; $i++ ) {
			$photo_id = self::factory()->attachment->create_object(
				"example-{$i}.jpg",
				0,
				array( 'post_mime_type' => 'image/jpeg' )
			);
			$this->create_item( "Example item {$i}", $this->create_donor( "Example Apiary {$i}" ), array( 'featured_media' => $photo_id ) );
		}
	}

	public function test_listing_more_items_takes_no_more_queries() {
		$this->add_items_with_new_donors_and_photos( 2 );
		$for_two = $this->queries_to_list();

		$this->add_items_with_new_donors_and_photos( 4 );
		$for_six = $this->queries_to_list();

		$this->assertNotContains( null, array_column( $this->listed_by_id( $this->event_id ), 'mhba_auction_photo' ) );
		$this->assertSame( $for_two, $for_six );
	}
}
