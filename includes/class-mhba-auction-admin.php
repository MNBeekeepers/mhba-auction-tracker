<?php
/**
 * The Auction admin menu.
 *
 * Events use WordPress's own term screen (edit-tags.php); the menu just links
 * to it and keeps Auction → Events highlighted while it's open.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_filter( 'parent_file', array( __CLASS__, 'highlight_menu' ) );
	}

	private static function events_url(): string {
		return 'edit-tags.php?taxonomy=' . MHBA_Auction_Events::TAXONOMY;
	}

	public static function register_menu(): void {
		add_menu_page(
			__( 'Auction', 'mhba-auction-tracker' ),
			__( 'Auction', 'mhba-auction-tracker' ),
			MHBA_Auction_Capabilities::MANAGE,
			self::events_url(),
			'',
			'dashicons-hammer',
			26
		);
		add_submenu_page(
			self::events_url(),
			__( 'Events', 'mhba-auction-tracker' ),
			__( 'Events', 'mhba-auction-tracker' ),
			MHBA_Auction_Capabilities::MANAGE,
			self::events_url()
		);
		add_submenu_page(
			self::events_url(),
			__( 'Auction Settings', 'mhba-auction-tracker' ),
			__( 'Settings', 'mhba-auction-tracker' ),
			MHBA_Auction_Capabilities::MANAGE,
			MHBA_Auction_Settings::PAGE,
			array( 'MHBA_Auction_Settings', 'render_page' )
		);
	}

	/**
	 * @param string|null $parent_file Core can pass null on some screens, so it isn't type-hinted.
	 * @return string|null
	 */
	public static function highlight_menu( $parent_file ) {
		$screen = get_current_screen();
		if ( $screen && MHBA_Auction_Events::TAXONOMY === $screen->taxonomy ) {
			return self::events_url();
		}
		return $parent_file;
	}
}
