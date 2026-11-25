<?php
/**
 * The Auction manager and Auction volunteer roles: created on activation (or
 * on the first admin page after an in-place upgrade), kept on deactivation,
 * removed on uninstall.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Roles extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Start each test as a fresh install: no roles, nothing recorded.
		remove_role( MHBA_Auction_Roles::MANAGER );
		remove_role( MHBA_Auction_Roles::VOLUNTEER );
		delete_option( MHBA_Auction_Roles::VERSION_OPTION );
	}

	public function tear_down() {
		remove_role( MHBA_Auction_Roles::MANAGER );
		remove_role( MHBA_Auction_Roles::VOLUNTEER );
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

		$this->assertInstanceOf( WP_Role::class, get_role( MHBA_Auction_Roles::MANAGER ) );
		$this->assertTrue( user_can( $this->user_with_role( MHBA_Auction_Roles::MANAGER ), MHBA_Auction_Capabilities::MANAGE ) );
	}

	public function test_auction_managers_can_upload_item_photos_and_volunteers_cannot() {
		$this->activate_plugin();

		$this->assertTrue( user_can( $this->user_with_role( MHBA_Auction_Roles::MANAGER ), 'upload_files' ) );
		$this->assertFalse( user_can( $this->user_with_role( MHBA_Auction_Roles::VOLUNTEER ), 'upload_files' ) );
	}

	public function test_activation_creates_an_auction_volunteer_role_for_event_night_only() {
		$this->activate_plugin();
		$volunteer = $this->user_with_role( MHBA_Auction_Roles::VOLUNTEER );

		$this->assertInstanceOf( WP_Role::class, get_role( MHBA_Auction_Roles::VOLUNTEER ) );
		$this->assertTrue( user_can( $volunteer, MHBA_Auction_Capabilities::RUN_EVENT ) );
		$this->assertFalse( user_can( $volunteer, MHBA_Auction_Capabilities::MANAGE ) );
	}

	public function test_activation_brings_an_existing_role_up_to_date() {
		// A role left behind by an earlier version, with an old capability.
		add_role(
			MHBA_Auction_Roles::VOLUNTEER,
			'Old volunteer',
			array(
				'read'                 => true,
				'mhba_auction_operate' => true,
			)
		);
		$volunteer = $this->user_with_role( MHBA_Auction_Roles::VOLUNTEER );

		$this->activate_plugin();
		$volunteer = get_userdata( $volunteer->ID );

		$this->assertTrue( user_can( $volunteer, MHBA_Auction_Capabilities::RUN_EVENT ) );
		$this->assertFalse( user_can( $volunteer, 'mhba_auction_operate' ) );
		$this->assertSame( 'Auction volunteer', wp_roles()->role_names[ MHBA_Auction_Roles::VOLUNTEER ] );
	}

	public function test_replacing_the_plugin_without_reactivating_creates_the_roles_on_the_next_admin_page() {
		// Upload → replace keeps the plugin active, so the activation hook never runs.
		$this->fire_admin_init_for_this_plugin_only();

		$this->assertInstanceOf( WP_Role::class, get_role( MHBA_Auction_Roles::MANAGER ) );
		$this->assertInstanceOf( WP_Role::class, get_role( MHBA_Auction_Roles::VOLUNTEER ) );
	}

	public function test_an_up_to_date_site_leaves_the_roles_alone_on_admin_pages() {
		$this->activate_plugin();
		get_role( MHBA_Auction_Roles::MANAGER )->add_cap( 'upload_files' );

		$this->fire_admin_init_for_this_plugin_only();

		$this->assertTrue( get_role( MHBA_Auction_Roles::MANAGER )->has_cap( 'upload_files' ) );
	}

	/**
	 * Core's own admin_init callbacks send headers, which fails under PHPUnit,
	 * so fire it with only this plugin's hooks attached. WP_UnitTestCase
	 * restores every hook after the test.
	 */
	private function fire_admin_init_for_this_plugin_only(): void {
		remove_all_actions( 'admin_init' );
		MHBA_Auction_Roles::init( MHBA_AUCTION_FILE );
		do_action( 'admin_init' );
	}

	public function test_administrators_have_both_auction_capabilities() {
		$administrator = $this->user_with_role( 'administrator' );

		$this->assertTrue( user_can( $administrator, MHBA_Auction_Capabilities::MANAGE ) );
		$this->assertTrue( user_can( $administrator, MHBA_Auction_Capabilities::RUN_EVENT ) );
	}

	public function test_deactivating_keeps_the_roles() {
		$this->activate_plugin();

		do_action( 'deactivate_' . plugin_basename( MHBA_AUCTION_FILE ) );

		$this->assertInstanceOf( WP_Role::class, get_role( MHBA_Auction_Roles::MANAGER ) );
		$this->assertInstanceOf( WP_Role::class, get_role( MHBA_Auction_Roles::VOLUNTEER ) );
	}

	public function test_deleting_the_plugin_removes_the_roles_and_their_capabilities() {
		$this->activate_plugin();
		$manager = $this->user_with_role( MHBA_Auction_Roles::MANAGER );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( MHBA_AUCTION_FILE ) );
		}
		include dirname( MHBA_AUCTION_FILE ) . '/uninstall.php';

		$this->assertNull( get_role( MHBA_Auction_Roles::MANAGER ) );
		$this->assertNull( get_role( MHBA_Auction_Roles::VOLUNTEER ) );
		$this->assertFalse( user_can( get_userdata( $manager->ID ), MHBA_Auction_Capabilities::MANAGE ) );
		$this->assertFalse( get_option( MHBA_Auction_Roles::VERSION_OPTION ) );
	}
}
