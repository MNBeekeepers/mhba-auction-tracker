<?php
/**
 * Takes a user's auction role away the one way that works: an administrator
 * choosing None in the Auction role field. Any other save of the user's roles
 * keeps it (see MHBA_Auction_User_Role).
 *
 * @package MHBA_Auction_Tracker
 */

trait MHBA_Auction_Removes_Auction_Role {

	private function remove_auction_role( int $user_id ): void {
		$before = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST = array(
			'mhba_auction_role'       => '',
			'mhba_auction_role_nonce' => wp_create_nonce( 'mhba_auction_role_' . $user_id ),
		);
		wp_update_user( array( 'ID' => $user_id ) );
		$_POST = array();
		wp_set_current_user( $before );
	}
}
