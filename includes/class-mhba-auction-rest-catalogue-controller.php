<?php
/**
 * REST controller for the catalogue post types (Donors, Items and Packages).
 *
 * Core lets anyone, logged out included, read published posts of any post
 * type shown in REST. Donor details are contact PII and the catalogue is
 * the committee's working data, so reading them needs the same capability
 * as writing them.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_REST_Catalogue_Controller extends WP_REST_Posts_Controller {

	/**
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return $this->check_can_read() ?? parent::get_items_permissions_check( $request );
	}

	/**
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return $this->check_can_read() ?? parent::get_item_permissions_check( $request );
	}

	/**
	 * A WP_Error if the current user can't read Donors, otherwise null.
	 */
	private function check_can_read(): ?WP_Error {
		if ( current_user_can( MHBA_Auction_Capabilities::MANAGE ) ) {
			return null;
		}
		return new WP_Error(
			'rest_forbidden_context',
			sprintf(
				/* translators: %s: the post type's plural name, e.g. "Donors". */
				__( 'Sorry, you are not allowed to view %s.', 'mhba-auction-tracker' ),
				get_post_type_object( $this->post_type )->labels->name
			),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
