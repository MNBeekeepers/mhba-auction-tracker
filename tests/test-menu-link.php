<?php
/**
 * The Auction link in the site's menu: who sees it, in a classic menu and in
 * the block Navigation. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

require_once __DIR__ . '/trait-mhba-auction-removes-auction-role.php';

class Test_MHBA_Auction_Menu_Link extends WP_UnitTestCase {

	use MHBA_Auction_Removes_Auction_Role;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		$this->set_permalink_structure( '/%postname%/' );
	}

	private function log_in_as( string $role ): void {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * A classic menu: Home, the Auction link with a Rules item under it, and a
	 * Members page whose address only starts like the Auction one.
	 *
	 * @param string $auction_url What the Auction link points to.
	 */
	private function classic_menu( string $auction_url ): string {
		$menu_id = wp_create_nav_menu( 'Example menu ' . wp_generate_password( 6, false ) );
		$this->add_link( $menu_id, 'Home', home_url( '/' ) );
		$auction = $this->add_link( $menu_id, 'Banquet night', $auction_url );
		$rules   = $this->add_link( $menu_id, 'Rules', home_url( '/rules/' ), $auction );
		$this->add_link( $menu_id, 'Small print', home_url( '/small-print/' ), $rules );
		$this->add_link( $menu_id, 'Auctioneers', home_url( '/auctioneers/' ) );
		return wp_nav_menu(
			array(
				'menu' => $menu_id,
				'echo' => false,
			)
		);
	}

	private function add_link( int $menu_id, string $label, string $url, int $parent_id = 0 ): int {
		return wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'     => $label,
				'menu-item-url'       => $url,
				'menu-item-type'      => 'custom',
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => $parent_id,
			)
		);
	}

	private function block_navigation( string $auction_url ): string {
		return do_blocks(
			sprintf(
				'<!-- wp:navigation -->
				<!-- wp:navigation-link {"label":"Home","url":"%1$s","kind":"custom"} /-->
				<!-- wp:navigation-link {"label":"Banquet night","url":"%2$s","kind":"custom"} /-->
				<!-- wp:navigation-submenu {"label":"Banquet night","url":"%2$s","kind":"custom"} -->
				<!-- wp:navigation-link {"label":"Rules","url":"%1$srules/","kind":"custom"} /-->
				<!-- /wp:navigation-submenu -->
				<!-- wp:navigation-link {"label":"Auctioneers","url":"%1$sauctioneers/","kind":"custom"} /-->
				<!-- /wp:navigation -->',
				home_url( '/' ),
				$auction_url
			)
		);
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function data_who_sees_the_link(): array {
		return array(
			'Auction manager'    => array( MHBA_Auction_Roles::MANAGER, true ),
			'Auction volunteer'  => array( MHBA_Auction_Roles::VOLUNTEER, true ),
			'administrator'      => array( 'administrator', true ),
			'member'             => array( 'subscriber', false ),
			'Editor'             => array( 'editor', false ),
			'logged-out visitor' => array( '', false ),
		);
	}

	/**
	 * @dataProvider data_who_sees_the_link
	 */
	public function test_who_sees_the_auction_link_in_a_classic_menu( string $role, bool $sees_it ) {
		$this->log_in_as( $role );

		$this->assert_link_shows( $sees_it, $this->classic_menu( home_url( '/auction/' ) ) );
	}

	/**
	 * @dataProvider data_who_sees_the_link
	 */
	public function test_who_sees_the_auction_link_in_the_block_navigation( string $role, bool $sees_it ) {
		$this->log_in_as( $role );

		$this->assert_link_shows( $sees_it, $this->block_navigation( home_url( '/auction/' ) ) );
	}

	/**
	 * The link and what's under it come and go together; the rest always shows.
	 */
	private function assert_link_shows( bool $sees_it, string $menu ): void {
		foreach ( array( 'Banquet night', 'Rules' ) as $label ) {
			$this->assertSame( $sees_it, str_contains( $menu, $label ), $label );
		}
		$this->assertStringContainsString( 'Home', $menu );
		$this->assertStringContainsString( 'Auctioneers', $menu );
	}

	public function test_an_item_two_levels_under_the_auction_link_is_hidden_with_it() {
		$this->log_in_as( 'subscriber' );

		$this->assertStringNotContainsString( 'Small print', $this->classic_menu( home_url( '/auction/' ) ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_ways_to_write_the_link(): array {
		return array(
			'path only'         => array( '/auction/' ),
			'no trailing slash' => array( '/auction' ),
			'https'             => array( set_url_scheme( home_url( '/auction/' ), 'https' ) ),
			'with a query'      => array( home_url( '/auction/?from=menu' ) ),
		);
	}

	/**
	 * @dataProvider data_ways_to_write_the_link
	 */
	public function test_the_link_is_known_by_where_it_points( string $url ) {
		$this->log_in_as( 'subscriber' );

		$this->assertStringNotContainsString( 'Banquet night', $this->classic_menu( $url ) );
		$this->assertStringNotContainsString( 'Banquet night', $this->block_navigation( $url ) );
	}

	public function test_a_menu_item_made_by_picking_the_auction_page_is_hidden_too() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Banquet night',
				'post_name'  => 'auction',
			)
		);
		$menu_id = wp_create_nav_menu( 'Example menu' );
		wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-object-id' => $page_id,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
			)
		);
		$this->add_link( $menu_id, 'Home', home_url( '/' ) );
		$menu = array(
			'menu' => $menu_id,
			'echo' => false,
		);

		$this->log_in_as( 'subscriber' );
		$this->assertStringNotContainsString( 'Banquet night', wp_nav_menu( $menu ) );

		$this->log_in_as( MHBA_Auction_Roles::VOLUNTEER );
		$this->assertStringContainsString( 'Banquet night', wp_nav_menu( $menu ) );
	}

	public function test_another_sites_auction_page_is_left_alone() {
		$this->log_in_as( 'subscriber' );

		$this->assertStringContainsString( 'Banquet night', $this->classic_menu( 'https://elsewhere.example.com/auction/' ) );
	}

	public function test_someone_whose_auction_role_is_removed_no_longer_sees_the_link() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_role( MHBA_Auction_Roles::VOLUNTEER );
		$this->remove_auction_role( $user->ID );
		wp_set_current_user( $user->ID );

		$this->assert_link_shows( false, $this->classic_menu( home_url( '/auction/' ) ) );
	}
}
