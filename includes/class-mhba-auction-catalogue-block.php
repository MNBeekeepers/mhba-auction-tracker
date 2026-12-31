<?php
/**
 * The catalogue block: the Current Event's Items on an Auction page.
 * Who sees it and caching are shared with every Auction page block (see
 * MHBA_Auction_Page_Block).
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Catalogue_Block extends MHBA_Auction_Page_Block {

	const NAME = 'mhba-auction-tracker/catalogue';

	const AREA = 'catalogue';

	const SCRIPT = 'mhba-auction-catalogue-view';

	/** Script handle of the Packages view and choice (packages.js), which view.js depends on. */
	const PACKAGES_SCRIPT = 'mhba-auction-catalogue-packages';

	/**
	 * Registers packages.js too; it loads with view.js, so for managers only.
	 */
	public static function register_script(): void {
		$asset = require MHBA_AUCTION_DIR . 'blocks/' . self::AREA . '/packages.asset.php';
		wp_register_script(
			self::PACKAGES_SCRIPT,
			plugins_url( 'blocks/' . self::AREA . '/packages.js', MHBA_AUCTION_FILE ),
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::PACKAGES_SCRIPT, 'mhba-auction-tracker' );
		parent::register_script();
	}

	protected static function log_in_message(): string {
		return __( 'Please log in to see the Auction catalogue.', 'mhba-auction-tracker' );
	}

	protected static function render_for_manager(): string {
		// With no Current Event the screen still loads, so a manager can add or choose one.
		$event   = MHBA_Auction_Events::current();
		$name    = $event ? MHBA_Auction_Events::plain_name( $event ) : '';
		$showing = $event
			/* translators: %s: the Current Event's name. */
			? sprintf( __( 'Showing: %s', 'mhba-auction-tracker' ), $name )
			: __( 'There is no Current Event yet.', 'mhba-auction-tracker' );

		return sprintf(
			'<div %s data-event-id="%d" data-event-name="%s"><p class="mhba-auction-catalogue__event">%s</p><p class="mhba-auction-catalogue__message">%s</p></div>',
			get_block_wrapper_attributes(),
			$event ? $event->term_id : 0,
			esc_attr( $name ),
			esc_html( $showing ),
			esc_html__( 'Loading…', 'mhba-auction-tracker' )
		);
	}
}
