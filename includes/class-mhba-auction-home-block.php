<?php
/**
 * The Auction home block: links to the areas the user's role can use, on
 * /auction/, where auction roles land after logging in. Who sees it and
 * caching are shared with every Auction page block (see
 * MHBA_Auction_Page_Block); it's only links, so it has no script.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Home_Block extends MHBA_Auction_Page_Block {

	const NAME = 'mhba-auction-tracker/home';

	const AREA = 'home';

	/** Both auction roles have it, so volunteers see the page too. */
	const CAPABILITY = MHBA_Auction_Capabilities::RUN_EVENT;

	/**
	 * Every area, in the order shown. Add a new area (R2 and R3's event-night
	 * pages) here: the link shows to users with its capability.
	 *
	 * @return array<int, array{path: string, label: string, about: string, capability: string}>
	 */
	private static function areas(): array {
		return array(
			array(
				'path'       => 'catalogue/',
				'label'      => __( 'Catalogue', 'mhba-auction-tracker' ),
				'about'      => __( 'Add and edit Items, and group them into Packages.', 'mhba-auction-tracker' ),
				'capability' => MHBA_Auction_Capabilities::MANAGE,
			),
			array(
				'path'       => 'donors/',
				'label'      => __( 'Donors', 'mhba-auction-tracker' ),
				'about'      => __( 'Find, add and edit the people and businesses who give Items.', 'mhba-auction-tracker' ),
				'capability' => MHBA_Auction_Capabilities::MANAGE,
			),
			// Events are managed in a panel on the catalogue page; #events opens it.
			array(
				'path'       => 'catalogue/#events',
				'label'      => __( 'Events', 'mhba-auction-tracker' ),
				'about'      => __( 'Add an Event, or choose the Current Event.', 'mhba-auction-tracker' ),
				'capability' => MHBA_Auction_Capabilities::MANAGE,
			),
		);
	}

	protected static function log_in_message(): string {
		return __( 'Please log in to see the Auction pages.', 'mhba-auction-tracker' );
	}

	protected static function render_for_manager(): string {
		$links = '';
		foreach ( self::areas() as $area ) {
			if ( current_user_can( $area['capability'] ) ) {
				$links .= sprintf(
					'<li class="mhba-auction-home__area"><a class="mhba-auction-home__link" href="%s">%s</a><p class="mhba-auction-home__about">%s</p></li>',
					esc_url( MHBA_Auction_Way_In::url() . $area['path'] ),
					esc_html( $area['label'] ),
					esc_html( $area['about'] )
				);
			}
		}
		if ( '' === $links ) {
			return static::notice_html( esc_html__( "There's nothing to do here yet. The event-night pages will show here when they're ready.", 'mhba-auction-tracker' ) );
		}
		return sprintf( '<div %s><ul class="mhba-auction-home__areas">%s</ul></div>', get_block_wrapper_attributes(), $links );
	}
}
