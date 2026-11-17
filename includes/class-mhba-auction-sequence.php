<?php
/**
 * Per-Event number sequences (Item numbers, Package numbers).
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hands out sequential numbers per Event, starting at 1, never reused.
 *
 * Each sequence keeps its last-issued number in the Event's term meta, so
 * deleting the highest-numbered record doesn't free its number. Two requests
 * saving at the same moment must not get the same number, so all numbering for
 * an Event happens inside a database named lock (MariaDB GET_LOCK), held only
 * for the few queries it takes.
 */
final class MHBA_Auction_Sequence {

	public const ITEM    = 'item';
	public const PACKAGE = 'package';

	/** Seconds to wait for another request to finish numbering. */
	private const LOCK_TIMEOUT = 10;

	/**
	 * Run $callback while holding the Event's numbering lock. Call next() only
	 * from inside it.
	 *
	 * @param int      $event_id Event term ID.
	 * @param callable $callback Work to do under the lock; its return value is passed on.
	 * @return mixed|WP_Error The callback's result, or a WP_Error if the lock wasn't free in time.
	 */
	public static function with_lock( int $event_id, callable $callback ) {
		global $wpdb;

		$name = self::lock_name( $event_id );
		/** Filters how long to wait for the numbering lock, in seconds. */
		$timeout = (int) apply_filters( 'mhba_auction_sequence_lock_timeout', self::LOCK_TIMEOUT );
		if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $timeout ) ) ) {
			return new WP_Error(
				'mhba_auction_sequence_busy',
				__( 'Another save was assigning numbers at the same time. Please save again.', 'mhba-auction-tracker' ),
				array( 'status' => 503 )
			);
		}

		try {
			return $callback();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * Issue the next number in an Event's sequence. Must run inside with_lock().
	 *
	 * @param int    $event_id Event term ID.
	 * @param string $sequence self::ITEM or self::PACKAGE.
	 * @return int|WP_Error
	 */
	public static function next( int $event_id, string $sequence ) {
		global $wpdb;

		$key = self::meta_key( $sequence );

		// Read the database, not the object cache: another request may have
		// issued a number since this one loaded the Event.
		wp_cache_delete( $event_id, 'term_meta' );
		$last = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id LIMIT 1",
				$event_id,
				$key
			)
		);

		$next = $last + 1;
		// Returns a meta ID when the row is first added, true on update.
		$saved = update_term_meta( $event_id, $key, $next );
		if ( false === $saved || is_wp_error( $saved ) ) {
			return new WP_Error( 'mhba_auction_sequence_failed', __( 'Could not save the next number.', 'mhba-auction-tracker' ) );
		}

		return $next;
	}

	/**
	 * The last number issued in an Event's sequence (0 if none).
	 *
	 * @param int    $event_id Event term ID.
	 * @param string $sequence self::ITEM or self::PACKAGE.
	 */
	public static function last( int $event_id, string $sequence ): int {
		return (int) get_term_meta( $event_id, self::meta_key( $sequence ), true );
	}

	/**
	 * Term meta key holding a sequence's last-issued number.
	 *
	 * @param string $sequence self::ITEM or self::PACKAGE.
	 */
	private static function meta_key( string $sequence ): string {
		return '_mhba_auction_last_' . $sequence . '_number';
	}

	/**
	 * Lock names are server-wide, so include this site's database and table
	 * prefix (hashed to stay under the 64-character limit).
	 *
	 * @param int $event_id Event term ID.
	 */
	private static function lock_name( int $event_id ): string {
		global $wpdb;
		return 'mhba_auction_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 16 ) . '_event_' . $event_id;
	}
}
