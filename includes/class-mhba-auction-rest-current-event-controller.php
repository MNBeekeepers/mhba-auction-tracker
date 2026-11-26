<?php
/**
 * REST route for the Current Event: GET /mhba-auction/v1/current-event to
 * read it, POST { id } to choose another Event.
 *
 * The setting is a plain option, and core's /wp/v2/settings route needs
 * manage_options, so the plugin gives it a route of its own with the auction
 * capabilities.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_REST_Current_Event_Controller {

	const NAMESPACE = 'mhba-auction/v1';

	const ROUTE = '/current-event';

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get' ),
					'permission_callback' => array( self::class, 'can_read' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, 'update' ),
					'permission_callback' => array( self::class, 'can_change' ),
					'args'                => array(
						'id' => array(
							'description'       => __( 'The term ID of the Event to make current.', 'mhba-auction-tracker' ),
							'type'              => 'integer',
							'required'          => true,
							'validate_callback' => array( self::class, 'validate_event_id' ),
						),
					),
				),
			)
		);
	}

	/**
	 * The id must be a whole number naming an existing Event. A WP_Error here
	 * becomes a 400 rest_invalid_param.
	 *
	 * @param mixed           $value   The submitted id.
	 * @param WP_REST_Request $request The request.
	 * @param string          $param   The parameter name.
	 * @return true|WP_Error
	 */
	public static function validate_event_id( $value, WP_REST_Request $request, string $param ) {
		$valid = rest_validate_request_arg( $value, $request, $param );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( ! MHBA_Auction_Events::is_event( (int) $value ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Please choose one of the Events.', 'mhba-auction-tracker' ),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	public static function can_change(): bool {
		return current_user_can( MHBA_Auction_Capabilities::MANAGE );
	}

	/**
	 * @param WP_REST_Request $request The request, with the Event's id.
	 */
	public static function update( WP_REST_Request $request ): WP_REST_Response {
		update_option( MHBA_Auction_Events::CURRENT_OPTION, (int) $request['id'] );
		return rest_ensure_response( self::current_event_data() );
	}

	/**
	 * Anyone with an auction role: event-night screens show the Current Event too.
	 */
	public static function can_read(): bool {
		return current_user_can( MHBA_Auction_Capabilities::MANAGE )
			|| current_user_can( MHBA_Auction_Capabilities::RUN_EVENT );
	}

	public static function get(): WP_REST_Response {
		return rest_ensure_response( self::current_event_data() );
	}

	/**
	 * The Current Event as the route returns it; id 0 and no name if there is none.
	 *
	 * @return array{id: int, name: string}
	 */
	private static function current_event_data(): array {
		$event = MHBA_Auction_Events::current();
		return array(
			'id'   => $event ? $event->term_id : 0,
			'name' => $event ? MHBA_Auction_Events::plain_name( $event ) : '',
		);
	}
}
