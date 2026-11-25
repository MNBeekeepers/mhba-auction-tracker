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

	/**
	 * Refused before anything is saved, so the title change is lost too.
	 */
	public function test_a_package_number_cannot_be_set_by_hand() {
		$this->create_event( '2027 Banquet' );
		$package_id = $this->package_of( $this->create_item( 'Jar of honey' ) )['id'];

		$response = $this->dispatch(
			'POST',
			self::PACKAGES . '/' . $package_id,
			array(
				'title' => 'Honey hamper',
				'meta'  => array( MHBA_Auction_Packages::NUMBER => 99 ),
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$package = $this->read( self::PACKAGES, $package_id );
		$this->assertSame( 1, $package['meta'][ MHBA_Auction_Packages::NUMBER ] );
		$this->assertSame( 'Jar of honey', $package['title']['raw'] );
	}

	public function test_an_items_package_cannot_be_set_by_hand() {
		$this->create_event( '2027 Banquet' );
		$first  = $this->create_item( 'Jar of honey' );
		$second = $this->create_item( 'Smoker' );
		$own    = $this->package_of( $second )['id'];

		$response = $this->dispatch(
			'POST',
			self::ITEMS . '/' . $second,
			array( 'meta' => array( MHBA_Auction_Items::PACKAGE => $this->package_of( $first )['id'] ) )
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $own, $this->package_of( $second )['id'] );
	}

	/**
	 * Until Packages can hold several Items, a Package only comes from its
	 * Item: an empty one would be a Package with nothing to sell.
	 */
	public function test_a_package_cannot_be_created_on_its_own() {
		$this->create_event( '2027 Banquet' );

		$response = $this->dispatch(
			'POST',
			self::PACKAGES,
			array(
				'title'  => 'Empty hamper',
				'status' => 'publish',
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( current_user_can( get_post_type_object( MHBA_Auction_Packages::POST_TYPE )->cap->create_posts ) );
	}

	public function test_a_packages_event_cannot_be_set_apart_from_its_items() {
		$first      = $this->create_event( '2027 Banquet' );
		$second     = $this->create_event( '2028 Banquet' );
		$package_id = $this->package_of( $this->create_item() )['id'];

		$response = $this->dispatch( 'POST', self::PACKAGES . '/' . $package_id, array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( $first ), $this->read( self::PACKAGES, $package_id )[ MHBA_Auction_Events::TAXONOMY ] );
	}

	public function test_an_unedited_package_title_follows_its_items_description() {
		$this->create_event( '2027 Banquet' );
		$item = $this->create_item( 'Jar of hony' );

		$this->dispatch( 'POST', self::ITEMS . '/' . $item, array( 'title' => 'Jar of honey' ) );

		$this->assertSame( 'Jar of honey', $this->package_of( $item )['title']['raw'] );
	}

	public function test_an_edited_package_title_is_kept_when_its_item_is_renamed() {
		$this->create_event( '2027 Banquet' );
		$item       = $this->create_item( 'Jar of honey' );
		$package_id = $this->package_of( $item )['id'];

		$edit = $this->dispatch( 'POST', self::PACKAGES . '/' . $package_id, array( 'title' => 'Brød & Honning <b>hamper</b>' ) );
		$this->dispatch( 'POST', self::ITEMS . '/' . $item, array( 'title' => 'Two jars of honey' ) );

		$this->assertSame( 200, $edit->get_status() );
		$this->assertSame( 'Brød & Honning hamper', $this->package_of( $item )['title']['raw'] );
	}

	public function test_a_package_moves_with_its_item_and_gets_that_events_next_number() {
		$first  = $this->create_event( '2027 Banquet' );
		$second = $this->create_event( '2028 Banquet' );
		$this->create_item( 'Smoker', array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) );
		$item = $this->create_item( 'Jar of honey', array( MHBA_Auction_Events::TAXONOMY => array( $first ) ) );

		$this->dispatch( 'POST', self::ITEMS . '/' . $item, array( MHBA_Auction_Events::TAXONOMY => array( $second ) ) );

		$package = $this->package_of( $item );
		$this->assertSame( array( $second ), $package[ MHBA_Auction_Events::TAXONOMY ] );
		$this->assertSame( 2, $package['meta'][ MHBA_Auction_Packages::NUMBER ] );
	}

	public function test_an_item_with_no_event_has_a_package_with_no_number_until_it_gets_one() {
		$item = $this->create_item();
		$this->assertSame( array(), $this->package_of( $item )[ MHBA_Auction_Events::TAXONOMY ] );
		$this->assertSame( 0, $this->package_number( $item ) );

		$event = $this->create_event( '2027 Banquet' );
		$this->dispatch( 'POST', self::ITEMS . '/' . $item, array( MHBA_Auction_Events::TAXONOMY => array( $event ) ) );

		$this->assertSame( 1, $this->package_number( $item ) );
	}

	/**
	 * Any route that saves an Item (CSV import, Claude, other code) goes
	 * through wp_insert_post, not only REST.
	 */
	public function test_an_item_saved_outside_rest_gets_a_package_of_one() {
		$event = $this->create_event( '2027 Banquet' );

		$item = wp_insert_post(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_title'  => 'Hive tool',
				'post_status' => 'publish',
				'meta_input'  => array( MHBA_Auction_Items::DONOR => $this->donor_id ),
			)
		);

		$package = $this->package_of( $item );
		$this->assertSame( 'Hive tool', $package['title']['raw'] );
		$this->assertSame( array( $event ), $package[ MHBA_Auction_Events::TAXONOMY ] );
		$this->assertSame( 1, $package['meta'][ MHBA_Auction_Packages::NUMBER ] );
	}

	public function test_trashing_an_item_trashes_its_package_of_one() {
		$this->create_event( '2027 Banquet' );
		$item       = $this->create_item();
		$package_id = $this->package_of( $item )['id'];

		$this->assertSame( 200, $this->dispatch( 'DELETE', self::ITEMS . '/' . $item )->get_status() );

		$this->assertSame( 'trash', get_post_status( $package_id ) );
	}

	public function test_restoring_an_item_restores_its_package() {
		$this->create_event( '2027 Banquet' );
		$item       = $this->create_item();
		$package_id = $this->package_of( $item )['id'];
		wp_trash_post( $item );

		wp_untrash_post( $item );

		$this->assertSame( $package_id, $this->package_of( $item )['id'] );
		$this->assertSame( 'publish', get_post_status( $package_id ) );
	}

	public function test_deleting_an_item_for_good_deletes_its_package_of_one() {
		$this->create_event( '2027 Banquet' );
		$item       = $this->create_item();
		$package_id = $this->package_of( $item )['id'];

		$this->assertSame( 200, $this->dispatch( 'DELETE', self::ITEMS . '/' . $item, array( 'force' => true ) )->get_status() );

		$this->assertNull( get_post( $package_id ) );
	}

	public function test_a_package_holding_an_item_cannot_be_trashed_or_deleted_over_rest() {
		$this->create_event( '2027 Banquet' );
		$package_id = $this->package_of( $this->create_item() )['id'];

		$this->assertSame( 403, $this->dispatch( 'DELETE', self::PACKAGES . '/' . $package_id )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'DELETE', self::PACKAGES . '/' . $package_id, array( 'force' => true ) )->get_status() );
		$this->assertSame( 'publish', get_post_status( $package_id ) );
	}

	/**
	 * Code that skips the capability check (an import, Claude) is refused too.
	 */
	public function test_a_package_holding_an_item_is_kept_when_code_trashes_or_deletes_it() {
		$this->create_event( '2027 Banquet' );
		$item       = $this->create_item();
		$package_id = $this->package_of( $item )['id'];

		wp_trash_post( $package_id );
		wp_delete_post( $package_id, true );

		$this->assertSame( 'publish', get_post_status( $package_id ) );
		$this->assertSame( $package_id, $this->package_of( $item )['id'] );
	}

	public function test_auction_volunteer_cannot_read_packages() {
		$this->create_event( '2027 Banquet' );
		$package_id = $this->package_of( $this->create_item() )['id'];
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::VOLUNTEER ) ) );

		$this->assertSame( 403, $this->dispatch( 'GET', self::PACKAGES )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'GET', self::PACKAGES . '/' . $package_id )->get_status() );
	}

	/**
	 * Packages → Trash → Delete Permanently (or Empty Trash) after the Item
	 * was trashed: the Package goes, and the Item gets a new Package of one
	 * if it's ever restored.
	 */
	public function test_a_trashed_package_whose_item_is_trashed_can_be_deleted_and_the_item_restored() {
		$this->create_event( '2027 Banquet' );
		$this->create_item( 'Smoker' );
		$item       = $this->create_item( 'Jar of honey' );
		$package_id = $this->package_of( $item )['id'];
		wp_trash_post( $item );

		$this->assertSame( 200, $this->dispatch( 'DELETE', self::PACKAGES . '/' . $package_id, array( 'force' => true ) )->get_status() );
		$this->assertNull( get_post( $package_id ) );

		wp_untrash_post( $item );
		$package = $this->package_of( $item );
		$this->assertNotSame( $package_id, $package['id'] );
		$this->assertSame( 'Jar of honey', $package['title']['raw'] );
		$this->assertSame( 3, $package['meta'][ MHBA_Auction_Packages::NUMBER ] );
	}

	public function test_saving_an_item_again_keeps_its_one_package() {
		$this->create_event( '2027 Banquet' );
		$item       = $this->create_item();
		$package_id = $this->package_of( $item )['id'];

		$this->dispatch( 'POST', self::ITEMS . '/' . $item, array( 'meta' => array( MHBA_Auction_Items::QUANTITY => 2 ) ) );
		wp_update_post(
			array(
				'ID'         => $item,
				'post_title' => 'Two jars of honey',
			)
		);

		$this->assertSame( $package_id, $this->package_of( $item )['id'] );
		$this->assertSame( 1, (int) wp_count_posts( MHBA_Auction_Packages::POST_TYPE )->publish );
	}

	/**
	 * The edit screen (a crafted post.php request) or other code can send
	 * Events for a Package; it stays in its Item's Event.
	 */
	public function test_a_package_saved_with_another_event_outside_rest_stays_in_its_items_event() {
		$first      = $this->create_event( '2027 Banquet' );
		$second     = $this->create_event( '2028 Banquet' );
		$package_id = $this->package_of( $this->create_item() )['id'];

		wp_update_post(
			array(
				'ID'        => $package_id,
				'tax_input' => array( MHBA_Auction_Events::TAXONOMY => array( $second ) ),
			)
		);

		$package = $this->read( self::PACKAGES, $package_id );
		$this->assertSame( array( $first ), $package[ MHBA_Auction_Events::TAXONOMY ] );
		$this->assertSame( 1, $package['meta'][ MHBA_Auction_Packages::NUMBER ] );
	}
}
