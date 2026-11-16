<?php
/**
 * Donors: people and businesses that give Items. They carry over between
 * Events, so they are not in the Event taxonomy.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Donor post type, its fields (post meta), the edit-screen meta box,
 * list columns and search.
 */
final class MHBA_Auction_Donor {

	public const POST_TYPE = 'mhba_auction_donor';

	/** Nonce action and field name for the meta box. */
	private const NONCE = 'mhba_auction_donor_fields';

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'admin_menu', array( self::class, 'add_new_submenu' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'store_plain_title' ), 10, 3 );
		add_filter( 'enter_title_here', array( self::class, 'title_placeholder' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( self::class, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( self::class, 'save_meta_box' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( self::class, 'list_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( self::class, 'render_list_column' ), 10, 2 );
		add_filter( 'posts_search', array( self::class, 'search_fields' ), 10, 2 );
	}

	/**
	 * Donor fields, stored as post meta. The name is the post title.
	 * Keys start with an underscore so they stay out of the generic
	 * "Custom Fields" box.
	 *
	 * `column`: shown on the Donor list. `search`: matched by Donor search.
	 *
	 * @return array<string, array{label: string, type: string, sanitize: callable, column: bool, search: bool}>
	 */
	public static function fields(): array {
		return array(
			'_mhba_auction_organisation'   => array(
				'label'    => __( 'Organisation', 'mhba-auction-tracker' ),
				'type'     => 'text',
				'sanitize' => array( self::class, 'sanitize_line' ),
				'column'   => true,
				'search'   => true,
			),
			'_mhba_auction_contact_person' => array(
				'label'    => __( 'Contact person', 'mhba-auction-tracker' ),
				'type'     => 'text',
				'sanitize' => array( self::class, 'sanitize_line' ),
				'column'   => false,
				'search'   => true,
			),
			'_mhba_auction_email'          => array(
				'label'    => __( 'Email', 'mhba-auction-tracker' ),
				'type'     => 'email',
				'sanitize' => 'sanitize_email',
				'column'   => true,
				'search'   => true,
			),
			'_mhba_auction_phone'          => array(
				'label'    => __( 'Phone', 'mhba-auction-tracker' ),
				'type'     => 'tel',
				'sanitize' => array( self::class, 'sanitize_line' ),
				'column'   => true,
				'search'   => false,
			),
			'_mhba_auction_address'        => array(
				'label'    => __( 'Address', 'mhba-auction-tracker' ),
				'type'     => 'textarea',
				'sanitize' => array( self::class, 'sanitize_multiline' ),
				'column'   => false,
				'search'   => false,
			),
			'_mhba_auction_notes'          => array(
				'label'    => __( 'Notes', 'mhba-auction-tracker' ),
				'type'     => 'textarea',
				'sanitize' => array( self::class, 'sanitize_multiline' ),
				'column'   => false,
				'search'   => false,
			),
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
					'name'               => __( 'Donors', 'mhba-auction-tracker' ),
					'singular_name'      => __( 'Donor', 'mhba-auction-tracker' ),
					'add_new'            => __( 'Add Donor', 'mhba-auction-tracker' ),
					'add_new_item'       => __( 'Add Donor', 'mhba-auction-tracker' ),
					'edit_item'          => __( 'Edit Donor', 'mhba-auction-tracker' ),
					'new_item'           => __( 'New Donor', 'mhba-auction-tracker' ),
					'view_item'          => __( 'View Donor', 'mhba-auction-tracker' ),
					'search_items'       => __( 'Search Donors', 'mhba-auction-tracker' ),
					'not_found'          => __( 'No Donors found.', 'mhba-auction-tracker' ),
					'not_found_in_trash' => __( 'No Donors found in Trash.', 'mhba-auction-tracker' ),
					'all_items'          => __( 'Donors', 'mhba-auction-tracker' ),
					'item_published'     => __( 'Donor saved.', 'mhba-auction-tracker' ),
					'item_updated'       => __( 'Donor updated.', 'mhba-auction-tracker' ),
				),
				'description'           => __( 'People and businesses that give Items to the auction.', 'mhba-auction-tracker' ),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => MHBA_Auction_Admin::MENU_SLUG,
				'show_in_admin_bar'     => false,
				'hierarchical'          => false,
				'has_archive'           => false,
				'rewrite'               => false,
				'query_var'             => false,
				// No 'editor', so wp-admin uses the classic edit screen with our
				// meta box. 'custom-fields' is required for meta to appear in REST.
				'supports'              => array( 'title', 'custom-fields' ),
				'capability_type'       => array( 'mhba_auction_donor', 'mhba_auction_donors' ),
				'map_meta_cap'          => true,
				'capabilities'          => MHBA_Auction_Roles::post_type_caps( MHBA_Auction_Roles::CAP_MANAGE ),
				'show_in_rest'          => true,
				'rest_namespace'        => MHBA_Auction_REST_Posts_Controller::REST_NAMESPACE,
				'rest_base'             => 'donors',
				'rest_controller_class' => MHBA_Auction_REST_Posts_Controller::class,
			)
		);

		foreach ( self::fields() as $key => $field ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'description'       => $field['label'],
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => $field['sanitize'],
					'auth_callback'     => array( self::class, 'can_edit_meta' ),
					'show_in_rest'      => true,
				)
			);
		}
	}

	/**
	 * Add "Add Donor" under the Auction menu, right after "Donors" (which
	 * WordPress adds at the same priority, just before this runs).
	 *
	 * Besides being handy, this is required: without a menu entry for
	 * post-new.php?post_type=..., WordPress matches the screen to the core
	 * "Add New Post" item, which managers can't use, and refuses access.
	 */
	public static function add_new_submenu(): void {
		$type = get_post_type_object( self::POST_TYPE );
		add_submenu_page(
			MHBA_Auction_Admin::MENU_SLUG,
			$type->labels->add_new_item,
			$type->labels->add_new_item,
			$type->cap->create_posts,
			'post-new.php?post_type=' . self::POST_TYPE
		);
	}

	/**
	 * Meta auth callback: only auction managers may write Donor fields.
	 */
	public static function can_edit_meta(): bool {
		return current_user_can( MHBA_Auction_Roles::CAP_MANAGE );
	}

	/**
	 * Store Donor names as plain text. By default WordPress runs post titles
	 * through kses for users without `unfiltered_html`, which turns
	 * "Brød & Honning" into "Brød &amp; Honning". Tags are still stripped.
	 * Named so it isn't confused with core's sanitize_title() (slugs).
	 *
	 * @param array $data        Slashed, sanitized post data.
	 * @param array $postarr     Slashed, sanitized post array.
	 * @param array $unsanitized Slashed post array before sanitizing.
	 */
	public static function store_plain_title( $data, $postarr, $unsanitized ) {
		if ( self::POST_TYPE === $data['post_type'] && isset( $unsanitized['post_title'] ) ) {
			$data['post_title'] = wp_slash( self::sanitize_line( wp_unslash( $unsanitized['post_title'] ) ) );
		}
		return $data;
	}

	/**
	 * One line of plain text: strip tags, collapse whitespace, trim.
	 *
	 * Used instead of sanitize_text_field(), which also deletes anything that
	 * looks like a URL-encoded byte, so "Bee%20Co" would lose its "%20".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_line( $value ): string {
		return trim( wp_strip_all_tags( wp_check_invalid_utf8( (string) $value ), true ) );
	}

	/**
	 * Multi-line plain text (address, notes): as sanitize_line(), but keeps
	 * line breaks.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_multiline( $value ): string {
		$text  = wp_strip_all_tags( wp_check_invalid_utf8( (string) $value ) );
		$lines = array_map( 'trim', preg_split( '/\R/u', $text ) );
		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Title field placeholder on the edit screen.
	 *
	 * @param string  $text Default placeholder.
	 * @param WP_Post $post Post being edited.
	 */
	public static function title_placeholder( $text, $post ) {
		return self::POST_TYPE === $post->post_type ? __( 'Donor name', 'mhba-auction-tracker' ) : $text;
	}

	/**
	 * Add the Donor details meta box; drop the generic Custom Fields box.
	 */
	public static function add_meta_boxes(): void {
		remove_meta_box( 'postcustom', self::POST_TYPE, 'normal' );
		add_meta_box(
			'mhba_auction_donor_details',
			__( 'Donor details', 'mhba-auction-tracker' ),
			array( self::class, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the Donor details fields.
	 *
	 * @param WP_Post $post Donor being edited.
	 */
	public static function render_meta_box( $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( self::fields() as $key => $field ) {
			$value = get_post_meta( $post->ID, $key, true );
			echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';

			if ( 'textarea' === $field['type'] ) {
				printf(
					'<textarea id="%1$s" name="%1$s" rows="3" class="large-text">%2$s</textarea>',
					esc_attr( $key ),
					esc_textarea( $value )
				);
			} else {
				printf(
					'<input type="%1$s" id="%2$s" name="%2$s" value="%3$s" class="regular-text">',
					esc_attr( $field['type'] ),
					esc_attr( $key ),
					esc_attr( $value )
				);
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Save the meta box fields. Only runs for a form post carrying our nonce,
	 * so REST and programmatic saves are left alone.
	 *
	 * @param int $post_id Donor ID.
	 */
	public static function save_meta_box( $post_id ): void {
		if (
			! isset( $_POST[ self::NONCE ] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE )
			|| wp_is_post_autosave( $post_id )
			|| wp_is_post_revision( $post_id )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			return;
		}

		foreach ( array_keys( self::fields() ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				// update_post_meta() unslashes, and the registered sanitize_callback
				// cleans the value.
				update_post_meta( $post_id, $key, $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			}
		}
	}

	/**
	 * Columns on the Donors list.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public static function list_columns( $columns ): array {
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );

		$columns['title'] = __( 'Name', 'mhba-auction-tracker' );
		foreach ( self::fields() as $key => $field ) {
			if ( $field['column'] ) {
				$columns[ $key ] = $field['label'];
			}
		}

		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * Render a custom list column. The list query already loaded all meta.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Donor ID.
	 */
	public static function render_list_column( $column, $post_id ): void {
		$fields = self::fields();
		if ( empty( $fields[ $column ]['column'] ) ) {
			return;
		}

		$value = (string) get_post_meta( $post_id, $column, true );
		if ( 'email' === $fields[ $column ]['type'] && $value ) {
			printf( '<a href="%1$s">%2$s</a>', esc_url( 'mailto:' . $value ), esc_html( $value ) );
			return;
		}
		echo esc_html( $value );
	}

	/**
	 * Make Donor searches (wp-admin list and REST `?search=`) match name,
	 * organisation, contact person or email (fields flagged `search`). Each
	 * search word must match one of those fields.
	 *
	 * The leading-wildcard LIKE can't use an index, so this scans every
	 * Donor's meta. Fine for a few hundred Donors; revisit if that grows.
	 * WordPress's "-word" exclusion syntax is not supported.
	 *
	 * @param string   $search SQL search clause WordPress built.
	 * @param WP_Query $query  The query.
	 */
	public static function search_fields( $search, $query ) {
		$terms = (array) $query->get( 'search_terms' );
		if ( '' === $search || ! $terms || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return $search;
		}

		global $wpdb;
		$keys    = array_keys( wp_list_filter( self::fields(), array( 'search' => true ) ) );
		$in_keys = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$clauses = array();
		foreach ( $terms as $term ) {
			$like      = '%' . $wpdb->esc_like( $term ) . '%';
			$clauses[] = $wpdb->prepare(
				"({$wpdb->posts}.post_title LIKE %s OR EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} sm
					WHERE sm.post_id = {$wpdb->posts}.ID
					AND sm.meta_key IN ($in_keys)
					AND sm.meta_value LIKE %s
				))",
				array_merge( array( $like ), $keys, array( $like ) )
			);
		}

		return ' AND (' . implode( ' AND ', $clauses ) . ') ';
	}
}
