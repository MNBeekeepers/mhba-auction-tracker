<?php
/**
 * The Auction manager and Auction volunteer roles: created on activation,
 * kept on deactivation, removed on uninstall.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Roles extends WP_UnitTestCase {

	const MANAGER   = 'mhba_auction_manager';
	const VOLUNTEER = 'mhba_auction_volunteer';

	public function set_up() {
		parent::set_up();
		// Start each test as a fresh install: the roles don't exist yet.
		remove_role( self::MANAGER );
		remove_role( self::VOLUNTEER );
	}

	public function tear_down() {
		remove_role( self::MANAGER );
		remove_role( self::VOLUNTEER );
		parent::tear_down();
	}

	private function activate_plugin(): void {
		do_action( 'activate_' . plugin_basename( MHBA_AUCTION_FILE ) );
	}

	private function user_with_role( string $role ): WP_User {
		return self::factory()->user->create_and_get( array( 'role' => $role ) );
	}

	public function test_activation_creates_an_auction_manager_role_that_can_manage_the_catalogue() {
		$this->activate_plugin();

		$this->assertInstanceOf( WP_Role::class, get_role( self::MANAGER ) );
		$this->assertTrue( user_can( $this->user_with_role( self::MANAGER ), 'mhba_auction_manage' ) );
	}

	public function test_activation_creates_an_auction_volunteer_role_for_event_night_only() {
		$this->activate_plugin();
		$volunteer = $this->user_with_role( self::VOLUNTEER );

		$this->assertInstanceOf( WP_Role::class, get_role( self::VOLUNTEER ) );
		$this->assertTrue( user_can( $volunteer, 'mhba_auction_run_event' ) );
		$this->assertFalse( user_can( $volunteer, 'mhba_auction_manage' ) );
	}

	public function test_activation_brings_an_existing_role_up_to_date() {
		// A role left behind by an earlier version, with an old capability.
		add_role( self::VOLUNTEER, 'Old volunteer', array( 'read' => true, 'mhba_auction_operate' => true ) );
		$volunteer = $this->user_with_role( self::VOLUNTEER );

		$this->activate_plugin();
		$volunteer = get_userdata( $volunteer->ID );

		$this->assertTrue( user_can( $volunteer, 'mhba_auction_run_event' ) );
		$this->assertFalse( user_can( $volunteer, 'mhba_auction_operate' ) );
		$this->assertSame( 'Auction volunteer', wp_roles()->role_names[ self::VOLUNTEER ] );
	}

	public function test_administrators_have_both_auction_capabilities() {
		$administrator = $this->user_with_role( 'administrator' );

		$this->assertTrue( user_can( $administrator, 'mhba_auction_manage' ) );
		$this->assertTrue( user_can( $administrator, 'mhba_auction_run_event' ) );
	}

	public function test_deactivating_keeps_the_roles() {
		$this->activate_plugin();

		do_action( 'deactivate_' . plugin_basename( MHBA_AUCTION_FILE ) );

		$this->assertInstanceOf( WP_Role::class, get_role( self::MANAGER ) );
		$this->assertInstanceOf( WP_Role::class, get_role( self::VOLUNTEER ) );
	}

	public function test_deleting_the_plugin_removes_the_roles_and_their_capabilities() {
		$this->activate_plugin();
		$manager = $this->user_with_role( self::MANAGER );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( MHBA_AUCTION_FILE ) );
		}
		include dirname( MHBA_AUCTION_FILE ) . '/uninstall.php';

		$this->assertNull( get_role( self::MANAGER ) );
		$this->assertNull( get_role( self::VOLUNTEER ) );
		$this->assertFalse( user_can( get_userdata( $manager->ID ), 'mhba_auction_manage' ) );
	}
}
