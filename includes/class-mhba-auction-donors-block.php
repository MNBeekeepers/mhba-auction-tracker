<?php
/**
 * The Donors block: search, edit and add Donors on an Auction page
 * (/auction/donors/). Who sees it and caching are shared with every Auction
 * page block (see MHBA_Auction_Page_Block).
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Donors_Block extends MHBA_Auction_Page_Block {

	const NAME = 'mhba-auction-tracker/donors';

	const AREA = 'donors';

	const SCRIPT = 'mhba-auction-donors-view';

	protected static function log_in_message(): string {
		return __( 'Please log in to see the Auction Donors.', 'mhba-auction-tracker' );
	}

	protected static function render_for_manager(): string {
		// Donors carry over between Events; the Current Event only sets which Item counts show.
		$event   = MHBA_Auction_Events::current();
		$showing = $event
			/* translators: %s: the Current Event's name. */
			? sprintf( __( 'Showing Item counts for: %s', 'mhba-auction-tracker' ), MHBA_Auction_Events::plain_name( $event ) )
			: __( 'There is no Current Event yet, so Item counts are 0.', 'mhba-auction-tracker' );

		return sprintf(
			'<div %s><p class="mhba-auction-donors__event">%s</p><p class="mhba-auction-donors__message">%s</p></div>',
			get_block_wrapper_attributes(),
			esc_html( $showing ),
			esc_html__( 'Loading…', 'mhba-auction-tracker' )
		);
	}
}
