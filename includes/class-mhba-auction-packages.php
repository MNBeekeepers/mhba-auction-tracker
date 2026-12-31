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

	/**
	 * Packages of Items being deleted, by Item ID: the Item's meta is gone
	 * by the time it's deleted, so its Package is noted just before.
	 *
	 * @var array<int, int>
	 */
	private static array $deleting = array();

	/**
	 * The Packages Items are leaving, by Item ID, noted just before the
	 * Item's Package changes.
	 *
	 * @var array<int, int>
	 */
	private static array $leaving = array();

	/** Query var marking a Packages query whose Items are loaded with it. */
	const WITH_ITEMS = 'mhba_auction_with_items';

	/** @var array<int, int[]> The Items of each Package in the REST list being prepared, until contents() uses them. */
	private static array $listed_items = array();

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'created_' . MHBA_Auction_Events::TAXONOMY, array( __CLASS__, 'start_numbering' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_title_as_plain_text' ), 10, 3 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'reject_invalid_request' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_contents_field' ) );
		add_filter( 'rest_' . self::POST_TYPE . '_query', array( __CLASS__, 'load_items_with_rest_lists' ) );
		add_filter( 'the_posts', array( __CLASS__, 'load_items' ), 10, 2 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_save' ), 10, 2 );
		add_action( 'trashed_post', array( __CLASS__, 'trash_with_item' ) );
		add_filter( 'wp_untrash_post_status', array( __CLASS__, 'restore_previous_status' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'note_package_of_deleted_item' ) );
		add_action( 'deleted_post', array( __CLASS__, 'delete_with_item' ) );
		add_filter( 'map_meta_cap', array( __CLASS__, 'keep_packages_holding_items' ), 10, 4 );
		add_filter( 'pre_trash_post', array( __CLASS__, 'refuse_to_trash_while_holding_items' ), 10, 2 );
		add_filter( 'pre_delete_post', array( __CLASS__, 'refuse_to_delete_while_holding_items' ), 10, 2 );
		add_filter( 'update_post_metadata', array( __CLASS__, 'keep_package_of_one' ), 10, 4 );
		add_action( 'update_post_meta', array( __CLASS__, 'note_package_left' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'remove_if_emptied' ), 10, 3 );
	}

	/**
	 * A trashed Item takes its Package to the Trash once the Package holds
	 * no other Items outside it.
	 *
	 * @param int $post_id The trashed post.
	 */
	public static function trash_with_item( $post_id ): void {
		if ( MHBA_Auction_Items::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$package_id = self::package_id( (int) $post_id );
		if ( $package_id && ! self::items( $package_id ) ) {
			wp_trash_post( $package_id );
		}
	}

	/**
	 * No Item is left without a Package: nobody can trash or delete a
	 * Package that holds an Item outside the Trash. The Package goes when
	 * its last Item does. This hides the Trash link and makes REST answer 403.
	 *
	 * @param string[] $caps    The capabilities the user needs.
	 * @param string   $cap     The capability asked for.
	 * @param int      $user_id The user.
	 * @param mixed[]  $args    For delete_post, the post ID.
	 * @return string[]
	 */
	public static function keep_packages_holding_items( $caps, $cap, $user_id, $args ): array {
		if ( 'delete_post' !== $cap || empty( $args[0] ) || self::POST_TYPE !== get_post_type( (int) $args[0] ) ) {
			return $caps;
		}
		return self::items( (int) $args[0] ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * The same rule for code that skips the capability check.
	 *
	 * @param bool|null $trash Null to go ahead; anything else stops core.
	 * @param WP_Post   $post  The post about to be trashed.
	 * @return bool|null
	 */
	public static function refuse_to_trash_while_holding_items( $trash, $post ) {
		return self::POST_TYPE === $post->post_type && self::items( $post->ID ) ? false : $trash;
	}

	/**
	 * Deleting for good is refused on the same terms, so the capability
	 * check and this guard never disagree (core would stop with "Error in
	 * deleting the item."). An Item in the Trash doesn't count: if it's
	 * restored after its Package was deleted, it gets a new Package of one.
	 *
	 * @param WP_Post|false|null $delete Null to go ahead; anything else stops core.
	 * @param WP_Post            $post   The post about to be deleted.
	 * @return WP_Post|false|null
	 */
	public static function refuse_to_delete_while_holding_items( $delete, $post ) {
		return self::POST_TYPE === $post->post_type && self::items( $post->ID ) ? false : $delete;
	}

	/**
	 * @param int $post_id The post about to be deleted.
	 */
	public static function note_package_of_deleted_item( $post_id ): void {
		if ( MHBA_Auction_Items::POST_TYPE === get_post_type( $post_id ) ) {
			self::$deleting[ (int) $post_id ] = self::package_id( (int) $post_id );
		}
	}

	/**
	 * A deleted Item takes its Package with it once the Package holds no
	 * other Items, in the Trash or not.
	 *
	 * @param int $post_id The deleted post.
	 */
	public static function delete_with_item( $post_id ): void {
		$package_id = self::$deleting[ (int) $post_id ] ?? 0;
		unset( self::$deleting[ (int) $post_id ] );
		if ( $package_id && ! self::items( $package_id, true ) ) {
			wp_delete_post( $package_id, true );
		}
	}

	/**
	 * An Item alone in its Package that asks for a Package of its own (0)
	 * already has one: keep it, rather than swap it for a new number.
	 *
	 * @param bool|null $check      Null to go ahead; anything else skips the write.
	 * @param int       $object_id  The post.
	 * @param string    $meta_key   The meta key.
	 * @param mixed     $meta_value The new value.
	 * @return bool|null
	 */
	public static function keep_package_of_one( $check, $object_id, $meta_key, $meta_value ) {
		if ( MHBA_Auction_Items::PACKAGE !== $meta_key || 0 !== absint( $meta_value ) ) {
			return $check;
		}
		$package_id = self::package_id( (int) $object_id );
		return $package_id && array( (int) $object_id ) === self::items( $package_id, true ) ? true : $check;
	}

	/**
	 * Note the Package an Item is about to leave: its old value is gone once
	 * the meta is written.
	 *
	 * @param int    $meta_id   The meta row.
	 * @param int    $object_id The post.
	 * @param string $meta_key  The meta key.
	 */
	public static function note_package_left( $meta_id, $object_id, $meta_key ): void {
		if ( MHBA_Auction_Items::PACKAGE === $meta_key ) {
			self::$leaving[ (int) $object_id ] = self::package_id( (int) $object_id );
		}
	}

	/**
	 * A Package an Item left holding no other Item is removed for good (to
	 * the Trash, if it still holds a trashed Item). Its
	 * number isn't reused: the Event's counter only goes up.
	 *
	 * @param int    $meta_id   The meta row.
	 * @param int    $object_id The post.
	 * @param string $meta_key  The meta key.
	 */
	public static function remove_if_emptied( $meta_id, $object_id, $meta_key ): void {
		if ( MHBA_Auction_Items::PACKAGE !== $meta_key ) {
			return;
		}
		$package_id = self::$leaving[ (int) $object_id ] ?? 0;
		unset( self::$leaving[ (int) $object_id ] );
		if ( ! $package_id || self::items( $package_id ) ) {
			return;
		}
		if ( self::items( $package_id, true ) ) {
			// Only trashed Items are left: it waits in the Trash with them.
			wp_trash_post( $package_id );
		} else {
			wp_delete_post( $package_id, true );
		}
	}

	/**
	 * A Package comes back from the Trash as it was (published), not as a
	 * draft, core's default since WordPress 5.6.
	 *
	 * @param string $new_status      The status core would restore.
	 * @param int    $post_id         The restored post.
	 * @param string $previous_status The status before it was trashed.
	 */
	public static function restore_previous_status( $new_status, $post_id, $previous_status ): string {
		return self::POST_TYPE === get_post_type( $post_id ) && $previous_status ? $previous_status : $new_status;
	}

	/**
	 * The Package number as shown, P1, P2, …, so it can't be mistaken for an
	 * Item number. Empty if the Package isn't numbered (it has no Event).
	 *
	 * @param int $package_id The Package.
	 */
	public static function label( int $package_id ): string {
		$number = (int) get_post_meta( $package_id, self::NUMBER, true );
		return $number ? 'P' . $number : '';
	}

	/**
	 * The estimated values of the Package's Items, added up.
	 *
	 * @param int $package_id The Package.
	 */
	public static function total_estimated_value( int $package_id ): float {
		return self::total_of( self::items( $package_id ) );
	}

	/**
	 * @param int[] $item_ids A Package's Items.
	 */
	private static function total_of( array $item_ids ): float {
		update_meta_cache( 'post', $item_ids );
		$total = 0.0;
		foreach ( $item_ids as $item_id ) {
			$total += (float) get_post_meta( $item_id, MHBA_Auction_Items::ESTIMATED_VALUE, true );
		}
		return round( $total, 2 );
	}

	/**
	 * Whether the Package can be sold in parts: only a Package of one Item
	 * with a quantity above 1 can (e.g. 6 pairs of mittens). Any other sells whole.
	 *
	 * @param int $package_id The Package.
	 */
	public static function sells_in_parts( int $package_id ): bool {
		return self::items_sell_in_parts( self::items( $package_id ) );
	}

	/**
	 * @param int[] $item_ids A Package's Items.
	 */
	private static function items_sell_in_parts( array $item_ids ): bool {
		return 1 === count( $item_ids ) && (int) get_post_meta( $item_ids[0], MHBA_Auction_Items::QUANTITY, true ) > 1;
	}

	/**
	 * A read-only REST field with what a Package holds, so the Packages view
	 * needs no request per Package.
	 */
	public static function register_contents_field(): void {
		register_rest_field(
			self::POST_TYPE,
			'mhba_auction_contents',
			array(
				'get_callback' => array( __CLASS__, 'contents' ),
				'schema'       => array(
					'description' => __( "The Package's number as shown (P1), its Items, their total estimated value and whether it can be sold in parts.", 'mhba-auction-tracker' ),
					'type'        => 'object',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
					'properties'  => array(
						'label'                 => array( 'type' => 'string' ),
						'items'                 => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'     => array( 'type' => 'integer' ),
									'number' => array( 'type' => 'integer' ),
									'title'  => array( 'type' => 'string' ),
									'value'  => array( 'type' => 'number' ),
								),
							),
						),
						'total_estimated_value' => array( 'type' => 'number' ),
						'sells_in_parts'        => array( 'type' => 'boolean' ),
					),
				),
			)
		);
	}

	/**
	 * Marks REST lists of Packages, so load_items() loads their Items in one go.
	 *
	 * @param array<string, mixed> $args WP_Query arguments for the list.
	 * @return array<string, mixed>
	 */
	public static function load_items_with_rest_lists( $args ): array {
		$args[ self::WITH_ITEMS ] = true;
		return $args;
	}

	/**
	 * Loads the Items of every listed Package, with their meta, in two
	 * queries, so a list doesn't cost queries per Package (1 GB host).
	 *
	 * @param WP_Post[] $posts The Packages found.
	 * @param WP_Query  $query The query that found them.
	 * @return WP_Post[]
	 */
	public static function load_items( $posts, $query ) {
		if ( ! $query->get( self::WITH_ITEMS ) ) {
			return $posts;
		}
		$package_ids        = wp_list_pluck( $posts, 'ID' );
		self::$listed_items = array_fill_keys( $package_ids, array() );
		if ( ! $posts ) {
			return $posts;
		}
		$items = get_posts(
			array(
				'post_type'              => MHBA_Auction_Items::POST_TYPE,
				'post_status'            => 'any',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one page of Packages, by an indexed meta_key.
					array(
						'key'     => MHBA_Auction_Items::PACKAGE,
						'value'   => $package_ids,
						'compare' => 'IN',
					),
				),
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $items as $item ) {
			self::$listed_items[ (int) get_post_meta( $item->ID, MHBA_Auction_Items::PACKAGE, true ) ][] = $item->ID;
		}
		return $posts;
	}

	/**
	 * What the Package holds, for the REST field.
	 *
	 * @param array<string, mixed> $package The Package as REST prepares it.
	 * @return array{label: string, items: array<int, array<string, mixed>>, total_estimated_value: float, sells_in_parts: bool}
	 */
	public static function contents( array $package ): array {
		$item_ids = self::$listed_items[ $package['id'] ] ?? self::items( $package['id'] );
		unset( self::$listed_items[ $package['id'] ] ); // Only for the list it was loaded for.

		$total = self::total_of( $item_ids ); // Loads the Items' meta for the rest.
		return array(
			'label'                 => self::label( $package['id'] ),
			'items'                 => array_map(
				static fn( int $item_id ): array => array(
					'id'     => $item_id,
					'number' => (int) get_post_meta( $item_id, MHBA_Auction_Items::NUMBER, true ),
					'title'  => get_post_field( 'post_title', $item_id, 'raw' ),
					'value'  => (float) get_post_meta( $item_id, MHBA_Auction_Items::ESTIMATED_VALUE, true ),
				),
				$item_ids
			),
			'total_estimated_value' => $total,
			'sells_in_parts'        => self::items_sell_in_parts( $item_ids ),
		);
	}

	/**
	 * The IDs of the Items in a Package. Trashed Items are left out unless
	 * asked for.
	 *
	 * @param int  $package_id    The Package.
	 * @param bool $include_trash Whether to count Items in the Trash.
	 * @return int[]
	 */
	public static function items( int $package_id, bool $include_trash = false ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => MHBA_Auction_Items::POST_TYPE,
					'post_status'            => $include_trash ? array( 'any', 'trash' ) : 'any',
					'meta_key'               => MHBA_Auction_Items::PACKAGE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one Package's Items, by an indexed meta_key.
					'meta_value'             => $package_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'fields'                 => 'ids',
					'posts_per_page'         => -1,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);
	}

	/**
	 * Refuse a REST request that sets what only the system sets, before
	 * anything is saved (core saves the post before its meta): the Package
	 * number, and the Event, which follows the Package's Items. A blank title
	 * is refused too.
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
		$title   = $request['title'];
		$title   = is_array( $title ) ? ( $title['raw'] ?? null ) : $title; // Core takes text or { raw: text }.
		$problem = null === $title ? null : self::invalid_title( $title );
		if ( null !== $problem ) {
			return new WP_Error( 'rest_invalid_param', $problem, array( 'status' => 400 ) );
		}
		return $prepared_post;
	}

	/**
	 * Why a Package can't have a title, or null if it can. The one rule for
	 * every way to rename a Package.
	 *
	 * @param mixed $title The title as typed (unslashed).
	 */
	public static function invalid_title( $title ): ?string {
		return is_string( $title ) && MHBA_Auction_Item_Intake::has_words( $title ) ? null : __( 'Please give the Package a title.', 'mhba-auction-tracker' );
	}

	/**
	 * Why an Item can't move into a Package, or null if it can. The one rule
	 * for both REST and the edit screen. 0 asks for a new Package of its
	 * own; otherwise the Package must be in the Event the Item will be in.
	 *
	 * @param int   $item_id    The Item, 0 if it's new.
	 * @param mixed $package_id The Package asked for.
	 * @param int   $event_id   The Event the Item will be in once saved.
	 */
	public static function invalid_move( int $item_id, $package_id, int $event_id ): ?string {
		$package_id = is_numeric( $package_id ) ? (int) $package_id : -1;
		if ( 0 === $package_id || ( $item_id && self::package_id( $item_id ) === $package_id ) ) {
			return null;
		}
		$package = $package_id > 0 ? get_post( $package_id ) : null;
		if ( ! $package || self::POST_TYPE !== $package->post_type || ! in_array( $package->post_status, MHBA_Auction_Items::OUTSIDE_TRASH, true ) ) {
			return __( 'Please choose one of the Packages.', 'mhba-auction-tracker' );
		}
		if ( MHBA_Auction_Items::event_id( $package_id ) !== $event_id ) {
			return __( "An Item can only join a Package in the Item's own Event.", 'mhba-auction-tracker' );
		}
		return null;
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
		// A new Item, or one gone to another Event without the rest of its Package.
		if ( ! $package_id || self::shared_across_events( $package_id, $item_id ) ) {
			$package_id = self::create_package_of_one( $item_id );
			if ( ! $package_id ) {
				return;
			}
		} elseif ( null !== $previous_title ) {
			self::follow_description( $package_id, $item_id, $previous_title );
		}
		if ( 'trash' === get_post_status( $package_id ) ) {
			// The Item is back from the Trash: so is its Package.
			wp_untrash_post( $package_id );
		}
		self::follow_items_event( $package_id, $item_id );
	}

	/**
	 * Whether the Package holds other Items and is in another Event than this one.
	 */
	private static function shared_across_events( int $package_id, int $item_id ): bool {
		return array( $item_id ) !== self::items( $package_id )
			&& MHBA_Auction_Items::event_id( $package_id ) !== MHBA_Auction_Items::event_id( $item_id );
	}

	/**
	 * A Package saved some other way (its edit screen, other code) stays in
	 * its Item's Event, whatever Events were sent with it.
	 *
	 * @param int     $post_id The post.
	 * @param WP_Post $post    The post.
	 */
	public static function after_save( $post_id, $post ): void {
		if ( self::POST_TYPE !== $post->post_type ) {
			return;
		}
		$items = self::items( (int) $post_id );
		if ( $items ) {
			self::follow_items_event( (int) $post_id, $items[0] );
		}
	}

	/**
	 * Put the Package in its Item's Event, numbered there.
	 */
	private static function follow_items_event( int $package_id, int $item_id ): void {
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
