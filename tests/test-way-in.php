<?php
/**
 * The way in and the way out of wp-admin: where each kind of user lands after
 * logging in, who can open wp-admin, and who sees the admin bar. All data is fake.
 *
 * S2Member isn't installed here, so its filters are applied the way its source
 * does (version 261212, login-redirects.inc.php and admin-lockouts.inc.php).
 *
 * @package MHBA_Auction_Tracker
 */

require_once __DIR__ . '/trait-mhba-auction-removes-auction-role.php';

class Test_MHBA_Auction_Way_In extends WP_UnitTestCase {

	use MHBA_Auction_Removes_Auction_Role;

	private ?string $pagenow;

	public function set_up() {
		parent::set_up();
		$this->pagenow = $GLOBALS['pagenow'] ?? null;
		MHBA_Auction_Roles::install();
		add_role( 's2member_level1', 'Level 1 (stand-in)', array( 'read' => true ) );
	}

	public function tear_down() {
		unset( $_REQUEST['redirect_to'] );
		$GLOBALS['pagenow'] = $this->pagenow;
		unset( $GLOBALS['show_admin_bar'], $GLOBALS['current_screen'] );
		remove_role( 's2member_level1' );
		parent::tear_down();
	}

	private function user_with_roles( string ...$roles ): WP_User {
		$user = self::factory()->user->create_and_get( array( 'role' => array_shift( $roles ) ) );
		foreach ( $roles as $role ) {
			$user->add_role( $role );
		}
		return $user;
	}

	/**
	 * Where wp-login.php sends the user, as core works it out.
	 */
	private function login_landing( WP_User $user, string $requested = '' ): string {
		return apply_filters( 'login_redirect', '' === $requested ? admin_url() : $requested, $requested, $user );
	}

	/**
	 * What s2Member is told on wp_login: true for "your usual page", or a URL.
	 */
	private function s2member_landing( WP_User $user, string $requested = '' ): string|bool {
		$_REQUEST['redirect_to'] = $requested;
		return apply_filters( 'ws_plugin__s2member_login_redirect', ! $user->has_cap( 'edit_posts' ), array( 'user' => $user ) );
	}

	/**
	 * @return array<string, array{string[]}>
	 */
	public static function data_auction_users(): array {
		return array(
			'Auction manager'           => array( array( MHBA_Auction_Roles::MANAGER ) ),
			'Auction volunteer'         => array( array( MHBA_Auction_Roles::VOLUNTEER ) ),
			'member who is a manager'   => array( array( 's2member_level1', MHBA_Auction_Roles::MANAGER ) ),
			'member who is a volunteer' => array( array( 's2member_level1', MHBA_Auction_Roles::VOLUNTEER ) ),
		);
	}

	/**
	 * @return array<string, array{string[]}>
	 */
	public static function data_everyone_else(): array {
		return array(
			'administrator'                  => array( array( 'administrator' ) ),
			'administrator who is a manager' => array( array( 'administrator', MHBA_Auction_Roles::MANAGER ) ),
			'Editor who is a manager'        => array( array( 'editor', MHBA_Auction_Roles::MANAGER ) ),
			'member'                         => array( array( 's2member_level1' ) ),
		);
	}

	/**
	 * @dataProvider data_auction_users
	 * @param string[] $roles
	 */
	public function test_auction_roles_land_on_the_auction_page_after_login( array $roles ) {
		$user = $this->user_with_roles( ...$roles );

		$this->assertSame( home_url( '/auction/' ), $this->login_landing( $user ) );
		$this->assertSame( home_url( '/auction/' ), $this->login_landing( $user, admin_url( 'profile.php' ) ) );
		$this->assertSame( home_url( '/auction/' ), $this->s2member_landing( $user ) );
		$this->assertSame( home_url( '/auction/' ), $this->s2member_landing( $user, admin_url() ) );
	}

	/**
	 * @dataProvider data_everyone_else
	 * @param string[] $roles
	 */
	public function test_everyone_else_lands_where_they_do_today( array $roles ) {
		$user = $this->user_with_roles( ...$roles );

		$this->assertSame( admin_url(), $this->login_landing( $user ) );
		$this->assertSame( ! $user->has_cap( 'edit_posts' ), $this->s2member_landing( $user ) );
	}

	public function test_a_login_from_an_auction_page_returns_to_that_page() {
		$user = $this->user_with_roles( 's2member_level1', MHBA_Auction_Roles::MANAGER );
		$page = home_url( '/auction/donors/' );

		$this->assertSame( $page, $this->login_landing( $user, $page ) );
		$this->assertSame( $page, $this->s2member_landing( $user, $page ) );
	}

	public function test_a_link_to_another_site_does_not_decide_the_landing() {
		$user = $this->user_with_roles( MHBA_Auction_Roles::MANAGER );

		$this->assertSame( home_url( '/auction/' ), $this->login_landing( $user, 'https://elsewhere.example.com/' ) );
		$this->assertSame( home_url( '/auction/' ), $this->s2member_landing( $user, 'https://elsewhere.example.com/' ) );
	}

	public function test_a_failed_login_is_left_alone() {
		$this->assertSame( admin_url(), apply_filters( 'login_redirect', admin_url(), '', new WP_Error( 'incorrect_password' ) ) );
	}

