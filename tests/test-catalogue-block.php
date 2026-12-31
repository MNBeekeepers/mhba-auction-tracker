<?php
/**
 * The catalogue block on an Auction page: who sees what, and that the page
 * isn't cached. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Catalogue_Block extends WP_UnitTestCase {

	const MARKUP = '<!-- wp:mhba-auction-tracker/catalogue /-->';

	private int $page_id;

	private int $current_event;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		$this->page_id       = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Catalogue',
				'post_status'  => 'publish',
				'post_content' => self::MARKUP,
			)
		);
		$this->current_event = self::factory()->term->create(
			array(
				'taxonomy' => MHBA_Auction_Events::TAXONOMY,
				'name'     => 'Example Banquet 2027',
			)
		);
		update_option( MHBA_Auction_Events::CURRENT_OPTION, $this->current_event );
	}

	public function tear_down() {
		wp_dequeue_script( MHBA_Auction_Catalogue_Block::SCRIPT );
		parent::tear_down();
	}

	/**
	 * The block as it renders on its page, for whoever is logged in.
	 */
	private function render_on_page(): string {
		$this->go_to( get_permalink( $this->page_id ) );
		return do_blocks( self::MARKUP );
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_logged_out_visitors_are_asked_to_log_in_and_come_back_to_the_page() {
		wp_set_current_user( 0 );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'Please log in', $html );
		$this->assertStringContainsString( esc_url( wp_login_url( get_permalink( $this->page_id ) ) ), $html );
		$this->assertStringNotContainsString( 'Example Banquet 2027', $html );
		$this->assertStringNotContainsString( 'data-event', $html );
		$this->assertFalse( wp_script_is( MHBA_Auction_Catalogue_Block::SCRIPT, 'enqueued' ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_non_managers(): array {
		return array(
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER ),
			'member'            => array( 'subscriber' ),
		);
	}

	/**
	 * @dataProvider data_non_managers
	 */
	public function test_logged_in_users_who_are_not_managers_are_told_the_page_is_for_managers( string $role ) {
		$this->log_in_as( $role );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'This page is for Auction managers', $html );
		$this->assertStringNotContainsString( 'Please log in', $html );
		$this->assertStringNotContainsString( 'Example Banquet 2027', $html );
		$this->assertStringNotContainsString( 'data-event', $html );
		$this->assertFalse( wp_script_is( MHBA_Auction_Catalogue_Block::SCRIPT, 'enqueued' ) );
	}

	public function test_auction_managers_get_the_list_for_the_current_event() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'data-event-id="' . $this->current_event . '"', $html );
		$this->assertStringContainsString( 'data-event-name="Example Banquet 2027"', $html );
		$this->assertStringNotContainsString( 'This page is for Auction managers', $html );
		$this->assertTrue( wp_script_is( MHBA_Auction_Catalogue_Block::SCRIPT, 'enqueued' ) );
	}

	public function test_managers_see_which_event_the_page_is_showing() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$text = wp_strip_all_tags( $this->render_on_page() );

		$this->assertStringContainsString( 'Showing: Example Banquet 2027', $text );
	}

	/**
	 * The headers WordPress sends for a page, logged out (the case a page
	 * cache would store).
	 *
	 * @return array<string, string>
	 */
	private function headers_for( int $page_id ): array {
		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $page_id ) );
		return apply_filters( 'wp_headers', array(), $GLOBALS['wp'] );
	}

	public function test_a_page_with_the_block_is_not_cached() {
		$headers = $this->headers_for( $this->page_id );

		$this->assertArrayHasKey( 'Cache-Control', $headers );
		$this->assertStringContainsString( 'no-cache', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	public function test_a_page_without_the_block_can_be_cached() {
		$plain = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>About MHBA</p><!-- /wp:paragraph -->',
			)
		);

		$this->assertArrayNotHasKey( 'Cache-Control', $this->headers_for( $plain ) );
	}

	public function test_managers_with_no_current_event_get_the_screen_to_add_one() {
		delete_option( MHBA_Auction_Events::CURRENT_OPTION );
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'There is no Current Event', wp_strip_all_tags( $html ) );
		$this->assertStringNotContainsString( 'site administrator', $html );
		$this->assertStringContainsString( 'data-event-id="0"', $html );
		$this->assertTrue( wp_script_is( MHBA_Auction_Catalogue_Block::SCRIPT, 'enqueued' ) );
	}

	public function test_managers_get_the_import_with_every_column_it_reads() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$block = new WP_HTML_Tag_Processor( $this->render_on_page() );

		$this->assertContains( MHBA_Auction_Catalogue_Block::IMPORT_SCRIPT, wp_scripts()->registered[ MHBA_Auction_Catalogue_Block::SCRIPT ]->deps );
		$block->next_tag( 'div' );
		$columns = json_decode( $block->get_attribute( 'data-import' ), true )['columns'];
		$this->assertSame(
			array( 'Donor', 'Description', 'Quantity', 'Estimated value', 'Pledged or Received', 'Location' ),
			array_map( static fn( $column ) => $column['headings'][0], $columns )
		);
	}

	public function test_managers_get_the_rule_for_likely_duplicates_in_plain_words() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$block = new WP_HTML_Tag_Processor( $this->render_on_page() );
		$block->next_tag( 'div' );
		$rule = json_decode( $block->get_attribute( 'data-import' ), true )['duplicates'];

		$this->assertStringContainsString( 'same Donor', $rule );
		$this->assertStringContainsString( 'at least 80% the same', $rule );
	}

	public function test_managers_get_the_packages_view_with_the_screens_script() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );
		$this->render_on_page();

		$this->assertContains( MHBA_Auction_Catalogue_Block::PACKAGES_SCRIPT, wp_scripts()->registered[ MHBA_Auction_Catalogue_Block::SCRIPT ]->deps );
		$this->assertTrue( wp_script_is( MHBA_Auction_Catalogue_Block::PACKAGES_SCRIPT, 'registered' ) );
	}
}
