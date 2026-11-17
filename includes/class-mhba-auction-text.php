<?php
/**
 * Plain-text sanitizing shared by the catalogue post types.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Catalogue text (names, titles, descriptions) is stored as plain text, not
 * HTML: it is printed on bid sheets and receipts, and must survive the latin1
 * production database unchanged.
 */
final class MHBA_Auction_Text {

	/**
	 * Post types whose titles are stored as plain text.
	 *
	 * @var string[]
	 */
	private static array $plain_title_types = array();

	/**
	 * Store this post type's titles as plain text. By default WordPress runs
	 * post titles through kses for users without `unfiltered_html`, which
	 * turns "Brød & Honning" into "Brød &amp; Honning". Tags are still stripped.
	 *
	 * @param string $post_type Post type.
	 */
	public static function use_plain_titles( string $post_type ): void {
		if ( ! self::$plain_title_types ) {
			add_filter( 'wp_insert_post_data', array( self::class, 'store_plain_title' ), 10, 3 );
		}
		self::$plain_title_types[] = $post_type;
	}

	/**
	 * Filter for wp_insert_post_data. Named so it isn't confused with core's
	 * sanitize_title() (slugs).
	 *
	 * @param array $data        Slashed, sanitized post data.
	 * @param array $postarr     Slashed, sanitized post array.
	 * @param array $unsanitized Slashed post array before sanitizing.
	 */
	public static function store_plain_title( $data, $postarr, $unsanitized ) {
		if ( in_array( $data['post_type'], self::$plain_title_types, true ) && isset( $unsanitized['post_title'] ) ) {
			$data['post_title'] = wp_slash( self::sanitize_line( wp_unslash( $unsanitized['post_title'] ) ) );
		}
		return $data;
	}

	/**
	 * One line of plain text: strip tags, collapse whitespace, trim.
	 *
	 * Used instead of sanitize_text_field(), which also deletes anything that
	 * looks like a URL-encoded byte, so "Bee%20Co" would lose its "%20".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_line( $value ): string {
		return trim( wp_strip_all_tags( wp_check_invalid_utf8( (string) $value ), true ) );
	}

	/**
	 * Multi-line plain text (address, description, notes): as sanitize_line(),
	 * but keeps line breaks.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_multiline( $value ): string {
		$text  = wp_strip_all_tags( wp_check_invalid_utf8( (string) $value ) );
		$lines = array_map( 'trim', preg_split( '/\R/u', $text ) );
		return trim( implode( "\n", $lines ) );
	}
}
