<?php
/**
 * Likely duplicates in the Item import: the preview flags them, and confirm
 * skips them unless the request says to import them anyway. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Item_Import_Duplicates extends WP_Test_REST_TestCase {

	const PREVIEW = '/mhba-auction/v1/item-import/preview';
	const CONFIRM = '/mhba-auction/v1/item-import/confirm';

	/**
	 * The Current Event.
	 *
	 * @var int
	 */
	private $event_id;

	/**
	 * Uploads to delete after the test.
	 *
	 * @var string[]
	 */
	private $files = array();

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

	public function tear_down() {
		array_map( 'wp_delete_file', $this->files );
		parent::tear_down();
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
	 * Adds an Item, with no Donor given if the name is blank.
	 */
	private function create_item( string $description, string $donor = '', int $event_id = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_type'  => MHBA_Auction_Items::POST_TYPE,
				'post_title' => $description,
				'tax_input'  => array( MHBA_Auction_Events::TAXONOMY => array( $event_id ? $event_id : $this->event_id ) ),
				'meta_input' => '' === $donor ? array() : array( MHBA_Auction_Items::DONOR => MHBA_Auction_Donors::find_or_create_by_name( $donor ) ),
			)
		);
	}

	/**
	 * The preview of a file with these rows; the first is row 2, as in a spreadsheet.
	 *
	 * @param array<int, string[]> $rows Donor, description and optionally quantity.
	 * @return array<int, array<string, mixed>> The preview's rows, keyed by row number.
	 */
	private function preview( array $rows ): array {
		$csv = "Donor,Description,Quantity\n";
		foreach ( $rows as $row ) {
			$csv .= '"' . implode( '","', $row + array( 2 => '1' ) ) . "\"\n";
		}
		$path          = wp_tempnam( 'import.csv' );
		$this->files[] = $path;
		file_put_contents( $path, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test's temporary file.
		$request = new WP_REST_Request( 'POST', self::PREVIEW );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'import.csv',
					'type'     => 'text/csv',
					'tmp_name' => $path,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $csv ),
				),
			)
		);
		return array_column( rest_get_server()->dispatch( $request )->get_data()['rows'], null, 'row' );
	}

	public function test_preview_flags_a_row_like_an_item_from_the_same_donor_and_says_which() {
		$this->create_item( 'Something else', 'Example Apiary' );
		$this->create_item( 'Raw honey sampler', 'Example Apiary' );

		$rows = $this->preview(
			array(
				array( 'example apiary', 'Sampler: raw HONEY!' ),
				array( 'Example Apiary', 'Beeswax candles' ),
			)
		);

		$this->assertSame(
			array(
				'row'         => null,
				'number'      => 2,
				'description' => 'Raw honey sampler',
			),
			$rows[2]['duplicate_of']
		);
		$this->assertNull( $rows[3]['duplicate_of'] );
	}

	/**
	 * Two descriptions, and whether they're similar.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function data_descriptions(): array {
		return array(
			'case, punctuation and word order'   => array( 'Candles, beeswax (pair)', 'pair - BEESWAX candles', true ),
			'one letter missing'                 => array( 'Raw honey sampler', 'Raw honey samplr', true ),
			'one letter wrong, and words moved'  => array( 'Sampler of raw honey', 'raw honey, sampler og', true ),
			'a wrong first letter, same order'   => array( 'Apple pie and honey', 'Zpple pie and honey', true ),
			'exactly 80% the same'               => array( 'abcdefghij', 'abcdefghxy', true ),
			'70% the same'                       => array( 'abcdefghij', 'abcdefgxyz', false ),
			'nothing alike'                      => array( 'Raw honey sampler', 'Queen bee voucher', false ),
			'non-ASCII letters in another case'  => array( 'Blåbærhonning fra Ærø', 'ÆRØ: BLÅBÆRHONNING FRA', true ),
			'non-ASCII, 70% the same by letters' => array( 'åååååååæææ', 'åååååååøøø', false ),
			'non-ASCII, exactly 80% the same'    => array( 'åååååååååå', 'ååååååååab', true ),
			'only punctuation, and different'    => array( '!!!', '???', false ),
			'only punctuation, and the same'     => array( '???', '???', true ),
		);
	}

	/**
	 * @dataProvider data_descriptions
	 */
	public function test_which_descriptions_are_similar( string $existing, string $typed, bool $similar ) {
		$this->create_item( $existing, 'Example Apiary' );

		$rows = $this->preview( array( array( 'Example Apiary', $typed ) ) );

		$this->assertSame( $similar ? $existing : null, $rows[2]['duplicate_of']['description'] ?? null );
	}

	public function test_preview_flags_a_row_like_an_earlier_one_but_not_the_earlier_one() {
		$rows = $this->preview(
			array(
				array( 'Brød & Honning', 'Breakfast for two' ),
				array( 'Example Apiary', 'Raw honey sampler' ),
				array( 'BRØD & honning', 'Breakfast, for two' ),
			)
		);

		$this->assertNull( $rows[2]['duplicate_of'] );
		$this->assertNull( $rows[3]['duplicate_of'] );
		$this->assertSame(
			array(
				'row'         => 2,
				'number'      => null,
				'description' => 'Breakfast for two',
			),
			$rows[4]['duplicate_of']
		);
	}

	public function test_a_row_with_a_problem_is_neither_flagged_nor_matched() {
		$rows = $this->preview(
			array(
				array( 'Example Apiary', 'Raw honey sampler', 'half' ),
				array( 'Example Apiary', 'Raw honey sampler' ),
				array( 'Example Apiary', 'Raw honey sampler', 'lots' ),
			)
		);

		$this->assertSame( array( null, null, null ), array_column( $rows, 'duplicate_of' ) );
		$this->assertCount( 1, $rows[4]['problems'] );
	}

	public function test_the_same_description_from_another_donor_or_in_another_event_is_not_flagged() {
		$this->create_item( 'Raw honey sampler', 'Fictional Farm' );
		$this->create_item( 'Beeswax candles', 'Example Apiary', $this->create_event( 'Example Banquet 2026' ) );

		$rows = $this->preview(
			array(
				array( 'Example Apiary', 'Raw honey sampler' ),
				array( 'Example Apiary', 'Beeswax candles' ),
				array( 'A New Donor', 'Beeswax candles' ),
				array( '', 'Beeswax candles' ),
			)
		);

		$this->assertSame( array( null, null, null, null ), array_column( $rows, 'duplicate_of' ) );
	}

	public function test_an_item_in_the_trash_is_not_matched() {
		wp_trash_post( $this->create_item( 'Raw honey sampler', 'Example Apiary' ) );

		$this->assertNull( $this->preview( array( array( 'Example Apiary', 'Raw honey sampler' ) ) )[2]['duplicate_of'] );
	}

	public function test_no_donor_and_the_anonymous_donor_are_the_same_donor() {
		$this->create_item( 'Raw honey sampler' );

		$rows = $this->preview(
			array(
				array( '', 'Raw honey sampler' ),
				array( 'anonymous', 'Raw honey sampler' ),
			)
		);

		$this->assertSame( array( 1, 1 ), array_column( array_column( $rows, 'duplicate_of' ), 'number' ) );
	}

	public function test_rows_with_no_donor_match_each_other_before_there_is_an_anonymous_donor() {
		$rows = $this->preview(
			array(
				array( '', 'Raw honey sampler' ),
				array( 'Anonymous', 'Raw honey sampler' ),
			)
		);

		$this->assertSame( 2, $rows[3]['duplicate_of']['row'] );
	}

	public function test_a_long_file_asks_for_the_events_items_no_more_often_than_a_short_one() {
		foreach ( array( 'One', 'Two', 'Three' ) as $description ) {
			$this->create_item( $description, 'Example Apiary' );
		}
		$file  = static fn( int $rows ) => array_map( static fn( $n ) => array( 'Example Apiary', 'Thing ' . md5( (string) $n ) ), range( 1, $rows ) );
		$count = function ( int $rows ) use ( $file ): int {
			wp_cache_flush();
			$before = get_num_queries();
			$this->assertCount( $rows, $this->preview( $file( $rows ) ) );
			return get_num_queries() - $before;
		};
		$count( 1 ); // Anything WordPress loads once per request.

		$this->assertSame( $count( 2 ), $count( 60 ) );
	}

	/**
	 * Confirms one batch of rows, as the screen sends them.
	 *
	 * @param array<int, array<string, mixed>> $rows   Each row's item keyed by row number, each detail optional.
	 * @param int[]                            $anyway The row numbers to import anyway.
	 * @return array<string, array<int, array<string, mixed>>> What confirm returned.
	 */
	private function confirm( array $rows, array $anyway = array() ): array {
		$body = array();
		foreach ( $rows as $number => $item ) {
			$body[] = array(
				'row'           => $number,
				'item'          => $item,
				'import_anyway' => in_array( $number, $anyway, true ),
			);
		}
		$request = new WP_REST_Request( 'POST', self::CONFIRM );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'rows' => $body ) ) );
		return rest_get_server()->dispatch( $request )->get_data();
	}

	/**
	 * @return string[] Every Item's description, oldest first.
	 */
	private static function descriptions(): array {
		return wp_list_pluck(
			get_posts(
				array(
					'post_type'   => MHBA_Auction_Items::POST_TYPE,
					'numberposts' => -1,
					'orderby'     => 'ID',
					'order'       => 'ASC',
				)
			),
			'post_title'
		);
	}

	private static function honey( string $description ): array {
		return array(
			'donor'       => 'Example Apiary',
			'description' => $description,
		);
	}

	public function test_confirm_skips_a_likely_duplicate_unless_told_to_import_it_anyway() {
		$this->create_item( 'Raw honey sampler', 'Example Apiary' );

		$data = $this->confirm(
			array(
				2 => self::honey( 'Raw honey sampler' ),
				3 => self::honey( 'Honey sampler, raw' ),
				4 => self::honey( 'Beeswax candles' ),
			),
			array( 3 )
		);

		$this->assertSame( array( 3, 4 ), array_column( $data['added'], 'row' ) );
		$this->assertSame( array(), $data['skipped'] );
		$this->assertSame(
			array(
				array(
					'row'          => 2,
					'duplicate_of' => array(
						'row'         => null,
						'number'      => 1,
						'description' => 'Raw honey sampler',
					),
				),
			),
			$data['duplicates']
		);
		$this->assertSame( array( 'Raw honey sampler', 'Honey sampler, raw', 'Beeswax candles' ), self::descriptions() );
	}

	public function test_confirm_skips_a_row_like_an_earlier_one_only_if_that_one_was_added() {
		$data = $this->confirm(
			array(
				2 => array( 'quantity' => 'half' ) + self::honey( 'Raw honey sampler' ),
				3 => self::honey( 'Raw honey sampler' ),
				4 => self::honey( 'Raw honey sampler!' ),
			)
		);

		$this->assertSame( array( 2 ), array_column( $data['skipped'], 'row' ) );
		$this->assertSame( array( 3 ), array_column( $data['added'], 'row' ) );
		$this->assertSame( array( 4 ), array_column( $data['duplicates'], 'row' ) );
		$this->assertSame( 3, $data['duplicates'][0]['duplicate_of']['row'] );

		// The next batch: row 3 is an Item now.
		$data = $this->confirm( array( 27 => self::honey( 'Raw honey sampler' ) ) );

		$this->assertSame( 1, $data['duplicates'][0]['duplicate_of']['number'] );
		$this->assertSame( array( 'Raw honey sampler' ), self::descriptions() );
	}

	public function test_confirming_the_same_rows_again_adds_nothing() {
		$rows = array(
			2 => self::honey( 'Raw honey sampler' ),
			3 => array(
				'donor'       => 'Brød & Honning',
				'description' => 'Blåbærhonning & brød',
			),
			4 => array( 'description' => 'Honey dipper' ),
		);
		$this->confirm( $rows );

		$data = $this->confirm( $rows );

		$this->assertSame( array(), $data['added'] );
		$this->assertSame( array( 2, 3, 4 ), array_column( $data['duplicates'], 'row' ) );
		$this->assertCount( 3, self::descriptions() );
	}

	public function test_long_descriptions_match_on_all_their_words_or_on_their_first_100_characters() {
		$long = 'Basket ' . implode( ' ', array_map( 'md5', range( 1, 8 ) ) );
		$this->create_item( $long, 'Example Apiary' );

		$rows = $this->preview(
			array(
				array( 'Example Apiary', implode( ' ', array_reverse( explode( ' ', $long ) ) ) ),
				array( 'Example Apiary', substr( $long, 0, 100 ) . str_repeat( ' extra', 30 ) ),
				array( 'Example Apiary', 'Basket ' . implode( ' ', array_map( 'md5', range( 11, 18 ) ) ) ),
			)
		);

		$this->assertSame( array( 1, 1, null ), array_map( static fn( $row ) => $row['duplicate_of']['number'] ?? null, array_values( $rows ) ) );
	}
}
