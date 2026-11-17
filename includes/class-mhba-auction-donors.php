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

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'save_name_as_plain_text' ), 10, 3 );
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
	 * Each contact detail's meta key and how it's sanitised.
	 *
	 * @return array<string, callable>
	 */
	public static function fields(): array {
		return array(
			'mhba_auction_organisation'   => 'sanitize_text_field',
			'mhba_auction_contact_person' => 'sanitize_text_field',
			'mhba_auction_email'          => 'sanitize_email',
			'mhba_auction_phone'          => 'sanitize_text_field',
			'mhba_auction_address'        => 'sanitize_textarea_field',
			'mhba_auction_notes'          => 'sanitize_textarea_field',
		);
	}

	public static function register(): void {
		$manage = MHBA_Auction_Capabilities::MANAGE;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Donors', 'mhba-auction-tracker' ),
					'singular_name' => __( 'Donor', 'mhba-auction-tracker' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'custom-fields' ),
				// Every Donor capability is the one manage capability.
				'capabilities' => array(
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
				'map_meta_cap' => true,
			)
		);

		foreach ( self::fields() as $key => $sanitize ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => $sanitize,
					'auth_callback'     => static fn () => current_user_can( $manage ),
					'show_in_rest'      => true,
				)
			);
		}
	}
}
