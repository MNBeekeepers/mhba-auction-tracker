<?php
/**
 * The Donor screens in wp-admin: WordPress's own list (edit.php) and edit
 * screen (post.php), with a Contact details box and contact columns.
 *
 * Donors use the classic edit screen rather than the block editor: a Donor is
 * a form record, not page content, and the classic screen shows plain fields
 * simply. The REST route (MHBA_Auction_REST_Donors_Controller) is unaffected.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Donors_Admin {

	const NONCE_ACTION = 'mhba_auction_save_donor';
	const NONCE_FIELD  = 'mhba_auction_donor_nonce';

	/** Query arg flagging an email that wasn't saved. */
	const INVALID_EMAIL_ARG = 'mhba_auction_invalid_email';

	public static function init(): void {
		$type = MHBA_Auction_Donors::POST_TYPE;
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_classic_editor' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'name_placeholder' ), 10, 2 );
		add_action( 'add_meta_boxes_' . $type, array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . $type, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'invalid_email_notice' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
	}

	/**
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        The post type.
	 */
	public static function use_classic_editor( $use_block_editor, $post_type ): bool {
		return MHBA_Auction_Donors::POST_TYPE === $post_type ? false : (bool) $use_block_editor;
	}

	/**
	 * @param string  $placeholder The title field's placeholder.
	 * @param WP_Post $post        The post being edited.
	 */
	public static function name_placeholder( $placeholder, $post ): string {
		if ( $post instanceof WP_Post && MHBA_Auction_Donors::POST_TYPE === $post->post_type ) {
			return __( 'Donor name', 'mhba-auction-tracker' );
		}
		return (string) $placeholder;
	}

	/**
	 * Add the Contact details box. Core's Custom Fields box would show the
	 * same meta raw, so it's removed.
	 */
	public static function add_meta_boxes(): void {
		remove_meta_box( 'postcustom', MHBA_Auction_Donors::POST_TYPE, 'normal' );
		add_meta_box(
			'mhba_auction_donor_contact',
			__( 'Contact details', 'mhba-auction-tracker' ),
			array( __CLASS__, 'render_meta_box' ),
			MHBA_Auction_Donors::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Each contact detail's label and input type.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function form_fields(): array {
		return array(
			MHBA_Auction_Donors::ORGANISATION   => array( __( 'Organisation', 'mhba-auction-tracker' ), 'text' ),
			MHBA_Auction_Donors::CONTACT_PERSON => array( __( 'Contact person', 'mhba-auction-tracker' ), 'text' ),
			MHBA_Auction_Donors::EMAIL          => array( __( 'Email', 'mhba-auction-tracker' ), 'email' ),
			MHBA_Auction_Donors::PHONE          => array( __( 'Phone', 'mhba-auction-tracker' ), 'tel' ),
			MHBA_Auction_Donors::ADDRESS        => array( __( 'Address', 'mhba-auction-tracker' ), 'textarea' ),
			MHBA_Auction_Donors::NOTES          => array( __( 'Notes', 'mhba-auction-tracker' ), 'textarea' ),
		);
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( self::form_fields() as $key => list( $label, $type ) ) {
			$value = (string) get_post_meta( $post->ID, $key, true );
			echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'textarea' === $type ) {
				echo '<textarea class="large-text" rows="3" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">' . esc_textarea( $value ) . '</textarea>';
			} else {
				echo '<input class="regular-text" type="' . esc_attr( $type ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" />';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Save the Contact details box. Runs only for a real submit of the edit
	 * form (nonce present and valid) by someone allowed to edit this Donor.
	 * An invalid email is not saved: the previous one is kept and a notice
	 * says so.
	 *
	 * @param int     $post_id The Donor.
	 * @param WP_Post $post    The Donor.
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

		foreach ( MHBA_Auction_Donors::fields() as $key => $sanitize ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$raw = trim( (string) wp_unslash( $_POST[ $key ] ) ); // Sanitised below by the field's own sanitiser.
			if ( MHBA_Auction_Donors::EMAIL === $key && ! MHBA_Auction_Donors::is_valid_email( $raw ) ) {
				add_filter( 'redirect_post_location', array( __CLASS__, 'flag_invalid_email' ) );
				continue;
			}
			update_post_meta( $post_id, $key, call_user_func( $sanitize, $raw ) );
		}
	}

	/**
	 * "Donor saved." rather than core's "Post published." (with no View link:
	 * Donors have no public page).
	 *
	 * @param array<string, array<int, string>> $messages Messages by post type, indexed by message number.
	 * @return array<string, array<int, string>>
	 */
	public static function updated_messages( $messages ): array {
		$saved   = __( 'Donor saved.', 'mhba-auction-tracker' );
		$updated = __( 'Donor updated.', 'mhba-auction-tracker' );

		$messages[ MHBA_Auction_Donors::POST_TYPE ] = array(
			1  => $updated,
			4  => $updated,
			6  => $saved,
			7  => $saved,
			10 => __( 'Donor draft updated.', 'mhba-auction-tracker' ),
		);
		return $messages;
	}

	public static function flag_invalid_email( string $location ): string {
		return add_query_arg( self::INVALID_EMAIL_ARG, 1, $location );
	}

	public static function invalid_email_notice(): void {
		$screen = get_current_screen();
		// Only a flag in the URL; nothing from it is printed.
		if ( ! $screen || MHBA_Auction_Donors::POST_TYPE !== $screen->post_type || empty( $_GET[ self::INVALID_EMAIL_ARG ] ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( "That email address isn't valid, so it wasn't saved. The other details were saved.", 'mhba-auction-tracker' ) . '</p></div>';
	}

	/**
	 * The Donor list's columns: name, then the key contact details.
	 *
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		return array(
			'cb'                                => $columns['cb'] ?? '<input type="checkbox" />',
			'title'                             => __( 'Name', 'mhba-auction-tracker' ),
			MHBA_Auction_Donors::ORGANISATION   => __( 'Organisation', 'mhba-auction-tracker' ),
			MHBA_Auction_Donors::CONTACT_PERSON => __( 'Contact person', 'mhba-auction-tracker' ),
			MHBA_Auction_Donors::EMAIL          => __( 'Email', 'mhba-auction-tracker' ),
			MHBA_Auction_Donors::PHONE          => __( 'Phone', 'mhba-auction-tracker' ),
		);
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id The row's Donor.
	 */
	public static function render_column( $column, $post_id ): void {
		if ( ! array_key_exists( $column, MHBA_Auction_Donors::fields() ) ) {
			return;
		}
		$value = (string) get_post_meta( $post_id, $column, true );
		if ( MHBA_Auction_Donors::EMAIL === $column && '' !== $value ) {
			echo '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( $value ) . '</a>';
			return;
		}
		echo esc_html( $value );
	}
}
