<?php
/**
 * Items: donated things, catalogued per Event.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Item post type, its fields (post meta), the edit screen, the admin list,
 * REST validation and numbering.
 *
 * On its first real save (not the empty auto-draft WordPress creates when
 * "Add Item" is opened) an Item gets the next Item number in its Event and is
 * put in a new Package of one with the next Package number, so no Item is
 * ever without a Package. Numbers are never edited or reused.
 */
final class MHBA_Auction_Item {

	public const POST_TYPE = 'mhba_auction_item';

	// Post meta keys. The leading underscore keeps them out of the generic
	// "Custom Fields" box.
	public const NUMBER_META      = '_mhba_auction_item_number';
	public const PACKAGE_META     = '_mhba_auction_package_id';
	public const DONOR_META       = '_mhba_auction_donor_id';
	public const QUANTITY_META    = '_mhba_auction_quantity';
	public const VALUE_META       = '_mhba_auction_estimated_value_cents';
	public const STATUS_META      = '_mhba_auction_item_status';
	public const LOCATION_META    = '_mhba_auction_location';
	public const DESCRIPTION_META = '_mhba_auction_description';
	public const NOTES_META       = '_mhba_auction_notes';

	public const PLEDGED  = 'pledged';
	public const RECEIVED = 'received';

	/** Nonce action and field name for the meta box. */
	private const NONCE = 'mhba_auction_item_fields';

	/** Form fields for choosing or creating the Donor. */
	private const DONOR_FIELD     = 'mhba_auction_donor';
	private const NEW_DONOR_FIELD = 'mhba_auction_new_donor';

	/** List filters (GET parameters on the Item list). */
	private const EVENT_FILTER  = 'mhba_auction_event';
	private const STATUS_FILTER = 'mhba_auction_item_status';

	/**
	 * Package IDs of Items being deleted, captured before their meta is gone.
	 *
	 * @var array<int, int>
	 */
	private static array $deleting = array();

	/**
	 * Numbering failures in this request, Item ID => error, so a REST
	 * response can report them.
	 *
	 * @var array<int, WP_Error>
	 */
	private static array $numbering_errors = array();

	/** True while number_and_check_on_save() is saving the Item itself. */
	private static bool $saving = false;

