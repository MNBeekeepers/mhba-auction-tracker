<?php
/**
 * The Auction home block on /auction/: which areas each kind of user is
 * offered, and that the page isn't cached. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

require_once __DIR__ . '/trait-mhba-auction-removes-auction-role.php';

class Test_MHBA_Auction_Home_Block extends WP_UnitTestCase {

	use MHBA_Auction_Removes_Auction_Role;

	const MARKUP = '<!-- wp:mhba-auction-tracker/home /-->';

	private int $page_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		$this->page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Auction',
				'post_name'    => 'auction',
				'post_content' => self::MARKUP,
			)
		);
	}

	private function render_on_page(): string {
		$this->go_to( get_permalink( $this->page_id ) );
		return do_blocks( self::MARKUP );
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * The areas offered, as link address => link text.
	 *
	 * @return array<string, string>
	 */
	private function areas_offered( string $html ): array {
		preg_match_all( '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#s', $html, $links, PREG_SET_ORDER );
		$areas = array();
		foreach ( $links as $link ) {
			$areas[ $link[1] ] = wp_strip_all_tags( $link[2] );
		}
		return $areas;
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_who_runs_the_catalogue(): array {
		return array(
			'Auction manager' => array( MHBA_Auction_Roles::MANAGER ),
			'administrator'   => array( 'administrator' ),
		);
	}

	/**
	 * @dataProvider data_who_runs_the_catalogue
	 */
	public function test_managers_are_offered_the_catalogue_donors_and_events( string $role ) {
		$this->log_in_as( $role );

		$html = $this->render_on_page();

		$this->assertSame(
			array(
				home_url( '/auction/catalogue/' )        => 'Catalogue',
				home_url( '/auction/donors/' )           => 'Donors',
				home_url( '/auction/catalogue/#events' ) => 'Events',
			),
			$this->areas_offered( $html )
		);
		$this->assertStringNotContainsString( 'nothing to do', $html );
	}

	public function test_volunteers_are_told_there_is_nothing_to_do_yet() {
		$this->log_in_as( MHBA_Auction_Roles::VOLUNTEER );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'nothing to do here yet', $html );
		$this->assertSame( array(), $this->areas_offered( $html ) );
	}

	public function test_plain_members_are_told_who_the_page_is_for() {
		$this->log_in_as( 'subscriber' );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'This page is for Auction managers', $html );
		$this->assertSame( array(), $this->areas_offered( $html ) );
	}

	public function test_someone_whose_auction_role_is_removed_is_a_plain_member_again() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_role( MHBA_Auction_Roles::MANAGER );
		$this->remove_auction_role( $user->ID );
		wp_set_current_user( $user->ID );

		$this->assertStringContainsString( 'This page is for Auction managers', $this->render_on_page() );
	}

	public function test_logged_out_visitors_are_asked_to_log_in_and_come_back_to_the_page() {
		wp_set_current_user( 0 );

		$html = $this->render_on_page();

		$this->assertStringContainsString( 'Please log in to see the Auction pages', $html );
		$this->assertSame( array( esc_url( wp_login_url( get_permalink( $this->page_id ) ) ) => 'Log in' ), $this->areas_offered( $html ) );
	}

	public function test_the_page_is_not_cached() {
		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $this->page_id ) );

		$headers = apply_filters( 'wp_headers', array(), $GLOBALS['wp'] );

		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] ?? '' );
	}
}
