<?php
/**
 * The Item import over REST: the preview of a CSV, and confirming its rows.
 * All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Item_Import_REST extends WP_Test_REST_TestCase {

	const PREVIEW = '/mhba-auction/v1/item-import/preview';
	const CONFIRM = '/mhba-auction/v1/item-import/confirm';

	/**
	 * The Current Event.
	 *
	 * @var int
	 */
	private int $event_id;

	/**
	 * Files made for a test, deleted after it.
	 *
	 * @var string[]
	 */
	private array $files = array();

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

	public function tear_down() {
		array_map( 'wp_delete_file', $this->files );
		parent::tear_down();
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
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
	 * Uploads a file's content to the preview, as the browser would.
	 *
	 * @param string               $content The file's bytes.
	 * @param array<string, mixed> $params  Other request fields (the Event).
	 */
	private function preview( string $content, array $params = array() ): WP_REST_Response {
		$path          = wp_tempnam( 'import.csv' );
		$this->files[] = $path;
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test's temporary file.
		$request = new WP_REST_Request( 'POST', self::PREVIEW );
		$request->set_body_params( $params );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'import.csv',
					'type'     => 'text/csv',
					'tmp_name' => $path,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $content ),
				),
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	private static function fixture( string $name ): string {
		return file_get_contents( __DIR__ . '/fixtures/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture.
	}

	/**
	 * Every Item or Donor there is, by title.
	 *
	 * @return array<string, int> IDs keyed by title.
	 */
	private static function saved( string $post_type ): array {
		$posts = get_posts(
			array(
				'post_type'   => $post_type,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		return wp_list_pluck( $posts, 'ID', 'post_title' );
	}

	public function test_preview_lists_the_rows_to_add_and_the_rows_with_problems_and_saves_nothing() {
		$response = $this->preview( self::fixture( 'item-import.csv' ) );

		$this->assertSame( 200, $response->get_status() );
		$problems = wp_list_pluck( $response->get_data()['rows'], 'problems', 'row' );
		$this->assertSame(
			array(
				2 => array(),
				3 => array(),
				4 => array(),
				5 => array(),
				6 => array( 'Please describe the Item.' ),
				7 => array( 'Quantity must be a whole number, 1 or more.' ),
				8 => array( 'Estimated value must be an amount of 0 or more.', 'An Item is either Pledged or Received.' ),
				9 => array(),
			),
			$problems
		);
		$this->assertSame( array(), self::saved( MHBA_Auction_Items::POST_TYPE ) );
		$this->assertSame( array(), self::saved( MHBA_Auction_Donors::POST_TYPE ) );
	}

	public function test_preview_returns_each_row_as_it_will_be_saved() {
		$rows = $this->preview( self::fixture( 'item-import.csv' ) )->get_data()['rows'];

		$this->assertSame(
			array(
				'donor'           => 'Brød & Honning',
				'description'     => 'Breakfast for two, with honey',
				'quantity'        => '1',
				'estimated_value' => '1250.50',
				'status'          => 'pledged',
				'location'        => '',
			),
			$rows[0]['item']
		);
		// Blank cells get the defaults.
		$this->assertSame(
			array(
				'donor'           => '',
				'description'     => 'Hand-carved honey dipper',
				'quantity'        => '1',
				'estimated_value' => '0',
				'status'          => 'pledged',
				'location'        => '',
			),
			$rows[3]['item']
		);
	}

	public function test_preview_names_the_columns_it_ignores() {
		$this->assertSame( array( 'Notes' ), $this->preview( self::fixture( 'item-import.csv' ) )->get_data()['ignored'] );
	}

	/**
	 * The same text as UTF-8 and as Excel on Windows saves it.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_encodings(): array {
		$start = "Donor,Description\n";
		return array(
			'UTF-8'            => array( $start . "Br\xC3\xB8d & Honning,Caf\xC3\xA9 basket\n" ),
			'UTF-8 with a BOM' => array( "\xEF\xBB\xBF" . $start . "Br\xC3\xB8d & Honning,Caf\xC3\xA9 basket\n" ),
			'Windows-1252'     => array( $start . "Br\xF8d & Honning,Caf\xE9 basket\n" ),
		);
	}

	/**
	 * @dataProvider data_encodings
	 */
	public function test_names_read_correctly_in_every_encoding_a_spreadsheet_saves( string $content ) {
		$item = $this->preview( $content )->get_data()['rows'][0]['item'];

		$this->assertSame( 'Brød & Honning', $item['donor'] );
		$this->assertSame( 'Café basket', $item['description'] );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function data_amounts(): array {
		return array(
			'dollars and thousands' => array( '$1,250.50', '1250.50' ),
			'space after the sign'  => array( '$ 45.00', '45.00' ),
			'a million'             => array( '1,000,000', '1000000' ),
			'plain'                 => array( '84', '84' ),
		);
	}

	/**
	 * @dataProvider data_amounts
	 */
	public function test_amounts_are_read_as_a_spreadsheet_writes_them( string $typed, string $read ) {
		$row = $this->preview( "Description,Estimated value\nHoney dipper,\"$typed\"\n" )->get_data()['rows'][0];

		$this->assertSame( $read, $row['item']['estimated_value'] );
		$this->assertSame( array(), $row['problems'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_unreadable_amounts(): array {
		return array(
			'comma as the decimal point' => array( '12,50' ),
			'negative'                   => array( '-$5' ),
			'negative after the sign'    => array( '$-5' ),
			'words'                      => array( 'about 20' ),
		);
	}

	/**
	 * @dataProvider data_unreadable_amounts
	 */
	public function test_an_amount_that_cannot_be_read_is_a_problem_not_a_guess( string $typed ) {
		$row = $this->preview( "Description,Estimated value\nHoney dipper,\"$typed\"\n" )->get_data()['rows'][0];

		$this->assertSame( array( 'Estimated value must be an amount of 0 or more.' ), $row['problems'] );
	}

	public function test_columns_can_be_in_any_order_and_any_case() {
		$data = $this->preview( "LOCATION, description ,Pledged  or received,Donor\nShed,Honey dipper,RECEIVED,Example Apiary\n" )->get_data();

		$this->assertSame(
			array(
				'donor'           => 'Example Apiary',
				'description'     => 'Honey dipper',
				'quantity'        => '1',
				'estimated_value' => '0',
				'status'          => 'received',
				'location'        => 'Shed',
			),
			$data['rows'][0]['item']
		);
		$this->assertSame( array(), $data['ignored'] );
	}

	public function test_blank_rows_are_left_out_and_the_others_keep_their_spreadsheet_row_number() {
		$rows = $this->preview( "Donor,Description\r\n,\r\nExample Apiary,\"Honey,\r\nraw\"\r\n\r\n,Dipper\r\n" )->get_data()['rows'];

		$this->assertSame( array( 3, 5 ), wp_list_pluck( $rows, 'row' ) );
	}

	public function test_a_file_with_old_mac_line_ends_is_read() {
		$rows = $this->preview( "Donor,Description\rExample Apiary,Honey\r,Dipper\r" )->get_data()['rows'];

		$this->assertSame( array( 'Honey', 'Dipper' ), wp_list_pluck( wp_list_pluck( $rows, 'item' ), 'description' ) );
	}

	public function test_a_row_that_spills_past_the_headings_is_a_problem() {
		// An unquoted comma in the description moves every later cell along by one.
		$row = $this->preview( "Description,Quantity\nHoney, 12 jars,1\n" )->get_data()['rows'][0];

		$this->assertStringContainsString( 'column with no heading', $row['problems'][0] );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function data_refused_files(): array {
		return array(
			'no description column' => array( "Donor,Title\nExample Apiary,Honey\n", 'no Description column' ),
			'empty'                 => array( '', 'empty' ),
			'only blank lines'      => array( "\xEF\xBB\xBF\r\n,,\r\n", 'empty' ),
			'headings only'         => array( "Donor,Description\n", 'no rows' ),
			'an Excel workbook'     => array( "PK\x03\x04\x14\x00\x06\x00Description", 'isn’t a CSV' ),
			'too large'             => array( "Description\n" . str_repeat( 'a', MB_IN_BYTES ), 'larger than 1 MB' ),
			'too many rows'         => array( "Description\n" . str_repeat( "Honey\n", 1001 ), 'more than 1,000 rows' ),
		);
	}

	/**
	 * @dataProvider data_refused_files
	 */
	public function test_a_file_that_cannot_be_imported_is_refused_with_the_reason( string $content, string $reason ) {
		$response = $this->preview( $content );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( $reason, $response->get_data()['message'] );
	}

	public function test_a_file_of_1000_rows_is_accepted() {
		$response = $this->preview( "Description\n" . str_repeat( "Honey\n", 1000 ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1000, $response->get_data()['rows'] );
	}

	public function test_a_request_without_a_file_is_refused() {
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'POST', self::PREVIEW ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'choose a CSV file', $response->get_data()['message'] );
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
	public function test_only_managers_can_preview( string $role, int $status ) {
		$this->log_in_as( $role );

		$this->assertSame( $status, $this->preview( self::fixture( 'item-import.csv' ) )->get_status() );
	}

	public function test_the_uploaded_file_is_not_kept() {
		$uploads = wp_upload_dir()['basedir'];
		$before  = is_dir( $uploads ) ? list_files( $uploads ) : array();

		$this->assertSame( 200, $this->preview( self::fixture( 'item-import.csv' ) )->get_status() );

		$this->assertSame( $before, is_dir( $uploads ) ? list_files( $uploads ) : array() );
		$this->assertSame( array(), self::saved( 'attachment' ) );
	}

	/**
	 * Confirms rows, as the screen sends them back from the preview.
	 *
	 * @param array<int, array<string, mixed>> $items  Items keyed by row number, each detail optional.
	 * @param array<string, mixed>             $params Other request fields (the Event).
	 */
	private function confirm( array $items, array $params = array() ): WP_REST_Response {
		$rows = array();
		foreach ( $items as $row => $item ) {
			$rows[] = array(
				'row'  => $row,
				'item' => $item,
			);
		}
		$request = new WP_REST_Request( 'POST', self::CONFIRM );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'rows' => $rows ) + $params ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * The Donors of these Items, in the order of the Items.
	 *
	 * @param array<int, array<string, int>> $added What confirm returned.
	 * @return array<int, int> Donor IDs.
	 */
	private static function donors_of( array $added ): array {
		return array_map( static fn( $row ) => (int) get_post_meta( $row['id'], MHBA_Auction_Items::DONOR, true ), $added );
	}

	public function test_confirming_the_previewed_rows_adds_numbered_items_each_in_a_package_of_one() {
		$rows     = $this->preview( self::fixture( 'item-import.csv' ) )->get_data()['rows'];
		$response = $this->confirm( wp_list_pluck( $rows, 'item', 'row' ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 2, 3, 4, 5, 9 ), wp_list_pluck( $data['added'], 'row' ) );
		$this->assertSame(
			array(
				'Breakfast for two, with honey',
				'Beeswax pillar candles',
				'Raw honey sampler',
				'Hand-carved honey dipper',
				'Queen bee voucher',
			),
			array_keys( self::saved( MHBA_Auction_Items::POST_TYPE ) )
		);

		$packages = array();
		foreach ( $data['added'] as $index => $added ) {
			$this->assertSame( $index + 1, (int) get_post_meta( $added['id'], MHBA_Auction_Items::NUMBER, true ) );
			$this->assertSame( $this->event_id, MHBA_Auction_Items::event_id( $added['id'] ) );
			$package    = MHBA_Auction_Packages::package_id( $added['id'] );
			$packages[] = $package;
			$this->assertCount( 1, MHBA_Auction_Packages::items( $package ) );
		}
		$this->assertCount( 5, array_unique( $packages ) );

		$first = $data['added'][0]['id'];
		$this->assertSame( 'publish', get_post_status( $first ) );
		$this->assertEquals( 1250.5, get_post_meta( $first, MHBA_Auction_Items::ESTIMATED_VALUE, true ) );
		$second = $data['added'][1]['id'];
		$this->assertEquals( 6, get_post_meta( $second, MHBA_Auction_Items::QUANTITY, true ) );
		$this->assertSame( 'received', get_post_meta( $second, MHBA_Auction_Items::STATUS, true ) );
		$this->assertSame( 'Example shed', get_post_meta( $second, MHBA_Auction_Items::LOCATION, true ) );
	}

	public function test_confirm_skips_a_bad_row_even_if_the_preview_was_bypassed() {
		$data = $this->confirm(
			array(
				2 => array( 'description' => 'Honey dipper' ),
				3 => array( 'donor' => 'Fictional Farm' ),
				4 => array(
					'description' => 'Candles',
					'quantity'    => '0',
				),
			)
		)->get_data();

		$this->assertSame( array( 2 ), wp_list_pluck( $data['added'], 'row' ) );
		$this->assertSame(
			array(
				array(
					'row'      => 3,
					'problems' => array( 'Please describe the Item.' ),
				),
				array(
					'row'      => 4,
					'problems' => array( 'Quantity must be a whole number, 1 or more.' ),
				),
			),
			$data['skipped']
		);
		$this->assertSame( array( 'Honey dipper' ), array_keys( self::saved( MHBA_Auction_Items::POST_TYPE ) ) );
		$this->assertArrayNotHasKey( 'Fictional Farm', self::saved( MHBA_Auction_Donors::POST_TYPE ) );
	}

	public function test_items_go_into_the_chosen_event() {
		$other = $this->create_event( 'Example Banquet 2028' );

		$added = $this->confirm( array( 2 => array( 'description' => 'Honey dipper' ) ), array( 'event' => $other ) )->get_data()['added'];

		$this->assertSame( $other, MHBA_Auction_Items::event_id( $added[0]['id'] ) );
	}

	public function test_an_event_that_does_not_exist_is_refused() {
		$event = array( 'event' => 999999 );

		$preview = $this->preview( "Description\nHoney dipper\n", $event );
		$confirm = $this->confirm( array( 2 => array( 'description' => 'Honey dipper' ) ), $event );

		$this->assertSame( 400, $preview->get_status() );
		$this->assertSame( 400, $confirm->get_status() );
		$this->assertSame( 'Please choose one of the Events.', $confirm->get_data()['message'] );
		$this->assertSame( array(), self::saved( MHBA_Auction_Items::POST_TYPE ) );
	}

	public function test_with_no_current_event_one_must_be_chosen() {
		delete_option( MHBA_Auction_Events::CURRENT_OPTION );

		$confirm = $this->confirm( array( 2 => array( 'description' => 'Honey dipper' ) ) );

		$this->assertSame( 400, $confirm->get_status() );
		$this->assertStringContainsString( 'no Current Event', $confirm->get_data()['message'] );
		$this->assertSame( array(), self::saved( MHBA_Auction_Items::POST_TYPE ) );
	}

	public function test_donors_are_matched_in_any_case_or_created_once() {
		$existing = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
			)
		);

		$added = $this->confirm(
			array(
				2 => array(
					'donor'       => 'EXAMPLE apiary',
					'description' => 'One',
				),
				3 => array(
					'donor'       => 'Brød & Honning',
					'description' => 'Two & a half',
				),
				4 => array(
					'donor'       => 'brød & honning',
					'description' => 'Three',
				),
			)
		)->get_data()['added'];
		// The next batch finds the Donor the first one made.
		$later = $this->confirm(
			array(
				5 => array(
					'donor'       => 'BRØD & HONNING',
					'description' => 'Four',
				),
			)
		)->get_data()['added'];

		$donors = self::saved( MHBA_Auction_Donors::POST_TYPE );
		$this->assertSame( array( 'Example Apiary', 'Brød & Honning' ), array_keys( $donors ) );
		$new = $donors['Brød & Honning'];
		$this->assertSame( array( $existing, $new, $new, $new ), self::donors_of( array_merge( $added, $later ) ) );
		$this->assertSame( 'Two & a half', get_post( $added[1]['id'] )->post_title );
	}

	public function test_confirm_looks_up_each_donor_name_once() {
		MHBA_Auction_Donors::anonymous(); // Making it looks for its name too, the first time only.
		$lookups = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( &$lookups ) {
				global $wpdb;
				$lookups += (int) str_contains( $sql, "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = '" . MHBA_Auction_Donors::POST_TYPE . "'" );
				return $sql;
			}
		);
		$rows = array();
		foreach ( array( 'New Apiary', 'NEW apiary', 'Other Apiary', 'New Apiary', '' ) as $i => $donor ) {
			$rows[ $i + 2 ] = array(
				'donor'       => $donor,
				'description' => array( 'Smoker', 'Mittens', 'Veil', 'Honey', 'Wax' )[ $i ],
			);
		}

		$this->assertCount( 5, $this->confirm( $rows )->get_data()['added'] );

		$this->assertSame( 2, $lookups );
		$this->assertCount( 3, self::saved( MHBA_Auction_Donors::POST_TYPE ), 'The two named, and the Anonymous Donor.' );
	}

	public function test_rows_with_no_donor_or_one_called_anonymous_get_the_anonymous_donor() {
		$added = $this->confirm(
			array(
				2 => array(
					'donor'       => 'anonymous',
					'description' => 'One',
				),
				3 => array( 'description' => 'Two' ),
			)
		)->get_data()['added'];

		$anonymous = MHBA_Auction_Donors::anonymous()->ID;
		$this->assertSame( array( $anonymous, $anonymous ), self::donors_of( $added ) );
		$this->assertCount( 1, self::saved( MHBA_Auction_Donors::POST_TYPE ) );
	}

	public function test_preview_says_which_donors_are_new() {
		self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
			)
		);

		$rows = $this->preview( "Donor,Description\nexample APIARY,One\nBrød & Honning,Two\n,Three\nanonymous,Four\n" )->get_data()['rows'];

		$this->assertSame( array( false, true, false, false ), wp_list_pluck( $rows, 'new_donor' ) );
	}

	/**
	 * @dataProvider data_non_managers
	 */
	public function test_only_managers_can_confirm( string $role, int $status ) {
		$this->log_in_as( $role );

		$this->assertSame( $status, $this->confirm( array( 2 => array( 'description' => 'Honey dipper' ) ) )->get_status() );
		$this->assertSame( array(), self::saved( MHBA_Auction_Items::POST_TYPE ) );
	}

	public function test_more_rows_than_one_batch_are_refused_and_nothing_is_saved() {
		$response = $this->confirm( array_fill( 2, 26, array( 'description' => 'Honey dipper' ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), self::saved( MHBA_Auction_Items::POST_TYPE ) );
	}
}
