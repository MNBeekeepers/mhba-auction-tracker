<?php
/**
 * A user's auction role: an extra role beside the one they already have.
 *
 * Most auction workers are members, and their membership access comes from
 * their s2Member level role, which WordPress's own Role field would replace.
 * So an administrator gives the auction role in a separate field on the user
 * profile in wp-admin, and only that field takes it away again: it stays when
 * anything else changes the user's level, and when a membership lapses.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_User_Role {

	const FIELD       = 'mhba_auction_role';
	const NONCE_FIELD = 'mhba_auction_role_nonce';

	/** True while this class saves a user's roles itself, so its own save goes straight through. */
	private static bool $saving = false;

	public static function init(): void {
		add_action( 'edit_user_profile', array( __CLASS__, 'render_field' ) );
		// Not edit_user_profile_update: that fires before WordPress has checked
		// the form, so a save that fails would still change the auction role.
		add_action( 'profile_update', array( __CLASS__, 'save' ) );
		add_filter( 'editable_roles', array( __CLASS__, 'hide_from_role_field' ) );
		add_filter( 'update_user_metadata', array( __CLASS__, 'keep_auction_role' ), 10, 5 );
	}

	/**
	 * Giving roles is an administrator's job, as in MHBA_Auction_Capabilities.
	 */
	private static function can_assign( int $user_id ): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'promote_user', $user_id );
	}

	private static function nonce_action( int $user_id ): string {
		return 'mhba_auction_role_' . $user_id;
	}

	/**
	 * WordPress's Role field sets a user's only role, so it doesn't offer the
	 * auction roles. Neither do Add User, the Users list's bulk change or REST.
	 *
	 * @param array<string, array> $roles Role definitions by name.
	 * @return array<string, array>
	 */
	public static function hide_from_role_field( array $roles ): array {
		return array_diff_key( $roles, array_flip( MHBA_Auction_Roles::ALL ) );
	}

	/**
	 * The Auction role field on another user's profile. WordPress shows no
	 * Role field on your own, and an administrator has all auction access.
	 */
	public static function render_field( WP_User $user ): void {
		if ( ! self::can_assign( $user->ID ) ) {
			return;
		}
		$choices = array(
			''                            => __( 'None', 'mhba-auction-tracker' ),
			MHBA_Auction_Roles::MANAGER   => __( 'Auction manager', 'mhba-auction-tracker' ),
			MHBA_Auction_Roles::VOLUNTEER => __( 'Auction volunteer', 'mhba-auction-tracker' ),
		);
		$current = current( array_intersect( MHBA_Auction_Roles::ALL, $user->roles ) );
		?>
		<h2><?php esc_html_e( 'Auction', 'mhba-auction-tracker' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="<?php echo esc_attr( self::FIELD ); ?>"><?php esc_html_e( 'Auction role', 'mhba-auction-tracker' ); ?></label></th>
				<td>
					<?php wp_nonce_field( self::nonce_action( $user->ID ), self::NONCE_FIELD, false ); ?>
					<select name="<?php echo esc_attr( self::FIELD ); ?>" id="<?php echo esc_attr( self::FIELD ); ?>" aria-describedby="mhba-auction-role-description">
						<?php foreach ( $choices as $role => $label ) : ?>
							<option value="<?php echo esc_attr( $role ); ?>" <?php selected( (string) $current, $role ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="mhba-auction-role-description"><?php esc_html_e( 'Added to the role above, which stays as it is. It lasts until you change it here, even if the membership level changes or lapses.', 'mhba-auction-tracker' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the choice, once WordPress has saved the profile and its Role field.
	 */
	public static function save( int $user_id ): void {
		if ( ! isset( $_POST[ self::FIELD ], $_POST[ self::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_key( $_POST[ self::NONCE_FIELD ] ), self::nonce_action( $user_id ) )
			|| ! self::can_assign( $user_id )
		) {
			return;
		}
		$chosen = sanitize_key( $_POST[ self::FIELD ] );
		if ( '' === $chosen || in_array( $chosen, MHBA_Auction_Roles::ALL, true ) ) {
			self::assign( $user_id, $chosen );
		}
	}

	/**
	 * Leave the user with this auction role and no other, or with none.
	 */
	private static function assign( int $user_id, string $chosen ): void {
		$user         = new WP_User( $user_id );
		self::$saving = true;
		try {
			foreach ( array_diff( MHBA_Auction_Roles::ALL, array( $chosen ) ) as $other ) {
				$user->remove_role( $other );
			}
			$user->add_role( $chosen );
		} finally {
			self::$saving = false;
		}
	}

	/**
	 * Keep a user's auction role, after their other roles, whenever their
	 * roles are saved. Roles are the keys of one user meta value, and
	 * set_role() (s2Member's payments, WordPress's Role field) replaces them
	 * all. This acts on the saved value rather than on the set_user_role
	 * action because s2Member goes on saving through the same user object,
	 * which would drop a role put back behind its back.
	 *
	 * @param bool|null $check      Null to let WordPress save the value itself.
	 * @param int       $user_id    The user.
	 * @param string    $meta_key   The meta key being saved.
	 * @param mixed     $meta_value The new value: role and capability names => true.
	 * @param mixed     $prev_value Passed through.
	 * @return bool|null Whether it saved, if it did so here.
	 */
	public static function keep_auction_role( $check, $user_id, $meta_key, $meta_value, $prev_value ) {
		global $wpdb;
		if ( null !== $check || self::$saving || $wpdb->get_blog_prefix() . 'capabilities' !== $meta_key || ! is_array( $meta_value ) ) {
			return $check;
		}

		$auction_roles = array_flip( MHBA_Auction_Roles::ALL );
		$current       = get_user_meta( $user_id, $meta_key, true );
		$new           = array_intersect_key( $meta_value, $auction_roles );
		$kept          = $new ? $new : array_intersect_key( is_array( $current ) ? $current : array(), $auction_roles );
		if ( ! $kept ) {
			return $check;
		}

		self::$saving = true;
		try {
			return (bool) update_user_meta( $user_id, $meta_key, wp_slash( array_diff_key( $meta_value, $auction_roles ) + $kept ), $prev_value );
		} finally {
			self::$saving = false;
		}
	}
}
