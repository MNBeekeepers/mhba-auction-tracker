<?php
/**
 * An Item's photo over REST: uploaded through core's media route, then set as
 * the Item's featured image. All data is fake; the photos are the test
 * library's own.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Item_Photo_REST extends WP_Test_REST_TestCase {

	const ROUTE = '/wp/v2/' . MHBA_Auction_Items::POST_TYPE;

	private int $manager_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		MHBA_Auction_Packages::register();
		$this->manager_id = self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) );
		wp_set_current_user( $this->manager_id );
	}

	public function tear_down() {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Uploads one of the test library's images, as the form does.
	 */
	private function upload( string $image = 'canola.jpg' ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/jpeg' );
		$request->set_header( 'Content-Disposition', 'attachment; filename=' . $image );
		$request->set_body( file_get_contents( DIR_TESTDATA . '/images/' . $image ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return rest_get_server()->dispatch( $request );
	}

	private function uploaded_photo(): int {
		$response = $this->upload();
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function save_item( array $params, int $item_id = 0 ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE . ( $item_id ? '/' . $item_id : '' ) );
		$request->set_body_params( $params + ( $item_id ? array() : array( 'status' => 'publish' ) ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function create_item( array $params = array() ): int {
		$response = $this->save_item( $params + array( 'title' => 'Jar of honey' ) );
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function read_item( int $item_id ): array {
		$request = new WP_REST_Request( 'GET', self::ROUTE . '/' . $item_id );
		$request->set_query_params( array( 'context' => 'edit' ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data();
	}

	public function test_a_photo_a_manager_uploads_and_attaches_is_on_the_item_when_its_read_again() {
		$item_id  = $this->create_item();
		$photo_id = $this->uploaded_photo();

		$saved = $this->save_item( array( 'featured_media' => $photo_id ), $item_id );

		$this->assertSame( 200, $saved->get_status() );
		$item = $this->read_item( $item_id );
		$this->assertSame( $photo_id, $item['featured_media'] );
		$this->assertStringContainsString( 'canola', $item['mhba_auction_photo']['thumbnail'] );
		$this->assertStringContainsString( 'canola', $item['mhba_auction_photo']['medium'] );
	}

	public function test_replacing_the_photo_puts_the_new_one_on_the_item() {
		$item_id = $this->create_item( array( 'featured_media' => $this->uploaded_photo() ) );
		$new_id  = $this->uploaded_photo();

		$this->save_item( array( 'featured_media' => $new_id ), $item_id );

		$this->assertSame( $new_id, $this->read_item( $item_id )['featured_media'] );
	}

	public function test_removing_the_photo_leaves_the_file_in_the_media_library() {
		$photo_id = $this->uploaded_photo();
		$item_id  = $this->create_item( array( 'featured_media' => $photo_id ) );

		$removed = $this->save_item( array( 'featured_media' => 0 ), $item_id );

		$this->assertSame( 200, $removed->get_status() );
		$item = $this->read_item( $item_id );
		$this->assertSame( 0, $item['featured_media'] );
		$this->assertNull( $item['mhba_auction_photo'] );
		$this->assertFileExists( get_attached_file( $photo_id ) );
	}

	public function test_a_file_that_isnt_an_image_is_refused_beside_the_photo_and_the_item_doesnt_change() {
		$photo_id = $this->uploaded_photo();
		$item_id  = $this->create_item( array( 'featured_media' => $photo_id ) );
		$pdf_id   = self::factory()->attachment->create_object( 'example.pdf', 0, array( 'post_mime_type' => 'application/pdf' ) );

		$refused = $this->save_item(
			array(
				'title'          => 'Changed description',
				'featured_media' => $pdf_id,
			),
			$item_id
		);

		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( array( 'featured_media' ), array_keys( $refused->get_data()['data']['params'] ) );
		$item = $this->read_item( $item_id );
		$this->assertSame( 'Jar of honey', $item['title']['raw'] );
		$this->assertSame( $photo_id, $item['featured_media'] );
	}

	public function test_auction_volunteers_cant_upload_a_photo_or_attach_one() {
		$photo_id = $this->uploaded_photo();
		$item_id  = $this->create_item();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::VOLUNTEER ) ) );

		$this->assertSame( 403, $this->upload()->get_status() );
		$this->assertSame( 403, $this->save_item( array( 'featured_media' => $photo_id ), $item_id )->get_status() );

		wp_set_current_user( $this->manager_id );
		$this->assertSame( 0, $this->read_item( $item_id )['featured_media'] );
	}
}
