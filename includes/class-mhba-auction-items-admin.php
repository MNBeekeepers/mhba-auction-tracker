<?php
/**
 * The Item screens in wp-admin: WordPress's own list (edit.php) and edit
 * screen (post.php), with an Item details box. The post title is the
 * Item's description; the photo is the post's featured image.
 *
 * Like Donors, Items use the classic edit screen: an Item is a form record,
 * not page content.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Items_Admin {

	const NONCE_ACTION = 'mhba_auction_save_item';
	const NONCE_FIELD  = 'mhba_auction_item_nonce';

	/** The Event select in the Item details box. */
	const EVENT_FIELD = 'mhba_auction_item_event';

	/** Query arg listing the details that weren't saved because they were invalid. */
	const INVALID_ARG = 'mhba_auction_invalid';

	/** @var string[] Details refused on this save, for the redirect. */
	private static array $invalid = array();

	/** @var bool Whether this save was of a new Item still lacking its description. */
	private static bool $not_added = false;

	public static function init(): void {
		$type = MHBA_Auction_Items::POST_TYPE;
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_classic_editor' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'description_placeholder' ), 10, 2 );
		add_action( 'add_meta_boxes_' . $type, array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . $type, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_description_if_blank' ), 20, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'invalid_details_notice' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'event_filter' ) );
	}

	/**
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        The post type.
	 */
	public static function use_classic_editor( $use_block_editor, $post_type ): bool {
		return MHBA_Auction_Items::POST_TYPE === $post_type ? false : (bool) $use_block_editor;
	}

	/**
	 * @param string  $placeholder The title field's placeholder.
	 * @param WP_Post $post        The post being edited.
	 */
	public static function description_placeholder( $placeholder, $post ): string {
		if ( $post instanceof WP_Post && MHBA_Auction_Items::POST_TYPE === $post->post_type ) {
			return __( 'Item description', 'mhba-auction-tracker' );
		}
		return (string) $placeholder;
	}

	/**
	 * Add the Item details box. Core's Custom Fields box would show the same
	 * meta raw (and let the Item number be typed), so it's removed.
	 */
	public static function add_meta_boxes(): void {
		remove_meta_box( 'postcustom', MHBA_Auction_Items::POST_TYPE, 'normal' );
		add_meta_box(
			'mhba_auction_item_details',
			__( 'Item details', 'mhba-auction-tracker' ),
			array( __CLASS__, 'render_meta_box' ),
			MHBA_Auction_Items::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		$fields = MHBA_Auction_Items::fields();
		$value  = static fn ( string $key ): string => (string) get_post_meta( $post->ID, $key, true );
		$number = (int) $value( MHBA_Auction_Items::NUMBER );

		echo '<table class="form-table" role="presentation"><tbody>';

		self::row_start( '', __( 'Item number', 'mhba-auction-tracker' ) );
		echo $number
			? '<strong>' . esc_html( (string) $number ) . '</strong>'
			: '<em>' . esc_html__( 'Assigned when the Item is saved in an Event.', 'mhba-auction-tracker' ) . '</em>';
		echo '</td></tr>';

		$package_id = MHBA_Auction_Packages::package_id( $post->ID );
		self::row_start( $package_id ? MHBA_Auction_Items::PACKAGE : '', __( 'Package', 'mhba-auction-tracker' ) );
		if ( $package_id ) {
			self::package_dropdown( $post->ID, $package_id );
		} else {
			echo '<em>' . esc_html__( 'A Package of one is made when the Item is saved.', 'mhba-auction-tracker' ) . '</em>';
		}
		echo '</td></tr>';

		self::row_start( self::EVENT_FIELD, __( 'Event', 'mhba-auction-tracker' ) );
		$event_id = MHBA_Auction_Items::event_id( $post->ID );
		$events   = get_terms(
			array(
				'taxonomy'   => MHBA_Auction_Events::TAXONOMY,
				'hide_empty' => false,
			)
		);
		echo '<select id="' . esc_attr( self::EVENT_FIELD ) . '" name="' . esc_attr( self::EVENT_FIELD ) . '">';
		echo '<option value="">' . esc_html__( '— Current Event —', 'mhba-auction-tracker' ) . '</option>';
		foreach ( is_array( $events ) ? $events : array() as $event ) {
			echo '<option value="' . esc_attr( (string) $event->term_id ) . '"' . selected( $event_id, $event->term_id, false ) . '>' . esc_html( $event->name ) . '</option>';
		}
		echo '</select></td></tr>';

		$key = MHBA_Auction_Items::DONOR;
		self::row_start( $key, $fields[ $key ]['label'] );
		$donors = get_posts(
			array(
				'post_type'              => MHBA_Auction_Donors::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'posts_per_page'         => -1,
				// Only ID and title are used: skip the meta and term queries.
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		echo '<select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">';
		// No Donor is allowed: the Item gets the Anonymous Donor once saved.
		echo '<option value="">' . esc_html__( '— Anonymous —', 'mhba-auction-tracker' ) . '</option>';
		foreach ( $donors as $donor ) {
			echo '<option value="' . esc_attr( (string) $donor->ID ) . '"' . selected( (int) $value( $key ), $donor->ID, false ) . '>' . esc_html( $donor->post_title ) . '</option>';
		}
		echo '</select> <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . MHBA_Auction_Donors::POST_TYPE ) ) . '">' . esc_html__( 'Add a Donor', 'mhba-auction-tracker' ) . '</a></td></tr>';

		$key = MHBA_Auction_Items::QUANTITY;
		self::row_start( $key, $fields[ $key ]['label'] );
		echo '<input class="small-text" type="number" min="1" step="1" required id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value( $key ) ) . '" /></td></tr>';

		$key = MHBA_Auction_Items::ESTIMATED_VALUE;
		self::row_start( $key, __( 'Estimated value ($, whole quantity)', 'mhba-auction-tracker' ) );
		echo '<input class="regular-text" type="number" min="0" step="0.01" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value( $key ) ) . '" /></td></tr>';

		$key = MHBA_Auction_Items::STATUS;
		self::row_start( '', $fields[ $key ]['label'] );
		foreach ( MHBA_Auction_Items::statuses() as $status => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( $key ) . '" value="' . esc_attr( $status ) . '"' . checked( $value( $key ), $status, false ) . ' /> ' . esc_html( $label ) . '</label><br />';
		}
		echo '</td></tr>';

		$key = MHBA_Auction_Items::LOCATION;
		self::row_start( $key, __( 'Where it is now', 'mhba-auction-tracker' ) );
		echo '<input class="regular-text" type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value( $key ) ) . '" /></td></tr>';

		echo '</tbody></table>';
	}

	/**
	 * Choose the Item's Package: its own, another in its Event, or a new
	 * Package of its own (0). Packages in other Events aren't offered.
	 */
	private static function package_dropdown( int $item_id, int $package_id ): void {
		$event_id = MHBA_Auction_Items::event_id( $item_id );
		$packages = ! $event_id ? array( $package_id ) : get_posts(
			array(
				'post_type'              => MHBA_Auction_Packages::POST_TYPE,
				'post_status'            => MHBA_Auction_Packages::OPEN_STATUSES,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one Event's Packages.
					array(
						'taxonomy' => MHBA_Auction_Events::TAXONOMY,
						'terms'    => $event_id,
					),
				),
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		// One query for the titles and one for the numbers, not one per Package.
		_prime_post_caches( $packages, false, true );
		$key = MHBA_Auction_Items::PACKAGE;
		echo '<select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">';
		foreach ( $packages as $id ) {
			$label = MHBA_Auction_Packages::label( (int) $id );
			$text  = ( $label ? $label . ' · ' : '' ) . get_post_field( 'post_title', (int) $id, 'raw' );
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $package_id, (int) $id, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '<option value="0">' . esc_html__( '— A new Package of its own —', 'mhba-auction-tracker' ) . '</option>';
		echo '</select> <a href="' . esc_url( (string) get_edit_post_link( $package_id ) ) . '">' . esc_html__( 'Edit this Package', 'mhba-auction-tracker' ) . '</a>';
		echo '<p class="description">' . esc_html__( 'Choose another Package in this Event to sell the Items together.', 'mhba-auction-tracker' ) . '</p>';
	}

	private static function row_start( string $field_id, string $label ): void {
		echo '<tr><th scope="row">';
		echo $field_id ? '<label for="' . esc_attr( $field_id ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label );
		echo '</th><td>';
	}

	/**
	 * Save the Item details box. Runs only for a real submit of the edit
	 * form (nonce present and valid) by someone allowed to edit this Item.
	 * Invalid details aren't saved (the previous value is kept) and a notice
	 * says which. The Item number isn't a form field and is never read here.
	 *
	 * @param int     $post_id The Item.
	 * @param WP_Post $post    The Item.
	 */
	public static function save( $post_id, $post ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| wp_is_post_revision( $post )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			return;
		}

		$fields  = MHBA_Auction_Items::fields();
		$event   = MHBA_Auction_Events::TAXONOMY;
		$package = MHBA_Auction_Items::PACKAGE;
		$details = array();
		if ( isset( $_POST['post_title'] ) ) {
			// Already saved, or kept if blank (keep_description_if_blank): checked here so the notice names it.
			$details[ MHBA_Auction_Items::DESCRIPTION ] = (string) wp_unslash( $_POST['post_title'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		foreach ( array_keys( $fields ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$details[ $key ] = trim( (string) wp_unslash( $_POST[ $key ] ) ); // Checked by Item intake, then sanitised by the field's own sanitiser.
			}
		}
		// Empty means the Current Event (set once the save is done), or the Event the Item is already in.
		$event_id = isset( $_POST[ self::EVENT_FIELD ] ) ? absint( $_POST[ self::EVENT_FIELD ] ) : 0;
		if ( $event_id ) {
			$details[ $event ] = $event_id;
		}
		if ( isset( $_POST[ $package ] ) ) {
			$details[ $package ] = trim( (string) wp_unslash( $_POST[ $package ] ) ); // Checked by Item intake, then absint.
		}

		$problems      = MHBA_Auction_Item_Intake::problems( $details, (int) $post_id );
		self::$invalid = array_keys( $problems );
		$details       = array_diff_key( $details, $problems );

		foreach ( array_intersect_key( $details, $fields ) as $key => $raw ) {
			update_post_meta( $post_id, $key, call_user_func( $fields[ $key ]['sanitize'], $raw ) );
		}
		if ( isset( $details[ $event ] ) ) {
			wp_set_object_terms( $post_id, $event_id, $event );
		}
		if ( isset( $details[ $package ] ) ) {
			update_post_meta( $post_id, $package, absint( $details[ $package ] ) );
		}

		self::$not_added = 'auto-draft' === $post->post_status;

		if ( self::$invalid ) {
			add_filter( 'redirect_post_location', array( __CLASS__, 'flag_invalid_details' ) );
		}
	}

	/**
	 * When Item intake refuses the description, keep the one the Item has:
	 * core saves the title with the post, before save() runs. An Item still
	 * being added has none to keep, so it stays core's auto-draft (no Item
	 * number, not in any list) and its form comes back to be finished.
	 *
	 * @param array<string, mixed> $data                Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr             Slashed, sanitised post data.
	 * @param array<string, mixed> $unsanitized_postarr Slashed post data as submitted.
	 * @return array<string, mixed>
	 */
	public static function keep_description_if_blank( $data, $postarr, $unsanitized_postarr ): array {
		$item_id = (int) ( $postarr['ID'] ?? 0 );
		if ( MHBA_Auction_Items::POST_TYPE !== ( $data['post_type'] ?? '' ) || ! $item_id || ! isset( $unsanitized_postarr['post_title'] ) ) {
			return $data;
		}
		$description = (string) wp_unslash( $unsanitized_postarr['post_title'] );
		$item        = get_post( $item_id );
		if ( ! $item || ! MHBA_Auction_Item_Intake::problems( array( MHBA_Auction_Items::DESCRIPTION => $description ), $item_id ) ) {
			return $data;
		}
		$data['post_title'] = wp_slash( $item->post_title );
		if ( 'auto-draft' === $item->post_status ) {
			$data['post_status'] = 'auto-draft';
		}
		return $data;
	}

	public static function flag_invalid_details( string $location ): string {
		if ( self::$not_added ) {
			$location = remove_query_arg( 'message', $location ); // Core's "Item saved."
		}
		return add_query_arg( self::INVALID_ARG, implode( ',', self::$invalid ), $location );
	}

	public static function invalid_details_notice(): void {
		// A display-only flag set by our own redirect: nothing is changed, so no nonce.
		$flag   = isset( $_GET[ self::INVALID_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::INVALID_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$screen = get_current_screen();
		if ( ! $screen || MHBA_Auction_Items::POST_TYPE !== $screen->post_type || '' === $flag ) {
			return;
		}
		// Only known field keys are used, and only their labels are printed.
		$fields                                  = array( MHBA_Auction_Items::DESCRIPTION => array( 'label' => __( 'Description', 'mhba-auction-tracker' ) ) ) + MHBA_Auction_Items::fields();
		$fields[ MHBA_Auction_Items::PACKAGE ]   = array( 'label' => __( 'Package', 'mhba-auction-tracker' ) );
		$fields[ MHBA_Auction_Events::TAXONOMY ] = array( 'label' => __( 'Event', 'mhba-auction-tracker' ) );
		$keys                                    = explode( ',', $flag );
		$labels                                  = array();
		foreach ( $keys as $key ) {
			if ( isset( $fields[ $key ] ) ) {
				$labels[] = $fields[ $key ]['label'];
			}
		}
		if ( ! $labels ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html(
			sprintf(
				/* translators: %s: comma-separated field names, e.g. "Quantity, Estimated value". */
				__( "These details weren't valid, so they weren't saved: %s. The description can't be blank, quantity must be a whole number of 1 or more, estimated value an amount of 0 or more, and the Package one in the Item's Event. The other details were saved.", 'mhba-auction-tracker' ),
				implode( ', ', $labels )
			)
		) . '</p></div>';
	}

	/**
	 * "Item saved." rather than core's "Post published." (with no View link:
	 * Items have no public page).
	 *
	 * @param array<string, array<int, string>> $messages Messages by post type, indexed by message number.
	 * @return array<string, array<int, string>>
	 */
	public static function updated_messages( $messages ): array {
		$saved   = __( 'Item saved.', 'mhba-auction-tracker' );
		$updated = __( 'Item updated.', 'mhba-auction-tracker' );

		$messages[ MHBA_Auction_Items::POST_TYPE ] = array(
			1  => $updated,
			4  => $updated,
			6  => $saved,
			7  => $saved,
			10 => __( 'Item draft updated.', 'mhba-auction-tracker' ),
		);
		return $messages;
	}

	/**
	 * The Item list's columns.
	 *
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$fields = MHBA_Auction_Items::fields();
		return array(
			'cb'                                => $columns['cb'] ?? '<input type="checkbox" />',
			MHBA_Auction_Items::NUMBER          => __( 'No.', 'mhba-auction-tracker' ),
			'title'                             => __( 'Description', 'mhba-auction-tracker' ),
			MHBA_Auction_Items::DONOR           => $fields[ MHBA_Auction_Items::DONOR ]['label'],
			MHBA_Auction_Items::QUANTITY        => $fields[ MHBA_Auction_Items::QUANTITY ]['label'],
			MHBA_Auction_Items::ESTIMATED_VALUE => $fields[ MHBA_Auction_Items::ESTIMATED_VALUE ]['label'],
			MHBA_Auction_Items::STATUS          => __( 'Status', 'mhba-auction-tracker' ),
			MHBA_Auction_Events::TAXONOMY       => __( 'Event', 'mhba-auction-tracker' ),
		);
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id The row's Item.
	 */
	public static function render_column( $column, $post_id ): void {
		$value = static fn ( string $key ): string => (string) get_post_meta( $post_id, $key, true );
		switch ( $column ) {
			case MHBA_Auction_Items::NUMBER:
				echo $value( $column ) ? esc_html( $value( $column ) ) : '—';
				return;
			case MHBA_Auction_Items::DONOR:
				$donor = get_post( (int) $value( $column ) );
				if ( $donor && MHBA_Auction_Donors::POST_TYPE === $donor->post_type ) {
					echo '<a href="' . esc_url( (string) get_edit_post_link( $donor ) ) . '">' . esc_html( $donor->post_title ) . '</a>';
				}
				return;
			case MHBA_Auction_Items::QUANTITY:
				echo esc_html( $value( $column ) );
				return;
			case MHBA_Auction_Items::ESTIMATED_VALUE:
				echo esc_html( '$' . number_format( (float) $value( $column ), 2 ) );
				return;
			case MHBA_Auction_Items::STATUS:
				echo esc_html( MHBA_Auction_Items::statuses()[ $value( $column ) ] ?? '' );
				return;
			case MHBA_Auction_Events::TAXONOMY:
				$event = get_term( MHBA_Auction_Items::event_id( (int) $post_id ), MHBA_Auction_Events::TAXONOMY );
				echo $event instanceof WP_Term ? esc_html( $event->name ) : '';
				return;
		}
	}

	/**
	 * An Event dropdown above the Item list.
	 *
	 * @param string $post_type The list's post type.
	 */
	public static function event_filter( $post_type ): void {
		if ( MHBA_Auction_Items::POST_TYPE === $post_type ) {
			MHBA_Auction_Admin::event_dropdown();
		}
	}
}
