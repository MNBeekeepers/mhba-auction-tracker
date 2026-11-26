<?php
/**
 * Events: one term per banquet year in a non-public taxonomy (ADR-0001),
 * and the Current Event that new catalogue records go into.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Events {

	const TAXONOMY = 'mhba_auction_event';

	/** Option holding the Current Event's term ID. */
	const CURRENT_OPTION = 'mhba_auction_current_event';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'created_' . self::TAXONOMY, array( __CLASS__, 'make_first_event_current' ) );
		add_action( 'delete_' . self::TAXONOMY, array( __CLASS__, 'forget_deleted_current_event' ) );
	}

	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			array(),
			array(
				'labels'                => array(
					'name'          => __( 'Events', 'mhba-auction-tracker' ),
					'singular_name' => __( 'Event', 'mhba-auction-tracker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_rest'          => true,
				'rest_controller_class' => 'MHBA_Auction_REST_Events_Controller',
				'hierarchical'          => false,
				// Items pick their one Event from a select in their details box;
				// core's tag box, quick edit and bulk edit would allow several.
				'meta_box_cb'           => false,
				'show_in_quick_edit'    => false,
				'capabilities'          => array(
					'manage_terms' => MHBA_Auction_Capabilities::MANAGE,
					'edit_terms'   => MHBA_Auction_Capabilities::MANAGE,
					'delete_terms' => MHBA_Auction_Capabilities::MANAGE,
					'assign_terms' => MHBA_Auction_Capabilities::MANAGE,
				),
			)
		);
	}

	/**
	 * The Current Event, or null if there is none (no Event yet, or it was deleted).
	 */
	public static function current(): ?WP_Term {
		$term_id = self::current_id();
		if ( ! $term_id ) {
			return null;
		}
		$term = get_term( $term_id, self::TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * The stored Current Event term ID, 0 if none. Unlike current(), it isn't
	 * checked against the Events that exist.
	 */
	public static function current_id(): int {
		return (int) get_option( self::CURRENT_OPTION, 0 );
	}

	/**
	 * An Event's name as plain text. Core saves term names HTML-escaped
	 * ("Brød & Honning" as "Brød &amp; Honning").
	 */
	public static function plain_name( WP_Term $event ): string {
		return wp_specialchars_decode( $event->name, ENT_QUOTES );
	}

	/**
	 * Whether a term ID is an existing Event.
	 */
	public static function is_event( int $term_id ): bool {
		return $term_id > 0 && get_term( $term_id, self::TAXONOMY ) instanceof WP_Term;
	}

	/**
	 * The first Event created becomes the Current Event automatically.
	 */
	public static function make_first_event_current( int $term_id ): void {
		if ( null === self::current() ) {
			update_option( self::CURRENT_OPTION, $term_id );
		}
	}

	/**
	 * Deleting the Current Event clears the setting rather than picking
	 * another Event, so nothing lands in the wrong year unnoticed. A manager
	 * chooses the new one, or the next Event created becomes current.
	 */
	public static function forget_deleted_current_event( int $term_id ): void {
		if ( self::current_id() === $term_id ) {
			delete_option( self::CURRENT_OPTION );
		}
	}
}
