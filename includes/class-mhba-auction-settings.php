<?php
/**
 * Auction → Settings: where a manager chooses the Current Event.
 *
 * Uses the WordPress Settings API: the form posts to options.php, which
 * checks the nonce and the option page's capability, then saves the setting
 * through its sanitize callback.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Settings {

	/** Settings API option group, also the option page name options.php checks. */
	const GROUP = 'mhba_auction_settings';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		register_setting(
			self::GROUP,
			MHBA_Auction_Events::CURRENT_OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_current_event' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Accept only the ID of an existing Event; anything else keeps the
	 * Current Event as it was.
	 *
	 * @param mixed $value The submitted value.
	 */
	public static function sanitize_current_event( $value ): int {
		$term_id = is_numeric( $value ) ? (int) $value : 0;
		if ( $term_id > 0 && get_term( $term_id, MHBA_Auction_Events::TAXONOMY ) instanceof WP_Term ) {
			return $term_id;
		}

		add_settings_error(
			MHBA_Auction_Events::CURRENT_OPTION,
			'mhba_auction_invalid_event',
			__( 'Please choose one of the Events.', 'mhba-auction-tracker' )
		);
		return (int) get_option( MHBA_Auction_Events::CURRENT_OPTION, 0 );
	}
}
