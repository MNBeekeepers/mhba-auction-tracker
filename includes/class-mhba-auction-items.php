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
		add_action( 'after_setup_theme', array( __CLASS__, 'support_photos' ), 100 );
		add_action( 'created_' . MHBA_Auction_Events::TAXONOMY, array( __CLASS__, 'start_numbering' ) );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_save' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'reject_invalid_request' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_description_as_plain_text' ), 10, 3 );
	}

	/**
	 * Item photos are featured images, which WordPress only offers when the
	 * theme supports post thumbnails for that post type. Add Items to the
	 * theme's support without narrowing it: support for every post type is
	 * left as it is, and a list of post types gets Items added to it.
	 */
	public static function support_photos(): void {
		$support = get_theme_support( 'post-thumbnails' );
		if ( true === $support ) {
			return;
		}
		$types = is_array( $support ) && isset( $support[0] ) && is_array( $support[0] ) ? $support[0] : array();
		add_theme_support( 'post-thumbnails', array_values( array_unique( array_merge( $types, array( self::POST_TYPE ) ) ) ) );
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
		self::keep_one_event( (int) $post_id );
		self::put_in_current_event_if_none( (int) $post_id );
		self::number_in_its_event( (int) $post_id );
	}

	/**
	 * An Item is in at most one Event. REST refuses a second one, but code
	 * (or a screen that saves Events as tags) can add one; the Item then
	 * stays in the Event it's numbered in, or the first if it isn't yet.
	 */
	private static function keep_one_event( int $item_id ): void {
		$ids = wp_get_object_terms(
			$item_id,
			MHBA_Auction_Events::TAXONOMY,
			array(
				'fields'  => 'ids',
				'orderby' => 'term_id',
			)
		);
		if ( ! is_array( $ids ) || count( $ids ) < 2 ) {
			return;
		}
		$ids      = array_map( 'intval', $ids );
		$numbered = (int) get_post_meta( $item_id, self::NUMBER_EVENT, true );
		$keep     = in_array( $numbered, $ids, true ) ? $numbered : $ids[0];
		wp_set_object_terms( $item_id, $keep, MHBA_Auction_Events::TAXONOMY );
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
	 * Give a new Event its Item counter, so the counter row exists before
	 * any Item can be saved in the Event.
	 */
	public static function start_numbering( int $event_id ): void {
		add_term_meta( $event_id, self::LAST_NUMBER, 0, true );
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
	 *
	 * The counter row is made when the Event is created (start_numbering),
	 * so there's no race to create it. An Event made before Items existed
	 * gets it on its first Item.
	 */
	private static function claim_next_number( int $event_id ): int {
		global $wpdb;

		if ( 1 !== self::raise_counter( $event_id ) ) {
			// No counter yet: make it, then raise it. Never read
			// LAST_INSERT_ID() after an UPDATE that changed nothing: it
			// would be a stale value from an earlier statement.
			self::start_numbering( $event_id );
			self::raise_counter( $event_id );
		}
		$number = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reads this connection's claimed value; caching it would be wrong.
		wp_cache_delete( $event_id, 'term_meta' );
		return $number;
	}

	/**
	 * Raise the Event's counter by one, keeping the new value for
	 * LAST_INSERT_ID(). Returns the number of counter rows changed.
	 */
	private static function raise_counter( int $event_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the atomic claim must hit the database; the term meta cache is cleared by the caller.
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->termmeta} SET meta_value = LAST_INSERT_ID( meta_value + 1 ) WHERE term_id = %d AND meta_key = %s",
				$event_id,
				self::LAST_NUMBER
			)
		);
	}

	/**
	 * Why a value isn't valid for an Item detail, or null if it is. The one
	 * rule for both REST and the edit screen.
	 *
	 * @param string $key   Meta key, one of fields().
	 * @param mixed  $value The submitted value.
	 */
	public static function invalid_detail( string $key, $value ): ?string {
		switch ( $key ) {
			case self::DONOR:
				$donor = is_numeric( $value ) ? get_post( (int) $value ) : null;
				return $donor && MHBA_Auction_Donors::POST_TYPE === $donor->post_type && 'trash' !== $donor->post_status
					? null
					: __( 'Please choose one of the Donors.', 'mhba-auction-tracker' );
			case self::QUANTITY:
				$quantity = is_float( $value ) ? false : filter_var( $value, FILTER_VALIDATE_INT );
				return false !== $quantity && $quantity >= 1
					? null
					: __( 'Quantity must be a whole number, 1 or more.', 'mhba-auction-tracker' );
			case self::ESTIMATED_VALUE:
				return is_numeric( $value ) && (float) $value >= 0 && is_finite( (float) $value )
					? null
					: __( 'Estimated value must be an amount of 0 or more.', 'mhba-auction-tracker' );
			case self::STATUS:
				return is_string( $value ) && array_key_exists( $value, self::statuses() )
					? null
					: __( 'An Item is either Pledged or Received.', 'mhba-auction-tracker' );
		}
		return null;
	}

	/**
	 * Refuse a REST request with invalid Item details before anything is
	 * saved: core saves the post before its meta, so a meta error found
	 * later would leave a half-saved Item. A new Item needs a Donor, an
	 * Item is in at most one Event, and Item numbers are never typed.
	 *
	 * @param stdClass|WP_Error $prepared_post The post about to be saved.
	 * @param WP_REST_Request   $request       The request.
	 * @return stdClass|WP_Error
	 */
	public static function reject_invalid_request( $prepared_post, $request ) {
		$meta = is_array( $request['meta'] ) ? $request['meta'] : array();
		if ( empty( $prepared_post->ID ) && ! array_key_exists( self::DONOR, $meta ) ) {
			$meta[ self::DONOR ] = 0;
		}

		$message = null;
		if ( array_key_exists( self::NUMBER, $meta ) ) {
			$message = __( 'Item numbers are assigned automatically and cannot be set.', 'mhba-auction-tracker' );
		} elseif ( is_array( $request[ MHBA_Auction_Events::TAXONOMY ] ) && count( $request[ MHBA_Auction_Events::TAXONOMY ] ) > 1 ) {
			$message = __( 'An Item belongs to one Event.', 'mhba-auction-tracker' );
		} else {
			foreach ( $meta as $key => $value ) {
				$message = self::invalid_detail( (string) $key, $value );
				if ( null !== $message ) {
					break;
				}
			}
		}

		if ( null === $message ) {
			return $prepared_post;
		}
		return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
	}

	/**
	 * Keep the description as plain text, stored exactly as typed. Without
	 * this, core's kses filter turns "&" into "&amp;" for users without
	 * unfiltered_html (managers don't have it). Same approach as Donor names.
	 *
	 * @param array<string, mixed> $data                Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr             Slashed, sanitised post data.
	 * @param array<string, mixed> $unsanitized_postarr Slashed post data as submitted.
	 * @return array<string, mixed>
	 */
	public static function save_description_as_plain_text( $data, $postarr, $unsanitized_postarr ): array {
		if ( self::POST_TYPE !== ( $data['post_type'] ?? '' ) || ! isset( $unsanitized_postarr['post_title'] ) ) {
			return $data;
		}
		$data['post_title'] = wp_slash( sanitize_text_field( wp_unslash( (string) $unsanitized_postarr['post_title'] ) ) );
		return $data;
	}

	/**
	 * Pledged (promised) or Received (in hand), with their labels.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			self::PLEDGED  => __( 'Pledged', 'mhba-auction-tracker' ),
			self::RECEIVED => __( 'Received', 'mhba-auction-tracker' ),
		);
	}

	/**
	 * The Item's details (post meta), with their REST schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		return array(
			self::DONOR           => array(
				'label'    => __( 'Donor', 'mhba-auction-tracker' ),
				'type'     => 'integer',
				'default'  => 0,
				'sanitize' => 'absint',
			),
			self::QUANTITY        => array(
				'label'    => __( 'Quantity', 'mhba-auction-tracker' ),
				'type'     => 'integer',
				'default'  => 1,
				'sanitize' => 'absint',
			),
			self::ESTIMATED_VALUE => array(
				'label'    => __( 'Estimated value', 'mhba-auction-tracker' ),
				'type'     => 'number',
				'default'  => 0,
				'sanitize' => static fn ( $value ): float => round( (float) $value, 2 ),
			),
			self::STATUS          => array(
				'label'    => __( 'Pledged or Received', 'mhba-auction-tracker' ),
				'type'     => 'string',
				'default'  => self::PLEDGED,
				'sanitize' => 'sanitize_key',
			),
			self::LOCATION        => array(
				'label'    => __( 'Location', 'mhba-auction-tracker' ),
				'type'     => 'string',
				'default'  => '',
				'sanitize' => 'sanitize_text_field',
			),
		);
	}

	public static function register(): void {
		$manage = MHBA_Auction_Capabilities::MANAGE;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'                  => __( 'Items', 'mhba-auction-tracker' ),
					'singular_name'         => __( 'Item', 'mhba-auction-tracker' ),
					'add_new_item'          => __( 'Add Item', 'mhba-auction-tracker' ),
					'edit_item'             => __( 'Edit Item', 'mhba-auction-tracker' ),
					'search_items'          => __( 'Search Items', 'mhba-auction-tracker' ),
					'not_found'             => __( 'No Items found.', 'mhba-auction-tracker' ),
					'featured_image'        => __( 'Photo', 'mhba-auction-tracker' ),
					'set_featured_image'    => __( 'Set photo', 'mhba-auction-tracker' ),
					'remove_featured_image' => __( 'Remove photo', 'mhba-auction-tracker' ),
					'use_featured_image'    => __( 'Use as photo', 'mhba-auction-tracker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_rest'          => true,
				'rest_controller_class' => 'MHBA_Auction_REST_Catalogue_Controller',
				'supports'              => array( 'title', 'custom-fields', 'thumbnail' ),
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
					'type'              => $field['type'],
					'single'            => true,
					'default'           => $field['default'],
					'sanitize_callback' => $field['sanitize'],
					'auth_callback'     => static fn () => current_user_can( $manage ),
					'show_in_rest'      => true,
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
