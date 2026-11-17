<?php
/**
 * The Auction manager and Auction volunteer roles.
 *
 * Roles live in the database (wp_options), so they're created when the plugin
 * is activated rather than on every page load, kept when it's deactivated,
 * and removed by uninstall.php when it's deleted.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Roles {

	const MANAGER   = 'mhba_auction_manager';
	const VOLUNTEER = 'mhba_auction_volunteer';

	public static function init( string $plugin_file ): void {
		register_activation_hook( $plugin_file, array( __CLASS__, 'install' ) );
	}

	public static function install(): void {
		add_role(
			self::MANAGER,
			__( 'Auction manager', 'mhba-auction-tracker' ),
			array(
				'read'                               => true,
				MHBA_Auction_Capabilities::MANAGE    => true,
				MHBA_Auction_Capabilities::RUN_EVENT => true,
			)
		);
		add_role(
			self::VOLUNTEER,
			__( 'Auction volunteer', 'mhba-auction-tracker' ),
			array(
				'read'                               => true,
				MHBA_Auction_Capabilities::RUN_EVENT => true,
			)
		);
	}

	/**
	 * Remove both roles. Users who had one are left with no role; their
	 * auction capabilities go with it.
	 */
	public static function uninstall(): void {
		remove_role( self::MANAGER );
		remove_role( self::VOLUNTEER );
	}
}
