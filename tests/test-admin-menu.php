<?php
/**
 * Who sees the Auction admin menu and can open the Events and Donors screens.
 *
 * add_menu_page() registers an entry for everyone; wp-admin then hides it from
 * users who lack the entry's capability, and edit-tags.php / edit.php refuse them. So
 * these tests check each role against the capabilities the menu, the
 * Events taxonomy and the Donor post type actually registered.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Admin_Menu extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		$GLOBALS['menu']    = array();
		$GLOBALS['submenu'] = array();
		// add_submenu_page() only registers entries the current user can open.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		MHBA_Auction_Admin::register_menu();
	}

	public function tear_down() {
		unset( $GLOBALS['menu'], $GLOBALS['submenu'] );
		parent::tear_down();
	}

	/** The capability the top-level Auction menu requires. */
	private function auction_menu_capability(): string {
		foreach ( $GLOBALS['menu'] as $entry ) {
			if ( 'Auction' === $entry[0] ) {
				return $entry[1];
			}
		}
		$this->fail( 'No Auction menu was registered.' );
	}

	private function user_with_role( string $role ): WP_User {
		return self::factory()->user->create_and_get( array( 'role' => $role ) );
	}

	/** The capability the Auction → Donors submenu requires. */
	private function donors_menu_capability(): string {
		foreach ( $GLOBALS['submenu'][ MHBA_Auction_Admin::MENU ] ?? array() as $entry ) {
			if ( 'Donors' === $entry[0] ) {
				$this->assertSame( MHBA_Auction_Admin::donors_url(), $entry[2] );
				return $entry[1];
			}
		}
		$this->fail( 'No Auction → Donors submenu was registered.' );
	}

	private function can_open_donors( WP_User $user ): bool {
		return user_can( $user, $this->donors_menu_capability() )
			&& user_can( $user, get_post_type_object( MHBA_Auction_Donors::POST_TYPE )->cap->edit_posts );
	}

	private function sees_auction_menu( WP_User $user ): bool {
		return user_can( $user, $this->auction_menu_capability() );
	}

	private function can_manage_events( WP_User $user ): bool {
		return user_can( $user, get_taxonomy( MHBA_Auction_Events::TAXONOMY )->cap->manage_terms );
	}

	/**
	 * @dataProvider roles_with_catalogue_access
	 */
	public function test_role_sees_the_auction_menu_and_can_manage_events( string $role ) {
		$user = $this->user_with_role( $role );

		$this->assertTrue( $this->sees_auction_menu( $user ) );
		$this->assertTrue( $this->can_manage_events( $user ) );
		$this->assertTrue( $this->can_open_donors( $user ) );
	}

	public static function roles_with_catalogue_access(): array {
		return array(
			'Auction manager' => array( MHBA_Auction_Roles::MANAGER ),
			'administrator'   => array( 'administrator' ),
		);
	}

	/**
	 * @dataProvider roles_without_catalogue_access
	 */
	public function test_role_does_not_see_the_auction_menu_or_manage_events( string $role ) {
		$user = $this->user_with_role( $role );

		$this->assertFalse( $this->sees_auction_menu( $user ) );
		$this->assertFalse( $this->can_manage_events( $user ) );
		$this->assertFalse( $this->can_open_donors( $user ) );
	}

	public function test_auction_menu_lists_events_items_packages_donors_then_settings() {
		$titles = wp_list_pluck( $GLOBALS['submenu'][ MHBA_Auction_Admin::MENU ], 0 );

		$this->assertSame( array( 'Events', 'Items', 'Packages', 'Donors', 'Settings' ), array_values( $titles ) );
	}

	public static function roles_without_catalogue_access(): array {
		return array(
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER ),
			'editor'            => array( 'editor' ),
		);
	}
}
