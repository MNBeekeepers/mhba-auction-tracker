<?php
/**
 * REST routes for the Item import on /auction/catalogue/.
 *
 * - POST /mhba-auction/v1/item-import/preview takes a CSV and returns its
 *   rows, each with its problems. It saves nothing, and the file isn't kept:
 *   PHP deletes the upload when the request ends.
 * - POST /mhba-auction/v1/item-import/confirm takes rows from the preview, up
 *   to BATCH at a time, and adds the ones with no problems as Items.
 *
 * The import only adds: it never changes or deletes an Item or a Donor.
 *
 * Auction managers only. Core checks the REST nonce.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

class MHBA_Auction_REST_Item_Import_Controller {

	const NAMESPACE = 'mhba-auction/v1';
	const ROUTE     = '/item-import';

	/** The most rows one confirm request adds, so none runs long on a small server. */
	const BATCH = 25;

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		$event = array(
			'description' => __( 'The term ID of the Event the Items go into. None means the Current Event.', 'mhba-auction-tracker' ),
			'type'        => 'integer',
			'default'     => 0,
		);
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE . '/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( self::class, 'can_import' ),
				'args'                => array( 'event' => $event ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE . '/confirm',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'confirm' ),
				'permission_callback' => array( self::class, 'can_import' ),
				'args'                => array(
					'event' => $event,
					'rows'  => array(
						'description' => __( 'Rows from the preview: each its row number and its item.', 'mhba-auction-tracker' ),
						'type'        => 'array',
						'required'    => true,
						'minItems'    => 1,
						'maxItems'    => self::BATCH,
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'row'           => array(
									'type'     => 'integer',
									'required' => true,
								),
								'item'          => array(
									'type'     => 'object',
									'required' => true,
								),
								'import_anyway' => array(
									'description' => __( 'Whether to add the row even if it is a likely duplicate.', 'mhba-auction-tracker' ),
									'type'        => 'boolean',
								),
							),
						),
					),
				),
			)
		);
	}

	public static function can_import(): bool {
		return current_user_can( MHBA_Auction_Capabilities::MANAGE );
	}

	/**
	 * The Event the Items go into: the one chosen, if Item intake accepts it,
	 * or the Current Event. Checked here rather than in a validate_callback,
	 * whose message core replaces with "Invalid parameter(s): event".
	 *
	 * @param WP_REST_Request $request The request.
	 * @return int|WP_Error Its term ID, or why there isn't one.
	 */
	private static function event_id( WP_REST_Request $request ) {
		$event_id = $request['event'] ? (int) $request['event'] : MHBA_Auction_Events::current_id();
		if ( ! $event_id ) {
			return MHBA_Auction_Item_CSV::refusal( __( 'There is no Current Event. Choose the Event to add the Items to.', 'mhba-auction-tracker' ) );
		}
		$problems = MHBA_Auction_Item_Intake::problems( array( MHBA_Auction_Events::TAXONOMY => $event_id ) );
		return isset( $problems[ MHBA_Auction_Events::TAXONOMY ] )
			? MHBA_Auction_Item_CSV::refusal( $problems[ MHBA_Auction_Events::TAXONOMY ] )
			: $event_id;
	}

	/**
	 * What a CSV would add, and what's wrong with the rest of it.
	 *
	 * @param WP_REST_Request $request The request, with the file.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$event_id = self::event_id( $request );
		if ( is_wp_error( $event_id ) ) {
			return $event_id;
		}
		$content = self::uploaded_content( $request->get_file_params()['file'] ?? array() );
		$read    = is_wp_error( $content ) ? $content : MHBA_Auction_Item_CSV::read( $content );
		if ( is_wp_error( $read ) ) {
			return $read;
		}

		$duplicates = new MHBA_Auction_Item_Duplicates( $event_id );
		$donor_ids  = array();
		$rows       = array();
		foreach ( $read['rows'] as $row ) {
			$donor_id = self::donor_id( $row['item']['donor'], $donor_ids );
			$problems = $row['spilled']
				? array( __( 'This row has something in a column with no heading. If a comma in one of its cells moved the rest along, put that cell in quotes; otherwise give the column a heading.', 'mhba-auction-tracker' ) )
				: self::problems( $row['item'], $event_id );

			// A row with a problem won't be added, so it isn't a duplicate and nothing is one of it.
			$duplicate_of = $problems ? null : $duplicates->find( $row['item'], $donor_id );
			if ( ! $problems ) {
				$duplicates->add_row( $row['row'], $row['item'], $donor_id );
			}
			$rows[] = array(
				'row'          => $row['row'],
				'item'         => $row['item'],
				'new_donor'    => '' !== $row['item']['donor'] && null === $donor_id,
				'problems'     => $problems,
				'duplicate_of' => $duplicate_of,
			);
		}
		return rest_ensure_response(
			array(
				'rows'    => $rows,
				'ignored' => $read['ignored'],
			)
		);
	}

	/**
	 * Adds a batch of the preview's rows as Items. Every row is read and
	 * checked again, since the browser could send anything; a row with a
	 * problem is skipped and the others are still added. So is a likely
	 * duplicate, unless the request says to import it anyway. Only what's been
	 * saved counts here: an earlier row that was itself skipped can't be the
	 * reason to skip this one, and one from an earlier batch is an Item by now.
	 *
	 * @param WP_REST_Request $request The request, with the rows.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function confirm( WP_REST_Request $request ) {
		$event_id = self::event_id( $request );
		if ( is_wp_error( $event_id ) ) {
			return $event_id;
		}
		$known      = new MHBA_Auction_Item_Duplicates( $event_id );
		$added      = array();
		$skipped    = array();
		$duplicates = array();
		$donor_ids  = array();
		foreach ( $request['rows'] as $row ) {
			$item         = MHBA_Auction_Item_CSV::item( $row['item'] );
			$problems     = self::problems( $item, $event_id );
			$approved     = ! empty( $row['import_anyway'] );
			$donor_id     = self::donor_id( $item['donor'], $donor_ids );
			$duplicate_of = $problems || $approved ? null : $known->find( $item, $donor_id );
			if ( $duplicate_of ) {
				$duplicates[] = array(
					'row'          => (int) $row['row'],
					'duplicate_of' => $duplicate_of,
				);
				continue;
			}
			if ( ! $problems && '' !== $item['donor'] && ! $donor_id ) {
				$donor_id = self::make_donor( $item['donor'], $donor_ids );
			}
			$item_id = $problems ? 0 : self::add( $item, $event_id, $donor_id );
			if ( $item_id ) {
				$added[] = array(
					'row' => (int) $row['row'],
					'id'  => $item_id,
				);
				$known->add_row( (int) $row['row'], $item, $donor_id );
				continue;
			}
			$skipped[] = array(
				'row'      => (int) $row['row'],
				'problems' => $problems ? $problems : array( __( 'This row couldn’t be saved. Check it for unusual characters, or add the Item by hand.', 'mhba-auction-tracker' ) ),
			);
		}
		return rest_ensure_response(
			array(
				'added'      => $added,
				'skipped'    => $skipped,
				'duplicates' => $duplicates,
			)
		);
	}

	/**
	 * The uploaded file's bytes, or why there aren't any.
	 *
	 * @param array<string, mixed> $file The upload, as PHP describes it.
	 * @return string|WP_Error
	 */
	private static function uploaded_content( array $file ) {
		$error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || ( $file['size'] ?? 0 ) > MHBA_Auction_Item_CSV::MAX_BYTES ) {
			return MHBA_Auction_Item_CSV::refusal( MHBA_Auction_Item_CSV::too_large_message() );
		}
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return MHBA_Auction_Item_CSV::refusal( __( 'Please choose a CSV file.', 'mhba-auction-tracker' ) );
		}
		$content = UPLOAD_ERR_OK === $error ? file_get_contents( $file['tmp_name'] ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The upload itself, not a URL.
		return false === $content
			? MHBA_Auction_Item_CSV::refusal( __( 'The file didn’t arrive in one piece. Please try again.', 'mhba-auction-tracker' ) )
			: $content;
	}

	/**
	 * Why a row can't be added, as Item intake says; none if it can. The
	 * Donor is left out: here it's a name, which is matched or created.
	 *
	 * @param array<string, string> $item     The row, as MHBA_Auction_Item_CSV reads it.
	 * @param int                   $event_id The Event it would go into.
	 * @return string[]
	 */
	private static function problems( array $item, int $event_id ): array {
		return array_values(
			MHBA_Auction_Item_Intake::problems(
				array( MHBA_Auction_Items::DESCRIPTION => $item['description'] )
				+ self::meta( $item )
				+ array( MHBA_Auction_Events::TAXONOMY => $event_id )
			)
		);
	}

	/**
	 * The Donor with a row's name, null if there isn't one. Each name is
	 * looked up once a request, whatever its case, as find_by_name ignores it.
	 *
	 * @param string              $name      The name, as MHBA_Auction_Item_CSV reads it.
	 * @param array<string, ?int> $donor_ids What the names so far found.
	 */
	private static function donor_id( string $name, array &$donor_ids ): ?int {
		$key = mb_strtolower( $name );
		if ( ! array_key_exists( $key, $donor_ids ) ) {
			$donor_ids[ $key ] = MHBA_Auction_Donors::find_by_name( $name );
		}
		return $donor_ids[ $key ];
	}

	/**
	 * Makes the Donor a row names, for later rows to find too. Null if it couldn't be made.
	 *
	 * @param string              $name      A name donor_id() found no Donor for.
	 * @param array<string, ?int> $donor_ids What the names so far found.
	 */
	private static function make_donor( string $name, array &$donor_ids ): ?int {
		$donor_ids[ mb_strtolower( $name ) ] = MHBA_Auction_Donors::create_named( $name );
		return $donor_ids[ mb_strtolower( $name ) ];
	}

	/**
	 * Saves a row that has no problems as a new Item. Saving an Item numbers
	 * it and puts it in a Package of one.
	 *
	 * @param array<string, string> $item     The row.
	 * @param int                   $event_id The Event it goes into.
	 * @param int|null              $donor_id The Donor it names, null if it names none or it couldn't be made.
	 * @return int The Item's ID, 0 if it couldn't be saved.
	 */
	private static function add( array $item, int $event_id, ?int $donor_id ): int {
		$meta = self::meta( $item );
		if ( '' !== $item['donor'] ) {
			if ( ! $donor_id ) {
				return 0; // Not the Anonymous Donor: the row names one.
			}
			$meta[ MHBA_Auction_Items::DONOR ] = $donor_id;
		}
		return (int) wp_insert_post(
			wp_slash(
				array(
					'post_type'   => MHBA_Auction_Items::POST_TYPE,
					'post_title'  => $item['description'],
					'post_status' => 'publish',
					'tax_input'   => array( MHBA_Auction_Events::TAXONOMY => array( $event_id ) ),
					'meta_input'  => $meta,
				)
			)
		);
	}

	/**
	 * A row's details under their stored names.
	 *
	 * @param array<string, string> $item The row.
	 * @return array<string, string>
	 */
	private static function meta( array $item ): array {
		return array(
			MHBA_Auction_Items::QUANTITY        => $item['quantity'],
			MHBA_Auction_Items::ESTIMATED_VALUE => $item['estimated_value'],
			MHBA_Auction_Items::STATUS          => $item['status'],
			MHBA_Auction_Items::LOCATION        => $item['location'],
		);
	}
}
