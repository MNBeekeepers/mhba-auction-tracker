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

	/** The Item's one text, its description: stored as the post title, and named as REST names it. */
	const DESCRIPTION = 'title';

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

	/** The Item's Package (post ID): system-assigned, see MHBA_Auction_Packages. */
	const PACKAGE = 'mhba_auction_package';

	/** The Item's photo (attachment ID): its featured image, under the name REST gives it. */
	const PHOTO = 'featured_media';

	/** Every catalogue record outside the Trash, auto-drafts aside: the statuses Items, Packages and Donors are looked for in. */
	const OUTSIDE_TRASH = array( 'publish', 'draft', 'pending', 'private' );

	/** Query var marking an Items query whose Donors and Packages are loaded with it. */
	const WITH_DONORS_AND_PACKAGES = 'mhba_auction_with_donors_and_packages';

	/** Request field: the name of a Donor to find or make, for the Item's Donor (see link_typed_donor). */
	const NEW_DONOR_NAME_PARAM = 'mhba_auction_new_donor_name';

	const PLEDGED  = 'pledged';
	const RECEIVED = 'received';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'support_photos' ), 100 );
		add_action( 'created_' . MHBA_Auction_Events::TAXONOMY, array( __CLASS__, 'start_numbering' ) );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_save' ), 10, 4 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'reject_invalid_request' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'link_typed_donor' ), 20, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_description_as_plain_text' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_list_fields' ) );
		add_filter( 'rest_' . self::POST_TYPE . '_query', array( __CLASS__, 'load_donors_and_packages_with_rest_lists' ) );
		add_filter( 'the_posts', array( __CLASS__, 'load_donors_and_packages' ), 10, 2 );
	}

	/**
	 * Marks REST lists of Items, so load_donors_and_packages() loads their
	 * Donors and Packages in one go.
	 *
	 * @param array<string, mixed> $args WP_Query arguments for the list.
	 * @return array<string, mixed>
	 */
	public static function load_donors_and_packages_with_rest_lists( $args ): array {
		$args[ self::WITH_DONORS_AND_PACKAGES ] = true;
		return $args;
	}

	/**
	 * Loads every listed Item's Donor and Package, with their meta, in two
	 * queries, so the list fields don't cost queries per row (1 GB host).
	 *
	 * @param WP_Post[] $posts The Items found.
	 * @param WP_Query  $query The query that found them.
	 * @return WP_Post[]
	 */
	public static function load_donors_and_packages( $posts, $query ) {
		if ( ! $posts || ! $query->get( self::WITH_DONORS_AND_PACKAGES ) ) {
			return $posts;
		}
		$item_ids = wp_list_pluck( $posts, 'ID' );
		update_meta_cache( 'post', $item_ids );
		$linked = array();
		foreach ( $item_ids as $item_id ) {
			$linked[] = (int) get_post_meta( $item_id, self::DONOR, true );
			$linked[] = (int) get_post_meta( $item_id, self::PACKAGE, true );
		}
		$linked = array_values( array_unique( array_filter( $linked ) ) );
		if ( $linked ) {
			get_posts(
				array(
					'post__in'               => $linked,
					'post_type'              => array( MHBA_Auction_Donors::POST_TYPE, MHBA_Auction_Packages::POST_TYPE ),
					'post_status'            => 'any',
					'numberposts'            => count( $linked ),
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
		}
		return $posts;
	}

	/**
	 * Read-only REST fields the Items list shows, so a list needs no extra
	 * request per Donor, Package or photo: the Donor's name, the Package number
	 * (P1, P2, …) and where the photo is. Core loads the photos of a whole
	 * list in one go.
	 */
	public static function register_list_fields(): void {
		register_rest_field(
			self::POST_TYPE,
			'mhba_auction_donor_name',
			array(
				'get_callback' => array( __CLASS__, 'donor_name' ),
				'schema'       => array(
					'description' => __( "The Item's Donor, by name.", 'mhba-auction-tracker' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
		register_rest_field(
			self::POST_TYPE,
			'mhba_auction_package_label',
			array(
				'get_callback' => array( __CLASS__, 'package_label' ),
				'schema'       => array(
					'description' => __( "The number of the Item's Package, P1, P2, …", 'mhba-auction-tracker' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
		register_rest_field(
			self::POST_TYPE,
			'mhba_auction_photo',
			array(
				'get_callback' => array( __CLASS__, 'photo_urls' ),
				'schema'       => array(
					'description' => __( "The Item's photo by size (URLs), null if it has none.", 'mhba-auction-tracker' ),
					'type'        => array( 'object', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
					'properties'  => array(
						'thumbnail' => array( 'type' => 'string' ),
						'medium'    => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	/**
	 * The Item's Donor's name, or '' if the Donor is gone.
	 *
	 * @param array<string, mixed> $item The Item as REST prepares it.
	 */
	public static function donor_name( array $item ): string {
		$donor_id = (int) get_post_meta( $item['id'], self::DONOR, true );
		// get_post( 0 ) is the global post, not null, so never ask for it.
		$donor = $donor_id ? get_post( $donor_id ) : null;
		return $donor && MHBA_Auction_Donors::POST_TYPE === $donor->post_type ? $donor->post_title : '';
	}

	/**
	 * The Item's Package number as shown (P1, P2, …), or '' if it has none.
	 *
	 * @param array<string, mixed> $item The Item as REST prepares it.
	 */
	public static function package_label( array $item ): string {
		$package_id = MHBA_Auction_Packages::package_id( $item['id'] );
		return $package_id ? MHBA_Auction_Packages::label( $package_id ) : '';
	}

	/**
	 * Where the Item's photo is, small for the list and larger for the form,
	 * or null if it has none.
	 *
	 * @param array<string, mixed> $item The Item as REST prepares it.
	 * @return array{thumbnail: string, medium: string}|null
	 */
	public static function photo_urls( array $item ): ?array {
		$photo_id  = (int) get_post_thumbnail_id( $item['id'] );
		$thumbnail = $photo_id ? wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : false;
		return $thumbnail ? array(
			'thumbnail' => $thumbnail,
			'medium'    => (string) wp_get_attachment_image_url( $photo_id, 'medium' ),
		) : null;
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
	 * @param int          $post_id     The post.
	 * @param WP_Post      $post        The post.
	 * @param bool         $update      Whether an existing post was updated.
	 * @param WP_Post|null $post_before The post before this save, null for a new one.
	 */
	public static function after_save( $post_id, $post, $update = false, $post_before = null ): void {
		if ( self::POST_TYPE !== $post->post_type || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::keep_one_event( (int) $post_id );
		self::put_in_current_event_if_none( (int) $post_id );
		self::give_anonymous_donor_if_none( (int) $post_id );
		self::number_in_its_event( (int) $post_id );
		MHBA_Auction_Packages::hold( (int) $post_id, $post_before instanceof WP_Post ? $post_before->post_title : null );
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
	 * An Item saved without a Donor gets the Anonymous Donor. Item intake
	 * has already refused a Donor that isn't one, so 0 here means none was given.
	 */
	private static function give_anonymous_donor_if_none( int $item_id ): void {
		$anonymous = (int) get_post_meta( $item_id, self::DONOR, true ) ? null : MHBA_Auction_Donors::anonymous();
		if ( $anonymous ) {
			update_post_meta( $item_id, self::DONOR, $anonymous->ID );
		}
	}

	/**
	 * How many Items each Donor has given in the Current Event, in one query.
	 * Counts every Item the catalogue lists (not trashed); Donors with none are
	 * left out.
	 *
	 * @param int[] $donor_ids The Donors to count for.
	 * @return array<int, int> Item counts by Donor ID.
	 */
	public static function current_event_counts_by_donor( array $donor_ids ): array {
		global $wpdb;
		$event     = MHBA_Auction_Events::current();
		$donor_ids = array_values( array_filter( array_map( 'intval', $donor_ids ) ) );
		if ( ! $event || ! $donor_ids ) {
			return array();
		}
		// meta_value is text: compare it as text, so MySQL needn't cast every row.
		$placeholders = implode( ',', array_fill( 0, count( $donor_ids ), '%s' ) );
		$statuses     = implode( ',', array_fill( 0, count( self::OUTSIDE_TRASH ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery -- one %s per Donor ID and per status, built above; a grouped count has no core API.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT donor.meta_value AS donor_id, COUNT(*) AS items
				FROM {$wpdb->postmeta} donor
				JOIN {$wpdb->posts} item ON item.ID = donor.post_id
				JOIN {$wpdb->term_relationships} event ON event.object_id = item.ID
				WHERE donor.meta_key = %s
					AND donor.meta_value IN ({$placeholders})
					AND item.post_type = %s
					AND item.post_status IN ({$statuses})
					AND event.term_taxonomy_id = %d
				GROUP BY donor.meta_value",
				array_merge( array( self::DONOR ), array_map( 'strval', $donor_ids ), array( self::POST_TYPE ), self::OUTSIDE_TRASH, array( $event->term_taxonomy_id ) )
			)
		);
		// phpcs:enable
		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (int) $row->donor_id ] = (int) $row->items;
		}
		return $counts;
	}

	/**
	 * The Item's Event term ID, 0 if it has none.
	 */
	public static function event_id( int $item_id ): int {
		$ids = wp_get_object_terms( $item_id, MHBA_Auction_Events::TAXONOMY, array( 'fields' => 'ids' ) );
		return is_array( $ids ) && $ids ? (int) $ids[0] : 0;
	}

	/**
	 * The Event an Item will be in once saved: the one asked for, else the
	 * one it's in, else the Current Event (see put_in_current_event_if_none).
	 *
	 * @param int        $item_id   The Item, 0 if it's new.
	 * @param mixed|null $requested Event IDs sent with the save, null if none were.
	 */
	public static function event_after_save( int $item_id, $requested ): int {
		$event_id = is_array( $requested ) ? absint( reset( $requested ) ) : ( $item_id ? self::event_id( $item_id ) : 0 );
		if ( $event_id ) {
			return $event_id;
		}
		$current = MHBA_Auction_Events::current();
		return $current ? $current->term_id : 0;
	}

	/**
	 * Give the Item the next number in its Event, unless it already has a
	 * number from that Event. An Item moved to another Event gets that
	 * Event's next number; one with no Event has no number (0).
	 */
	private static function number_in_its_event( int $item_id ): void {
		MHBA_Auction_Event_Numbering::number( $item_id, self::event_id( $item_id ), self::LAST_NUMBER, self::NUMBER, self::NUMBER_EVENT );
	}

	/**
	 * Give a new Event its Item counter, so the counter row exists before
	 * any Item can be saved in the Event.
	 */
	public static function start_numbering( int $event_id ): void {
		MHBA_Auction_Event_Numbering::start( $event_id, self::LAST_NUMBER );
	}

	/**
	 * Refuse a REST request that Item intake finds problems with, before
	 * anything is saved: core saves the post before its meta, so a meta
	 * error found later would leave a half-saved Item. The first problem is
	 * the message; all of them are in the error data, keyed by field.
	 *
	 * @param stdClass|WP_Error $prepared_post The post about to be saved.
	 * @param WP_REST_Request   $request       The request.
	 * @return stdClass|WP_Error
	 */
	public static function reject_invalid_request( $prepared_post, $request ) {
		$item_id = (int) ( $prepared_post->ID ?? 0 );
		$details = is_array( $request['meta'] ) ? $request['meta'] : array();
		$title   = $request['title'];
		$title   = is_array( $title ) ? ( $title['raw'] ?? null ) : $title; // Core takes text or { raw: text }.
		if ( null !== $title ) {
			$details = array( self::DESCRIPTION => $title ) + $details; // First, as on the form.
		}
		if ( null !== $request[ MHBA_Auction_Events::TAXONOMY ] ) {
			$details[ MHBA_Auction_Events::TAXONOMY ] = $request[ MHBA_Auction_Events::TAXONOMY ];
		}
		if ( null !== $request[ self::PHOTO ] ) {
			$details[ self::PHOTO ] = $request[ self::PHOTO ];
		}

		$problems = MHBA_Auction_Item_Intake::problems( $details, $item_id );
		if ( ! $problems ) {
			return $prepared_post;
		}
		return new WP_Error(
			'rest_invalid_param',
			reset( $problems ),
			array(
				'status' => 400,
				'params' => $problems,
			)
		);
	}

	/**
	 * A request may carry a typed Donor name instead of a Donor: find the
	 * Donor with that name or make one, and save the Item with it. Runs after
	 * reject_invalid_request, so nothing is made unless the whole Item passed
	 * Item intake. A Donor picked by ID wins over a typed name.
	 *
	 * @param stdClass|WP_Error $prepared_post The post about to be saved.
	 * @param WP_REST_Request   $request       The request.
	 * @return stdClass|WP_Error
	 */
	public static function link_typed_donor( $prepared_post, $request ) {
		$name = $request[ self::NEW_DONOR_NAME_PARAM ];
		if ( is_wp_error( $prepared_post ) || ! is_string( $name ) || '' === MHBA_Auction_Donors::clean_name( $name ) ) {
			return $prepared_post;
		}
		$meta = is_array( $request['meta'] ) ? $request['meta'] : array();
		if ( ! empty( $meta[ self::DONOR ] ) ) {
			return $prepared_post;
		}
		if ( ! current_user_can( MHBA_Auction_Capabilities::MANAGE ) ) {
			return new WP_Error( 'rest_cannot_create', __( 'Sorry, you are not allowed to create Donors.', 'mhba-auction-tracker' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$donor_id = MHBA_Auction_Donors::find_or_create_by_name( $name );
		if ( ! $donor_id ) {
			return new WP_Error( 'rest_invalid_param', __( 'The Donor could not be created.', 'mhba-auction-tracker' ), array( 'status' => 500 ) );
		}
		$meta[ self::DONOR ] = $donor_id;
		$request['meta']     = $meta;
		return $prepared_post;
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
		$data['post_title'] = wp_slash( self::plain_description( wp_unslash( (string) $unsanitized_postarr['post_title'] ) ) );
		return $data;
	}

	/**
	 * A description as it's stored: one line of plain text.
	 *
	 * @param string $description The description as typed (unslashed).
	 */
	public static function plain_description( string $description ): string {
		return sanitize_text_field( $description );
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

		register_post_meta(
			self::POST_TYPE,
			self::PACKAGE,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				// 0 asks for a new Package of its own (MHBA_Auction_Packages::hold).
				'sanitize_callback' => 'absint',
				'auth_callback'     => static fn () => current_user_can( $manage ),
				'show_in_rest'      => true,
			)
		);
	}
}
