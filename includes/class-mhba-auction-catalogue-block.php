<?php
/**
 * The catalogue block: the Current Event's Items on an Auction page.
 *
 * The page is drawn here, on the server, so who sees what is decided in PHP:
 * only Auction managers get the list (and its script); everyone else gets a
 * message and no data. The list itself is JavaScript (view.js) reading the
 * Items REST route, whose permission checks still apply.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Catalogue_Block {

	const NAME = 'mhba-auction-tracker/catalogue';

	/** Script handle of the list (view.js), loaded for managers only. */
	const SCRIPT = 'mhba-auction-catalogue-view';

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'wp_headers', array( self::class, 'never_cache_the_page' ) );
	}

	/**
	 * A page carrying the block is different for every user, so neither page
	 * cache may store it: no-cache headers for Cloudflare and browsers, and
	 * DONOTCACHEPAGE, which WP Rocket checks. wp_headers runs after the main
	 * query, so the page is known.
	 *
	 * @param array<string, string|false> $headers Headers WordPress will send.
	 * @return array<string, string|false>
	 */
	public static function never_cache_the_page( $headers ): array {
		$post = is_singular() ? get_queried_object() : null;
		if ( ! $post instanceof WP_Post || ! has_block( self::NAME, $post ) ) {
			return $headers;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Rocket's own flag.
		}
		return array_merge( $headers, wp_get_nocache_headers() );
	}

	public static function register(): void {
		self::register_script();
		register_block_type(
			MHBA_AUCTION_DIR . 'blocks/catalogue',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * The block's HTML for the current user.
	 */
	public static function render(): string {
		if ( ! is_user_logged_in() ) {
			return self::notice_html(
				sprintf(
					'%s <a href="%s">%s</a>',
					esc_html__( 'Please log in to see the Auction catalogue.', 'mhba-auction-tracker' ),
					esc_url( wp_login_url( self::this_page_url() ) ),
					esc_html__( 'Log in', 'mhba-auction-tracker' )
				)
			);
		}
		if ( ! current_user_can( MHBA_Auction_Capabilities::MANAGE ) ) {
			return self::notice_html( esc_html__( 'This page is for Auction managers.', 'mhba-auction-tracker' ) );
		}
		// With no Current Event the screen still loads, so a manager can add or choose one.
		$event   = MHBA_Auction_Events::current();
		$name    = $event ? MHBA_Auction_Events::plain_name( $event ) : '';
		$showing = $event
			/* translators: %s: the Current Event's name. */
			? sprintf( __( 'Showing: %s', 'mhba-auction-tracker' ), $name )
			: __( 'There is no Current Event yet.', 'mhba-auction-tracker' );

		wp_enqueue_script( self::SCRIPT );
		return sprintf(
			'<div %s data-event-id="%d" data-event-name="%s"><p class="mhba-auction-catalogue__event">%s</p><p class="mhba-auction-catalogue__message">%s</p></div>',
			get_block_wrapper_attributes(),
			$event ? $event->term_id : 0,
			esc_attr( $name ),
			esc_html( $showing ),
			esc_html__( 'Loading…', 'mhba-auction-tracker' )
		);
	}

	/**
	 * Registers the list script with the WordPress scripts it uses, listed by
	 * hand in view.asset.php (no build step). Enqueued by render() for
	 * managers only. wp-api-fetch sends the REST nonce on every request.
	 */
	public static function register_script(): void {
		$asset = require MHBA_AUCTION_DIR . 'blocks/catalogue/view.asset.php';
		wp_register_script(
			self::SCRIPT,
			plugins_url( 'blocks/catalogue/view.js', MHBA_AUCTION_FILE ),
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::SCRIPT, 'mhba-auction-tracker' );
	}

	/**
	 * The page being viewed, so logging in comes back to it. The queried page,
	 * not the loop's global post, which a theme template may have moved on.
	 */
	private static function this_page_url(): string {
		$page_id = get_queried_object_id();
		$url     = $page_id ? get_permalink( $page_id ) : '';
		return $url ? $url : home_url( '/' );
	}

	/**
	 * A short notice in place of the list.
	 *
	 * @param string $html Already-escaped message.
	 */
	private static function notice_html( string $html ): string {
		return sprintf(
			'<div %s><p class="mhba-auction-catalogue__message">%s</p></div>',
			get_block_wrapper_attributes(),
			$html
		);
	}
}
