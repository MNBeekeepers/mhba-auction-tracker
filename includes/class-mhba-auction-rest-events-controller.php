<?php
/**
 * REST controller for Events.
 *
 * Core lets anyone, logged out included, list the terms of any taxonomy shown
 * in REST. Events are non-public, so reading them needs the same capability
 * as writing them.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_REST_Events_Controller extends WP_REST_Terms_Controller {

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
	 * Core's duplicate-name error talks about terms and taxonomies; managers
	 * adding an Event on the website see this message, so it says "Event".
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$response = parent::create_item( $request );
		if ( is_wp_error( $response ) && 'term_exists' === $response->get_error_code() ) {
			return new WP_Error(
				'term_exists',
				__( 'There is already an Event with that name.', 'mhba-auction-tracker' ),
				$response->get_error_data()
			);
		}
		return $response;
	}

	/**
	 * A WP_Error if the current user can't read Events, otherwise null.
	 */
	private function check_can_read(): ?WP_Error {
		if ( current_user_can( MHBA_Auction_Capabilities::MANAGE ) ) {
			return null;
		}
		return new WP_Error(
			'rest_forbidden_context',
			__( 'Sorry, you are not allowed to view Events.', 'mhba-auction-tracker' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
