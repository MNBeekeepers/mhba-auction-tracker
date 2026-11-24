<?php
/**
 * Items: one donated thing, or a set of identical things, as a non-public
 * custom post type (ADR-0001). The post title is the Item's description.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Items {

	const POST_TYPE = 'mhba_auction_item';

	const DONOR           = 'mhba_auction_donor';
	const QUANTITY        = 'mhba_auction_quantity';
	const ESTIMATED_VALUE = 'mhba_auction_estimated_value';
	const STATUS          = 'mhba_auction_status';
	const LOCATION        = 'mhba_auction_location';

	/** The Item number: system-assigned, unique within the Item's Event. */
	const NUMBER = 'mhba_auction_item_number';

	/** The Event the Item number was assigned in (protected meta, not shown). */
	const NUMBER_EVENT = '_mhba_auction_item_number_event';

	/** Event term meta: the last Item number handed out in that Event. */
	const LAST_NUMBER = 'mhba_auction_last_item_number';

	const PLEDGED  = 'pledged';
	const RECEIVED = 'received';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_save' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'reject_hand_set_number' ), 10, 2 );
	}

	/**
	 * Runs once an Item is fully saved, its Event and details included, both
	 * from REST and from the edit screen (wp_after_insert_post fires after
	 * REST has set terms and meta, unlike save_post).
	 *
	 * @param int     $post_id The post.
	 * @param WP_Post $post    The post.
	 */
	public static function after_save( $post_id, $post ): void {
		if ( self::POST_TYPE !== $post->post_type || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::put_in_current_event_if_none( (int) $post_id );
		self::number_in_its_event( (int) $post_id );
	}

	/**
	 * Give the Item the next number in its Event, unless it already has a
	 * number from that Event. An Item moved to another Event gets that
	 * Event's next number; one with no Event has no number (0).
	 */
	private static function number_in_its_event( int $item_id ): void {
		$event_id = self::event_id( $item_id );
		if ( ! $event_id ) {
			delete_post_meta( $item_id, self::NUMBER );
			delete_post_meta( $item_id, self::NUMBER_EVENT );
			return;
		}
		if ( (int) get_post_meta( $item_id, self::NUMBER_EVENT, true ) === $event_id ) {
			return;
		}
		update_post_meta( $item_id, self::NUMBER, self::claim_next_number( $event_id ) );
		update_post_meta( $item_id, self::NUMBER_EVENT, $event_id );
	}

	/**
	 * Claim the next Item number in an Event.
	 *
	 * Two Items saved close together never get the same number: the Event's
	 * counter is read and raised in one UPDATE, which the database runs one
	 * at a time per row, and the claimed value comes back through
	 * LAST_INSERT_ID() on this connection, so nothing is read from the
	 * object cache or from an earlier query. Numbers only go up, so a
	 * deleted Item's number is never handed out again.
	 */
	private static function claim_next_number( int $event_id ): int {
		global $wpdb;

		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s", $event_id, self::LAST_NUMBER ) ) ) {
			add_term_meta( $event_id, self::LAST_NUMBER, 0, true );
		}
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->termmeta} SET meta_value = LAST_INSERT_ID( meta_value + 1 ) WHERE term_id = %d AND meta_key = %s",
				$event_id,
				self::LAST_NUMBER
			)
		);
		$number = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		wp_cache_delete( $event_id, 'term_meta' );
		return $number;
	}

	/**
	 * Item numbers are never typed: a REST request that sets one is refused
	 * before anything is saved.
	 *
	 * @param stdClass|WP_Error $prepared_post The post about to be saved.
	 * @param WP_REST_Request   $request       The request.
	 * @return stdClass|WP_Error
	 */
	public static function reject_hand_set_number( $prepared_post, $request ) {
		$meta = $request['meta'];
		if ( is_array( $meta ) && array_key_exists( self::NUMBER, $meta ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Item numbers are assigned automatically and cannot be set.', 'mhba-auction-tracker' ),
				array( 'status' => 400 )
			);
		}
		return $prepared_post;
	}

	/**
	 * An Item saved without an Event goes into the Current Event. With no
	 * Current Event, it's left without one until a manager picks an Event.
	 */
	private static function put_in_current_event_if_none( int $item_id ): void {
		if ( self::event_id( $item_id ) ) {
			return;
		}
		$current = MHBA_Auction_Events::current();
		if ( $current ) {
			wp_set_object_terms( $item_id, $current->term_id, MHBA_Auction_Events::TAXONOMY );
		}
	}

	/**
	 * The Item's Event term ID, 0 if it has none.
	 */
	public static function event_id( int $item_id ): int {
		$ids = wp_get_object_terms( $item_id, MHBA_Auction_Events::TAXONOMY, array( 'fields' => 'ids' ) );
		return is_array( $ids ) && $ids ? (int) $ids[0] : 0;
	}

	/**
	 * The Item's details (post meta), with their REST schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		return array(
			self::DONOR           => array(
				'label'   => __( 'Donor', 'mhba-auction-tracker' ),
				'type'    => 'integer',
				'default' => 0,
			),
			self::QUANTITY        => array(
				'label'   => __( 'Quantity', 'mhba-auction-tracker' ),
				'type'    => 'integer',
				'default' => 1,
			),
			self::ESTIMATED_VALUE => array(
				'label'   => __( 'Estimated value', 'mhba-auction-tracker' ),
				'type'    => 'number',
				'default' => 0,
			),
			self::STATUS          => array(
				'label'   => __( 'Pledged or Received', 'mhba-auction-tracker' ),
				'type'    => 'string',
				'default' => self::PLEDGED,
			),
			self::LOCATION        => array(
				'label'   => __( 'Location', 'mhba-auction-tracker' ),
				'type'    => 'string',
				'default' => '',
			),
		);
	}

	public static function register(): void {
		$manage = MHBA_Auction_Capabilities::MANAGE;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'          => __( 'Items', 'mhba-auction-tracker' ),
					'singular_name' => __( 'Item', 'mhba-auction-tracker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_rest'          => true,
				'rest_controller_class' => 'MHBA_Auction_REST_Donors_Controller',
				'supports'              => array( 'title', 'custom-fields' ),
				'taxonomies'            => array( MHBA_Auction_Events::TAXONOMY ),
				'capabilities'          => array(
					'edit_posts'             => $manage,
					'edit_others_posts'      => $manage,
					'edit_private_posts'     => $manage,
					'edit_published_posts'   => $manage,
					'publish_posts'          => $manage,
					'read_private_posts'     => $manage,
					'delete_posts'           => $manage,
					'delete_others_posts'    => $manage,
					'delete_private_posts'   => $manage,
					'delete_published_posts' => $manage,
					'create_posts'           => $manage,
					'read'                   => $manage,
				),
				'map_meta_cap'          => true,
			)
		);

		foreach ( self::fields() as $key => $field ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'          => $field['type'],
					'single'        => true,
					'default'       => $field['default'],
					'auth_callback' => static fn () => current_user_can( $manage ),
					'show_in_rest'  => true,
				)
			);
		}

		register_post_meta(
			self::POST_TYPE,
			self::NUMBER,
			array(
				'type'          => 'integer',
				'single'        => true,
				'default'       => 0,
				// Only this class writes it (update_post_meta skips this check).
				'auth_callback' => '__return_false',
				'show_in_rest'  => true,
			)
		);
	}
}
