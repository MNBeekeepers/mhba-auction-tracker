<?php
/**
 * The plugin's capabilities.
 *
 * Administrators are granted them at runtime (from manage_options) rather
 * than by editing the administrator role in the database, so there is nothing
 * to install, upgrade or clean up. The Auction manager and Auction volunteer
 * roles (MHBA_Auction_Roles) carry them for everyone else.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Capabilities {

	/** Manage the auction catalogue (so far, Events and Donors). */
	const MANAGE = 'mhba_auction_manage';

	/** Event-night work: Sales, Walk-ins, Payments (later releases). */
	const RUN_EVENT = 'mhba_auction_run_event';

	public static function init(): void {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_to_administrators' ) );
	}

	/**
	 * @param array<string, bool> $allcaps The user's capabilities.
	 * @return array<string, bool>
	 */
	public static function grant_to_administrators( array $allcaps ): array {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::MANAGE ]    = true;
			$allcaps[ self::RUN_EVENT ] = true;
		}
		return $allcaps;
	}
}
