<?php
/**
 * The "Auction" wp-admin menu and its Settings page.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns the top-level Auction menu. Post types join it by registering with
 * `'show_in_menu' => MHBA_Auction_Admin::MENU_SLUG`; WordPress lists them in
 * registration order, followed by Events and Settings.
 */
final class MHBA_Auction_Admin {

	/**
	 * Top-level menu slug. It is the Item list itself, so clicking "Auction"
	 * opens Items rather than an empty landing page.
	 */
	public const MENU_SLUG = 'edit.php?post_type=' . MHBA_Auction_Item::POST_TYPE;

	/** Settings page slug, also the Settings API option group. */
	public const SETTINGS_SLUG = 'mhba-auction-settings';

	/** Events screen URL (the standard term editor). */
	private const EVENTS_SLUG = 'edit-tags.php?taxonomy=' . MHBA_Auction_Event::TAXONOMY;

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		// The top-level menu must exist before WordPress adds post type
		// submenus to it (admin_menu, priority 10); Events and Settings go after.
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 9 );
		add_action( 'admin_menu', array( self::class, 'add_submenus' ), 20 );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_filter( 'parent_file', array( self::class, 'highlight_events_menu' ) );
		add_filter( 'submenu_file', array( self::class, 'highlight_events_submenu' ) );
		// options.php requires manage_options unless told otherwise.
		add_filter( 'option_page_capability_' . self::SETTINGS_SLUG, array( self::class, 'settings_capability' ) );
	}

	/**
	 * Add an "Add <thing>" entry under the Auction menu, right after the post
	 * type's list (which WordPress adds earlier, at admin_menu priority 10).
	 *
	 * Besides being handy, this is required: without a menu entry for
	 * post-new.php?post_type=..., WordPress matches the screen to the core
	 * "Add New Post" item, which managers can't use, and refuses access.
	 *
	 * @param string $post_type Post type that may be created from the menu.
	 */
	public static function add_new_submenu( string $post_type ): void {
		add_action(
			'admin_menu',
			static function () use ( $post_type ) {
				global $submenu;
				$type     = get_post_type_object( $post_type );
				$list     = 'edit.php?post_type=' . $post_type;
				$position = null;
				foreach ( array_values( $submenu[ self::MENU_SLUG ] ?? array() ) as $index => $entry ) {
					if ( $list === $entry[2] ) {
						$position = $index + 1;
					}
				}
				add_submenu_page(
					self::MENU_SLUG,
					$type->labels->add_new_item,
					$type->labels->add_new_item,
					$type->cap->create_posts,
					'post-new.php?post_type=' . $post_type,
					'',
					$position
				);
			},
			11
		);
	}

	/**
	 * Add the top-level Auction menu.
	 */
	public static function add_menu(): void {
		add_menu_page(
			__( 'Auction', 'mhba-auction-tracker' ),
			__( 'Auction', 'mhba-auction-tracker' ),
			MHBA_Auction_Roles::CAP_MANAGE,
			self::MENU_SLUG,
			'',
			'dashicons-hammer',
			26
		);
	}

	/**
	 * Add Events and Settings under the Auction menu.
	 */
	public static function add_submenus(): void {
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Events', 'mhba-auction-tracker' ),
			__( 'Events', 'mhba-auction-tracker' ),
			MHBA_Auction_Roles::CAP_MANAGE,
			self::EVENTS_SLUG
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Auction settings', 'mhba-auction-tracker' ),
			__( 'Settings', 'mhba-auction-tracker' ),
			MHBA_Auction_Roles::CAP_MANAGE,
			self::SETTINGS_SLUG,
			array( self::class, 'render_settings_page' )
		);
	}

	/**
	 * Keep the Auction menu open on the Events screen (a taxonomy with no
	 * menu of its own would otherwise highlight Posts).
	 *
	 * @param string $parent_file Current parent menu slug.
	 */
	public static function highlight_events_menu( $parent_file ) {
		return self::on_events_screen() ? self::MENU_SLUG : $parent_file;
	}

	/**
	 * Highlight the Events item inside the Auction menu.
	 *
	 * @param string|null $submenu_file Current submenu slug.
	 */
	public static function highlight_events_submenu( $submenu_file ) {
		return self::on_events_screen() ? self::EVENTS_SLUG : $submenu_file;
	}

	/**
	 * Register the settings saved by the Settings page.
	 */
	public static function register_settings(): void {
		register_setting(
			self::SETTINGS_SLUG,
			MHBA_Auction_Event::CURRENT_OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( MHBA_Auction_Event::class, 'sanitize_current' ),
				'default'           => 0,
			)
		);

		add_settings_section( 'mhba_auction_general', '', '__return_null', self::SETTINGS_SLUG );
		add_settings_field(
			MHBA_Auction_Event::CURRENT_OPTION,
			__( 'Current Event', 'mhba-auction-tracker' ),
			array( self::class, 'render_current_event_field' ),
			self::SETTINGS_SLUG,
			'mhba_auction_general',
			array( 'label_for' => MHBA_Auction_Event::CURRENT_OPTION )
		);
	}

	/**
	 * Capability needed to save the Settings page.
	 */
	public static function settings_capability(): string {
		return MHBA_Auction_Roles::CAP_MANAGE;
	}

	/**
	 * Render the Settings page. settings_fields() outputs the nonce.
	 */
	public static function render_settings_page(): void {
		if ( ! current_user_can( MHBA_Auction_Roles::CAP_MANAGE ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::SETTINGS_SLUG );
				do_settings_sections( self::SETTINGS_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the Current Event dropdown.
	 */
	public static function render_current_event_field(): void {
		wp_dropdown_categories(
			array(
				'taxonomy'          => MHBA_Auction_Event::TAXONOMY,
				'name'              => MHBA_Auction_Event::CURRENT_OPTION,
				'id'                => MHBA_Auction_Event::CURRENT_OPTION,
				'selected'          => (int) get_option( MHBA_Auction_Event::CURRENT_OPTION, 0 ),
				'hide_empty'        => false,
				'orderby'           => 'name',
				'order'             => 'DESC',
				'show_option_none'  => __( '— None —', 'mhba-auction-tracker' ),
				'option_none_value' => 0,
			)
		);
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'New Items and Packages are added to this Event unless another is chosen.', 'mhba-auction-tracker' )
		);
	}

	/**
	 * Whether the current admin screen is the Events term editor.
	 */
	private static function on_events_screen(): bool {
		$screen = get_current_screen();
		return $screen && MHBA_Auction_Event::TAXONOMY === $screen->taxonomy;
	}
}
