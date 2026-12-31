<?php
/**
 * Package screens in wp-admin: the classic edit screen (a Package has a
 * title a manager can edit, and read-only details) and the Package list.
 * Packages come from their Items, so there's no Add Package screen.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Packages_Admin {

	/** List column: the Package's Items. */
	const ITEMS_COLUMN = 'mhba_auction_items';

	/** List column: the Items' estimated values added up. */
	const TOTAL_COLUMN = 'mhba_auction_total_value';

	/** List column: whether the Package can be sold in parts. */
	const SOLD_IN_PARTS_COLUMN = 'mhba_auction_sold_in_parts';

	/** Redirect flag: the title sent was blank, so the old one was kept. */
	const BLANK_TITLE_ARG = 'mhba_auction_blank_title';

	public static function init(): void {
		$type = MHBA_Auction_Packages::POST_TYPE;
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_classic_editor' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_action( 'add_meta_boxes_' . $type, array( __CLASS__, 'add_meta_boxes' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_title_if_blank' ), 20, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'blank_title_notice' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'event_filter' ) );
	}

	/**
	 * Packages are a form, not page content: the classic edit screen.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        The post type being edited.
	 */
	public static function use_classic_editor( $use_block_editor, $post_type ): bool {
		return MHBA_Auction_Packages::POST_TYPE === $post_type ? false : (bool) $use_block_editor;
	}

	/**
	 * @param string  $placeholder The title field's placeholder.
	 * @param WP_Post $post        The post being edited.
	 */
	public static function title_placeholder( $placeholder, $post ): string {
		return MHBA_Auction_Packages::POST_TYPE === $post->post_type ? __( 'Package title', 'mhba-auction-tracker' ) : (string) $placeholder;
	}

	/**
	 * When the title sent is refused, keep the one the Package has: core
	 * saves whatever the edit screen or Quick Edit sends. REST refuses the
	 * whole request before it gets here.
	 *
	 * @param array<string, mixed> $data                Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr             Slashed, sanitised post data.
	 * @param array<string, mixed> $unsanitized_postarr Slashed post data as submitted.
	 * @return array<string, mixed>
	 */
	public static function keep_title_if_blank( $data, $postarr, $unsanitized_postarr ): array {
		$package_id = (int) ( $postarr['ID'] ?? 0 );
		if ( MHBA_Auction_Packages::POST_TYPE !== ( $data['post_type'] ?? '' ) || ! $package_id || ! isset( $unsanitized_postarr['post_title'] ) ) {
			return $data;
		}
		$package = get_post( $package_id );
		if ( ! $package || null === MHBA_Auction_Packages::invalid_title( wp_unslash( $unsanitized_postarr['post_title'] ) ) ) {
			return $data;
		}
		$data['post_title'] = wp_slash( $package->post_title );
		add_filter( 'redirect_post_location', array( __CLASS__, 'flag_blank_title' ) );
		return $data;
	}

	public static function flag_blank_title( string $location ): string {
		return add_query_arg( self::BLANK_TITLE_ARG, 1, $location );
	}

	public static function blank_title_notice(): void {
		$screen = get_current_screen();
		// A display-only flag set by our own redirect: nothing is changed, so no nonce.
		if ( ! $screen || MHBA_Auction_Packages::POST_TYPE !== $screen->post_type || ! isset( $_GET[ self::BLANK_TITLE_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html( (string) MHBA_Auction_Packages::invalid_title( '' ) ) . ' ' . esc_html__( 'The old title was kept.', 'mhba-auction-tracker' ) . '</p></div>';
	}

	public static function add_meta_boxes(): void {
		remove_meta_box( 'postcustom', MHBA_Auction_Packages::POST_TYPE, 'normal' );
		add_meta_box(
			'mhba_auction_package_details',
			__( 'Package details', 'mhba-auction-tracker' ),
			array( __CLASS__, 'render_meta_box' ),
			MHBA_Auction_Packages::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Number, Event and Items, all read-only: the system sets them, and a
	 * Package's Event follows its Items.
	 *
	 * @param WP_Post $post The Package.
	 */
	public static function render_meta_box( $post ): void {
		$label = MHBA_Auction_Packages::label( $post->ID );
		$event = get_term( MHBA_Auction_Items::event_id( $post->ID ), MHBA_Auction_Events::TAXONOMY );
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Package number', 'mhba-auction-tracker' ) . '</th><td>';
		echo $label ? '<strong>' . esc_html( $label ) . '</strong>' : esc_html__( 'Assigned when its Item is in an Event.', 'mhba-auction-tracker' );
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Event', 'mhba-auction-tracker' ) . '</th><td>';
		echo $event instanceof WP_Term ? esc_html( $event->name ) : esc_html__( 'None yet', 'mhba-auction-tracker' );
		echo '<p class="description">' . esc_html__( "A Package is in its Items' Event. To group Items, choose the Package on each Item.", 'mhba-auction-tracker' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Items', 'mhba-auction-tracker' ) . '</th><td>';
		self::render_items( $post->ID );
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Total estimated value', 'mhba-auction-tracker' ) . '</th><td>';
		echo esc_html( self::total_text( $post->ID ) );
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Sold in parts', 'mhba-auction-tracker' ) . '</th><td>';
		echo esc_html( self::sold_in_parts_text( $post->ID ) );
		echo '<p class="description">' . esc_html__( 'Only a Package of one Item with a quantity above 1 can be sold in parts.', 'mhba-auction-tracker' ) . '</p>';
		echo '</td></tr>';

		echo '</tbody></table>';
	}

	/**
	 * "Package saved." rather than core's "Post published." (with no View
	 * link: Packages have no public page).
	 *
	 * @param array<string, array<int, string>> $messages Messages by post type, indexed by message number.
	 * @return array<string, array<int, string>>
	 */
	public static function updated_messages( $messages ): array {
		$updated = __( 'Package updated.', 'mhba-auction-tracker' );

		$messages[ MHBA_Auction_Packages::POST_TYPE ] = array(
			1  => $updated,
			4  => $updated,
			6  => __( 'Package saved.', 'mhba-auction-tracker' ),
			7  => __( 'Package saved.', 'mhba-auction-tracker' ),
			10 => __( 'Package draft updated.', 'mhba-auction-tracker' ),
		);
		return $messages;
	}

	/**
	 * The Package list's columns.
	 *
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		return array(
			'cb'                          => $columns['cb'] ?? '<input type="checkbox" />',
			MHBA_Auction_Packages::NUMBER => __( 'No.', 'mhba-auction-tracker' ),
			'title'                       => __( 'Title', 'mhba-auction-tracker' ),
			self::ITEMS_COLUMN            => __( 'Items', 'mhba-auction-tracker' ),
			self::TOTAL_COLUMN            => __( 'Total estimated value', 'mhba-auction-tracker' ),
			self::SOLD_IN_PARTS_COLUMN    => __( 'Sold in parts', 'mhba-auction-tracker' ),
			MHBA_Auction_Events::TAXONOMY => __( 'Event', 'mhba-auction-tracker' ),
		);
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id The row's Package.
	 */
	public static function render_column( $column, $post_id ): void {
		switch ( $column ) {
			case MHBA_Auction_Packages::NUMBER:
				$label = MHBA_Auction_Packages::label( (int) $post_id );
				echo $label ? esc_html( $label ) : '—';
				return;
			case self::ITEMS_COLUMN:
				self::render_items( (int) $post_id );
				return;
			case self::TOTAL_COLUMN:
				echo esc_html( self::total_text( (int) $post_id ) );
				return;
			case self::SOLD_IN_PARTS_COLUMN:
				echo esc_html( self::sold_in_parts_text( (int) $post_id ) );
				return;
			case MHBA_Auction_Events::TAXONOMY:
				$event = get_term( MHBA_Auction_Items::event_id( (int) $post_id ), MHBA_Auction_Events::TAXONOMY );
				echo $event instanceof WP_Term ? esc_html( $event->name ) : '';
				return;
		}
	}

	private static function total_text( int $package_id ): string {
		return '$' . number_format( MHBA_Auction_Packages::total_estimated_value( $package_id ), 2 );
	}

	private static function sold_in_parts_text( int $package_id ): string {
		return MHBA_Auction_Packages::sells_in_parts( $package_id ) ? __( 'Yes', 'mhba-auction-tracker' ) : __( 'No', 'mhba-auction-tracker' );
	}

	/**
	 * The Package's Items, each as "number · description" linking to it.
	 */
	private static function render_items( int $package_id ): void {
		$items = MHBA_Auction_Packages::items( $package_id );
		// One query for the Items' titles and one for their numbers, not one per Item.
		_prime_post_caches( $items, false, false );
		update_meta_cache( 'post', $items );
		$lines = array();
		foreach ( $items as $item_id ) {
			$number  = (int) get_post_meta( $item_id, MHBA_Auction_Items::NUMBER, true );
			$text    = ( $number ? $number . ' · ' : '' ) . get_post_field( 'post_title', $item_id, 'raw' );
			$lines[] = '<a href="' . esc_url( (string) get_edit_post_link( $item_id ) ) . '">' . esc_html( $text ) . '</a>';
		}
		echo implode( '<br>', $lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line is escaped above.
	}

	/**
	 * @param string $post_type The list's post type.
	 */
	public static function event_filter( $post_type ): void {
		if ( MHBA_Auction_Packages::POST_TYPE === $post_type ) {
			MHBA_Auction_Admin::event_dropdown();
		}
	}
}
