<?php
/**
 * Packages: the unit put up for sale, as a non-public custom post type
 * (ADR-0001). Every Item is in exactly one Package; a standalone Item is a
 * Package of one, made when the Item is first saved. The post title is
 * the Package title.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Packages {

	const POST_TYPE = 'mhba_auction_package';

	/** The Package number: system-assigned, unique within the Event, shown as P1, P2, … */
	const NUMBER = 'mhba_auction_package_number';

	/** The Event the Package number was assigned in (protected meta, not shown). */
	const NUMBER_EVENT = '_mhba_auction_package_number_event';

	/** Event term meta: the last Package number handed out in that Event. */
	const LAST_NUMBER = 'mhba_auction_last_package_number';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'created_' . MHBA_Auction_Events::TAXONOMY, array( __CLASS__, 'start_numbering' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_title_as_plain_text' ), 10, 3 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'reject_invalid_request' ), 10, 2 );
	}

	/**
	 * Refuse a REST request that sets what only the system sets, before
	 * anything is saved (core saves the post before its meta): the Package
	 * number, and the Event, which follows the Package's Items.
	 *
	 * @param stdClass|WP_Error $prepared_post The post about to be saved.
	 * @param WP_REST_Request   $request       The request.
	 * @return stdClass|WP_Error
	 */
	public static function reject_invalid_request( $prepared_post, $request ) {
		$meta = is_array( $request['meta'] ) ? $request['meta'] : array();
		if ( array_key_exists( self::NUMBER, $meta ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Package numbers are assigned automatically and cannot be set.', 'mhba-auction-tracker' ), array( 'status' => 400 ) );
		}
		if ( null !== $request[ MHBA_Auction_Events::TAXONOMY ] ) {
			return new WP_Error( 'rest_invalid_param', __( "A Package is in its Items' Event; move the Item to change it.", 'mhba-auction-tracker' ), array( 'status' => 400 ) );
		}
		return $prepared_post;
	}

	/**
	 * Keep an Item in a Package, in the Item's Event: a new Item gets a
	 * Package of one, titled after it. Called once the Item is fully saved.
	 *
	 * @param int         $item_id        The Item.
	 * @param string|null $previous_title The Item's description before this save, null if it's new.
	 */
	public static function hold( int $item_id, ?string $previous_title = null ): void {
		$package_id = self::package_id( $item_id );
		if ( ! $package_id ) {
			$package_id = self::create_package_of_one( $item_id );
			if ( ! $package_id ) {
				return;
			}
		} elseif ( null !== $previous_title ) {
			self::follow_description( $package_id, $item_id, $previous_title );
		}
		$event_id = MHBA_Auction_Items::event_id( $item_id );
		wp_set_object_terms( $package_id, $event_id ? array( $event_id ) : array(), MHBA_Auction_Events::TAXONOMY );
		MHBA_Auction_Event_Numbering::number( $package_id, $event_id, self::LAST_NUMBER, self::NUMBER, self::NUMBER_EVENT );
	}

	/**
	 * Give a new Event its Package counter.
	 *
	 * @param int $event_id The new Event.
	 */
	public static function start_numbering( int $event_id ): void {
		MHBA_Auction_Event_Numbering::start( $event_id, self::LAST_NUMBER );
	}

	/**
	 * The Item's Package ID, 0 if it isn't in an existing Package.
	 *
	 * @param int $item_id The Item.
	 */
	public static function package_id( int $item_id ): int {
		$package_id = (int) get_post_meta( $item_id, MHBA_Auction_Items::PACKAGE, true );
		// get_post( 0 ) is the global post, not null, so never ask for it.
		$package = $package_id ? get_post( $package_id ) : null;
		return $package && self::POST_TYPE === $package->post_type ? $package->ID : 0;
	}

	/**
	 * A Package title still the same as its Item's old description was never
	 * edited, so it follows the Item's new one. A title edited by hand stays.
	 */
	private static function follow_description( int $package_id, int $item_id, string $previous_title ): void {
		$description = get_post_field( 'post_title', $item_id, 'raw' );
		if ( $description === $previous_title || get_post_field( 'post_title', $package_id, 'raw' ) !== $previous_title ) {
			return;
		}
		wp_update_post(
			array(
				'ID'         => $package_id,
				// wp_update_post expects slashed data.
				'post_title' => wp_slash( $description ),
			)
		);
	}

	private static function create_package_of_one( int $item_id ): int {
		$package_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				// wp_insert_post expects slashed data.
				'post_title'  => wp_slash( get_post_field( 'post_title', $item_id, 'raw' ) ),
			)
		);
		if ( ! $package_id ) {
			return 0;
		}
		update_post_meta( $item_id, MHBA_Auction_Items::PACKAGE, $package_id );
		return $package_id;
	}

	/**
	 * Keep the Package title as plain text, stored exactly as typed (see
	 * MHBA_Auction_Items::save_description_as_plain_text).
	 *
	 * @param array<string, mixed> $data                Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr             Slashed, sanitised post data.
	 * @param array<string, mixed> $unsanitized_postarr Slashed post data as submitted.
	 * @return array<string, mixed>
	 */
	public static function save_title_as_plain_text( $data, $postarr, $unsanitized_postarr ): array {
		if ( self::POST_TYPE !== ( $data['post_type'] ?? '' ) || ! isset( $unsanitized_postarr['post_title'] ) ) {
			return $data;
		}
		$data['post_title'] = wp_slash( sanitize_text_field( wp_unslash( (string) $unsanitized_postarr['post_title'] ) ) );
		return $data;
	}

	public static function register(): void {
		$manage = MHBA_Auction_Capabilities::MANAGE;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'          => __( 'Packages', 'mhba-auction-tracker' ),
					'singular_name' => __( 'Package', 'mhba-auction-tracker' ),
					'edit_item'     => __( 'Edit Package', 'mhba-auction-tracker' ),
					'search_items'  => __( 'Search Packages', 'mhba-auction-tracker' ),
					'not_found'     => __( 'No Packages found.', 'mhba-auction-tracker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_rest'          => true,
				'rest_controller_class' => 'MHBA_Auction_REST_Catalogue_Controller',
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
					// A Package comes from its Item (hold()), never on its own.
					'create_posts'           => 'do_not_allow',
					'read'                   => $manage,
				),
				'map_meta_cap'          => true,
			)
		);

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
