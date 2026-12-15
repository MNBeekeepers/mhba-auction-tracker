<?php
/**
 * The Auction role choice on the user profile in wp-admin: it adds or removes
 * an auction role beside the role a member already has. s2Member isn't
 * installed here, so a stand-in level role carries one of its capabilities.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_User_Auction_Role extends WP_UnitTestCase {

	const LEVEL_1 = 's2member_level1';
	const LEVEL_2 = 's2member_level2';

	private int $member_id;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/user.php';
	}

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		add_role(
			self::LEVEL_1,
			'Level 1 (stand-in)',
			array(
				'read'                   => true,
				'access_s2member_level1' => true,
			)
		);
		add_role(
			self::LEVEL_2,
			'Level 2 (stand-in)',
			array(
				'read'                   => true,
				'access_s2member_level1' => true,
				'access_s2member_level2' => true,
			)
		);
		$this->member_id = self::factory()->user->create( array( 'role' => self::LEVEL_1 ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		foreach ( array( self::LEVEL_1, self::LEVEL_2, MHBA_Auction_Roles::MANAGER, MHBA_Auction_Roles::VOLUNTEER ) as $role ) {
			remove_role( $role );
		}
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * The member's profile form as the current user gets it.
	 */
	private function profile_form(): string {
		ob_start();
		do_action( 'edit_user_profile', get_userdata( $this->member_id ) );
		return ob_get_clean();
	}

	/**
	 * Save the member's profile as user-edit.php does: the profile hook fires,
	 * then edit_user() saves, setting the level from WordPress's own Role field.
	 *
	 * @param array<string, string> $fields Submitted fields, over the form's own.
	 * @return int|WP_Error
	 */
	private function save_profile( array $fields ) {
		$member = get_userdata( $this->member_id );
		$nonce  = wp_create_nonce( 'mhba_auction_role_' . $this->member_id );
		$_POST  = array_merge(
			array(
				'email'                   => $member->user_email,
				'nickname'                => $member->nickname,
				'role'                    => self::LEVEL_1,
				'mhba_auction_role_nonce' => $nonce,
			),
			$fields
		);

		$_REQUEST = $_POST;
		do_action( 'edit_user_profile_update', $this->member_id );
		return edit_user( $this->member_id );
	}

	/**
	 * @return string[]
	 */
	private function roles(): array {
		return array_values( get_userdata( $this->member_id )->roles );
	}

	public function test_giving_an_auction_role_keeps_the_level_first_and_adds_the_auction_access() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		$this->assertSame( array( self::LEVEL_1, MHBA_Auction_Roles::MANAGER ), $this->roles() );
		$this->assertTrue( user_can( $this->member_id, 'access_s2member_level1' ) );
		$this->assertTrue( user_can( $this->member_id, MHBA_Auction_Capabilities::MANAGE ) );
	}

	public function test_removing_the_auction_role_leaves_the_level_as_it_was() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );
		$this->save_profile( array( 'mhba_auction_role' => '' ) );

		$this->assertSame( array( self::LEVEL_1 ), $this->roles() );
		$this->assertTrue( user_can( $this->member_id, 'access_s2member_level1' ) );
		$this->assertFalse( user_can( $this->member_id, MHBA_Auction_Capabilities::MANAGE ) );
	}

	public function test_switching_between_manager_and_volunteer_leaves_only_the_new_one() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::VOLUNTEER ) );

		$this->assertSame( array( self::LEVEL_1, MHBA_Auction_Roles::VOLUNTEER ), $this->roles() );
		$this->assertFalse( user_can( $this->member_id, MHBA_Auction_Capabilities::MANAGE ) );
		$this->assertTrue( user_can( $this->member_id, MHBA_Auction_Capabilities::RUN_EVENT ) );
	}

	public function test_a_save_that_changes_the_level_too_keeps_both_choices() {
		$this->save_profile(
			array(
				'role'              => self::LEVEL_2,
				'mhba_auction_role' => MHBA_Auction_Roles::MANAGER,
			)
		);

		$this->assertSame( array( self::LEVEL_2, MHBA_Auction_Roles::MANAGER ), $this->roles() );
	}

	public function test_the_auction_role_survives_a_later_level_change_by_other_code() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		// As s2Member's payment code does: set the level, then go on saving
		// custom capabilities through the same, now out-of-date, user object.
		$member = new WP_User( $this->member_id );
		$member->set_role( self::LEVEL_2 );
		$member->add_cap( 'access_s2member_ccap_demo' );

		$this->assertSame( array( self::LEVEL_2, MHBA_Auction_Roles::MANAGER ), $this->roles() );
		$this->assertTrue( user_can( $this->member_id, 'access_s2member_ccap_demo' ) );
	}

	public function test_a_level_removed_and_replaced_by_other_code_still_comes_first() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		// As s2Member's end-of-term code does when it demotes from levels only.
		$member = new WP_User( $this->member_id );
		$member->remove_role( self::LEVEL_1 );
		$member->add_role( 'subscriber' );

		$this->assertSame( array( 'subscriber', MHBA_Auction_Roles::MANAGER ), $this->roles() );
	}

	/**
	 * A role with every user-editing capability short of an administrator's.
	 */
	private function become_a_user_editor(): void {
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		foreach ( array( 'edit_users', 'list_users', 'promote_users' ) as $capability ) {
			$editor->add_cap( $capability );
		}
		wp_set_current_user( $editor->ID );
	}

	public function test_someone_who_is_not_an_administrator_cannot_give_an_auction_role() {
		$this->become_a_user_editor();

		// The helper forges a valid nonce for this user.
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		$this->assertSame( array( self::LEVEL_1 ), $this->roles() );
	}

	public function test_someone_who_is_not_an_administrator_cannot_remove_an_auction_role() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );
		$this->become_a_user_editor();

		$this->save_profile( array( 'mhba_auction_role' => '' ) );

		$this->assertSame( array( self::LEVEL_1, MHBA_Auction_Roles::MANAGER ), $this->roles() );
	}

	public function test_a_request_without_a_valid_nonce_changes_nothing() {
		$this->save_profile(
			array(
				'mhba_auction_role'       => MHBA_Auction_Roles::MANAGER,
				'mhba_auction_role_nonce' => 'forged',
			)
		);
		$this->assertSame( array( self::LEVEL_1 ), $this->roles() );

		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );
		$this->save_profile(
			array(
				'mhba_auction_role'       => '',
				'mhba_auction_role_nonce' => 'forged',
			)
		);
		$this->assertSame( array( self::LEVEL_1, MHBA_Auction_Roles::MANAGER ), $this->roles() );
	}

	public function test_the_choice_gives_only_auction_roles() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		$this->save_profile( array( 'mhba_auction_role' => 'administrator' ) );

		$this->assertSame( array( self::LEVEL_1, MHBA_Auction_Roles::MANAGER ), $this->roles() );
	}

	public function test_a_profile_save_that_fails_leaves_the_auction_role_alone() {
		$result = $this->save_profile(
			array(
				'email'             => 'not an email',
				'mhba_auction_role' => MHBA_Auction_Roles::MANAGER,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( array( self::LEVEL_1 ), $this->roles() );
	}

	public function test_wordpress_role_dropdown_does_not_offer_the_auction_roles() {
		ob_start();
		wp_dropdown_roles();
		$options = ob_get_clean();

		$this->assertStringContainsString( self::LEVEL_1, $options );
		$this->assertStringNotContainsString( MHBA_Auction_Roles::MANAGER, $options );
		$this->assertStringNotContainsString( MHBA_Auction_Roles::VOLUNTEER, $options );
	}

	public function test_an_administrator_sees_the_current_auction_role_chosen_on_the_profile() {
		$this->assertMatchesRegularExpression( '/<option value=""\s+selected=/', $this->profile_form() );

		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::VOLUNTEER ) );

		$this->assertMatchesRegularExpression( '/<option value="mhba_auction_volunteer"\s+selected=/', $this->profile_form() );
	}

	public function test_the_form_the_administrator_gets_carries_a_nonce_that_saves() {
		preg_match( '/name="mhba_auction_role_nonce" value="([^"]+)"/', $this->profile_form(), $nonce );

		$this->save_profile(
			array(
				'mhba_auction_role'       => MHBA_Auction_Roles::MANAGER,
				'mhba_auction_role_nonce' => $nonce[1] ?? '',
			)
		);

		$this->assertTrue( user_can( $this->member_id, MHBA_Auction_Capabilities::MANAGE ) );
	}

	public function test_someone_who_is_not_an_administrator_does_not_see_the_choice() {
		$this->become_a_user_editor();

		$this->assertSame( '', $this->profile_form() );
	}

	public function test_resetting_the_role_definitions_leaves_users_auction_roles_alone() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		MHBA_Auction_Roles::install();

		$this->assertSame( array( self::LEVEL_1, MHBA_Auction_Roles::MANAGER ), $this->roles() );
	}

	public function test_uninstalling_leaves_the_level_and_takes_the_auction_access() {
		$this->save_profile( array( 'mhba_auction_role' => MHBA_Auction_Roles::MANAGER ) );

		MHBA_Auction_Roles::uninstall();

		$this->assertSame( array( self::LEVEL_1 ), $this->roles() );
		$this->assertTrue( user_can( $this->member_id, 'access_s2member_level1' ) );
		$this->assertFalse( user_can( $this->member_id, MHBA_Auction_Capabilities::MANAGE ) );
	}
}
