<?php
/**
 * The plugin's capabilities.
 *
 * Administrators are granted them at runtime (from manage_options) rather
 * than by editing the administrator role in the database, so there is nothing
 * to install, upgrade or clean up. The dedicated Auction manager and Auction
 * volunteer roles come in a later ticket.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Capabilities {

	/** Manage the catalogue: Events, Donors, Items, Packages. */
	const MANAGE = 'mhba_auction_manage';

	public static function init(): void {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_to_administrators' ) );
	}

	/**
	 * @param array<string, bool> $allcaps The user's capabilities.
	 * @return array<string, bool>
	 */
	public static function grant_to_administrators( array $allcaps ): array {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::MANAGE ] = true;
		}
		return $allcaps;
	}
}
