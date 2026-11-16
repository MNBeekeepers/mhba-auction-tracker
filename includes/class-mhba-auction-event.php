<?php
/**
 * Events: one taxonomy term per banquet year.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Event taxonomy and the "current Event" setting.
 *
 * Event is a taxonomy (ADR-0001) so Items and Packages can be filtered by
 * year with ordinary WordPress queries. Post types that belong to an Event
 * call register_taxonomy_for_object_type( MHBA_Auction_Event::TAXONOMY, ... )
 * and are put in the current Event whenever they are saved without one.
 */
final class MHBA_Auction_Event {

	public const TAXONOMY = 'mhba_auction_event';

	/** Option holding the current Event's term ID (0 = none). */
	public const CURRENT_OPTION = 'mhba_auction_current_event';

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'save_post', array( self::class, 'assign_current_if_missing' ), 10, 2 );
		add_action( 'created_' . self::TAXONOMY, array( self::class, 'make_first_event_current' ) );
	}

	/**
	 * Register the taxonomy. Not attached to any post type here: Donors carry
	 * over between Events, and Items/Packages attach themselves.
	 */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			array(),
			array(
				'labels'                => array(
					'name'          => __( 'Events', 'mhba-auction-tracker' ),
					'singular_name' => __( 'Event', 'mhba-auction-tracker' ),
					'search_items'  => __( 'Search Events', 'mhba-auction-tracker' ),
					'all_items'     => __( 'All Events', 'mhba-auction-tracker' ),
					'edit_item'     => __( 'Edit Event', 'mhba-auction-tracker' ),
					'view_item'     => __( 'View Event', 'mhba-auction-tracker' ),
					'update_item'   => __( 'Update Event', 'mhba-auction-tracker' ),
					'add_new_item'  => __( 'Add Event', 'mhba-auction-tracker' ),
					'new_item_name' => __( 'New Event year', 'mhba-auction-tracker' ),
					'not_found'     => __( 'No Events found.', 'mhba-auction-tracker' ),
					'back_to_items' => __( '&larr; Go to Events', 'mhba-auction-tracker' ),
				),
				'description'           => __( 'One banquet auction, named by year (e.g. 2027).', 'mhba-auction-tracker' ),
				'public'                => false,
				'publicly_queryable'    => false,
				'show_ui'               => true,
				'show_in_menu'          => false, // Listed under the Auction menu instead.
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'show_in_quick_edit'    => true,
				'show_admin_column'     => true,
				'hierarchical'          => false,
				'query_var'             => false,
				'rewrite'               => false,
				'capabilities'          => MHBA_Auction_Roles::taxonomy_caps( MHBA_Auction_Roles::CAP_MANAGE ),
				'show_in_rest'          => true,
				'rest_namespace'        => MHBA_Auction_REST_Terms_Controller::REST_NAMESPACE,
				'rest_base'             => 'events',
				'rest_controller_class' => MHBA_Auction_REST_Terms_Controller::class,
			)
		);
	}

	/**
	 * The current Event, or null when none is set or it has been deleted.
	 */
	public static function get_current(): ?WP_Term {
		$term_id = (int) get_option( self::CURRENT_OPTION, 0 );
		if ( ! $term_id ) {
			return null;
		}

		$term = get_term( $term_id, self::TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Sanitize the current-Event setting: an existing Event's term ID, or 0.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_current( $value ): int {
		$term_id = absint( $value );
		if ( ! $term_id ) {
			return 0;
		}

		$term = get_term( $term_id, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			add_settings_error( self::CURRENT_OPTION, 'invalid_event', __( 'That Event does not exist.', 'mhba-auction-tracker' ) );
			return (int) get_option( self::CURRENT_OPTION, 0 );
		}

		return $term->term_id;
	}

	/**
	 * Put a record into the current Event when it is saved without one.
	 * Only applies to post types the Event taxonomy is registered for.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function assign_current_if_missing( $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || ! is_object_in_taxonomy( $post->post_type, self::TAXONOMY ) ) {
			return;
		}

		$current = self::get_current();
		if ( ! $current || has_term( '', self::TAXONOMY, $post ) ) {
			return;
		}

		wp_set_object_terms( $post_id, $current->term_id, self::TAXONOMY );
	}

	/**
	 * Make a new Event current when there is no current Event (e.g. the first
	 * one ever created), so a fresh install doesn't need a trip to Settings.
	 *
	 * @param int $term_id New term ID.
	 */
	public static function make_first_event_current( $term_id ): void {
		if ( ! self::get_current() ) {
			update_option( self::CURRENT_OPTION, (int) $term_id );
		}
	}
}
