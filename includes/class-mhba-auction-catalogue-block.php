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

	/** Script handle of the import section (import.js), which view.js depends on. */
	const IMPORT_SCRIPT = 'mhba-auction-catalogue-import';

	/** Script handle of the Packages view and choice (packages.js), which view.js depends on. */
	const PACKAGES_SCRIPT = 'mhba-auction-catalogue-packages';

	/** Script handle of what the other three share (shared.js), which they depend on. */
	const SHARED_SCRIPT = 'mhba-auction-catalogue-shared';

	/**
	 * Registers the scripts view.js depends on too; they load with it, so for managers only.
	 */
	public static function register_script(): void {
		self::register_script_file( self::SHARED_SCRIPT, 'shared' );
		self::register_script_file( self::IMPORT_SCRIPT, 'import' );
		self::register_script_file( self::PACKAGES_SCRIPT, 'packages' );
		parent::register_script();
	}

	/**
	 * What import.js needs to know: the columns it documents, the limits and the rule for likely duplicates.
	 *
	 * @return array<string, mixed>
	 */
	private static function import_config(): array {
		return array(
			'columns'    => array_values( MHBA_Auction_Item_CSV::columns() ),
			'duplicates' => MHBA_Auction_Item_Duplicates::rule(),
			'limits'     => sprintf(
				/* translators: 1: number of rows, 2: a file size, like 1 MB. */
				__( 'Up to %1$s rows or %2$s a file.', 'mhba-auction-tracker' ),
				number_format_i18n( MHBA_Auction_Item_CSV::MAX_ROWS ),
				size_format( MHBA_Auction_Item_CSV::MAX_BYTES )
			),
			'maxBytes'   => MHBA_Auction_Item_CSV::MAX_BYTES,
			'tooLarge'   => MHBA_Auction_Item_CSV::too_large_message(),
			'batch'      => MHBA_Auction_REST_Item_Import_Controller::BATCH,
		);
	}

	protected static function log_in_message(): string {
		return __( 'Please log in to see the Auction catalogue.', 'mhba-auction-tracker' );
	}

	protected static function render_screen(): string {
		// With no Current Event the screen still loads, so a manager can add or choose one.
		$event   = MHBA_Auction_Events::current();
		$name    = $event ? MHBA_Auction_Events::plain_name( $event ) : '';
		$showing = $event
			/* translators: %s: the Current Event's name. */
			? sprintf( __( 'Showing: %s', 'mhba-auction-tracker' ), $name )
			: __( 'There is no Current Event yet.', 'mhba-auction-tracker' );

		return sprintf(
			'<div %s data-event-id="%d" data-event-name="%s" data-import="%s"><p class="mhba-auction-catalogue__event">%s</p><p class="mhba-auction-catalogue__message">%s</p></div>',
			get_block_wrapper_attributes(),
			$event ? $event->term_id : 0,
			esc_attr( $name ),
			esc_attr( wp_json_encode( self::import_config() ) ),
			esc_html( $showing ),
			esc_html__( 'Loading…', 'mhba-auction-tracker' )
		);
	}
}
