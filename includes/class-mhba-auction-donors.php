<?php
/**
 * Donors: a non-public custom post type (ADR-0001). The post title is the
 * Donor's name; the contact details are post meta. Donors aren't tied to an
 * Event, so they carry over from one year to the next.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Donors {

	const POST_TYPE = 'mhba_auction_donor';

	const ORGANISATION   = 'mhba_auction_organisation';
	const CONTACT_PERSON = 'mhba_auction_contact_person';
	const EMAIL          = 'mhba_auction_email';
	const PHONE          = 'mhba_auction_phone';
	const ADDRESS        = 'mhba_auction_address';
	const NOTES          = 'mhba_auction_notes';

	/** Option holding the Anonymous Donor's ID (see anonymous). */
	const ANONYMOUS_OPTION = 'mhba_auction_anonymous_donor';

	/** Query flag: count the listed Donors' Items (see count_items). */
	const WITH_ITEM_COUNTS = 'mhba_auction_with_item_counts';

	/**
	 * Current Event Item counts by Donor ID, for this request.
	 *
	 * @var array<int, int>
	 */
	private static array $item_counts = array();

	/**
	 * The Anonymous Donor, which an Item saved with no Donor gets. It's an
	 * ordinary Donor named "Anonymous", remembered by ID; it's made the first
	 * time it's needed, and made afresh if it was deleted or trashed. Null
	 * only if it couldn't be made.
	 */
	public static function anonymous(): ?WP_Post {
		$id    = (int) get_option( self::ANONYMOUS_OPTION, 0 );
		$donor = $id ? get_post( $id ) : null;
		if ( $donor && self::POST_TYPE === $donor->post_type && 'trash' !== $donor->post_status ) {
			return $donor;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => __( 'Anonymous', 'mhba-auction-tracker' ),
				'post_status' => 'publish',
			)
		);
		if ( ! $id ) {
			return null;
		}
		update_option( self::ANONYMOUS_OPTION, $id );
		return get_post( $id );
	}

	/**
	 * A typed Donor name as it's stored and compared: plain text, one line,
	 * spaces trimmed and runs of them made one.
	 */
	public static function clean_name( string $name ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $name ) ) );
	}

	/**
	 * Whether a typed Donor name means the Anonymous Donor: "Anonymous",
	 * ignoring case and stray spaces.
	 *
	 * @param string $name The name as typed.
	 */
	public static function means_anonymous( string $name ): bool {
		return mb_strtolower( self::clean_name( $name ) ) === mb_strtolower( __( 'Anonymous', 'mhba-auction-tracker' ) );
	}

	/**
	 * The ID of the Donor with this name, ignoring case and stray spaces, or
	 * null. Donors in the Trash don't count; if several share the name, the
	 * oldest is found. One query, so many names are cheap to look up.
	 *
	 * @param string $name The name as typed.
	 */
	public static function find_by_name( string $name ): ?int {
		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return null;
		}
		global $wpdb;
		// The database collation decides how loose the match is; the check below makes it exact except for case.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'trash' AND post_title = %s ORDER BY ID ASC",
				self::POST_TYPE,
				$name
			)
		);
		foreach ( (array) $rows as $row ) {
			if ( mb_strtolower( self::clean_name( $row->post_title ) ) === mb_strtolower( $name ) ) {
				return (int) $row->ID;
			}
		}
		return null;
	}

	/**
	 * Makes a Donor with this name and nothing else. Does not look for an
	 * existing one (see find_or_create_by_name) and does not check who's
	 * asking: the caller does. Null if the name is blank or it couldn't be made.
	 *
	 * @param string $name The name as typed.
	 */
	public static function create_named( string $name ): ?int {
		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return null;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => wp_slash( $name ),
				'post_status' => 'publish',
			)
		);
		return $id && ! is_wp_error( $id ) ? (int) $id : null;
	}

	/**
	 * The Donor with this name (see find_by_name), made if there isn't one.
	 * "Anonymous" is the Anonymous Donor, even if another Donor has that name.
	 * Null if the name is blank or the Donor couldn't be made.
	 *
	 * @param string $name The name as typed.
	 */
	public static function find_or_create_by_name( string $name ): ?int {
		if ( self::means_anonymous( $name ) ) {
			return self::anonymous()?->ID;
		}
		return self::find_by_name( $name ) ?? self::create_named( $name );
	}

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_name_as_plain_text' ), 10, 3 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'reject_invalid_email' ), 10, 2 );
		add_filter( 'posts_search', array( __CLASS__, 'search_contact_details' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_list_fields' ) );
		add_filter( 'rest_' . self::POST_TYPE . '_query', array( __CLASS__, 'count_items_with_rest_lists' ) );
		add_filter( 'the_posts', array( __CLASS__, 'count_items' ), 10, 2 );
	}

	/**
	 * Marks REST lists of Donors, so count_items() counts their Items in one go.
	 *
	 * @param array<string, mixed> $args WP_Query arguments for the list.
	 * @return array<string, mixed>
	 */
	public static function count_items_with_rest_lists( $args ): array {
		$args[ self::WITH_ITEM_COUNTS ] = true;
		return $args;
	}

	/**
	 * Counts every listed Donor's Current Event Items in one query, so the
	 * list field doesn't cost a query per row (1 GB host).
	 *
	 * @param WP_Post[] $posts The Donors found.
	 * @param WP_Query  $query The query that found them.
	 * @return WP_Post[]
	 */
	public static function count_items( $posts, $query ) {
		if ( ! $posts || ! $query->get( self::WITH_ITEM_COUNTS ) ) {
			return $posts;
		}
		$donor_ids = wp_list_pluck( $posts, 'ID' );
		$counts    = MHBA_Auction_Items::current_event_counts_by_donor( $donor_ids );
		foreach ( $donor_ids as $donor_id ) {
			self::$item_counts[ $donor_id ] = $counts[ $donor_id ] ?? 0;
		}
		return $posts;
	}

	/**
	 * A read-only REST field the Donors list shows: how many Items the Donor
	 * has given in the Current Event.
	 */
	public static function register_list_fields(): void {
		register_rest_field(
			self::POST_TYPE,
			'mhba_auction_current_event_items',
			array(
				'get_callback' => array( __CLASS__, 'current_event_items' ),
				'schema'       => array(
					'description' => __( 'How many Items the Donor has given in the Current Event.', 'mhba-auction-tracker' ),
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * The Donor's Item count in the Current Event.
	 *
	 * @param array<string, mixed> $donor The Donor as REST prepares it.
	 */
	public static function current_event_items( array $donor ): int {
		$donor_id = (int) $donor['id'];
		if ( ! isset( self::$item_counts[ $donor_id ] ) ) {
			// A single Donor (or one saved just now): count it on its own.
			$counts                         = MHBA_Auction_Items::current_event_counts_by_donor( array( $donor_id ) );
			self::$item_counts[ $donor_id ] = $counts[ $donor_id ] ?? 0;
		}
		return self::$item_counts[ $donor_id ];
	}

	/**
	 * Searching Donors (the Donor list, REST ?search=) matches every search
	 * word against the name, organisation, contact person or email, instead
	 * of core's title and content.
	 *
	 * @param string   $search The search SQL core built ('' if not searching).
	 * @param WP_Query $query  The query.
	 */
	public static function search_contact_details( $search, $query ): string {
		$terms = (array) $query->get( 'search_terms' );
		if ( '' === $search || ! $terms || array( self::POST_TYPE ) !== (array) $query->get( 'post_type' ) ) {
			return (string) $search;
		}

		global $wpdb;
		$clauses = array();
		foreach ( $terms as $term ) {
			$like      = '%' . $wpdb->esc_like( (string) $term ) . '%';
			$clauses[] = $wpdb->prepare(
				"({$wpdb->posts}.post_title LIKE %s OR EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} AS donor_meta
					WHERE donor_meta.post_id = {$wpdb->posts}.ID
					AND donor_meta.meta_key IN (%s, %s, %s)
					AND donor_meta.meta_value LIKE %s
				))",
				$like,
				self::ORGANISATION,
				self::CONTACT_PERSON,
				self::EMAIL,
				$like
			);
		}
		return ' AND (' . implode( ' AND ', $clauses ) . ') ';
	}

	/**
	 * Email is optional, but if given it must be an email address.
	 */
	public static function is_valid_email( string $email ): bool {
		return '' === $email || false !== is_email( $email );
	}

	/**
	 * Core saves a post before its meta, so a bad email in the meta would
	 * still leave a new Donor behind. Refuse the whole request up front.
	 *
	 * @param stdClass|WP_Error $prepared_post The post about to be saved.
	 * @param WP_REST_Request   $request       The request.
	 * @return stdClass|WP_Error
	 */
	public static function reject_invalid_email( $prepared_post, $request ) {
		$meta = $request['meta'];
		if ( is_array( $meta ) && isset( $meta[ self::EMAIL ] ) && ! self::is_valid_email( (string) $meta[ self::EMAIL ] ) ) {
			$message = __( 'The Donor email is not a valid email address.', 'mhba-auction-tracker' );
			// params names the field, as core's own validation errors do, so the form shows it there.
			return new WP_Error(
				'rest_invalid_param',
				$message,
				array(
					'status' => 400,
					'params' => array( self::EMAIL => $message ),
				)
			);
		}
		return $prepared_post;
	}

	/**
	 * A Donor's name is plain text, not HTML. Without unfiltered_html (which
	 * Auction managers don't have), WordPress runs post titles through its
	 * HTML filter, turning "Brød & Honning" into "Brød &amp; Honning". Store
	 * the name stripped of tags instead; it's escaped wherever it's shown.
	 *
	 * @param array<string, mixed> $data                Slashed, sanitised post data.
	 * @param array<string, mixed> $postarr             Slashed, sanitised post array.
	 * @param array<string, mixed> $unsanitized_postarr Slashed post array as passed in.
	 * @return array<string, mixed>
	 */
	public static function save_name_as_plain_text( $data, $postarr, $unsanitized_postarr ) {
		if ( self::POST_TYPE !== ( $data['post_type'] ?? '' ) || ! isset( $unsanitized_postarr['post_title'] ) ) {
			return $data;
		}
		$name               = sanitize_text_field( wp_unslash( (string) $unsanitized_postarr['post_title'] ) );
		$data['post_title'] = wp_slash( $name );
		return $data;
	}

	/**
	 * Each contact detail, by meta key: its label, the edit screen's input
	 * type, and how it's sanitised. The one place to add a detail.
	 *
	 * @return array<string, array{label: string, input: string, sanitize: callable}>
	 */
	public static function fields(): array {
		return array(
			self::ORGANISATION   => array(
				'label'    => __( 'Organisation', 'mhba-auction-tracker' ),
				'input'    => 'text',
				'sanitize' => 'sanitize_text_field',
			),
			self::CONTACT_PERSON => array(
				'label'    => __( 'Contact person', 'mhba-auction-tracker' ),
				'input'    => 'text',
				'sanitize' => 'sanitize_text_field',
			),
			self::EMAIL          => array(
				'label'    => __( 'Email', 'mhba-auction-tracker' ),
				'input'    => 'email',
				'sanitize' => 'sanitize_email',
			),
			self::PHONE          => array(
				'label'    => __( 'Phone', 'mhba-auction-tracker' ),
				'input'    => 'tel',
				'sanitize' => 'sanitize_text_field',
			),
			self::ADDRESS        => array(
				'label'    => __( 'Address', 'mhba-auction-tracker' ),
				'input'    => 'textarea',
				'sanitize' => 'sanitize_textarea_field',
			),
			self::NOTES          => array(
				'label'    => __( 'Notes', 'mhba-auction-tracker' ),
				'input'    => 'textarea',
				'sanitize' => 'sanitize_textarea_field',
			),
		);
	}

	public static function register(): void {
		$manage = MHBA_Auction_Capabilities::MANAGE;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'               => __( 'Donors', 'mhba-auction-tracker' ),
					'singular_name'      => __( 'Donor', 'mhba-auction-tracker' ),
					'add_new'            => __( 'Add Donor', 'mhba-auction-tracker' ),
					'add_new_item'       => __( 'Add Donor', 'mhba-auction-tracker' ),
					'edit_item'          => __( 'Edit Donor', 'mhba-auction-tracker' ),
					'new_item'           => __( 'New Donor', 'mhba-auction-tracker' ),
					'search_items'       => __( 'Search Donors', 'mhba-auction-tracker' ),
					'not_found'          => __( 'No Donors found.', 'mhba-auction-tracker' ),
					'not_found_in_trash' => __( 'No Donors found in Trash.', 'mhba-auction-tracker' ),
					'all_items'          => __( 'Donors', 'mhba-auction-tracker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_rest'          => true,
				'rest_controller_class' => 'MHBA_Auction_REST_Catalogue_Controller',
				'supports'              => array( 'title', 'custom-fields' ),
				// Every Donor capability is the one manage capability.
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
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => $field['sanitize'],
					'auth_callback'     => static fn () => current_user_can( $manage ),
					'show_in_rest'      => true,
				)
			);
		}
	}
}
