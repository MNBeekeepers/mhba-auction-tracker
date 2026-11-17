<?php
/**
 * Packages: the unit put up for sale, holding one or more Items.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Package post type and its Package number (`P1`, `P2`, … per Event).
 *
 * Every Item is in exactly one Package. In this release a Package is only
 * ever created for a new Item (a Package of one); grouping Items comes later,
 * so Packages can't be added by hand yet.
 */
final class MHBA_Auction_Package {

	public const POST_TYPE = 'mhba_auction_package';

	/** Post meta: the Package number within its Event (an integer; shown with a P prefix). */
	public const NUMBER_META = '_mhba_auction_package_number';

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest_fields' ) );
		MHBA_Auction_Text::use_plain_titles( self::POST_TYPE );
		MHBA_Auction_Fixed_Meta::protect( self::POST_TYPE, array( self::NUMBER_META, MHBA_Auction_Event::FIXED_META ) );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( MHBA_Auction_Event::class, 'refuse_rest_event_change' ), 10, 2 );
		add_filter( 'pre_delete_post', array( self::class, 'refuse_delete_while_holding_items' ), 10, 2 );
		add_filter( 'pre_trash_post', array( self::class, 'refuse_delete_while_holding_items' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( self::class, 'list_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( self::class, 'render_list_column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( self::class, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( self::class, 'sort_list' ) );
	}

	/**
	 * Register the post type.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'               => __( 'Packages', 'mhba-auction-tracker' ),
					'singular_name'      => __( 'Package', 'mhba-auction-tracker' ),
					'edit_item'          => __( 'Edit Package', 'mhba-auction-tracker' ),
					'view_item'          => __( 'View Package', 'mhba-auction-tracker' ),
					'search_items'       => __( 'Search Packages', 'mhba-auction-tracker' ),
					'not_found'          => __( 'No Packages found.', 'mhba-auction-tracker' ),
					'not_found_in_trash' => __( 'No Packages found in Trash.', 'mhba-auction-tracker' ),
					'all_items'          => __( 'Packages', 'mhba-auction-tracker' ),
					'item_updated'       => __( 'Package updated.', 'mhba-auction-tracker' ),
				),
				'description'           => __( 'The units put up for sale. Each holds one or more Items.', 'mhba-auction-tracker' ),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => MHBA_Auction_Admin::MENU_SLUG,
				'show_in_admin_bar'     => false,
				'hierarchical'          => false,
				'has_archive'           => false,
				'rewrite'               => false,
				'query_var'             => false,
				'supports'              => array( 'title' ),
				'taxonomies'            => array( MHBA_Auction_Event::TAXONOMY ),
				'capability_type'       => array( 'mhba_auction_package', 'mhba_auction_packages' ),
				'map_meta_cap'          => true,
				// Packages are created by saving a new Item and deleted with their
				// last Item, never by hand (yet): every Item must have a Package.
				'capabilities'          => array_merge(
					MHBA_Auction_Roles::post_type_caps( MHBA_Auction_Roles::CAP_MANAGE ),
					array_fill_keys(
						array( 'create_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts' ),
						'do_not_allow'
					)
				),
				'show_in_rest'          => true,
				'rest_namespace'        => MHBA_Auction_REST_Posts_Controller::REST_NAMESPACE,
				'rest_base'             => 'packages',
				'rest_controller_class' => MHBA_Auction_REST_Posts_Controller::class,
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::NUMBER_META,
			array(
				'type'         => 'integer',
				'description'  => __( 'Package number within its Event.', 'mhba-auction-tracker' ),
				'single'       => true,
				'show_in_rest' => false, // Exposed read-only as `package_number`.
			)
		);
	}

	/**
	 * Read-only REST field `package_number`, e.g. "P3".
	 */
	public static function register_rest_fields(): void {
		register_rest_field(
			self::POST_TYPE,
			'package_number',
			array(
				'get_callback' => static fn( $data ) => self::get_label( (int) $data['id'] ),
				'schema'       => array(
					'description' => __( 'Package number within its Event, e.g. P3. Assigned by the system.', 'mhba-auction-tracker' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * Create a Package of one for a newly numbered Item, with the next Package
	 * number in the Event. Must run inside MHBA_Auction_Sequence::with_lock().
	 *
	 * @param WP_Post $item     The Item.
	 * @param int     $event_id The Item's Event.
	 * @return int|WP_Error New Package ID.
	 */
	public static function create_for_item( WP_Post $item, int $event_id ) {
		$number = MHBA_Auction_Sequence::next( $event_id, MHBA_Auction_Sequence::PACKAGE );
		if ( is_wp_error( $number ) ) {
			return $number;
		}

		$package_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $item->post_title,
					'meta_input'  => array( self::NUMBER_META => $number ),
				)
			),
			true
		);
		if ( is_wp_error( $package_id ) ) {
			return $package_id;
		}

		// Set directly rather than via tax_input, which needs the current user
		// to hold assign_terms (an import or CLI run may have no user).
		wp_set_object_terms( $package_id, $event_id, MHBA_Auction_Event::TAXONOMY );
		MHBA_Auction_Event::fix_event( $package_id, $event_id );

		return $package_id;
	}

	/**
	 * Whether any Item (in any status, including Trash) is in this Package.
	 *
	 * @param int $package_id Package ID.
	 */
	public static function has_items( int $package_id ): bool {
		return (bool) get_posts(
			array(
				'post_type'      => MHBA_Auction_Item::POST_TYPE,
				'post_status'    => array_keys( get_post_stati() ),
				'meta_key'       => MHBA_Auction_Item::PACKAGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $package_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * Refuse to trash or delete a Package that still holds an Item, whoever
	 * asks (the capabilities already hide it from managers; this also covers
	 * code). Filter for pre_delete_post and pre_trash_post.
	 *
	 * @param WP_Post|false|null $check Null to let it go ahead.
	 * @param WP_Post            $post  Post being deleted or trashed.
	 * @return WP_Post|false|null
	 */
	public static function refuse_delete_while_holding_items( $check, $post ) {
		if ( null === $check && self::POST_TYPE === $post->post_type && self::has_items( $post->ID ) ) {
			return false;
		}
		return $check;
	}

	/**
	 * The Package number (0 if none).
	 *
	 * @param int $package_id Package ID.
	 */
	public static function get_number( int $package_id ): int {
		return (int) get_post_meta( $package_id, self::NUMBER_META, true );
	}

	/**
	 * The Package number as shown everywhere, e.g. "P3", or null if none.
	 *
	 * @param int $package_id Package ID.
	 */
	public static function get_label( int $package_id ): ?string {
		$number = self::get_number( $package_id );
		return $number ? 'P' . $number : null;
	}

	/**
	 * Columns on the Package list.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public static function list_columns( $columns ): array {
		unset( $columns['date'] );
		return array_merge(
			array_slice( $columns, 0, 1, true ), // Checkbox.
			array( 'package_number' => __( 'P #', 'mhba-auction-tracker' ) ),
			array_slice( $columns, 1, null, true )
		);
	}

	/**
	 * Render a custom list column.
	 *
	 * @param string $column     Column key.
	 * @param int    $package_id Package ID.
	 */
	public static function render_list_column( $column, $package_id ): void {
		if ( 'package_number' === $column ) {
			echo esc_html( (string) self::get_label( (int) $package_id ) );
		}
	}

	/**
	 * Sortable list columns.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string>
	 */
	public static function sortable_columns( $columns ): array {
		$columns['package_number'] = 'package_number';
		return $columns;
	}

	/**
	 * Sort the Package list by P number.
	 *
	 * @param WP_Query $query The query.
	 */
	public static function sort_list( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( 'package_number' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', self::NUMBER_META );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}
}
