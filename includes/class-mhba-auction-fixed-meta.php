<?php
/**
 * Write-once post meta: system-assigned values that never change.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Some post meta is set once by the plugin and must then never change or
 * disappear: Item and Package numbers, and the Event a record was numbered
 * in. Editing or deleting one would let a number be issued twice.
 *
 * This guards those keys at the lowest level (add/update/delete_post_meta),
 * so it holds for the edit screen, REST, imports and any other code. The
 * meta still goes when its post is deleted, which doesn't use these filters.
 */
final class MHBA_Auction_Fixed_Meta {

	/**
	 * Post type => protected meta keys.
	 *
	 * @var array<string, string[]>
	 */
	private static array $keys = array();

	/**
	 * Make these meta keys write-once for a post type.
	 *
	 * @param string   $post_type Post type.
	 * @param string[] $keys      Meta keys.
	 */
	public static function protect( string $post_type, array $keys ): void {
		if ( ! self::$keys ) {
			add_filter( 'add_post_metadata', array( self::class, 'refuse_change' ), 5, 3 );
			add_filter( 'update_post_metadata', array( self::class, 'refuse_change' ), 5, 3 );
			add_filter( 'delete_post_metadata', array( self::class, 'refuse_delete' ), 5, 3 );
		}
		self::$keys[ $post_type ] = array_unique( array_merge( self::$keys[ $post_type ] ?? array(), $keys ) );
	}

	/**
	 * Allow the first write of a protected key, refuse any later one.
	 *
	 * @param null|bool $check     Null to let the write happen.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return null|bool
	 */
	public static function refuse_change( $check, $object_id, $meta_key ) {
		if ( null === $check && self::is_protected( (int) $object_id, $meta_key ) && '' !== (string) get_post_meta( $object_id, $meta_key, true ) ) {
			return false;
		}
		return $check;
	}

	/**
	 * Refuse deleting a protected key.
	 *
	 * @param null|bool $check     Null to let the delete happen.
	 * @param int       $object_id Post ID (0 when deleting the key from every post).
	 * @param string    $meta_key  Meta key.
	 * @return null|bool
	 */
	public static function refuse_delete( $check, $object_id, $meta_key ) {
		if ( null !== $check ) {
			return $check;
		}
		if ( ! $object_id ) {
			// delete_metadata( ..., $delete_all = true ) across all posts.
			return in_array( $meta_key, array_merge( ...array_values( self::$keys ) ), true ) ? false : null;
		}
		return self::is_protected( (int) $object_id, $meta_key ) ? false : null;
	}

	/**
	 * Whether a meta key is protected on this post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	private static function is_protected( int $post_id, string $meta_key ): bool {
		foreach ( self::$keys as $post_type => $keys ) {
			if ( in_array( $meta_key, $keys, true ) && get_post_type( $post_id ) === $post_type ) {
				return true;
			}
		}
		return false;
	}
}
