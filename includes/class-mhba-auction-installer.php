<?php
/**
 * Install, upgrade and uninstall.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns everything the plugin writes outside its own content: roles, custom
 * tables (ADR-0001) and the stored schema version.
 */
final class MHBA_Auction_Installer {

	/** Option holding the schema version that is currently installed. */
	public const DB_VERSION_OPTION = 'mhba_auction_db_version';

	/**
	 * Schema version the code expects. Bump it whenever the roles or the custom
	 * tables change; sites running an older version upgrade on next page load.
	 */
	public const DB_VERSION = 1;

	/**
	 * Activation hook: create or refresh roles and schema.
	 */
	public static function install(): void {
		MHBA_Auction_Roles::add();
		self::create_tables();
		// Autoloaded: maybe_upgrade() reads it on every request, and autoloaded
		// options come from one bulk query instead of a query each.
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Run install() when the stored schema version is older than the code's.
	 * Called on every load; the option is autoloaded, so this adds no query.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::DB_VERSION_OPTION, 0 ) < self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Uninstall: remove roles and options. Deactivation deliberately does none
	 * of this, so users keep their roles across a deactivate/reactivate.
	 * Donors, Items and Events are kept: they are the organisation's history.
	 *
	 * TODO(R2): drop the custom tables here once create_tables() creates any.
	 */
	public static function uninstall(): void {
		MHBA_Auction_Roles::remove();
		delete_option( self::DB_VERSION_OPTION );
		delete_option( MHBA_Auction_Event::CURRENT_OPTION );
	}

	/**
	 * Create or update the custom tables with dbDelta(). None yet: Paddles,
	 * Sales and Payments arrive in R2. Tables must set an explicit charset and
	 * collation (production MariaDB defaults to latin1).
	 */
	private static function create_tables(): void {
		$schema = array();

		if ( ! $schema ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $schema );
	}
}
