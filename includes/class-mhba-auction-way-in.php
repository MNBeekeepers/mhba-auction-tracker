<?php
/**
 * The way in, and the way out of wp-admin, for users with an auction role
 * (ADR-0002): they land on /auction/ after logging in, see no admin bar, and
 * are sent to /auction/ if they open wp-admin.
 *
 * It applies to someone with an auction role who can't otherwise edit the site
 * (no edit_posts). An administrator or Editor who also has an auction role
 * keeps their usual WordPress.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Way_In {

	/** Files under /wp-admin/ that the website itself calls, so they stay open. */
	const OPEN_ADMIN_FILES = array( 'admin-ajax.php', 'async-upload.php', 'admin-post.php' );

	public static function init(): void {
		add_filter( 'login_redirect', array( __CLASS__, 'land_on_the_auction_page' ), 10, 3 );
		// s2Member redirects members on wp_login and exits, before login_redirect runs.
		add_filter( 'ws_plugin__s2member_login_redirect', array( __CLASS__, 'land_on_the_auction_page_with_s2member' ), 10, 2 );
		// Before admin_init, where s2Member redirects, and before wp-admin's own "not allowed" page.
		add_action( 'wp_loaded', array( __CLASS__, 'leave_wp_admin' ) );
		add_filter( 'ws_plugin__s2member_admin_lockout', array( __CLASS__, 'lift_the_s2member_lockout' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_the_admin_bar' ) );
	}

	/**
	 * The landing page for all auction work.
	 */
	public static function url(): string {
		return home_url( '/auction/' );
	}

	/**
	 * Whether the user works the auction only on the website.
	 */
	private static function works_on_the_website_only( WP_User $user ): bool {
		return array_intersect( MHBA_Auction_Roles::ALL, $user->roles ) && ! $user->has_cap( 'edit_posts' );
	}

	/**
	 * Hooked to login_redirect.
	 *
	 * @param string           $redirect_to Where WordPress would send the user.
	 * @param string           $requested   The redirect_to the login came with, or ''.
	 * @param WP_User|WP_Error $user        The user, or why the login failed.
	 * @return string
	 */
	public static function land_on_the_auction_page( $redirect_to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! self::works_on_the_website_only( $user ) ) {
			return $redirect_to;
		}
		return self::landing( (string) $requested );
	}

	/**
	 * Hooked to ws_plugin__s2member_login_redirect. A URL is where s2Member
	 * sends the user, unless the login came with a page of its own to return to;
	 * true means s2Member's own choice of page, and false means no redirect.
	 *
	 * @param string|bool          $redirect What s2Member would do.
	 * @param array<string, mixed> $vars     S2Member's variables, with the WP_User as 'user'.
	 * @return string|bool
	 */
	public static function land_on_the_auction_page_with_s2member( $redirect, $vars ) {
		$user = $vars['user'] ?? null;
		if ( ! $user instanceof WP_User || ! self::works_on_the_website_only( $user ) ) {
			return $redirect;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads where a login goes next; landing() checks it.
		$requested = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		return self::landing( $requested );
	}

	/**
	 * The page on this website the login asked to return to (a "Log in" link on
	 * an Auction page does), or /auction/ if it asked for none or for wp-admin.
	 */
	private static function landing( string $requested ): string {
		if ( '' === $requested || str_contains( $requested, 'wp-admin' ) ) {
			return self::url();
		}
		return wp_validate_redirect( $requested, self::url() );
	}

	public static function leave_wp_admin(): void {
		if ( ! is_admin() || in_array( $GLOBALS['pagenow'] ?? '', self::OPEN_ADMIN_FILES, true ) ) {
			return;
		}
		if ( self::works_on_the_website_only( wp_get_current_user() ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/**
	 * Hooked to ws_plugin__s2member_admin_lockout. s2Member's own lockout would
	 * also redirect admin-post.php and some uploads; leave_wp_admin() has
	 * already dealt with these users.
	 *
	 * @param mixed $locked_out Whether s2Member keeps the current user out of wp-admin.
	 * @return mixed
	 */
	public static function lift_the_s2member_lockout( $locked_out ) {
		return self::works_on_the_website_only( wp_get_current_user() ) ? false : $locked_out;
	}

	/**
	 * @param mixed $show Whether WordPress would show the admin bar.
	 * @return mixed
	 */
	public static function hide_the_admin_bar( $show ) {
		return self::works_on_the_website_only( wp_get_current_user() ) ? false : $show;
	}
}
