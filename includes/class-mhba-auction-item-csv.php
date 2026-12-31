<?php
/**
 * Reads the CSV of the Item import into rows. It knows the columns and how
 * a spreadsheet writes things ("$1,250.50", "Received"); it doesn't judge
 * an Item, which is Item intake's job, and it saves nothing.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_Item_CSV {

	/** The most rows one file may have, below its headings. */
	const MAX_ROWS = 1000;

	/** The largest file accepted, in bytes. */
	const MAX_BYTES = MB_IN_BYTES;

	/**
	 * The columns the import reads: the ONE list of accepted headings. Each
	 * one's first heading is the one the screen documents; the others are
	 * accepted as well. To accept or rename a heading, change it here only.
	 * Headings match in any case.
	 *
	 * @return array<string, array{headings: string[], hint: string}>
	 */
	public static function columns(): array {
		return array(
			'donor'           => array(
				'headings' => array( 'Donor' ),
				'hint'     => __( 'The Donor’s name. A name that isn’t in the list yet is added. Blank means Anonymous.', 'mhba-auction-tracker' ),
			),
			'description'     => array(
				'headings' => array( 'Description' ),
				'hint'     => __( 'Required. What the Item is.', 'mhba-auction-tracker' ),
			),
			'quantity'        => array(
				'headings' => array( 'Quantity' ),
				'hint'     => __( 'Blank means 1.', 'mhba-auction-tracker' ),
			),
			'estimated_value' => array(
				'headings' => array( 'Estimated value' ),
				'hint'     => __( 'For the whole quantity, like 45 or $1,250.50. Blank means $0.', 'mhba-auction-tracker' ),
			),
			'status'          => array(
				'headings' => array( 'Pledged or Received' ),
				'hint'     => __( 'One of those two words. Blank means Pledged.', 'mhba-auction-tracker' ),
			),
			'location'        => array(
				'headings' => array( 'Location' ),
				'hint'     => __( 'Where the Item is kept. Can be blank.', 'mhba-auction-tracker' ),
			),
		);
	}

	/**
	 * A CSV's rows, and the headings that aren't one of the columns; or why
	 * the file can't be imported at all. A row that has something in a column
	 * with no heading is marked: an unquoted comma has probably moved its
	 * cells along, so its details can't be trusted.
	 *
	 * @param string $content The file's bytes.
	 * @return array{rows: array<int, array{row: int, item: array<string, string>, spilled: bool}>, ignored: string[]}|WP_Error
	 */
	public static function read( string $content ) {
		if ( strlen( $content ) > self::MAX_BYTES ) {
			return self::refusal( self::too_large_message() );
		}
		// A workbook, a picture and the like hold bytes that text never does.
		if ( preg_match( '/[\x00-\x08\x0E-\x1F]/', $content ) ) {
			return self::refusal( __( 'This file isn’t a CSV. In Excel or Google Sheets, save or download the spreadsheet as CSV, then choose that file.', 'mhba-auction-tracker' ) );
		}
		$records = self::records( self::as_utf8( $content ) );
		if ( ! $records ) {
			return self::refusal( __( 'This file is empty.', 'mhba-auction-tracker' ) );
		}
		$top     = array_key_first( $records );
		$headers = $records[ $top ];
		unset( $records[ $top ] );
		$places  = array();
		$ignored = array();
		foreach ( $headers as $place => $heading ) {
			$column = self::column( $heading );
			if ( null !== $column && ! isset( $places[ $column ] ) ) {
				$places[ $column ] = $place;
			} elseif ( '' !== $heading ) {
				$ignored[] = $heading;
			}
		}

		if ( ! isset( $places['description'] ) ) {
			return self::refusal(
				sprintf(
					/* translators: 1: the missing column's heading, 2: the headings found in the file. */
					__( 'This file has no %1$s column, so there is nothing to call the Items. The first row must hold the headings; it has: %2$s.', 'mhba-auction-tracker' ),
					self::columns()['description']['headings'][0],
					implode( ', ', array_filter( $headers, 'strlen' ) )
				)
			);
		}
		if ( ! $records ) {
			return self::refusal( __( 'This file has headings but no rows below them.', 'mhba-auction-tracker' ) );
		}
		if ( count( $records ) > self::MAX_ROWS ) {
			return self::refusal(
				sprintf(
					/* translators: %s: the most rows allowed. */
					__( 'This file has more than %s rows. Split it into smaller files and import them one at a time.', 'mhba-auction-tracker' ),
					number_format_i18n( self::MAX_ROWS )
				)
			);
		}

		$rows = array();
		foreach ( $records as $number => $record ) {
			$cells = array();
			foreach ( $places as $column => $place ) {
				$cells[ $column ] = $record[ $place ] ?? '';
			}
			$rows[] = array(
				'row'     => $number,
				'item'    => self::item( $cells ),
				'spilled' => (bool) array_filter( $record, static fn( $cell, $place ) => '' !== $cell && '' === ( $headers[ $place ] ?? '' ), ARRAY_FILTER_USE_BOTH ),
			);
		}
		return array(
			'rows'    => $rows,
			'ignored' => $ignored,
		);
	}

	/**
	 * The refusal of a file over the size limit. The screen shows it too,
	 * before uploading a file the web server might turn away.
	 */
	public static function too_large_message(): string {
		return sprintf(
			/* translators: %s: a file size, like 1 MB. */
			__( 'This file is larger than %s. Split it into smaller files and import them one at a time.', 'mhba-auction-tracker' ),
			size_format( self::MAX_BYTES )
		);
	}

	/**
	 * Why the whole file is refused, as a 400.
	 *
	 * @param string $message What the manager reads.
	 */
	public static function refusal( string $message ): WP_Error {
		return new WP_Error( 'mhba_auction_import_refused', $message, array( 'status' => 400 ) );
	}

	/**
	 * An Item's details as they'll be saved, from a row's cells: blanks get
	 * their defaults, and amounts lose their "$" and commas. What can't be
	 * read is left as it was typed, for Item intake to refuse. Reading a
	 * row that's already been read changes nothing, so the confirm step can
	 * do it again.
	 *
	 * @param array<string, mixed> $cells Cells keyed by column.
	 * @return array<string, string>
	 */
	public static function item( array $cells ): array {
		$item = array();
		foreach ( array_keys( self::columns() ) as $column ) {
			$cell            = $cells[ $column ] ?? '';
			$item[ $column ] = is_scalar( $cell ) ? self::trim( (string) $cell ) : '';
		}

		$item['quantity']        = self::number( $item['quantity'] );
		$item['estimated_value'] = self::number( preg_replace( '/^\$\s*/', '', $item['estimated_value'] ) );
		$item['status']          = self::status( $item['status'] );

		// "Anonymous" typed as a name means the Anonymous Donor, as a blank does.
		$item['donor'] = MHBA_Auction_Donors::clean_name( $item['donor'] );
		if ( self::comparable( __( 'Anonymous', 'mhba-auction-tracker' ) ) === self::comparable( $item['donor'] ) ) {
			$item['donor'] = '';
		}

		$fields   = MHBA_Auction_Items::fields();
		$defaults = array(
			'quantity'        => MHBA_Auction_Items::QUANTITY,
			'estimated_value' => MHBA_Auction_Items::ESTIMATED_VALUE,
			'status'          => MHBA_Auction_Items::STATUS,
		);
		foreach ( $defaults as $column => $field ) {
			if ( '' === $item[ $column ] ) {
				$item[ $column ] = (string) $fields[ $field ]['default'];
			}
		}
		return $item;
	}

	/**
	 * The column a heading names, or null if it isn't one of them.
	 *
	 * @param string $heading The heading as typed.
	 */
	private static function column( string $heading ): ?string {
		$typed = self::comparable( $heading );
		foreach ( self::columns() as $column => $details ) {
			if ( in_array( $typed, array_map( array( self::class, 'comparable' ), $details['headings'] ), true ) ) {
				return $column;
			}
		}
		return null;
	}

	/**
	 * A file's text as UTF-8, without a byte order mark. A spreadsheet saves
	 * either UTF-8 or, from Excel on Windows, Windows-1252, whose accented
	 * letters aren't valid UTF-8.
	 *
	 * @param string $content The file's bytes.
	 */
	private static function as_utf8( string $content ): string {
		if ( str_starts_with( $content, "\xEF\xBB\xBF" ) ) {
			$content = substr( $content, 3 );
		}
		return mb_check_encoding( $content, 'UTF-8' ) ? $content : mb_convert_encoding( $content, 'UTF-8', 'Windows-1252' );
	}

	/**
	 * Every record that isn't blank, as trimmed cells, keyed by the row number
	 * the spreadsheet gives it. The first is the headings.
	 *
	 * @param string $content The file's text, in UTF-8.
	 * @return array<int, string[]>
	 */
	private static function records( string $content ): array {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Memory, not a file: fgetcsv needs a stream to follow quoted line breaks.
		$stream = fopen( 'php://memory', 'r+' );
		fwrite( $stream, str_replace( array( "\r\n", "\r" ), "\n", $content ) ); // fgetcsv doesn't know a lone \r, which Excel for Mac can save.
		rewind( $stream );
		$records = array();
		$number  = 0;
		for ( $record = fgetcsv( $stream, null, ',', '"', '' ); false !== $record; $record = fgetcsv( $stream, null, ',', '"', '' ) ) {
			++$number;
			$cells = array_map( static fn( $cell ) => self::trim( (string) $cell ), $record );
			if ( '' !== implode( '', $cells ) ) {
				$records[ $number ] = $cells;
			}
		}
		fclose( $stream );
		// phpcs:enable
		return $records;
	}

	/**
	 * A number without the commas between its thousands; anything else unchanged.
	 *
	 * @param string $text The number as typed.
	 */
	private static function number( string $text ): string {
		return preg_match( '/^\d{1,3}(,\d{3})+(\.\d*)?$/', $text ) ? str_replace( ',', '', $text ) : $text;
	}

	/**
	 * The stored name of Pledged or Received, typed in any case; anything else unchanged.
	 *
	 * @param string $text The status as typed.
	 */
	private static function status( string $text ): string {
		foreach ( MHBA_Auction_Items::statuses() as $status => $label ) {
			if ( in_array( self::comparable( $text ), array( $status, self::comparable( $label ) ), true ) ) {
				return $status;
			}
		}
		return $text;
	}

	/**
	 * Text for comparing: lower case, with single spaces.
	 *
	 * @param string $text The text.
	 */
	private static function comparable( string $text ): string {
		return mb_strtolower( preg_replace( '/[\s\p{Z}]+/u', ' ', self::trim( $text ) ) );
	}

	/**
	 * Text without the spaces around it, non-breaking ones included.
	 *
	 * @param string $text The text, in UTF-8.
	 */
	private static function trim( string $text ): string {
		return (string) preg_replace( '/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $text );
	}
}
