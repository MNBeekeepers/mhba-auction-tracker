<?php
/**
 * What every Auction page block shares: who sees the screen, and that its
 * page is never page-cached.
 *
 * The page is drawn on the server, so who sees what is decided in PHP: only
 * users with the block's capability (Auction managers, unless it says
 * otherwise) get the screen and its script; everyone else gets a message and
 * no data. The screen itself is JavaScript (the block's view.js) reading the
 * REST API, whose permission checks still apply.
 *
 * Each block is a subclass naming its block, area and script; its folder is
 * blocks/<AREA>/.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

abstract class MHBA_Auction_Page_Block {

	/** Block name, e.g. mhba-auction-tracker/catalogue. */
	const NAME = '';

	/** The area: the block's folder and its CSS class prefix (mhba-auction-<AREA>__). */
	const AREA = '';

	/** Script handle of the screen (view.js), loaded only with the screen. '' for a block with no script. */
	const SCRIPT = '';

	/** The capability that shows the screen. */
	const CAPABILITY = MHBA_Auction_Capabilities::MANAGE;

	public static function init(): void {
		add_action( 'init', array( static::class, 'register' ) );
		add_filter( 'wp_headers', array( static::class, 'never_cache_the_page' ) );
		add_filter( 'block_type_metadata', array( static::class, 'version_as_the_plugin' ) );
	}

	/**
	 * Gives what block.json lists (the styles and the editor script) the
	 * plugin's version, so browsers fetch the new files after an update.
	 * Without one, core puts WordPress's own version on the styles.
	 *
	 * @param array<string, mixed> $metadata A block.json, read by core.
	 * @return array<string, mixed>
	 */
	public static function version_as_the_plugin( $metadata ) {
		if ( static::NAME === ( $metadata['name'] ?? '' ) ) {
			$metadata['version'] = MHBA_AUCTION_VERSION;
		}
		return $metadata;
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
		if ( ! $post instanceof WP_Post || ! has_block( static::NAME, $post ) ) {
			return $headers;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Rocket's own flag.
		}
		return array_merge( $headers, wp_get_nocache_headers() );
	}

	public static function register(): void {
		if ( static::SCRIPT ) {
			static::register_script();
		}
		register_block_type(
			MHBA_AUCTION_DIR . 'blocks/' . static::AREA,
			array( 'render_callback' => array( static::class, 'render' ) )
		);
	}

	/**
	 * The block's HTML for the current user.
	 */
	public static function render(): string {
		if ( ! is_user_logged_in() ) {
			return static::notice_html(
				sprintf(
					'%s <a href="%s">%s</a>',
					esc_html( static::log_in_message() ),
					esc_url( wp_login_url( self::this_page_url() ) ),
					esc_html__( 'Log in', 'mhba-auction-tracker' )
				)
			);
		}
		if ( ! current_user_can( static::CAPABILITY ) ) {
			return static::notice_html( esc_html__( 'This page is for Auction managers.', 'mhba-auction-tracker' ) );
		}
		if ( static::SCRIPT ) {
			wp_enqueue_script( static::SCRIPT );
		}
		return static::render_for_manager();
	}

	/**
	 * What a logged-out visitor is asked, before the Log in link.
	 */
	abstract protected static function log_in_message(): string;

	/**
	 * The screen's starting HTML for a user with the capability; view.js takes over.
	 */
	abstract protected static function render_for_manager(): string;

	/**
	 * Registers the screen's script. Enqueued by render(), only for users with
	 * the capability. wp-api-fetch sends the REST nonce on every request.
	 */
	public static function register_script(): void {
		static::register_script_file( static::SCRIPT, 'view' );
	}

	/**
	 * Registers one of the area's scripts, with the plugin's version and the
	 * scripts it uses, listed by hand in its .asset.php (no build step).
	 *
	 * @param string $handle Script handle.
	 * @param string $file   File name in the block's folder, without .js.
	 */
	protected static function register_script_file( string $handle, string $file ): void {
		$path  = 'blocks/' . static::AREA . '/' . $file;
		$asset = require MHBA_AUCTION_DIR . $path . '.asset.php';
		wp_register_script(
			$handle,
			plugins_url( $path . '.js', MHBA_AUCTION_FILE ),
			$asset['dependencies'],
			MHBA_AUCTION_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( $handle, 'mhba-auction-tracker' );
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
	 * A short notice in place of the screen.
	 *
	 * @param string $html Already-escaped message.
	 */
	protected static function notice_html( string $html ): string {
		return sprintf(
			'<div %s><p class="mhba-auction-%s__message">%s</p></div>',
			get_block_wrapper_attributes(),
			esc_attr( static::AREA ),
			$html
		);
	}
}
