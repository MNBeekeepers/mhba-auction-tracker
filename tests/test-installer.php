<?php
/**
 * Install / upgrade / uninstall behaviour.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Installer extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		MHBA_Auction_Installer::uninstall();
	}

	public function tear_down(): void {
		MHBA_Auction_Installer::uninstall();
		parent::tear_down();
	}

	public function test_install_creates_manager_role_with_manage_and_operate_caps(): void {
		MHBA_Auction_Installer::install();

		$role = get_role( 'mhba_auction_manager' );
		$this->assertNotNull( $role );
		$this->assertSame( 'Auction manager', wp_roles()->role_names['mhba_auction_manager'] );
		$this->assertEqualsCanonicalizing(
			array( 'read', 'upload_files', 'mhba_auction_manage', 'mhba_auction_operate' ),
			array_keys( array_filter( $role->capabilities ) )
		);
	}

	public function test_install_creates_volunteer_role_with_operate_cap_only(): void {
		MHBA_Auction_Installer::install();

		$role = get_role( 'mhba_auction_volunteer' );
		$this->assertNotNull( $role );
		$this->assertSame( 'Auction volunteer', wp_roles()->role_names['mhba_auction_volunteer'] );
		$this->assertEqualsCanonicalizing(
			array( 'read', 'mhba_auction_operate' ),
			array_keys( array_filter( $role->capabilities ) )
		);
	}

	public function test_install_grants_both_caps_to_administrator(): void {
		MHBA_Auction_Installer::install();

		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$this->assertTrue( user_can( $admin, 'mhba_auction_manage' ) );
		$this->assertTrue( user_can( $admin, 'mhba_auction_operate' ) );
	}

	public function test_volunteer_cannot_manage_or_edit_posts(): void {
		MHBA_Auction_Installer::install();

		$volunteer = self::factory()->user->create_and_get( array( 'role' => 'mhba_auction_volunteer' ) );
		$this->assertTrue( user_can( $volunteer, 'mhba_auction_operate' ) );
		$this->assertFalse( user_can( $volunteer, 'mhba_auction_manage' ) );
		$this->assertFalse( user_can( $volunteer, 'edit_posts' ) );
	}

	public function test_install_records_schema_version(): void {
		MHBA_Auction_Installer::install();

		$this->assertSame( MHBA_Auction_Installer::DB_VERSION, (int) get_option( 'mhba_auction_db_version' ) );
	}

	public function test_maybe_upgrade_installs_when_stored_version_is_older(): void {
		update_option( 'mhba_auction_db_version', 0 );

		MHBA_Auction_Installer::maybe_upgrade();

		$this->assertNotNull( get_role( 'mhba_auction_manager' ) );
		$this->assertSame( MHBA_Auction_Installer::DB_VERSION, (int) get_option( 'mhba_auction_db_version' ) );
	}

	public function test_maybe_upgrade_does_nothing_when_version_is_current(): void {
		update_option( 'mhba_auction_db_version', MHBA_Auction_Installer::DB_VERSION );

		MHBA_Auction_Installer::maybe_upgrade();

		$this->assertNull( get_role( 'mhba_auction_manager' ) );
	}

	public function test_install_is_idempotent_and_refreshes_caps(): void {
		MHBA_Auction_Installer::install();
		get_role( 'mhba_auction_volunteer' )->add_cap( 'edit_posts' );

		MHBA_Auction_Installer::install();

		$this->assertArrayNotHasKey( 'edit_posts', get_role( 'mhba_auction_volunteer' )->capabilities );
	}

	public function test_install_keeps_existing_role_assignments(): void {
		MHBA_Auction_Installer::install();
		$manager = self::factory()->user->create( array( 'role' => 'mhba_auction_manager' ) );

		MHBA_Auction_Installer::install();

		$this->assertTrue( user_can( get_userdata( $manager ), 'mhba_auction_manage' ) );
	}

	public function test_schema_version_option_is_autoloaded(): void {
		MHBA_Auction_Installer::install();

		$this->assertArrayHasKey( 'mhba_auction_db_version', wp_load_alloptions() );
	}

	public function test_deactivation_keeps_roles(): void {
		MHBA_Auction_Installer::install();
		// The test bootstrap loads the plugin as a must-use plugin, so mark it
		// active first or deactivate_plugins() would have nothing to do.
		$plugin = plugin_basename( MHBA_AUCTION_FILE );
		update_option( 'active_plugins', array( $plugin ) );

		deactivate_plugins( $plugin );

		$this->assertNotContains( $plugin, get_option( 'active_plugins' ), 'Deactivation did not run.' );
		$this->assertNotNull( get_role( 'mhba_auction_manager' ) );
		$this->assertNotNull( get_role( 'mhba_auction_volunteer' ) );
	}

	public function test_uninstall_removes_roles_caps_and_option(): void {
		MHBA_Auction_Installer::install();

		MHBA_Auction_Installer::uninstall();

		$this->assertNull( get_role( 'mhba_auction_manager' ) );
		$this->assertNull( get_role( 'mhba_auction_volunteer' ) );
		$this->assertArrayNotHasKey( 'mhba_auction_manage', get_role( 'administrator' )->capabilities );
		$this->assertArrayNotHasKey( 'mhba_auction_operate', get_role( 'administrator' )->capabilities );
		$this->assertFalse( get_option( 'mhba_auction_db_version' ) );
	}
}
