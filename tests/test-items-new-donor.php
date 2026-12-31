<?php
/**
 * Saving an Item with a typed new Donor name: the Items route makes the
 * Donor, or finds the existing one, in the same request. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Items_New_Donor extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Items::POST_TYPE;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		MHBA_Auction_Packages::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
	}

	private function create_donor( string $name, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => $name,
				'post_status' => $status,
			)
		);
	}

	/**
	 * @return int[] Every Donor's ID, trashed ones too.
	 */
	private function donor_ids(): array {
		return get_posts(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'trash' ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * @param array<string, mixed> $extra Other request fields.
	 */
	private function save_with_typed_donor( string $name, array $extra = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params(
			array_merge(
				array(
					'title'  => 'Jar of honey',
					'status' => 'publish',
					MHBA_Auction_Items::NEW_DONOR_NAME_PARAM => $name,
				),
				$extra
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	private function donor_of( WP_REST_Response $response ): int {
		$this->assertSame( 201, $response->get_status() );
		return (int) get_post_meta( $response->get_data()['id'], MHBA_Auction_Items::DONOR, true );
	}

	private function item_ids(): array {
		return get_posts(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
	}

	public function test_a_typed_new_donor_name_creates_one_donor_and_links_the_item() {
		$response = $this->save_with_typed_donor( 'New Apiary' );

		$donors = $this->donor_ids();
		$this->assertCount( 1, $donors );
		$this->assertSame( 'New Apiary', get_post( $donors[0] )->post_title );
		$this->assertSame( $donors[0], $this->donor_of( $response ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_typed_anonymous(): array {
		return array(
			'as named'               => array( 'Anonymous' ),
			'in another case'        => array( 'aNONYMOUS' ),
			'with spaces, some hard' => array( " \u{00A0}anonymous  " ),
		);
	}

	/**
	 * @dataProvider data_typed_anonymous
	 */
	public function test_typing_anonymous_means_the_anonymous_donor( string $typed ) {
		$donor_id = $this->donor_of( $this->save_with_typed_donor( $typed ) );

		$this->assertSame( MHBA_Auction_Donors::anonymous()->ID, $donor_id );
		$this->assertSame( array( $donor_id ), $this->donor_ids() );
	}

	public function test_typing_anonymous_on_an_item_with_a_donor_moves_it_to_the_anonymous_donor() {
		$item_id = $this->save_with_typed_donor( 'Example Apiary' )->get_data()['id'];
		$request = new WP_REST_Request( 'POST', self::ROUTE . '/' . $item_id );
		$request->set_body_params( array( MHBA_Auction_Items::NEW_DONOR_NAME_PARAM => 'anonymous' ) );

		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );

		$this->assertSame( MHBA_Auction_Donors::anonymous()->ID, (int) get_post_meta( $item_id, MHBA_Auction_Items::DONOR, true ) );
		$this->assertCount( 2, $this->donor_ids() );
	}

	public function test_an_existing_name_in_any_case_with_stray_spaces_links_the_existing_donor() {
		$existing = $this->create_donor( 'Example Apiary' );

		$response = $this->save_with_typed_donor( '  eXAMPLE apiary ' );

		$this->assertSame( $existing, $this->donor_of( $response ) );
		$this->assertSame( array( $existing ), $this->donor_ids() );
	}

	public function test_a_donor_in_the_trash_is_not_matched_and_a_new_one_is_created() {
		$trashed = $this->create_donor( 'Example Apiary', 'trash' );

		$donor = $this->donor_of( $this->save_with_typed_donor( 'Example Apiary' ) );

		$this->assertNotSame( $trashed, $donor );
		$this->assertSame( 'publish', get_post_status( $donor ) );
		$this->assertCount( 2, $this->donor_ids() );
	}

	public function test_non_ascii_names_and_ampersands_survive() {
		$donor = $this->donor_of( $this->save_with_typed_donor( 'Brød & Honning, Åse' ) );

		$this->assertSame( 'Brød & Honning, Åse', get_post( $donor )->post_title );
	}

	public function test_a_refused_save_creates_neither_the_item_nor_the_donor_and_lists_every_problem() {
		$response = $this->save_with_typed_donor(
			'New Apiary',
			array( 'meta' => array( MHBA_Auction_Items::QUANTITY => 0 ) ) + array( 'title' => ' ' )
		);

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
		$this->assertSame(
			array( MHBA_Auction_Items::DESCRIPTION, MHBA_Auction_Items::QUANTITY ),
			array_keys( $response->get_data()['data']['params'] )
		);
		$this->assertSame( array(), $this->donor_ids() );
		$this->assertSame( array(), $this->item_ids() );
	}

	public function test_a_typed_name_on_an_edit_links_the_item_to_the_new_donor() {
		$old     = $this->create_donor( 'Example Apiary' );
		$id      = self::factory()->post->create(
			array(
				'post_type'  => MHBA_Auction_Items::POST_TYPE,
				'post_title' => 'Jar of honey',
				'meta_input' => array( MHBA_Auction_Items::DONOR => $old ),
			)
		);
		$request = new WP_REST_Request( 'POST', self::ROUTE . '/' . $id );
		$request->set_body_params( array( MHBA_Auction_Items::NEW_DONOR_NAME_PARAM => 'New Apiary' ) );

		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );

		$donor = (int) get_post_meta( $id, MHBA_Auction_Items::DONOR, true );
		$this->assertNotSame( $old, $donor );
		$this->assertSame( 'New Apiary', get_post( $donor )->post_title );
	}

	public function test_auction_volunteers_cannot_create_a_donor_this_way() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::VOLUNTEER ) ) );

		$response = $this->save_with_typed_donor( 'New Apiary' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array(), $this->donor_ids() );
	}
}
