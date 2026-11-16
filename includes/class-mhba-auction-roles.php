<?php
/**
 * Auction roles and capabilities.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Defines the two auction roles and the custom capabilities they carry.
 *
 * Roles are stored in the database (the `wp_user_roles` option), so they are
 * written on install/upgrade rather than on every request.
 */
final class MHBA_Auction_Roles {

	/** Manage the catalogue, imports, intake lock, Close Event and reports. */
	public const CAP_MANAGE = 'mhba_auction_manage';

	/** Event-night work: record Sales, issue Walk-in Paddles, take Payments. */
	public const CAP_OPERATE = 'mhba_auction_operate';

	public const ROLE_MANAGER   = 'mhba_auction_manager';
	public const ROLE_VOLUNTEER = 'mhba_auction_volunteer';

	/**
	 * Role slug => [ display name, capabilities ].
	 *
	 * @return array<string, array{0: string, 1: array<string, bool>}>
	 */
	public static function definitions(): array {
		return array(
			self::ROLE_MANAGER   => array(
				'Auction manager',
				array(
					'read'           => true,
					'upload_files'   => true,
					self::CAP_MANAGE  => true,
					self::CAP_OPERATE => true,
				),
			),
			self::ROLE_VOLUNTEER => array(
				'Auction volunteer',
				array(
					'read'            => true,
					self::CAP_OPERATE => true,
				),
			),
		);
	}

	/**
	 * Create or refresh the roles and grant the custom caps to administrators.
	 * Safe to run repeatedly.
	 */
	public static function add(): void {
		foreach ( self::definitions() as $slug => list( $name, $caps ) ) {
			// add_role() is a no-op if the role exists, so remove first to refresh caps.
			remove_role( $slug );
			add_role( $slug, $name, $caps );
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP_MANAGE );
			$admin->add_cap( self::CAP_OPERATE );
		}
	}

	/**
	 * Remove the roles and the administrator caps. Only called on uninstall.
	 * Users who held an auction role are left with no role on this site.
	 */
	public static function remove(): void {
		foreach ( array_keys( self::definitions() ) as $slug ) {
			remove_role( $slug );
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->remove_cap( self::CAP_MANAGE );
			$admin->remove_cap( self::CAP_OPERATE );
		}
	}
}
