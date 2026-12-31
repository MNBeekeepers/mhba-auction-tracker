<?php
/**
 * Finds likely duplicates for the Item import: a row from the same Donor as
 * an Item already in the Event, or as an earlier row, with a similar
 * description. It only answers; the import decides what to do about it.
 *
 * The Event's Items are read once, when it's made, and compared in PHP, so a
 * long file costs no more queries than a short one.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Item_Duplicates {

	/** Stands for the Anonymous Donor, whether or not it has been made yet. */
	const ANONYMOUS = 'anonymous';

	/** How much of two descriptions must be the same, in percent. */
	const SIMILAR = 80;

	/**
	 * How many characters are compared for that percentage. The time it takes
	 * grows with the square of the length, so long ones would hold up the server.
	 */
	const COMPARED = 100;

	/**
	 * What there is to match, by Donor (see donor_key), then by description
	 * in alphabetical order (see comparable).
	 *
	 * @var array<string, array<string, array{words: string, typed: array{text: string, pairs: string}, sorted: array{text: string, pairs: string}, details: array{row: ?int, number: ?int, description: string}}>>
	 */
	private $known = array();

	/**
	 * The byte standing for each non-ASCII character met so far (see one_byte_each).
	 *
	 * @var array<string, string>
	 */
	private $bytes = array();

	/**
	 * The rule in plain words, for the import screen. Change it with the code below.
	 */
	public static function rule(): string {
		return sprintf(
			/* translators: 1: a percentage, 2: a number of characters. */
			__( 'A row looks like a duplicate when an Item in the Event, or an earlier row in the file, has the same Donor and a similar description. Descriptions are similar when they have the same words, whatever the capitals, punctuation or word order, or when they are at least %1$d%% the same, which catches typing mistakes (only the first %2$d characters are compared for that). Rows and Items with no Donor all count as from the Anonymous Donor. Items in the Trash don’t count. These rows are skipped unless you choose to import them anyway.', 'mhba-auction-tracker' ),
			self::SIMILAR,
			self::COMPARED
		);
	}

	/**
	 * Starts with an Event's Items, leaving out those in the Trash.
	 *
	 * @param int $event_id The Event's term ID.
	 */
	public function __construct( int $event_id ) {
		$items = get_posts(
			array(
				'post_type'              => MHBA_Auction_Items::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'            => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_term_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One Event's Items, once per request.
					array(
						'taxonomy'         => MHBA_Auction_Events::TAXONOMY,
						'terms'            => $event_id,
						'include_children' => false,
					),
				),
			)
		);
		foreach ( $items as $item ) {
			$this->remember(
				self::donor_key( (int) get_post_meta( $item->ID, MHBA_Auction_Items::DONOR, true ) ),
				array(
					'row'         => null,
					'number'      => (int) get_post_meta( $item->ID, MHBA_Auction_Items::NUMBER, true ),
					'description' => $item->post_title,
				)
			);
		}
	}

	/**
	 * What a row looks like a duplicate of, or null: an Item (its number) or
	 * an earlier row (its row number), with its description.
	 *
	 * @param array<string, string> $item     The row, as MHBA_Auction_Item_CSV reads it.
	 * @param int|null              $donor_id The Donor it names, null if there isn't one yet.
	 * @return array{row: ?int, number: ?int, description: string}|null
	 */
	public function find( array $item, ?int $donor_id ): ?array {
		$known = $this->known[ self::row_donor_key( $item['donor'], $donor_id ) ] ?? array();
		$row   = $this->comparable( $item['description'] );
		$same  = $known[ $row['words'] ] ?? null;
		if ( $same ) {
			return $same['details'];
		}
		foreach ( $known as $other ) {
			// Both orders: moved words match when sorted, but a typo in a first letter can sort a word elsewhere.
			if ( self::is_similar( $row['typed'], $other['typed'] ) || self::is_similar( $row['sorted'], $other['sorted'] ) ) {
				return $other['details'];
			}
		}
		return null;
	}

	/**
	 * Adds a row for later rows to match.
	 *
	 * @param int                   $row      Its row number in the file.
	 * @param array<string, string> $item     The row, as MHBA_Auction_Item_CSV reads it.
	 * @param int|null              $donor_id The Donor it names, null if there isn't one yet.
	 */
	public function add_row( int $row, array $item, ?int $donor_id ): void {
		$this->remember(
			self::row_donor_key( $item['donor'], $donor_id ),
			array(
				'row'         => $row,
				'number'      => null,
				'description' => $item['description'],
			)
		);
	}

	private function remember( string $donor, array $details ): void {
		$comparable = $this->comparable( $details['description'] );
		// The first of several with the same words is the one to name.
		$this->known[ $donor ][ $comparable['words'] ] ??= $comparable + array( 'details' => $details );
	}

	/**
	 * Whether enough characters are the same: the share left alone when one
	 * text is turned into the other with the fewest changes.
	 *
	 * Counting changes is slow and most descriptions are nothing alike, so two
	 * quick checks rule those out first: their lengths, and the pairs of
	 * neighbouring letters found in only one of them. One change makes or
	 * breaks at most four pairs, so neither check rules out a similar one.
	 *
	 * @param array{text: string, pairs: string} $a A text (see measurable).
	 * @param array{text: string, pairs: string} $b Another.
	 */
	private static function is_similar( array $a, array $b ): bool {
		$lengths = array( strlen( $a['text'] ), strlen( $b['text'] ) );
		$allowed = intdiv( max( $lengths ) * ( 100 - self::SIMILAR ), 100 );
		return max( $lengths ) - min( $lengths ) <= $allowed
			&& substr_count( $a['pairs'] ^ $b['pairs'], "\1" ) <= 4 * $allowed
			&& levenshtein( $a['text'], $b['text'] ) <= $allowed;
	}

	/**
	 * One key per Donor. No Donor and the Anonymous Donor are the same one.
	 */
	private static function donor_key( int $donor_id ): string {
		return ! $donor_id || (int) get_option( MHBA_Auction_Donors::ANONYMOUS_OPTION, 0 ) === $donor_id ? self::ANONYMOUS : 'id:' . $donor_id;
	}

	/**
	 * The key for the Donor a row names: by ID if there is one, else by the
	 * name it will be made with, so two rows naming the same new Donor match.
	 */
	private static function row_donor_key( string $name, ?int $donor_id ): string {
		return '' === $name || $donor_id
			? self::donor_key( (int) $donor_id )
			: 'new:' . mb_strtolower( MHBA_Auction_Donors::clean_name( $name ) );
	}

	/**
	 * A description as it's compared: in lower case without punctuation, with
	 * its words as typed and in alphabetical order. One that's all punctuation
	 * is compared as it is.
	 *
	 * @param string $description The description.
	 * @return array{words: string, typed: array{text: string, pairs: string}, sorted: array{text: string, pairs: string}}
	 */
	private function comparable( string $description ): array {
		$lower = mb_strtolower( trim( $description ) );
		$words = preg_split( '/[^\p{L}\p{M}\p{N}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY );
		$words = $words ? $words : array( $lower );
		$start = mb_substr( implode( ' ', $words ), 0, self::COMPARED );
		return array(
			'words'  => self::in_order( $words ), // All of them: having the same words is quick to check.
			'typed'  => $this->measurable( $start ),
			'sorted' => $this->measurable( self::in_order( explode( ' ', $start ) ) ),
		);
	}

	/**
	 * Words in alphabetical order, as one text.
	 *
	 * @param string[] $words The words.
	 */
	private static function in_order( array $words ): string {
		sort( $words, SORT_STRING );
		return implode( ' ', $words );
	}

	/**
	 * A text ready for is_similar(): one byte a character, and which pairs of
	 * neighbours it has, as a 1 at each pair's place in a row of zeros. Pairs
	 * may share a place; that only makes texts look more alike to the quick check.
	 *
	 * @param string $text The text.
	 * @return array{text: string, pairs: string}
	 */
	private function measurable( string $text ): array {
		$text  = $this->one_byte_each( $text );
		$pairs = str_repeat( "\0", 256 );
		for ( $i = 1, $length = strlen( $text ); $i < $length; $i++ ) {
			$pairs[ ( 31 * ord( $text[ $i - 1 ] ) + ord( $text[ $i ] ) ) % 256 ] = "\1";
		}
		return array(
			'text'  => $text,
			'pairs' => $pairs,
		);
	}

	/**
	 * A text with every character as one byte, because levenshtein() counts
	 * bytes and "ø" is two. ASCII stays as it is; the other characters get the
	 * 128 bytes above it as they turn up. Past 128 different ones the last
	 * byte is shared, which could only flag a row too many.
	 */
	private function one_byte_each( string $text ): string {
		return preg_replace_callback(
			'/[^\x00-\x7F]/u',
			function ( array $found ): string {
				return $this->bytes[ $found[0] ] ??= chr( min( 255, 128 + count( $this->bytes ) ) );
			},
			$text
		);
	}
}
