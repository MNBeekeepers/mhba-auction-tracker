<?php
/**
 * Packages over REST, as the catalogue page's Packages view and Item form
 * use them: listing an Event's Packages with what they hold, renaming one,
 * and a refused move. The grouping rules are in test-packages.php. All data
 * is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Packages_REST extends WP_Test_REST_TestCase {

	const ITEMS    = '/wp/v2/' . MHBA_Auction_Items::POST_TYPE;
	const PACKAGES = '/wp/v2/' . MHBA_Auction_Packages::POST_TYPE;

	private int $event_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		MHBA_Auction_Packages::register();
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );
		$this->event_id = $this->create_event( 'Example Banquet 2027' );
		update_option( MHBA_Auction_Events::CURRENT_OPTION, $this->event_id );
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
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
	 * Create an Item over REST, which makes its Package of one.
	 *
	 * @param array<string, mixed> $meta  Item details.
	 * @param array<string, mixed> $extra Other request fields (e.g. the Event).
	 */
	private function create_item( string $description, array $meta = array(), array $extra = array() ): int {
		$response = $this->dispatch(
			'POST',
			self::ITEMS,
			array(
				'title'  => $description,
				'status' => 'publish',
				'meta'   => $meta,
			) + $extra
		);
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	private function package_of( int $item_id ): int {
		return $this->dispatch( 'GET', self::ITEMS . '/' . $item_id, array( 'context' => 'edit' ) )->get_data()['meta'][ MHBA_Auction_Items::PACKAGE ];
	}

	private function move( int $item_id, int $package_id ): WP_REST_Response {
		return $this->dispatch( 'POST', self::ITEMS . '/' . $item_id, array( 'meta' => array( MHBA_Auction_Items::PACKAGE => $package_id ) ) );
	}

	/**
	 * The list the catalogue page asks for: one Event's Packages. Its _fields
	 * leave out _links, where core checks who can delete each Package.
	 */
	private function list_packages( int $event_id ): WP_REST_Response {
		return $this->dispatch(
			'GET',
			self::PACKAGES,
			array(
				'context'                     => 'edit',
				'per_page'                    => 100,
				'_fields'                     => 'id,title,meta,mhba_auction_contents',
				MHBA_Auction_Events::TAXONOMY => $event_id,
			)
		);
	}

	/**
	 * @return array<int, array<string, mixed>> The Event's listed Packages, by ID.
	 */
	private function listed_by_id( int $event_id ): array {
		$response = $this->list_packages( $event_id );
		$this->assertSame( 200, $response->get_status() );
		return array_column( $response->get_data(), null, 'id' );
	}

	public function test_each_listed_package_shows_its_number_title_items_and_total_value() {
		$extractor = $this->create_item( 'Honey extractor', array( MHBA_Auction_Items::ESTIMATED_VALUE => 199.5 ) );
		$knife     = $this->create_item( 'Brød & Honning knife', array( MHBA_Auction_Items::ESTIMATED_VALUE => 20.25 ) );
		$mittens   = $this->create_item(
			'Mittens',
			array(
				MHBA_Auction_Items::QUANTITY        => 6,
				MHBA_Auction_Items::ESTIMATED_VALUE => 60,
			)
		);
		$kit       = $this->package_of( $extractor );
		$this->assertSame( 200, $this->move( $knife, $kit )->get_status() );

		$listed = $this->listed_by_id( $this->event_id );

		$this->assertEqualSets( array( $kit, $this->package_of( $mittens ) ), array_keys( $listed ), 'The Package the knife left is gone.' );
		$this->assertSame( 1, $listed[ $kit ]['meta'][ MHBA_Auction_Packages::NUMBER ] );
		$this->assertSame( 'Honey extractor', $listed[ $kit ]['title']['raw'] );
		$this->assertSame(
			array(
				'label'                 => 'P1',
				'items'                 => array(
					array(
						'id'     => $extractor,
						'number' => 1,
						'title'  => 'Honey extractor',
						'value'  => 199.5,
					),
					array(
						'id'     => $knife,
						'number' => 2,
						'title'  => 'Brød & Honning knife',
						'value'  => 20.25,
					),
				),
				'total_estimated_value' => 219.75,
				'sells_in_parts'        => false,
			),
			$listed[ $kit ]['mhba_auction_contents']
		);
		$this->assertTrue( $listed[ $this->package_of( $mittens ) ]['mhba_auction_contents']['sells_in_parts'] );
	}

	public function test_the_list_holds_only_the_chosen_events_packages() {
		$mine = $this->create_item( 'Jar of honey' );
		$this->create_item( 'Old smoker', array(), array( MHBA_Auction_Events::TAXONOMY => array( $this->create_event( 'Example Banquet 2026' ) ) ) );

		$this->assertSame( array( $this->package_of( $mine ) ), array_keys( $this->listed_by_id( $this->event_id ) ) );
	}

	private function queries_to_list(): int {
		global $wpdb;
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->assertSame( 200, $this->list_packages( $this->event_id )->get_status() );
		return $wpdb->num_queries - $before;
	}

	public function test_listing_more_packages_takes_no_more_queries() {
		$this->create_item( 'Jar of honey 1' );
		$this->create_item( 'Jar of honey 2' );
		$short = $this->queries_to_list();

		foreach ( range( 3, 8 ) as $i ) {
			$this->create_item( "Jar of honey {$i}" );
		}

		$this->assertSame( $short, $this->queries_to_list() );
		$this->assertCount( 8, $this->listed_by_id( $this->event_id ) );
	}

	public function test_a_manager_can_rename_a_package() {
		$package_id = $this->package_of( $this->create_item( 'Honey extractor' ) );
		$title      = 'Brød & Honning “starter” kit';

		$response = $this->dispatch( 'POST', self::PACKAGES . '/' . $package_id, array( 'title' => $title ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $title, $this->listed_by_id( $this->event_id )[ $package_id ]['title']['raw'] );
	}

	/**
	 * @dataProvider blank_titles
	 *
	 * @param mixed $blank The title sent.
	 */
	public function test_a_blank_package_title_is_refused( $blank ) {
		$package_id = $this->package_of( $this->create_item( 'Honey extractor' ) );

		$response = $this->dispatch( 'POST', self::PACKAGES . '/' . $package_id, array( 'title' => $blank ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Please give the Package a title.', $response->get_data()['message'] );
		$this->assertSame( 'Honey extractor', $this->listed_by_id( $this->event_id )[ $package_id ]['title']['raw'] );
	}

	/**
	 * @return array<string, array<int, mixed>>
	 */
	public static function blank_titles(): array {
		return array(
			'empty'                => array( '' ),
			'spaces of any kind'   => array( " \u{00A0}\u{2003}" ),
			'markup with no words' => array( '<b></b>' ),
			'as an object'         => array( array( 'raw' => ' ' ) ),
		);
	}

	public function test_a_refused_move_is_reported_on_the_package_field_and_nothing_changes() {
		$item_id = $this->create_item( 'Honey extractor' );
		$own     = $this->package_of( $item_id );
		$gone    = $this->create_item( 'Knife' );
		$deleted = $this->package_of( $gone );
		$this->assertSame( 200, $this->dispatch( 'DELETE', self::ITEMS . '/' . $gone, array( 'force' => true ) )->get_status() );
		$elsewhere = $this->package_of( $this->create_item( 'Old smoker', array(), array( MHBA_Auction_Events::TAXONOMY => array( $this->create_event( 'Example Banquet 2026' ) ) ) ) );

		$refusals = array(
			$deleted   => 'Please choose one of the Packages.',
			$elsewhere => "An Item can only join a Package in the Item's own Event.",
		);
		foreach ( $refusals as $package_id => $message ) {
			$response = $this->dispatch(
				'POST',
				self::ITEMS . '/' . $item_id,
				array(
					'title' => 'Renamed extractor',
					'meta'  => array( MHBA_Auction_Items::PACKAGE => $package_id ),
				)
			);

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( array( MHBA_Auction_Items::PACKAGE => $message ), $response->get_data()['data']['params'] );
			$listed = $this->listed_by_id( $this->event_id );
			$this->assertSame( array( $own ), array_keys( $listed ) );
			$this->assertSame( array( 'Honey extractor' ), array_column( $listed[ $own ]['mhba_auction_contents']['items'], 'title' ) );
		}
	}

	public function test_auction_volunteers_cannot_list_or_rename_packages() {
		$package_id = $this->package_of( $this->create_item( 'Honey extractor' ) );
		$this->log_in_as( MHBA_Auction_Roles::VOLUNTEER );

		$this->assertSame( 403, $this->list_packages( $this->event_id )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'POST', self::PACKAGES . '/' . $package_id, array( 'title' => 'Mine now' ) )->get_status() );
		$this->assertSame( 'Honey extractor', get_post_field( 'post_title', $package_id, 'raw' ) );
	}

	public function test_renaming_a_package_that_is_gone_says_so_in_plain_words() {
		$item_id    = $this->create_item( 'Honey extractor' );
		$package_id = $this->package_of( $item_id );
		$this->dispatch( 'DELETE', self::ITEMS . '/' . $item_id, array( 'force' => true ) );

		$response = $this->dispatch( 'POST', self::PACKAGES . '/' . $package_id, array( 'title' => 'Extraction starter kit' ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( "This Package isn't there any more. It may have been deleted.", $response->get_data()['message'] );
	}
}
