<?php
/**
 * The Auction link in the site's menu, for people with an auction role and
 * administrators only.
 *
 * An administrator adds an ordinary menu link to /auction/; this hides it, and
 * anything under it, from everyone else. The link is known by where it points,
 * so its label can be anything. Works for classic menus (Appearance → Menus,
 * which Beaver Builder uses) and for the block Navigation.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Menu_Link {

	public static function init(): void {
		add_filter( 'wp_nav_menu_objects', array( __CLASS__, 'hide_in_classic_menu' ) );
		add_filter( 'render_block_core/navigation-link', array( __CLASS__, 'hide_in_block_navigation' ), 10, 3 );
		add_filter( 'render_block_core/navigation-submenu', array( __CLASS__, 'hide_in_block_navigation' ), 10, 3 );
	}

	/**
	 * Every auction role can run the event, and so can administrators.
	 */
	private static function current_user_sees_it(): bool {
		return current_user_can( MHBA_Auction_Capabilities::RUN_EVENT );
	}

	/**
	 * @param WP_Post[] $items The menu's items, in menu order.
	 * @return WP_Post[]
	 */
	public static function hide_in_classic_menu( $items ): array {
		if ( self::current_user_sees_it() ) {
			return $items;
		}
		$hidden = array();
		foreach ( $items as $item ) {
			if ( self::points_to_the_auction( (string) $item->url ) ) {
				$hidden[] = (int) $item->ID;
			}
		}
		// Then what's under them, one level at a time.
		$parents = $hidden;
		while ( $parents ) {
			$children = array();
			foreach ( $items as $item ) {
				if ( in_array( (int) $item->menu_item_parent, $parents, true ) && ! in_array( (int) $item->ID, $hidden, true ) ) {
					$children[] = (int) $item->ID;
				}
			}
			$hidden  = array_merge( $hidden, $children );
			$parents = $children;
		}
		return array_filter( $items, static fn( $item ) => ! in_array( (int) $item->ID, $hidden, true ) );
	}

	/**
	 * A submenu's HTML includes the links under it, so they go with it.
	 *
	 * @param string               $html     The link's HTML.
	 * @param array<string, mixed> $block    The parsed block.
	 * @param WP_Block             $instance The block, with its final attributes.
	 */
	public static function hide_in_block_navigation( $html, $block, $instance ): string {
		$url = (string) ( $instance->attributes['url'] ?? '' );
		return ! self::points_to_the_auction( $url ) || self::current_user_sees_it() ? $html : '';
	}

	/**
	 * Whether a menu address is this site's /auction/ page, however it was
	 * typed: full or path only, http or https, with or without www.
	 */
	private static function points_to_the_auction( string $url ): bool {
		$link    = wp_parse_url( $url );
		$auction = wp_parse_url( MHBA_Auction_Way_In::url() );
		if ( ! $link || ! isset( $link['path'] ) ) {
			return false;
		}
		return untrailingslashit( $link['path'] ) === untrailingslashit( $auction['path'] )
			&& ( ! isset( $link['host'] ) || self::without_www( $link['host'] ) === self::without_www( $auction['host'] ) );
	}

	private static function without_www( string $host ): string {
		return preg_replace( '/^www\./', '', strtolower( $host ) );
	}
}
