<?php
/**
 * Item intake: the rules an Item must pass to be added or changed,
 * whichever way it arrives (REST, the edit screen, and later the CSV
 * import). Each way in is a thin route: it hands the submitted details
 * here, shows the problems its own way, and does its own writing.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Item_Intake {

	/**
	 * Every problem with an Item's submitted details, keyed by field; none
	 * means the Item can be saved.
	 *
	 * Only the details sent are checked, so an existing Item can be changed
	 * one detail at a time. A new Item must also come with its description,
	 * the one detail with nothing to fall back on. The Event goes in under the Events taxonomy name
	 * (as REST sends it); none means the Current Event for a new Item and
	 * the Item's own Event for an existing one.
	 *
	 * @param array<string, mixed> $details Submitted details keyed by their stored names (MHBA_Auction_Items::DESCRIPTION, the fields() keys, the photo, the Event and the Package).
	 * @param int                  $item_id The Item being changed, 0 for a new one.
	 * @return array<string, string> Problem messages keyed by field.
	 */
	public static function problems( array $details, int $item_id = 0 ): array {
		if ( ! $item_id ) {
			$details += array( MHBA_Auction_Items::DESCRIPTION => '' );
		}

		$problems = array();
		foreach ( $details as $key => $value ) {
			$problem = self::invalid_detail( (string) $key, $value );
			if ( null !== $problem ) {
				$problems[ $key ] = $problem;
			}
		}

		$event = MHBA_Auction_Events::TAXONOMY;
		if ( array_key_exists( MHBA_Auction_Items::PACKAGE, $details ) ) {
			$requested = array_key_exists( $event, $details ) && ! isset( $problems[ $event ] ) ? self::event_ids( $details[ $event ] ) : null;
			$problem   = MHBA_Auction_Packages::invalid_move( $item_id, $details[ MHBA_Auction_Items::PACKAGE ], MHBA_Auction_Items::event_after_save( $item_id, $requested ) );
			if ( null !== $problem ) {
				$problems[ MHBA_Auction_Items::PACKAGE ] = $problem;
			}
		}
		return $problems;
	}

	/**
	 * Whether typed text isn't blank, for an Item's description and a
	 * Package's title. Judged on what would be stored, so markup alone counts
	 * as blank, as do spaces of any kind.
	 *
	 * @param string $text The text as typed (unslashed).
	 */
	public static function has_words( string $text ): bool {
		return 1 === preg_match( '/[^\p{Z}\p{C}]/u', MHBA_Auction_Items::plain_description( $text ) );
	}

	/**
	 * Why a value isn't valid for one Item detail, or null if it is.
	 *
	 * @param string $key   The detail's stored name, as problems() takes it.
	 * @param mixed  $value The submitted value.
	 */
	private static function invalid_detail( string $key, $value ): ?string {
		switch ( $key ) {
			case MHBA_Auction_Items::DESCRIPTION:
				return is_string( $value ) && self::has_words( $value )
					? null
					: __( 'Please describe the Item.', 'mhba-auction-tracker' );
			case MHBA_Auction_Items::DONOR:
				if ( in_array( $value, array( null, '', 0, '0' ), true ) ) {
					return null; // No Donor: the Item gets the Anonymous Donor once saved.
				}
				$donor = is_numeric( $value ) ? get_post( (int) $value ) : null;
				return $donor && MHBA_Auction_Donors::POST_TYPE === $donor->post_type && 'trash' !== $donor->post_status
					? null
					: __( 'Please choose one of the Donors.', 'mhba-auction-tracker' );
			case MHBA_Auction_Items::PHOTO:
				if ( in_array( $value, array( null, '', 0, '0' ), true ) ) {
					return null; // No photo, or the photo removed.
				}
				return is_numeric( $value ) && (int) $value > 0 && wp_attachment_is_image( (int) $value )
					? null
					: __( 'The photo must be an image in the Media Library.', 'mhba-auction-tracker' );
			case MHBA_Auction_Items::QUANTITY:
				$quantity = is_float( $value ) ? false : filter_var( $value, FILTER_VALIDATE_INT );
				return false !== $quantity && $quantity >= 1
					? null
					: __( 'Quantity must be a whole number, 1 or more.', 'mhba-auction-tracker' );
			case MHBA_Auction_Items::ESTIMATED_VALUE:
				return is_numeric( $value ) && (float) $value >= 0 && is_finite( (float) $value )
					? null
					: __( 'Estimated value must be an amount of 0 or more.', 'mhba-auction-tracker' );
			case MHBA_Auction_Items::STATUS:
				return is_string( $value ) && array_key_exists( $value, MHBA_Auction_Items::statuses() )
					? null
					: __( 'An Item is either Pledged or Received.', 'mhba-auction-tracker' );
			case MHBA_Auction_Items::NUMBER:
				return __( 'Item numbers are assigned automatically and cannot be set.', 'mhba-auction-tracker' );
			case MHBA_Auction_Events::TAXONOMY:
				return self::invalid_event( $value );
		}
		return null;
	}

	/**
	 * Why the Event asked for isn't valid, or null if it is. None (an empty
	 * list, 0 or '') is valid: the Item goes into the Current Event.
	 *
	 * @param mixed $value Event IDs, as REST sends them, or one Event ID.
	 */
	private static function invalid_event( $value ): ?string {
		$ids = self::event_ids( $value );
		if ( count( $ids ) > 1 ) {
			return __( 'An Item belongs to one Event.', 'mhba-auction-tracker' );
		}
		if ( $ids && ! ( is_numeric( reset( $ids ) ) && MHBA_Auction_Events::is_event( (int) reset( $ids ) ) ) ) {
			return __( 'Please choose one of the Events.', 'mhba-auction-tracker' );
		}
		return null;
	}

	/**
	 * The Event IDs asked for, as a list: REST sends a list, the edit screen
	 * one ID, and none (0 or '') is an empty list.
	 *
	 * @param mixed $value Event IDs or one Event ID.
	 * @return array<int|string, mixed>
	 */
	private static function event_ids( $value ): array {
		return is_array( $value ) ? $value : ( empty( $value ) ? array() : array( $value ) );
	}
}
