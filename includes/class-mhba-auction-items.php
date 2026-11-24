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

	const DONOR           = 'mhba_auction_donor';
	const QUANTITY        = 'mhba_auction_quantity';
	const ESTIMATED_VALUE = 'mhba_auction_estimated_value';
	const STATUS          = 'mhba_auction_status';
	const LOCATION        = 'mhba_auction_location';

	const PLEDGED  = 'pledged';
	const RECEIVED = 'received';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * The Item's details (post meta), with their REST schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		return array(
			self::DONOR           => array(
				'label'   => __( 'Donor', 'mhba-auction-tracker' ),
				'type'    => 'integer',
				'default' => 0,
			),
			self::QUANTITY        => array(
				'label'   => __( 'Quantity', 'mhba-auction-tracker' ),
				'type'    => 'integer',
				'default' => 1,
			),
			self::ESTIMATED_VALUE => array(
				'label'   => __( 'Estimated value', 'mhba-auction-tracker' ),
				'type'    => 'number',
				'default' => 0,
			),
			self::STATUS          => array(
				'label'   => __( 'Pledged or Received', 'mhba-auction-tracker' ),
				'type'    => 'string',
				'default' => self::PLEDGED,
			),
			self::LOCATION        => array(
				'label'   => __( 'Location', 'mhba-auction-tracker' ),
				'type'    => 'string',
				'default' => '',
			),
		);
	}

	public static function register(): void {
		$manage = MHBA_Auction_Capabilities::MANAGE;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'          => __( 'Items', 'mhba-auction-tracker' ),
					'singular_name' => __( 'Item', 'mhba-auction-tracker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_rest'          => true,
				'rest_controller_class' => 'MHBA_Auction_REST_Donors_Controller',
				'supports'              => array( 'title', 'custom-fields' ),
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
					'type'          => $field['type'],
					'single'        => true,
					'default'       => $field['default'],
					'auth_callback' => static fn () => current_user_can( $manage ),
					'show_in_rest'  => true,
				)
			);
		}
	}
}
