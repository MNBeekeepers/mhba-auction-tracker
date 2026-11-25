<?php
/**
 * Event numbering: per-Event counters that hand out 1, 2, 3, … and never
 * the same number twice. Each kind of record numbered within an Event
 * (Items, Packages) has its own sequence, the Event term meta key holding
 * the last number handed out.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Event_Numbering {

	/**
	 * Give an Event its counter for a sequence, so the counter row exists
	 * before anything is numbered in the Event. Call it when the Event is
	 * created; an existing counter is left as it is.
	 *
	 * @param int    $event_id The Event's term ID.
	 * @param string $sequence The Event term meta key holding the counter.
	 */
	public static function start( int $event_id, string $sequence ): void {
		add_term_meta( $event_id, $sequence, 0, true );
	}

	/**
	 * Claim the next number in an Event's sequence.
	 *
	 * Two records saved close together never get the same number: the
	 * counter is read and raised in one UPDATE, which the database runs one
	 * at a time per row, and the claimed value comes back through
	 * LAST_INSERT_ID() on this connection, so nothing is read from the
	 * object cache or from an earlier query. Numbers only go up, so a
	 * deleted record's number is never handed out again.
	 *
	 * The counter row is made when the Event is created (start()), so
	 * there's no race to create it. An Event made before the sequence
	 * existed gets it on its first claim.
	 *
	 * @param int    $event_id The Event's term ID.
	 * @param string $sequence The Event term meta key holding the counter.
	 */
	public static function claim( int $event_id, string $sequence ): int {
		global $wpdb;

		if ( 1 !== self::raise( $event_id, $sequence ) ) {
			// No counter yet: make it, then raise it. Never read
			// LAST_INSERT_ID() after an UPDATE that changed nothing: it
			// would be a stale value from an earlier statement.
			self::start( $event_id, $sequence );
			self::raise( $event_id, $sequence );
		}
		$number = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reads this connection's claimed value; caching it would be wrong.
		wp_cache_delete( $event_id, 'term_meta' );
		return $number;
	}

	/**
	 * Number a record in its Event, unless it already has a number from
	 * that Event. A record moved to another Event gets that Event's next
	 * number; one with no Event (0) has no number.
	 *
	 * @param int    $post_id    The record.
	 * @param int    $event_id   Its Event's term ID, 0 if none.
	 * @param string $sequence   The Event term meta key holding the counter.
	 * @param string $number_key Post meta holding the record's number.
	 * @param string $event_key  Post meta holding the Event the number is from.
	 */
	public static function number( int $post_id, int $event_id, string $sequence, string $number_key, string $event_key ): void {
		if ( ! $event_id ) {
			delete_post_meta( $post_id, $number_key );
			delete_post_meta( $post_id, $event_key );
			return;
		}
		if ( (int) get_post_meta( $post_id, $event_key, true ) === $event_id ) {
			return;
		}
		update_post_meta( $post_id, $number_key, self::claim( $event_id, $sequence ) );
		update_post_meta( $post_id, $event_key, $event_id );
	}

	/**
	 * Raise the Event's counter by one, keeping the new value for
	 * LAST_INSERT_ID(). Returns the number of counter rows changed.
	 */
	private static function raise( int $event_id, string $sequence ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the atomic claim must hit the database; the term meta cache is cleared by claim().
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->termmeta} SET meta_value = LAST_INSERT_ID( meta_value + 1 ) WHERE term_id = %d AND meta_key = %s",
				$event_id,
				$sequence
			)
		);
	}
}
