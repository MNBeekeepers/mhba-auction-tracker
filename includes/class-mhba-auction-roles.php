<?php
/**
 * Auction roles and capabilities.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Defines the two auction roles and the custom capabilities they carry.
 *
 * Roles are stored in the database (the `wp_user_roles` option), so they are
 * written on install/upgrade rather than on every request. This class owns the
 * auction roles' capabilities: every install/upgrade resets them to the
 * definitions below, removing any capability added by hand (e.g. with a
 * role-editor plugin).
 */
final class MHBA_Auction_Roles {

	/** Manage the catalogue, imports, intake lock, Close Event and reports. */
	public const CAP_MANAGE = 'mhba_auction_manage';

	/** Event-night work: record Sales, issue Walk-in Paddles, take Payments. */
	public const CAP_OPERATE = 'mhba_auction_operate';

	public const ROLE_MANAGER   = 'mhba_auction_manager';
	public const ROLE_VOLUNTEER = 'mhba_auction_volunteer';

	/** Custom capabilities also granted to administrators. */
	private const ADMIN_CAPS = array( self::CAP_MANAGE, self::CAP_OPERATE );

	/**
	 * Role slug => display name and capabilities.
	 *
	 * @return array<string, array{name: string, caps: string[]}>
	 */
	public static function definitions(): array {
		return array(
			self::ROLE_MANAGER   => array(
				'name' => 'Auction manager',
				'caps' => array( 'read', 'upload_files', self::CAP_MANAGE, self::CAP_OPERATE ),
			),
			self::ROLE_VOLUNTEER => array(
				'name' => 'Auction volunteer',
				'caps' => array( 'read', self::CAP_OPERATE ),
			),
		);
	}

	/**
	 * Create the roles, or bring existing ones in line with definitions(), and
	 * grant the custom caps to administrators. Safe to run repeatedly.
	 *
	 * Existing roles are updated in place rather than deleted and re-added, so
	 * users holding them never lose their caps mid-upgrade.
	 */
	public static function add(): void {
		foreach ( self::definitions() as $slug => $definition ) {
			$role = get_role( $slug );

			if ( ! $role ) {
				add_role( $slug, $definition['name'], array_fill_keys( $definition['caps'], true ) );
				continue;
			}

			foreach ( array_diff( array_keys( $role->capabilities ), $definition['caps'] ) as $extra ) {
				$role->remove_cap( $extra );
			}
			foreach ( $definition['caps'] as $cap ) {
				if ( empty( $role->capabilities[ $cap ] ) ) {
					$role->add_cap( $cap );
				}
			}
		}

		self::set_admin_caps( true );
	}

	/**
	 * The `capabilities` argument for register_post_type(): every primitive
	 * post capability maps to $cap. With map_meta_cap on, WordPress turns
	 * per-post checks (edit_post, delete_post, read_post) into these.
	 *
	 * @param string $cap Capability required for everything.
	 * @return array<string, string>
	 */
	public static function post_type_caps( string $cap ): array {
		return array_fill_keys(
			array(
				'edit_posts',
				'edit_others_posts',
				'edit_private_posts',
				'edit_published_posts',
				'publish_posts',
				'read_private_posts',
				'delete_posts',
				'delete_others_posts',
				'delete_private_posts',
				'delete_published_posts',
				'create_posts',
			),
			$cap
		);
	}

	/**
	 * The `capabilities` argument for register_taxonomy(): every term
	 * capability maps to $cap.
	 *
	 * @param string $cap Capability required for everything.
	 * @return array<string, string>
	 */
	public static function taxonomy_caps( string $cap ): array {
		return array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), $cap );
	}

	/**
	 * Remove the roles and the administrator caps. Only called on uninstall.
	 * Users who held an auction role are left with no role on this site.
	 */
	public static function remove(): void {
		foreach ( array_keys( self::definitions() ) as $slug ) {
			remove_role( $slug );
		}

		self::set_admin_caps( false );
	}

	/**
	 * Grant or revoke the custom caps on the administrator role.
	 *
	 * @param bool $grant True to grant, false to revoke.
	 */
	private static function set_admin_caps( bool $grant ): void {
		$admin = get_role( 'administrator' );
		if ( ! $admin ) {
			return;
		}

		foreach ( self::ADMIN_CAPS as $cap ) {
			$grant ? $admin->add_cap( $cap ) : $admin->remove_cap( $cap );
		}
	}
}
