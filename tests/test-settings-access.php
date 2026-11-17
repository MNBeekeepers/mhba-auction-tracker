<?php
/**
 * Who can open Auction → Settings and save it.
 *
 * options.php refuses a save unless the user has the option page's capability
 * (filterable per page, manage_options by default) and the form's nonce
 * checks out. These tests check each role against the capabilities the
 * Settings submenu and the option page actually require.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Settings_Access extends WP_UnitTestCase {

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

	/** The capability the Auction → Settings submenu requires. */
	private function settings_menu_capability(): string {
		foreach ( $GLOBALS['submenu'] as $entries ) {
			foreach ( $entries as $entry ) {
				if ( 'Settings' === $entry[0] ) {
					return $entry[1];
				}
			}
		}
		$this->fail( 'No Auction → Settings submenu was registered.' );
	}

	/** The capability options.php requires to save the settings (it starts from manage_options). */
	private function save_capability(): string {
		return apply_filters( 'option_page_capability_' . MHBA_Auction_Settings::GROUP, 'manage_options' );
	}

	/**
	 * @dataProvider roles
	 */
	public function test_role_can_open_and_save_settings_only_with_manage_capability( string $role, bool $allowed ) {
		$user = self::factory()->user->create_and_get( array( 'role' => $role ) );

		$this->assertSame( $allowed, user_can( $user, $this->settings_menu_capability() ), 'open Settings' );
		$this->assertSame( $allowed, user_can( $user, $this->save_capability() ), 'save Settings' );
	}

	public static function roles(): array {
		return array(
			'Auction manager'   => array( MHBA_Auction_Roles::MANAGER, true ),
			'administrator'     => array( 'administrator', true ),
			'Auction volunteer' => array( MHBA_Auction_Roles::VOLUNTEER, false ),
			'editor'            => array( 'editor', false ),
		);
	}
}
