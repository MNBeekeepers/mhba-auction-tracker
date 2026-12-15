<?php
/**
 * The Auction manager and Auction volunteer roles.
 *
 * Roles live in the database (wp_options), so they're installed once rather
 * than on every page load: on activation, or on the first admin page after the
 * plugin is replaced in place (upload → replace keeps it active, so the
 * activation hook doesn't run). They're kept when the plugin is deactivated,
 * and removed by uninstall.php when it's deleted.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Roles {

	const MANAGER   = 'mhba_auction_manager';
	const VOLUNTEER = 'mhba_auction_volunteer';
	const ALL       = array( self::MANAGER, self::VOLUNTEER );

	/** Bump whenever a role's capabilities change, so sites pick it up. */
	const VERSION = 2;

	/** Option recording which VERSION of the roles this site has installed. */
	const VERSION_OPTION = 'mhba_auction_roles_version';

	public static function init( string $plugin_file ): void {
		register_activation_hook( $plugin_file, array( __CLASS__, 'install' ) );
		add_action( 'admin_init', array( __CLASS__, 'install_if_out_of_date' ) );
	}

	public static function install_if_out_of_date(): void {
		if ( self::VERSION !== (int) get_option( self::VERSION_OPTION, 0 ) ) {
			self::install();
		}
	}

	/**
	 * Create both roles, or reset them if they already exist. add_role() does
	 * nothing for an existing role, so a role left by an earlier version is
	 * removed and re-added with today's capabilities. Users keep the role:
	 * WordPress stores it on the user by name, not by definition.
	 */
	public static function install(): void {
		$volunteer_caps = array(
			'read'                               => true,
			MHBA_Auction_Capabilities::RUN_EVENT => true,
		);
		// A manager can do everything a volunteer can, plus the catalogue.
		// upload_files lets them add Item photos through the Media Library.
		$manager_caps = $volunteer_caps + array(
			MHBA_Auction_Capabilities::MANAGE => true,
			'upload_files'                    => true,
		);

		self::reset_role( self::MANAGER, __( 'Auction manager', 'mhba-auction-tracker' ), $manager_caps );
		self::reset_role( self::VOLUNTEER, __( 'Auction volunteer', 'mhba-auction-tracker' ), $volunteer_caps );
		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * @param array<string, bool> $capabilities
	 */
	private static function reset_role( string $role, string $display_name, array $capabilities ): void {
		remove_role( $role );
		add_role( $role, $display_name, $capabilities );
	}

	/**
	 * Remove both roles. Users who had one keep any other role they have;
	 * their auction capabilities go with it.
	 */
	public static function uninstall(): void {
		remove_role( self::MANAGER );
		remove_role( self::VOLUNTEER );
		delete_option( self::VERSION_OPTION );
	}
}