	/**
	 * Items whose meta box form has been saved in this request. Saving the
	 * Item again (e.g. sending it back to draft) must not re-read the form,
	 * or a Donor typed inline would be created twice.
	 *
	 * @var array<int, true>
	 */
	private static array $form_saved = array();

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'after_setup_theme', array( self::class, 'add_thumbnail_support' ), 100 );
		add_action( 'rest_api_init', array( self::class, 'register_rest_fields' ) );
		MHBA_Auction_Admin::add_new_submenu( self::POST_TYPE );
		MHBA_Auction_Text::use_plain_titles( self::POST_TYPE );

		// Rules that hold however an Item is saved (admin, REST, import).
		MHBA_Auction_Fixed_Meta::protect( self::POST_TYPE, array( self::NUMBER_META, MHBA_Auction_Event::FIXED_META ) );
		add_filter( 'add_post_metadata', array( self::class, 'reject_invalid_meta' ), 10, 4 );
		add_filter( 'update_post_metadata', array( self::class, 'reject_invalid_meta' ), 10, 4 );
		add_filter( 'delete_post_metadata', array( self::class, 'refuse_package_removal' ), 10, 3 );
		add_action( 'wp_after_insert_post', array( self::class, 'number_and_check_on_save' ), 10, 4 );
		add_action( 'before_delete_post', array( self::class, 'remember_package_before_delete' ), 10, 2 );
		add_action( 'deleted_post', array( self::class, 'delete_emptied_package' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( MHBA_Auction_Event::class, 'refuse_rest_event_change' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( self::class, 'validate_rest_request' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( self::class, 'report_rest_numbering_failure' ), 10, 3 );

		// Edit screen.
		add_filter( 'enter_title_here', array( self::class, 'title_placeholder' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( self::class, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( self::class, 'save_meta_box' ) );
		add_action( 'admin_notices', array( self::class, 'show_notices' ) );

		// List screen.
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( self::class, 'list_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( self::class, 'render_list_column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( self::class, 'sortable_columns' ) );
		add_action( 'restrict_manage_posts', array( self::class, 'render_list_filters' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_and_sort_list' ) );
		add_filter( 'the_posts', array( self::class, 'prime_list_caches' ), 10, 2 );
		add_filter( 'rest_' . self::POST_TYPE . '_query', array( self::class, 'mark_rest_listing' ) );
	}

	/**
	 * The two intake statuses, value => label.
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
	 * Register the post type and its meta.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'                  => __( 'Items', 'mhba-auction-tracker' ),
					'singular_name'         => __( 'Item', 'mhba-auction-tracker' ),
					'add_new'               => __( 'Add Item', 'mhba-auction-tracker' ),
					'add_new_item'          => __( 'Add Item', 'mhba-auction-tracker' ),
					'edit_item'             => __( 'Edit Item', 'mhba-auction-tracker' ),
					'new_item'              => __( 'New Item', 'mhba-auction-tracker' ),
					'view_item'             => __( 'View Item', 'mhba-auction-tracker' ),
					'search_items'          => __( 'Search Items', 'mhba-auction-tracker' ),
					'not_found'             => __( 'No Items found.', 'mhba-auction-tracker' ),
					'not_found_in_trash'    => __( 'No Items found in Trash.', 'mhba-auction-tracker' ),
					'all_items'             => __( 'Items', 'mhba-auction-tracker' ),
					'item_published'        => __( 'Item saved.', 'mhba-auction-tracker' ),
					'item_updated'          => __( 'Item updated.', 'mhba-auction-tracker' ),
					'featured_image'        => __( 'Photo', 'mhba-auction-tracker' ),
					'set_featured_image'    => __( 'Set photo', 'mhba-auction-tracker' ),
					'remove_featured_image' => __( 'Remove photo', 'mhba-auction-tracker' ),
					'use_featured_image'    => __( 'Use as photo', 'mhba-auction-tracker' ),
				),
				'description'           => __( 'Donated things, catalogued per Event.', 'mhba-auction-tracker' ),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => MHBA_Auction_Admin::MENU_SLUG,
				'show_in_admin_bar'     => false,
				'hierarchical'          => false,
				'has_archive'           => false,
				'rewrite'               => false,
				'query_var'             => false,
				// No 'editor': the description is plain text in our meta box, and
				// wp-admin uses the classic edit screen. 'custom-fields' is
				// required for meta to appear in REST; 'thumbnail' is the photo.
				'supports'              => array( 'title', 'thumbnail', 'custom-fields' ),
				'taxonomies'            => array( MHBA_Auction_Event::TAXONOMY ),
				'capability_type'       => array( 'mhba_auction_item', 'mhba_auction_items' ),
				'map_meta_cap'          => true,
				'capabilities'          => MHBA_Auction_Roles::post_type_caps( MHBA_Auction_Roles::CAP_MANAGE ),
				'show_in_rest'          => true,
				'rest_namespace'        => MHBA_Auction_REST_Posts_Controller::REST_NAMESPACE,
				'rest_base'             => 'items',
				'rest_controller_class' => MHBA_Auction_REST_Posts_Controller::class,
			)
		);

		$meta = array(
			self::DONOR_META       => array(
				'type'        => 'integer',
				'description' => __( 'Donor (post ID). Required.', 'mhba-auction-tracker' ),
				'default'     => 0,
				'sanitize'    => 'absint',
			),
			self::QUANTITY_META    => array(
				'type'        => 'integer',
				'description' => __( 'Quantity: how many identical things (at least 1).', 'mhba-auction-tracker' ),
				'default'     => 1,
				'sanitize'    => array( self::class, 'sanitize_whole_number' ),
				'schema'      => array( 'minimum' => 1 ),
			),
			self::VALUE_META       => array(
				'type'        => 'integer',
				'description' => __( 'Estimated value for the whole quantity, in cents.', 'mhba-auction-tracker' ),
				'default'     => 0,
				'sanitize'    => array( self::class, 'sanitize_whole_number' ),
				'schema'      => array( 'minimum' => 0 ),
			),
			self::STATUS_META      => array(
				'type'        => 'string',
				'description' => __( 'Pledged (promised) or Received (in hand).', 'mhba-auction-tracker' ),
				'default'     => self::PLEDGED,
				'sanitize'    => 'sanitize_key',
				'schema'      => array( 'enum' => array_keys( self::statuses() ) ),
			),
			self::LOCATION_META    => array(
				'type'        => 'string',
				'description' => __( 'Where the Item physically is.', 'mhba-auction-tracker' ),
				'default'     => '',
				'sanitize'    => array( MHBA_Auction_Text::class, 'sanitize_line' ),
			),
			self::DESCRIPTION_META => array(
				'type'        => 'string',
				'description' => __( 'Description (plain text).', 'mhba-auction-tracker' ),
				'default'     => '',
				'sanitize'    => array( MHBA_Auction_Text::class, 'sanitize_multiline' ),
			),
			self::NOTES_META       => array(
				'type'        => 'string',
				'description' => __( 'Committee notes.', 'mhba-auction-tracker' ),
				'default'     => '',
				'sanitize'    => array( MHBA_Auction_Text::class, 'sanitize_multiline' ),
			),
		);

		foreach ( $meta as $key => $args ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => $args['type'],
					'description'       => $args['description'],
					'single'            => true,
					'default'           => $args['default'],
					'sanitize_callback' => $args['sanitize'],
					'auth_callback'     => array( self::class, 'can_edit_meta' ),
					'show_in_rest'      => isset( $args['schema'] ) ? array( 'schema' => $args['schema'] ) : true,
				)
			);
		}

		// System-assigned; exposed read-only through register_rest_fields().
		foreach ( array( self::NUMBER_META, self::PACKAGE_META ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'         => 'integer',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Let the theme show the Item photo (featured image) box. Merges with any
	 * post types the theme already enabled.
	 */
	public static function add_thumbnail_support(): void {
		add_theme_support( 'post-thumbnails', array( self::POST_TYPE ) );
	}

	/**
	 * Read-only REST fields: item_number, package_id, package_number.
	 */
	public static function register_rest_fields(): void {
		$fields = array(
			'item_number'    => array(
				'get' => static fn( $data ) => self::get_number( (int) $data['id'] ) ?: null,
				'type' => 'integer',
				'description' => __( 'Item number within its Event. Assigned by the system on first save.', 'mhba-auction-tracker' ),
			),
			'package_id'     => array(
				'get' => static fn( $data ) => self::get_package_id( (int) $data['id'] ) ?: null,
				'type' => 'integer',
				'description' => __( 'The Package holding this Item.', 'mhba-auction-tracker' ),
			),
			'package_number' => array(
				'get' => static fn( $data ) => MHBA_Auction_Package::get_label( self::get_package_id( (int) $data['id'] ) ),
				'type' => 'string',
				'description' => __( 'Number of the Package holding this Item, e.g. P3.', 'mhba-auction-tracker' ),
			),
		);

		foreach ( $fields as $name => $field ) {
			register_rest_field(
				self::POST_TYPE,
				$name,
				array(
					'get_callback' => $field['get'],
					'schema'       => array(
						'description' => $field['description'],
						'type'        => array( $field['type'], 'null' ),
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				)
			);
		}
	}

	/**
	 * Meta auth callback: only auction managers may write Item fields.
	 */
	public static function can_edit_meta(): bool {
		return current_user_can( MHBA_Auction_Roles::CAP_MANAGE );
	}

	// Reading.

	/**
	 * The Item number (0 if not yet assigned).
	 *
	 * @param int $item_id Item ID.
	 */
	public static function get_number( int $item_id ): int {
		return (int) get_post_meta( $item_id, self::NUMBER_META, true );
	}

	/**
	 * The ID of the Package holding this Item (0 if not yet assigned).
	 *
	 * @param int $item_id Item ID.
	 */
	public static function get_package_id( int $item_id ): int {
		return (int) get_post_meta( $item_id, self::PACKAGE_META, true );
	}

	/**
	 * Format cents as dollars, e.g. 123450 => "$1,234.50".
	 *
	 * @param int $cents Amount in cents.
	 */
	public static function format_money( int $cents ): string {
		return '$' . number_format( $cents / 100, 2 );
	}

	// Validation.

	/**
	 * Sanitize callback for whole-number meta: a whole number becomes an int;
	 * anything else is passed through so reject_invalid_meta() refuses it
	 * rather than it being silently turned into 0.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function sanitize_whole_number( $value ) {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^\s*-?\d+\s*$/', $value ) ) {
			return (int) $value;
		}
		return $value;
	}

	/**
	 * Parse a quantity typed in the form: a whole number, at least 1.
	 *
	 * @param string $raw Submitted value.
	 * @return int|WP_Error
	 */
	public static function parse_quantity( string $raw ) {
		$raw = trim( $raw );
		if ( ! preg_match( '/^\d+$/', $raw ) || (int) $raw < 1 ) {
			return new WP_Error( 'mhba_auction_invalid_quantity', __( 'Quantity must be a whole number, 1 or more.', 'mhba-auction-tracker' ) );
		}
		return (int) $raw;
	}

	/**
	 * Parse a dollar amount typed in the form ("1,250", "$40.5", "") into cents.
	 * Blank means 0. Negative amounts and more than two decimals are rejected.
	 *
	 * @param string $raw Submitted value.
	 * @return int|WP_Error Cents.
	 */
	public static function parse_money( string $raw ) {
		$clean = str_replace( array( '$', ',', ' ' ), '', trim( $raw ) );
		if ( '' === $clean ) {
			return 0;
		}
		if ( ! preg_match( '/^(\d+)(?:\.(\d{1,2}))?$/', $clean, $parts ) ) {
			return new WP_Error( 'mhba_auction_invalid_value', __( 'Estimated value must be an amount in dollars and cents, 0 or more (e.g. 125 or 125.50).', 'mhba-auction-tracker' ) );
		}
		return (int) $parts[1] * 100 + (int) str_pad( $parts[2] ?? '', 2, '0' );
	}

	/**
	 * Whether an ID is an existing Donor.
	 *
	 * @param mixed $donor_id Donor ID.
	 */
	public static function is_donor( $donor_id ): bool {
		return is_numeric( $donor_id ) && (int) $donor_id > 0 && MHBA_Auction_Donor::POST_TYPE === get_post_type( (int) $donor_id );
	}

	/**
	 * Refuse invalid Item meta however it is written (admin, REST, import):
	 * quantity below 1, a negative or non-whole estimated value, an unknown
	 * status, or a Package that isn't a Package in the Item's own Event.
	 * (Item numbers are write-once: see MHBA_Auction_Fixed_Meta.) Filter for
	 * add_post_metadata / update_post_metadata; false blocks the write.
	 *
	 * @param null|bool $check     Null to let the write happen.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @param mixed     $value     Sanitized value.
	 * @return null|bool
	 */
	public static function reject_invalid_meta( $check, $object_id, $meta_key, $value ) {
		$guarded = array( self::QUANTITY_META, self::VALUE_META, self::STATUS_META, self::PACKAGE_META );
		if ( null !== $check || ! in_array( $meta_key, $guarded, true ) || self::POST_TYPE !== get_post_type( $object_id ) ) {
			return $check;
		}

		$valid = match ( $meta_key ) {
			self::QUANTITY_META => is_int( $value ) && $value >= 1,
			self::VALUE_META    => is_int( $value ) && $value >= 0,
			self::STATUS_META   => is_string( $value ) && isset( self::statuses()[ $value ] ),
			self::PACKAGE_META  => is_int( $value )
				&& MHBA_Auction_Package::POST_TYPE === get_post_type( $value )
				&& MHBA_Auction_Event::get_fixed_event_id( $value ) === MHBA_Auction_Event::get_fixed_event_id( (int) $object_id ),
		};

		return $valid ? null : false;
	}

	/**
	 * An Item's Package can be changed (by grouping) but never removed: every
	 * Item is in exactly one Package. Filter for delete_post_metadata. The
	 * meta still goes when the Item itself is deleted.
	 *
	 * @param null|bool $check     Null to let the delete happen.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return null|bool
	 */
	public static function refuse_package_removal( $check, $object_id, $meta_key ) {
		if ( null === $check && self::PACKAGE_META === $meta_key && ( ! $object_id || self::POST_TYPE === get_post_type( $object_id ) ) ) {
			return false;
		}
		return $check;
	}

	/**
	 * Check a REST create/update before it is saved: exactly one Event (that
	 * it can't change once numbered is checked by MHBA_Auction_Event); a
	 * Donor is required and must exist.
	 *
	 * @param stdClass|WP_Error $prepared Post about to be saved.
	 * @param WP_REST_Request   $request  Request.
	 * @return stdClass|WP_Error
	 */
	public static function validate_rest_request( $prepared, $request ) {
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$existing = isset( $prepared->ID ) ? get_post( $prepared->ID ) : null;
		$events   = $request['events'];

		if ( null !== $events ) {
			$ids = array_values( array_filter( array_map( 'absint', (array) $events ) ) );
			if ( 1 !== count( $ids ) ) {
				return self::rest_error( 'mhba_auction_one_event', __( 'An Item belongs to exactly one Event.', 'mhba-auction-tracker' ) );
			}
		} elseif ( ! $existing && ! MHBA_Auction_Event::get_current() ) {
			return self::rest_error( 'mhba_auction_no_event', __( 'There is no current Event, so choose one for the Item.', 'mhba-auction-tracker' ) );
		}

		$meta = (array) ( $request['meta'] ?? array() );
		if ( array_key_exists( self::DONOR_META, $meta ) ) {
			if ( ! self::is_donor( $meta[ self::DONOR_META ] ) ) {
				return self::rest_error( 'mhba_auction_invalid_donor', __( 'That Donor does not exist.', 'mhba-auction-tracker' ) );
			}
		} elseif ( ! $existing ) {
			return self::rest_error( 'mhba_auction_donor_required', __( 'An Item needs a Donor.', 'mhba-auction-tracker' ) );
		}

		return $prepared;
	}

	/**
	 * A 400 error for REST.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 */
	private static function rest_error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 400 ) );
	}

	// Numbering.

	/**
	 * After any save: number a new Item and give it a Package of one; keep a
	 * Package of one's title in step with the Item's; and keep an Item that
	 * isn't complete out of the published catalogue.
	 *
	 * An Item can only be published once it has an Item number (and so a
	 * Package) and a Donor. Otherwise it goes back to draft, however it was
	 * saved, so nothing published is ever Package-less or Donor-less.
	 *
	 * Runs on wp_after_insert_post, so the Event and meta from the edit
	 * screen or the REST request are already saved. Code that creates Items
	 * should pass the Event in `tax_input` (as a user who may assign Events);
	 * otherwise the Item is numbered in the current Event, and its Event
	 * can't change afterwards.
	 *
	 * @param int          $post_id     Post ID.
	 * @param WP_Post      $post        Post.
	 * @param bool         $update      Whether this was an update.
	 * @param WP_Post|null $post_before Post before the update.
	 */
	public static function number_and_check_on_save( $post_id, $post, $update, $post_before ): void {
		if ( self::$saving || self::POST_TYPE !== $post->post_type || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return;
		}
		// An autosave of the Add Item form isn't the user saving: don't use up
		// a number or fix the Event they may still be choosing.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! self::get_number( $post_id ) ) {
			$result = self::assign_numbers( $post );
			if ( is_wp_error( $result ) ) {
				self::$numbering_errors[ $post_id ] = $result;
				self::add_notice( $result->get_error_message() );
			}
		} elseif ( $post_before && $post_before->post_title !== $post->post_title ) {
			$package_id = self::get_package_id( $post_id );
			if ( get_post( $package_id )?->post_title === $post_before->post_title ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'         => $package_id,
							'post_title' => $post->post_title,
						)
					)
				);
			}
		}

		$published = in_array( $post->post_status, array( 'publish', 'future', 'private' ), true );
		$complete  = self::get_number( $post_id ) && self::is_donor( get_post_meta( $post_id, self::DONOR_META, true ) );
		if ( $published && ! $complete ) {
			self::$saving = true;
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			self::$saving = false;
			self::add_notice( __( 'Saved as a draft: an Item needs a Donor and an Item number before it can be published.', 'mhba-auction-tracker' ) );
		}
	}

	/**
	 * Turn a successful REST save into an error if the Item couldn't be
	 * numbered (e.g. the numbering lock was busy), so the client knows to
	 * retry. The Item is kept as a draft; its ID is in the error data.
	 *
	 * @param WP_REST_Response|WP_Error|mixed $response Response.
	 * @param array                           $handler  Route handler.
	 * @param WP_REST_Request                 $request  Request.
	 * @return WP_REST_Response|WP_Error|mixed
	 */
	public static function report_rest_numbering_failure( $response, $handler, $request ) {
		if ( ! self::$numbering_errors || ! $response instanceof WP_REST_Response || $response->is_error() ) {
			return $response;
		}
		$id = (int) ( $response->get_data()['id'] ?? 0 );
		if ( ! isset( self::$numbering_errors[ $id ] ) ) {
			return $response;
		}

		$error = self::$numbering_errors[ $id ];
		unset( self::$numbering_errors[ $id ] );
		return new WP_Error(
			$error->get_error_code(),
			sprintf(
				/* translators: 1: Item ID, 2: reason. */
				__( 'Item %1$d was saved as a draft without an Item number: %2$s', 'mhba-auction-tracker' ),
				$id,
				$error->get_error_message()
			),
			array(
				'status' => (int) ( $error->get_error_data()['status'] ?? 500 ),
				'id'     => $id,
			)
		);
	}

	/**
	 * Give an unnumbered Item its Item number and a new Package of one.
	 * Does nothing if the Item has no Event yet, or already has a number.
	 *
	 * @param WP_Post $item Item.
	 * @return true|WP_Error
	 */
	public static function assign_numbers( WP_Post $item ) {
		$event_id = MHBA_Auction_Event::get_post_event_id( $item );
		if ( ! $event_id ) {
			return new WP_Error( 'mhba_auction_no_event', __( 'Choose an Event for this Item. It gets its Item number when saved with an Event.', 'mhba-auction-tracker' ) );
		}

		return MHBA_Auction_Sequence::with_lock(
			$event_id,
			static function () use ( $item, $event_id ) {
				global $wpdb;

				// Another request may have numbered this Item while we waited.
				$numbered = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $item->ID, self::NUMBER_META ) );
				if ( $numbered ) {
					wp_cache_delete( $item->ID, 'post_meta' );
					return true;
				}

				$number = MHBA_Auction_Sequence::next( $event_id, MHBA_Auction_Sequence::ITEM );
				if ( is_wp_error( $number ) ) {
					return $number;
				}
				$package_id = MHBA_Auction_Package::create_for_item( $item, $event_id );
				if ( is_wp_error( $package_id ) ) {
					return $package_id;
				}

				// Fix the Event first: the Package must be in the Item's Event.
				MHBA_Auction_Event::fix_event( $item->ID, $event_id );
				update_post_meta( $item->ID, self::NUMBER_META, $number );
				update_post_meta( $item->ID, self::PACKAGE_META, $package_id );
				return true;
			}
		);
	}

	/**
	 * Remember a deleted Item's Package (its meta is gone by the time
	 * delete_emptied_package() runs).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function remember_package_before_delete( $post_id, $post ): void {
		if ( self::POST_TYPE === $post->post_type ) {
			self::$deleting[ $post_id ] = self::get_package_id( $post_id );
		}
	}

	/**
	 * Delete a Package left with no Items when its last Item is deleted
	 * permanently. Its P number is not reused.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function delete_emptied_package( $post_id, $post ): void {
		$package_id = self::$deleting[ $post_id ] ?? 0;
		unset( self::$deleting[ $post_id ] );
		if ( $package_id && self::POST_TYPE === $post->post_type && ! MHBA_Auction_Package::has_items( $package_id ) ) {
			wp_delete_post( $package_id, true );
		}
	}

	// Edit screen.

	/**
	 * Title field placeholder on the edit screen.
	 *
	 * @param string  $text Default placeholder.
	 * @param WP_Post $post Post being edited.
	 */
	public static function title_placeholder( $text, $post ) {
		return self::POST_TYPE === $post->post_type ? __( 'Item title', 'mhba-auction-tracker' ) : $text;
	}

	/**
	 * Add the Item details meta box; drop the generic Custom Fields box.
	 */
	public static function add_meta_boxes(): void {
		remove_meta_box( 'postcustom', self::POST_TYPE, 'normal' );
		add_meta_box(
			'mhba_auction_item_details',
			__( 'Item details', 'mhba-auction-tracker' ),
			array( self::class, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the Item details fields.
	 *
	 * @param WP_Post $post Item being edited.
	 */
	public static function render_meta_box( $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );

		$number     = self::get_number( $post->ID );
		$package_id = self::get_package_id( $post->ID );
		$donor_id   = (int) get_post_meta( $post->ID, self::DONOR_META, true );
		$status     = (string) get_post_meta( $post->ID, self::STATUS_META, true );
		$cents      = (int) get_post_meta( $post->ID, self::VALUE_META, true );
		$donors     = get_posts(
			array(
				'post_type'              => MHBA_Auction_Donor::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'         => -1,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		?>
		<table class="form-table" role="presentation"><tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'Item #', 'mhba-auction-tracker' ); ?></th>
				<td>
					<?php
					if ( $number ) {
						echo '<strong>' . esc_html( (string) $number ) . '</strong>';
						if ( $package_id ) {
							printf(
								' &nbsp; %s <a href="%s">%s</a>',
								esc_html__( 'in Package', 'mhba-auction-tracker' ),
								esc_url( (string) get_edit_post_link( $package_id ) ),
								esc_html( (string) MHBA_Auction_Package::get_label( $package_id ) )
							);
						}
					} else {
						esc_html_e( 'Assigned when the Item is first saved.', 'mhba-auction-tracker' );
					}
					?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::DONOR_FIELD ); ?>"><?php esc_html_e( 'Donor', 'mhba-auction-tracker' ); ?> <span aria-hidden="true">*</span></label></th>
				<td>
					<select id="<?php echo esc_attr( self::DONOR_FIELD ); ?>" name="<?php echo esc_attr( self::DONOR_FIELD ); ?>">
						<option value="0"><?php esc_html_e( '— Choose a Donor —', 'mhba-auction-tracker' ); ?></option>
						<?php foreach ( $donors as $donor ) : ?>
							<option value="<?php echo esc_attr( (string) $donor->ID ); ?>" <?php selected( $donor_id, $donor->ID ); ?>><?php echo esc_html( $donor->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
					<p>
						<label for="<?php echo esc_attr( self::NEW_DONOR_FIELD ); ?>"><?php esc_html_e( 'or add a new Donor:', 'mhba-auction-tracker' ); ?></label>
						<input type="text" id="<?php echo esc_attr( self::NEW_DONOR_FIELD ); ?>" name="<?php echo esc_attr( self::NEW_DONOR_FIELD ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Donor name', 'mhba-auction-tracker' ); ?>">
					</p>
					<p class="description"><?php esc_html_e( 'A new Donor is created with just a name; add their contact details under Donors.', 'mhba-auction-tracker' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::QUANTITY_META ); ?>"><?php esc_html_e( 'Quantity', 'mhba-auction-tracker' ); ?></label></th>
				<td><input type="number" min="1" step="1" id="<?php echo esc_attr( self::QUANTITY_META ); ?>" name="<?php echo esc_attr( self::QUANTITY_META ); ?>" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, self::QUANTITY_META, true ) ); ?>" class="small-text"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::VALUE_META ); ?>"><?php esc_html_e( 'Estimated value ($)', 'mhba-auction-tracker' ); ?></label></th>
				<td>
					<input type="text" inputmode="decimal" id="<?php echo esc_attr( self::VALUE_META ); ?>" name="<?php echo esc_attr( self::VALUE_META ); ?>" value="<?php echo esc_attr( number_format( $cents / 100, 2, '.', '' ) ); ?>" class="regular-text">
					<p class="description"><?php esc_html_e( 'For the whole quantity, not each one.', 'mhba-auction-tracker' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'mhba-auction-tracker' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Status', 'mhba-auction-tracker' ); ?></legend>
						<?php foreach ( self::statuses() as $value => $label ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( self::STATUS_META ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $status, $value ); ?>> <?php echo esc_html( $label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::LOCATION_META ); ?>"><?php esc_html_e( 'Physical location', 'mhba-auction-tracker' ); ?></label></th>
				<td><input type="text" id="<?php echo esc_attr( self::LOCATION_META ); ?>" name="<?php echo esc_attr( self::LOCATION_META ); ?>" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, self::LOCATION_META, true ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. at Pat\'s house', 'mhba-auction-tracker' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::DESCRIPTION_META ); ?>"><?php esc_html_e( 'Description', 'mhba-auction-tracker' ); ?></label></th>
				<td><textarea id="<?php echo esc_attr( self::DESCRIPTION_META ); ?>" name="<?php echo esc_attr( self::DESCRIPTION_META ); ?>" rows="4" class="large-text"><?php echo esc_textarea( (string) get_post_meta( $post->ID, self::DESCRIPTION_META, true ) ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::NOTES_META ); ?>"><?php esc_html_e( 'Notes', 'mhba-auction-tracker' ); ?></label></th>
				<td><textarea id="<?php echo esc_attr( self::NOTES_META ); ?>" name="<?php echo esc_attr( self::NOTES_META ); ?>" rows="3" class="large-text"><?php echo esc_textarea( (string) get_post_meta( $post->ID, self::NOTES_META, true ) ); ?></textarea></td>
			</tr>
		</tbody></table>
		<?php
	}

	/**
	 * Whether the meta box form was posted with a valid nonce.
	 */
	private static function form_posted(): bool {
		return isset( $_POST[ self::NONCE ] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE );
	}

	/**
	 * Save the meta box fields. Only runs for a form post carrying our nonce,
	 * so REST and programmatic saves are left alone. Invalid values are not
	 * saved; the previous value is kept and a notice explains.
	 *
	 * @param int $post_id Item ID.
	 */
	public static function save_meta_box( $post_id ): void {
		if (
			! self::form_posted()
			|| wp_is_post_autosave( $post_id )
			|| wp_is_post_revision( $post_id )
			|| ! current_user_can( 'edit_post', $post_id )
			|| isset( self::$form_saved[ $post_id ] )
		) {
			return;
		}
		self::$form_saved[ $post_id ] = true;

		// phpcs:disable WordPress.Security.NonceVerification -- checked by form_posted().
		$errors   = array();
		$donor_id = self::donor_from_form();
		if ( is_wp_error( $donor_id ) ) {
			$errors[] = $donor_id->get_error_message();
		} else {
			update_post_meta( $post_id, self::DONOR_META, $donor_id );
		}

		if ( isset( $_POST[ self::QUANTITY_META ] ) ) {
			$quantity = self::parse_quantity( sanitize_text_field( wp_unslash( $_POST[ self::QUANTITY_META ] ) ) );
			is_wp_error( $quantity ) ? $errors[] = $quantity->get_error_message() : update_post_meta( $post_id, self::QUANTITY_META, $quantity );
		}

		if ( isset( $_POST[ self::VALUE_META ] ) ) {
			$cents = self::parse_money( sanitize_text_field( wp_unslash( $_POST[ self::VALUE_META ] ) ) );
			is_wp_error( $cents ) ? $errors[] = $cents->get_error_message() : update_post_meta( $post_id, self::VALUE_META, $cents );
		}

		foreach ( array( self::STATUS_META, self::LOCATION_META, self::DESCRIPTION_META, self::NOTES_META ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				// update_post_meta() unslashes, and the registered sanitize_callback
				// cleans the value.
				update_post_meta( $post_id, $key, $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			}
		}
		// phpcs:enable

		foreach ( $errors as $error ) {
			self::add_notice( $error );
		}
	}

	/**
	 * The Donor chosen in the form, creating a new Donor if a name was typed.
	 *
	 * @return int|WP_Error Donor ID.
	 */
	private static function donor_from_form() {
		// phpcs:disable WordPress.Security.NonceVerification -- checked by save_meta_box().
		$name = MHBA_Auction_Text::sanitize_line( wp_unslash( $_POST[ self::NEW_DONOR_FIELD ] ?? '' ) );
		if ( '' !== $name ) {
			if ( ! current_user_can( get_post_type_object( MHBA_Auction_Donor::POST_TYPE )->cap->create_posts ) ) {
				return new WP_Error( 'mhba_auction_cannot_add_donor', __( 'You are not allowed to add Donors.', 'mhba-auction-tracker' ) );
			}
			return wp_insert_post(
				wp_slash(
					array(
						'post_type'   => MHBA_Auction_Donor::POST_TYPE,
						'post_status' => 'publish',
						'post_title'  => $name,
					)
				),
				true
			);
		}

		$donor_id = absint( $_POST[ self::DONOR_FIELD ] ?? 0 );
		// phpcs:enable
		if ( ! self::is_donor( $donor_id ) ) {
			return new WP_Error( 'mhba_auction_donor_required', __( 'Choose a Donor, or type a new Donor\'s name.', 'mhba-auction-tracker' ) );
		}
		return $donor_id;
	}

	/**
	 * Queue an error notice for the current user's next admin screen. Only
	 * used for edit-screen saves; REST requests get errors in the response.
	 *
	 * @param string $message Plain-text message.
	 */
	private static function add_notice( string $message ): void {
		if ( wp_is_serving_rest_request() || ! get_current_user_id() ) {
			return;
		}
		$key      = 'mhba_auction_item_notices_' . get_current_user_id();
		$messages = (array) get_transient( $key );
		set_transient( $key, array_unique( array_filter( array_merge( $messages, array( $message ) ) ) ), MINUTE_IN_SECONDS );
	}

	/**
	 * Show queued notices on the Item edit screen.
	 */
	public static function show_notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}

		$key      = 'mhba_auction_item_notices_' . get_current_user_id();
		$messages = (array) get_transient( $key );
		delete_transient( $key );

		global $post;
		if ( $post && ! self::get_number( $post->ID ) && 'auto-draft' !== $post->post_status && ! MHBA_Auction_Event::get_post_event_id( $post ) ) {
			$messages[] = __( 'This Item has no Event, so it has no Item number yet. Choose an Event and save.', 'mhba-auction-tracker' );
		}

		foreach ( array_unique( array_filter( $messages ) ) as $message ) {
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $message ) );
		}
	}

	// List screen.

	/**
	 * Columns on the Item list.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public static function list_columns( $columns ): array {
		$event_column = 'taxonomy-' . MHBA_Auction_Event::TAXONOMY;
		return array_filter(
			array(
				'cb'              => $columns['cb'] ?? '',
				'item_number'     => __( 'Item #', 'mhba-auction-tracker' ),
				'title'           => __( 'Title', 'mhba-auction-tracker' ),
				'donor'           => __( 'Donor', 'mhba-auction-tracker' ),
				'quantity'        => __( 'Qty', 'mhba-auction-tracker' ),
				'estimated_value' => __( 'Est. value', 'mhba-auction-tracker' ),
				'item_status'     => __( 'Pledged / Received', 'mhba-auction-tracker' ),
				'package'         => __( 'Package #', 'mhba-auction-tracker' ),
				$event_column     => $columns[ $event_column ] ?? '',
			)
		);
	}

	/**
	 * Render a custom list column.
	 *
	 * @param string $column  Column key.
	 * @param int    $item_id Item ID.
	 */
	public static function render_list_column( $column, $item_id ): void {
		$item_id = (int) $item_id;
		switch ( $column ) {
			case 'item_number':
				$number = self::get_number( $item_id );
				echo $number ? esc_html( (string) $number ) : '—';
				break;

			case 'donor':
				$donor_id = (int) get_post_meta( $item_id, self::DONOR_META, true );
				if ( self::is_donor( $donor_id ) ) {
					printf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $donor_id ) ), esc_html( get_post( $donor_id )->post_title ) );
				} else {
					echo '—';
				}
				break;

			case 'quantity':
				echo esc_html( (string) (int) get_post_meta( $item_id, self::QUANTITY_META, true ) );
				break;

			case 'estimated_value':
				echo esc_html( self::format_money( (int) get_post_meta( $item_id, self::VALUE_META, true ) ) );
				break;

			case 'item_status':
				echo esc_html( self::statuses()[ get_post_meta( $item_id, self::STATUS_META, true ) ] ?? '' );
				break;

			case 'package':
				$package_id = self::get_package_id( $item_id );
				$label      = MHBA_Auction_Package::get_label( $package_id );
				if ( $label ) {
					printf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $package_id ) ), esc_html( $label ) );
				} else {
					echo '—';
				}
				break;
		}
	}

	/**
	 * Sortable list columns.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string>
	 */
	public static function sortable_columns( $columns ): array {
		$columns['item_number'] = 'item_number';
		return $columns;
	}

	/**
	 * Event and Pledged/Received dropdowns above the Item list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function render_list_filters( $post_type ): void {
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- read-only list filters.
		wp_dropdown_categories(
			array(
				'taxonomy'          => MHBA_Auction_Event::TAXONOMY,
				'name'              => self::EVENT_FILTER,
				'selected'          => absint( $_GET[ self::EVENT_FILTER ] ?? 0 ),
				'hide_empty'        => false,
				'orderby'           => 'name',
				'order'             => 'DESC',
				'show_option_all'   => __( 'All Events', 'mhba-auction-tracker' ),
				'value_field'       => 'term_id',
			)
		);

		$selected = sanitize_key( wp_unslash( $_GET[ self::STATUS_FILTER ] ?? '' ) );
		// phpcs:enable
		printf( '<select name="%s">', esc_attr( self::STATUS_FILTER ) );
		printf( '<option value="">%s</option>', esc_html__( 'Pledged and Received', 'mhba-auction-tracker' ) );
		foreach ( self::statuses() as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $selected, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Apply the list filters and Item # sorting to the Item list query.
	 *
	 * @param WP_Query $query The query.
	 */
	public static function filter_and_sort_list( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- read-only list filters.
		$event_id = absint( $_GET[ self::EVENT_FILTER ] ?? 0 );
		$status   = sanitize_key( wp_unslash( $_GET[ self::STATUS_FILTER ] ?? '' ) );
		// phpcs:enable

		if ( $event_id ) {
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => MHBA_Auction_Event::TAXONOMY,
						'terms'    => $event_id,
					),
				)
			);
		}

		$meta_query = array();
		if ( isset( self::statuses()[ $status ] ) ) {
			$clause = array(
				'key'   => self::STATUS_META,
				'value' => $status,
			);
			// An Item saved without a status (e.g. through REST) is Pledged.
			$meta_query[] = self::PLEDGED === $status
				? array(
					'relation' => 'OR',
					$clause,
					array(
						'key'     => self::STATUS_META,
						'compare' => 'NOT EXISTS',
					),
				)
				: $clause;
		}

		if ( 'item_number' === $query->get( 'orderby' ) ) {
			// Sort by a named clause that also keeps unnumbered Items listed.
			$meta_query[] = array(
				'relation'    => 'OR',
				'item_number' => array(
					'key'  => self::NUMBER_META,
					'type' => 'UNSIGNED',
				),
				array(
					'key'     => self::NUMBER_META,
					'compare' => 'NOT EXISTS',
				),
			);
			$query->set( 'orderby', 'item_number' );
		}

		if ( $meta_query ) {
			$query->set( 'meta_query', $meta_query );
		}
	}

	/**
	 * Tag the REST /items listing query so prime_list_caches() picks it up.
	 *
	 * @param array $args WP_Query arguments.
	 * @return array
	 */
	public static function mark_rest_listing( $args ) {
		$args['mhba_auction_rest_listing'] = true;
		return $args;
	}

	/**
	 * Load the listed Items' Donors and Packages in one query each, rather
	 * than one per row: on the admin Item list and REST /items listings.
	 *
	 * @param WP_Post[] $posts Posts found.
	 * @param WP_Query  $query The query.
	 * @return WP_Post[]
	 */
	public static function prime_list_caches( $posts, $query ) {
		$listing = ( is_admin() && $query->is_main_query() ) || $query->get( 'mhba_auction_rest_listing' );
		if ( ! $listing || self::POST_TYPE !== $query->get( 'post_type' ) || ! $posts ) {
			return $posts;
		}

		update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
		$ids = array();
		foreach ( $posts as $post ) {
			$ids[] = (int) get_post_meta( $post->ID, self::DONOR_META, true );
			$ids[] = self::get_package_id( $post->ID );
		}
		_prime_post_caches( array_filter( $ids ), false, true );

		return $posts;
	}
}
