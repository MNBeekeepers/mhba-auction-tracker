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
	 * Post meta: the Event a record was numbered in. Once set, the record's
	 * Event can't change (its numbers belong to that Event's sequence).
	 */
	public const FIXED_META = '_mhba_auction_event_id';

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'save_post', array( self::class, 'assign_current_if_missing' ), 10, 2 );
		add_action( 'created_' . self::TAXONOMY, array( self::class, 'make_first_event_current' ) );
		add_action( 'set_object_terms', array( self::class, 'keep_fixed_event' ), 10, 4 );
		add_filter( 'map_meta_cap', array( self::class, 'refuse_deleting_used_event' ), 10, 4 );
	}

	/**
	 * An Event that any Item or Package belongs to can't be deleted: its
	 * records' numbers come from it. Applies to the Events screen and REST,
	 * which both check the delete_term capability.
	 *
	 * @param string[] $caps    Primitive capabilities required.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User ID.
	 * @param array    $args    Extra arguments; [0] is the term ID.
	 * @return string[]
	 */
	public static function refuse_deleting_used_event( $caps, $cap, $user_id, $args ) {
		if ( 'delete_term' !== $cap || empty( $args[0] ) ) {
			return $caps;
		}
		$term = get_term( (int) $args[0] );
		if ( $term instanceof WP_Term && self::TAXONOMY === $term->taxonomy && get_objects_in_term( $term->term_id, self::TAXONOMY ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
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
				// One Event per record, chosen from a dropdown. Quick Edit would
				// offer a free-text tag box, which allows several or new Events.
				'show_in_quick_edit'    => false,
				'meta_box_cb'           => array( self::class, 'render_meta_box' ),
				// The dropdown posts term IDs; the default for non-hierarchical
				// taxonomies would read them as names and create Events "12", "13"…
				'meta_box_sanitize_cb'  => 'taxonomy_meta_box_sanitize_cb_checkboxes',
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
	 * The ID of the one Event a record belongs to, or 0 when it has none
	 * (or, wrongly, several).
	 *
	 * @param int|WP_Post $post Post or post ID.
	 */
	public static function get_post_event_id( $post ): int {
		$ids = wp_get_object_terms( get_post( $post )?->ID ?? 0, self::TAXONOMY, array( 'fields' => 'ids' ) );
		return ( is_array( $ids ) && 1 === count( $ids ) ) ? (int) $ids[0] : 0;
	}

	/**
	 * Fix a record in the Event it was numbered in: from now on its Event
	 * can't change. Call after the record's Event term is set.
	 *
	 * @param int $post_id  Post ID.
	 * @param int $event_id Event term ID.
	 */
	public static function fix_event( int $post_id, int $event_id ): void {
		add_post_meta( $post_id, self::FIXED_META, $event_id, true );
	}

	/**
	 * The Event a record was numbered in, or 0 if it isn't numbered yet.
	 *
	 * @param int|WP_Post $post Post or post ID.
	 */
	public static function get_fixed_event_id( $post ): int {
		return (int) get_post_meta( get_post( $post )?->ID ?? 0, self::FIXED_META, true );
	}

	/**
	 * Put a numbered record back in its Event whenever its Event terms are
	 * changed, however that happens (edit screen, REST, Quick Edit, code).
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms being set.
	 * @param array  $tt_ids    Term taxonomy IDs now set.
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function keep_fixed_event( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( self::TAXONOMY !== $taxonomy ) {
			return;
		}
		$fixed = self::get_fixed_event_id( (int) $object_id );
		// If the Event itself was deleted (only possible from code), there is
		// nothing to put back; trying would re-enter this hook forever.
		if ( $fixed && self::get_post_event_id( (int) $object_id ) !== $fixed && get_term( $fixed, self::TAXONOMY ) instanceof WP_Term ) {
			wp_set_object_terms( (int) $object_id, $fixed, self::TAXONOMY ); // Re-enters once, then matches.
		}
	}

	/**
	 * REST check shared by numbered post types: a request may not move a
	 * numbered record to another Event. Hook to rest_pre_insert_{post_type}.
	 *
	 * @param stdClass|WP_Error $prepared Post about to be saved.
	 * @param WP_REST_Request   $request  Request.
	 * @return stdClass|WP_Error
	 */
	public static function refuse_rest_event_change( $prepared, $request ) {
		if ( is_wp_error( $prepared ) || null === $request['events'] || empty( $prepared->ID ) ) {
			return $prepared;
		}
		$fixed = self::get_fixed_event_id( (int) $prepared->ID );
		if ( $fixed && array_map( 'absint', (array) $request['events'] ) !== array( $fixed ) ) {
			return new WP_Error(
				'mhba_auction_event_fixed',
				__( 'The Event can\'t be changed once a number has been assigned.', 'mhba-auction-tracker' ),
				array( 'status' => 400 )
			);
		}
		return $prepared;
	}

	/**
	 * Edit-screen box: a dropdown of Events, defaulting to the current one,
	 * shown read-only once the record is numbered and its Event is fixed.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public static function render_meta_box( $post ): void {
		$selected = self::get_post_event_id( $post );
		if ( ! $selected && self::get_current() ) {
			$selected = self::get_current()->term_id;
		}

		if ( ! wp_count_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) ) ) {
			printf(
				'<p>%s</p>',
				wp_kses(
					sprintf(
						/* translators: %s: URL of the Events screen. */
						__( 'No Events yet. <a href="%s">Add one</a> first.', 'mhba-auction-tracker' ),
						esc_url( admin_url( 'edit-tags.php?taxonomy=' . self::TAXONOMY ) )
					),
					array( 'a' => array( 'href' => array() ) )
				)
			);
			return;
		}

		$fixed = self::get_fixed_event_id( $post ) > 0;
		$html  = wp_dropdown_categories(
			array(
				'taxonomy'   => self::TAXONOMY,
				'name'       => 'tax_input[' . self::TAXONOMY . '][]',
				'id'         => 'mhba-auction-event',
				'selected'   => $selected,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'DESC',
				'echo'       => false,
			)
		);
		if ( $fixed ) {
			// A disabled field isn't submitted, so the saved Event is untouched.
			$html = str_replace( '<select ', '<select disabled ', $html );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by wp_dropdown_categories().

		if ( $fixed ) {
			printf( '<p class="description">%s</p>', esc_html__( 'The Event can\'t be changed after the first save.', 'mhba-auction-tracker' ) );
		}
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
