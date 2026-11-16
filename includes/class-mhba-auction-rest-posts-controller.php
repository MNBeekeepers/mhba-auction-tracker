<?php
/**
 * REST controller for the auction's custom post types.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * The core posts controller lets anyone read *published* posts of any post
 * type in REST, even a non-public one. Auction records hold member PII, so
 * reading also requires `mhba_auction_manage`. Writes are already covered by
 * the post type's capabilities.
 */
class MHBA_Auction_REST_Posts_Controller extends WP_REST_Posts_Controller {

	/** REST namespace for all auction routes: /wp-json/mhba-auction/v1/... */
	public const REST_NAMESPACE = 'mhba-auction/v1';

	/**
	 * Listing requires the manage capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$allowed = self::check_manage();
		return true === $allowed ? parent::get_items_permissions_check( $request ) : $allowed;
	}

	/**
	 * Reading one record requires the manage capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$allowed = self::check_manage();
		return true === $allowed ? parent::get_item_permissions_check( $request ) : $allowed;
	}

	/**
	 * True if the current user may manage the auction, otherwise a 401/403.
	 *
	 * @return true|WP_Error
	 */
	public static function check_manage() {
		if ( current_user_can( MHBA_Auction_Roles::CAP_MANAGE ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'mhba-auction-tracker' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
