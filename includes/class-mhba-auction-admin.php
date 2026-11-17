<?php
/**
 * The Auction admin menu.
 *
 * Events use WordPress's own term screen (edit-tags.php); the menu just links
 * to it, keeps Auction → Events highlighted while it's open, and adds a
 * column marking the Current Event. Auction → Settings is MHBA_Auction_Settings.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Admin {

	/** Events list column marking the Current Event. */
	const CURRENT_COLUMN = 'mhba_auction_current';

	/**
	 * The top-level menu's own slug. It can't be the Events screen URL:
	 * WordPress then routes plugin pages under it (Settings) through
	 * edit-tags.php, which can't load them. The menu item still opens Events,
	 * because a top-level item links to its first submenu entry.
	 */
	const MENU = 'mhba-auction';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_filter( 'parent_file', array( __CLASS__, 'highlight_menu' ) );
		add_filter( 'manage_edit-' . MHBA_Auction_Events::TAXONOMY . '_columns', array( __CLASS__, 'add_current_column' ) );
		add_filter( 'manage_' . MHBA_Auction_Events::TAXONOMY . '_custom_column', array( __CLASS__, 'render_current_column' ), 10, 3 );
	}

	/** The Events screen, relative to wp-admin. */
	public static function events_url(): string {
		return 'edit-tags.php?taxonomy=' . MHBA_Auction_Events::TAXONOMY;
	}

	public static function register_menu(): void {
		add_menu_page(
			__( 'Auction', 'mhba-auction-tracker' ),
			__( 'Auction', 'mhba-auction-tracker' ),
			MHBA_Auction_Capabilities::MANAGE,
			self::MENU,
			'',
			'dashicons-hammer',
			26
		);
		add_submenu_page(
			self::MENU,
			__( 'Events', 'mhba-auction-tracker' ),
			__( 'Events', 'mhba-auction-tracker' ),
			MHBA_Auction_Capabilities::MANAGE,
			self::events_url()
		);
		add_submenu_page(
			self::MENU,
			__( 'Auction Settings', 'mhba-auction-tracker' ),
			__( 'Settings', 'mhba-auction-tracker' ),
			MHBA_Auction_Capabilities::MANAGE,
			MHBA_Auction_Settings::PAGE,
			array( 'MHBA_Auction_Settings', 'render_page' )
		);
		// WordPress copies the top-level item in as a first submenu entry;
		// drop it so the menu (and its first entry) is Events.
		remove_submenu_page( self::MENU, self::MENU );
	}

	/**
	 * @param string|null $parent_file Core can pass null on some screens, so it isn't type-hinted.
	 * @return string|null
	 */
	public static function highlight_menu( $parent_file ) {
		$screen = get_current_screen();
		if ( $screen && MHBA_Auction_Events::TAXONOMY === $screen->taxonomy ) {
			return self::MENU;
		}
		return $parent_file;
	}

	/**
	 * Add the Current column right after the Event's name.
	 *
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public static function add_current_column( array $columns ): array {
		$with_current = array();
		foreach ( $columns as $key => $heading ) {
			$with_current[ $key ] = $heading;
			if ( 'name' === $key ) {
				$with_current[ self::CURRENT_COLUMN ] = __( 'Current', 'mhba-auction-tracker' );
			}
		}
		return $with_current;
	}

	/**
	 * @param string $content Content so far (other plugins may have added some).
	 * @param string $column  Column key.
	 * @param int    $term_id The row's Event.
	 */
	public static function render_current_column( $content, $column, $term_id ): string {
		if ( self::CURRENT_COLUMN !== $column ) {
			return (string) $content;
		}
		$current = MHBA_Auction_Events::current();
		if ( $current && $current->term_id === (int) $term_id ) {
			return '<strong>' . esc_html__( 'Current Event', 'mhba-auction-tracker' ) . '</strong>';
		}
		return '';
	}
}
