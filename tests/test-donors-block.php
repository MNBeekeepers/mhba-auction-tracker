<?php
/**
 * The Donors block on an Auction page: who sees what, and that the page
 * isn't cached. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Donors_Block extends WP_UnitTestCase {

	const MARKUP = '<!-- wp:mhba-auction-tracker/donors /-->';

	private int $page_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		$this->page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Donors',
				'post_status'  => 'publish',
				'post_content' => self::MARKUP,
			)
		);
		update_option(
			MHBA_Auction_Events::CURRENT_OPTION,
			self::factory()->term->create(
				array(
					'taxonomy' => MHBA_Auction_Events::TAXONOMY,
					'name'     => 'Example Banquet 2027',
				)
			)
		);
	}

	public function tear_down() {
		wp_dequeue_script( MHBA_Auction_Donors_Block::SCRIPT );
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

	public function test_auction_managers_get_the_donors_screen() {
		$this->log_in_as( MHBA_Auction_Roles::MANAGER );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'wp-block-mhba-auction-tracker-donors', $html );
		$this->assertStringContainsString( 'Showing Item counts for: Example Banquet 2027', wp_strip_all_tags( $html ) );
		$this->assertTrue( wp_script_is( MHBA_Auction_Donors_Block::SCRIPT, 'enqueued' ) );
	}

	public function test_logged_out_visitors_are_asked_to_log_in_and_come_back_to_the_page() {
		wp_set_current_user( 0 );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'Please log in to see the Auction Donors', $html );
		$this->assertStringContainsString( esc_url( wp_login_url( get_permalink( $this->page_id ) ) ), $html );
		$this->assertStringNotContainsString( 'Example Banquet 2027', $html );
		$this->assertFalse( wp_script_is( MHBA_Auction_Donors_Block::SCRIPT, 'enqueued' ) );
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
		$this->assertStringNotContainsString( 'Example Banquet 2027', $html );
		$this->assertFalse( wp_script_is( MHBA_Auction_Donors_Block::SCRIPT, 'enqueued' ) );
	}

	public function test_a_page_with_the_block_is_not_cached() {
		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $this->page_id ) );

		$headers = apply_filters( 'wp_headers', array(), $GLOBALS['wp'] );

		$this->assertArrayHasKey( 'Cache-Control', $headers );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}
}
