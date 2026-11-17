<?php
/**
 * Auction → Settings: where a manager chooses the Current Event.
 *
 * Uses the WordPress Settings API: the form posts to options.php, which
 * checks the nonce and the option page's capability, then saves the setting
 * through its sanitize callback.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Settings {

	/** Settings API option group, also the option page name options.php checks. */
	const GROUP = 'mhba_auction_settings';

	/** Admin page slug (admin.php?page=…). */
	const PAGE = 'mhba-auction-settings';

	/** Settings error code for a value that isn't an existing Event. */
	const INVALID_EVENT_ERROR = 'mhba_auction_invalid_event';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		// options.php requires manage_options unless the option page says otherwise.
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'capability' ) );
	}

	public static function capability(): string {
		return MHBA_Auction_Capabilities::MANAGE;
	}

	public static function register(): void {
		register_setting(
			self::GROUP,
			MHBA_Auction_Events::CURRENT_OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_current_event' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Accept only the ID of an existing Event; anything else keeps the
	 * Current Event as it was.
	 *
	 * Runs on every update_option() of the setting, not just saves from the
	 * screen (make_first_event_current() included), and twice when the option
	 * doesn't exist yet (update_option() falls through to add_option()).
	 *
	 * @param mixed $value The submitted value.
	 */
	public static function sanitize_current_event( $value ): int {
		$term_id = is_numeric( $value ) ? (int) $value : 0;
		if ( MHBA_Auction_Events::is_event( $term_id ) ) {
			return $term_id;
		}

		if ( ! self::has_invalid_event_error() ) {
			add_settings_error(
				MHBA_Auction_Events::CURRENT_OPTION,
				self::INVALID_EVENT_ERROR,
				__( 'Please choose one of the Events.', 'mhba-auction-tracker' )
			);
		}
		return MHBA_Auction_Events::current_id();
	}

	private static function has_invalid_event_error(): bool {
		foreach ( get_settings_errors( MHBA_Auction_Events::CURRENT_OPTION ) as $error ) {
			if ( self::INVALID_EVENT_ERROR === $error['code'] ) {
				return true;
			}
		}
		return false;
	}

	public static function render_page(): void {
		if ( ! current_user_can( MHBA_Auction_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the auction settings.', 'mhba-auction-tracker' ), 403 );
		}

		$events  = get_terms(
			array(
				'taxonomy'   => MHBA_Auction_Events::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'DESC',
			)
		);
		$current = MHBA_Auction_Events::current();
		$field   = MHBA_Auction_Events::CURRENT_OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Auction Settings', 'mhba-auction-tracker' ); ?></h1>
			<?php settings_errors(); ?>

			<?php if ( is_wp_error( $events ) || empty( $events ) ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: link to the Events screen */
						esc_html__( 'There are no Events yet. %s first.', 'mhba-auction-tracker' ),
						'<a href="' . esc_url( admin_url( MHBA_Auction_Admin::events_url() ) ) . '">' . esc_html__( 'Add an Event', 'mhba-auction-tracker' ) . '</a>'
					);
					?>
				</p>
			<?php else : ?>
				<form method="post" action="options.php">
					<?php settings_fields( self::GROUP ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Current Event', 'mhba-auction-tracker' ); ?></label></th>
							<td>
								<select name="<?php echo esc_attr( $field ); ?>" id="<?php echo esc_attr( $field ); ?>">
									<?php if ( null === $current ) : ?>
										<option value=""><?php esc_html_e( '— Choose an Event —', 'mhba-auction-tracker' ); ?></option>
									<?php endif; ?>
									<?php foreach ( $events as $event ) : ?>
										<option value="<?php echo esc_attr( (string) $event->term_id ); ?>" <?php selected( $current && $current->term_id === $event->term_id ); ?>>
											<?php echo esc_html( $event->name ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'New Items and Packages go into this Event unless another is chosen.', 'mhba-auction-tracker' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button(); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
