<?php
/**
 * REST controller for the auction's taxonomies.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * The core terms controller lets anyone list the terms of any taxonomy shown
 * in REST. Reading auction terms also requires `mhba_auction_manage`, the
 * same as writing them.
 */
class MHBA_Auction_REST_Terms_Controller extends WP_REST_Terms_Controller {

	public const REST_NAMESPACE = MHBA_Auction_REST_Posts_Controller::REST_NAMESPACE;

	/**
	 * Listing requires the manage capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$allowed = MHBA_Auction_REST_Posts_Controller::check_manage();
		return true === $allowed ? parent::get_items_permissions_check( $request ) : $allowed;
	}

	/**
	 * Reading one term requires the manage capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$allowed = MHBA_Auction_REST_Posts_Controller::check_manage();
		return true === $allowed ? parent::get_item_permissions_check( $request ) : $allowed;
	}
}