	public function test_someone_whose_auction_role_is_removed_lands_as_a_member_again() {
		$user = $this->user_with_roles( 's2member_level1', MHBA_Auction_Roles::MANAGER );
		$this->remove_auction_role( $user->ID );
		$user = get_userdata( $user->ID );

		$this->assertSame( admin_url(), $this->login_landing( $user ) );
		$this->assertTrue( $this->s2member_landing( $user ) );
	}

	/**
	 * Opens a file under /wp-admin/ as this user, with only this plugin's
	 * wp_loaded hooks attached (core's would start WP-Cron). WP_UnitTestCase
	 * restores every hook after the test.
	 *
	 * @return string Where the user is sent, or '' if the page opens.
	 */
	private function open_wp_admin( WP_User $user, string $file = 'index.php' ): string {
		wp_set_current_user( $user->ID );
		set_current_screen( 'dashboard' );
		$GLOBALS['pagenow'] = $file;
		return $this->load_page();
	}

	private function load_page(): string {
		$stop_at_redirect = static function ( $location ) {
			throw new RuntimeException( esc_url_raw( $location ) );
		};
		add_filter( 'wp_redirect', $stop_at_redirect );
		remove_all_actions( 'wp_loaded' );
		MHBA_Auction_Way_In::init();
		try {
			do_action( 'wp_loaded' );
			return '';
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop_at_redirect );
		}
	}

	private function sees_the_admin_bar( WP_User $user ): bool {
		set_current_screen( 'front' );
		wp_set_current_user( $user->ID );
		unset( $GLOBALS['show_admin_bar'] );
		return is_admin_bar_showing();
	}

	/**
	 * @dataProvider data_auction_users
	 * @param string[] $roles
	 */
	public function test_wp_admin_sends_auction_roles_to_the_auction_page( array $roles ) {
		$user = $this->user_with_roles( ...$roles );

		foreach ( array( 'index.php', 'edit.php', 'profile.php', 'upload.php' ) as $file ) {
			$this->assertSame( home_url( '/auction/' ), $this->open_wp_admin( $user, $file ), $file );
		}
	}

	/**
	 * @dataProvider data_everyone_else
	 * @param string[] $roles
	 */
	public function test_everyone_else_opens_wp_admin_as_they_do_today( array $roles ) {
		$this->assertSame( '', $this->open_wp_admin( $this->user_with_roles( ...$roles ) ) );
	}

	public function test_what_the_website_uses_under_wp_admin_keeps_working_for_auction_roles() {
		$user = $this->user_with_roles( 's2member_level1', MHBA_Auction_Roles::MANAGER );

		foreach ( array( 'admin-ajax.php', 'async-upload.php', 'admin-post.php' ) as $file ) {
			$this->assertSame( '', $this->open_wp_admin( $user, $file ), $file );
		}
		$this->assertFalse( $this->s2member_locks_out_of_wp_admin(), 'S2Member would send these requests to its welcome page.' );
	}

	/**
	 * Whether s2Member, set to keep members out of wp-admin, would redirect the
	 * current user (admin_lockout(), on admin_init).
	 */
	private function s2member_locks_out_of_wp_admin(): bool {
		return ! current_user_can( 'edit_posts' ) && apply_filters( 'ws_plugin__s2member_admin_lockout', 1, array() );
	}

	public function test_s2member_still_keeps_plain_members_out_of_wp_admin() {
		$this->open_wp_admin( $this->user_with_roles( 's2member_level1' ) );

		$this->assertTrue( $this->s2member_locks_out_of_wp_admin() );
	}

	public function test_the_website_and_rest_never_redirect_an_auction_manager() {
		wp_set_current_user( $this->user_with_roles( MHBA_Auction_Roles::MANAGER )->ID );
		set_current_screen( 'front' );
		$GLOBALS['pagenow'] = 'index.php';

		$this->assertSame( '', $this->load_page() );
		$this->assertSame( 200, rest_do_request( '/wp/v2/' . MHBA_Auction_Items::POST_TYPE )->get_status() );
	}

	/**
	 * @dataProvider data_auction_users
	 * @param string[] $roles
	 */
	public function test_auction_roles_see_no_admin_bar( array $roles ) {
		$this->assertFalse( $this->sees_the_admin_bar( $this->user_with_roles( ...$roles ) ) );
	}

	/**
	 * @dataProvider data_everyone_else
	 * @param string[] $roles
	 */
	public function test_everyone_else_sees_the_admin_bar_as_today( array $roles ) {
		$this->assertTrue( $this->sees_the_admin_bar( $this->user_with_roles( ...$roles ) ) );
	}

	public function test_someone_whose_auction_role_is_removed_gets_a_members_wp_admin_and_admin_bar_back() {
		$user = $this->user_with_roles( 's2member_level1', MHBA_Auction_Roles::VOLUNTEER );
		$this->remove_auction_role( $user->ID );
		$user = get_userdata( $user->ID );

		$this->assertSame( '', $this->open_wp_admin( $user ) );
		$this->assertTrue( $this->s2member_locks_out_of_wp_admin() );
		$this->assertTrue( $this->sees_the_admin_bar( $user ) );
	}

	/**
	 * The rule rests on this: edit_posts would let them keep wp-admin.
	 */
	public function test_the_auction_roles_do_not_grant_edit_posts() {
		foreach ( MHBA_Auction_Roles::ALL as $role ) {
			$this->assertFalse( $this->user_with_roles( $role )->has_cap( 'edit_posts' ), $role );
		}
	}
}
