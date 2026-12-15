<?php
/**
 * Fake demo data for the local site (npm run seed). Safe to run again: it
 * finds what it made before by name and only adds what's missing.
 *
 * Makes "Demo Banquet 2027" the Current Event, four Donors (one with a
 * non-ASCII name), a dozen Items saved through REST (so numbering, Packages
 * and validation all run, one of them a draft), and the Auction pages:
 * /auction/ and /auction/catalogue/ carrying the catalogue block, and
 * /auction/donors/ carrying the Donors block.
 *
 * Also a member, "demo-member", at a stand-in for an s2Member level (s2Member
 * isn't installed locally), to give an auction role to in wp-admin.
 *
 * Runs only on a local or development site. Add to it when a ticket needs
 * more demo data; keep everything obviously fake.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Seeds the demo data and prints what it made.
 */
function mhba_auction_seed_demo(): void {
	if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
		WP_CLI::error( 'The demo seed runs only on a local or development site.' );
	}
	if ( ! class_exists( 'MHBA_Auction_Capabilities' ) ) {
		WP_CLI::error( 'Activate the MHBA Auction Tracker plugin first: npm run wp -- plugin activate mhba-auction-tracker' );
	}
	if ( ! current_user_can( MHBA_Auction_Capabilities::MANAGE ) ) {
		WP_CLI::error( 'Run it as an administrator: npm run seed (which passes --user=admin).' );
	}

	$event = term_exists( 'Demo Banquet 2027', MHBA_Auction_Events::TAXONOMY );
	if ( ! $event ) {
		$event = wp_insert_term( 'Demo Banquet 2027', MHBA_Auction_Events::TAXONOMY );
	}
	$event_id = (int) $event['term_id'];
	update_option( MHBA_Auction_Events::CURRENT_OPTION, $event_id );

	// Name => contact details (all fake: example.com, 555 numbers).
	$donor_details = array(
		'Café Zoë'             => array(
			MHBA_Auction_Donors::ORGANISATION   => 'Café Zoë & Bakery',
			MHBA_Auction_Donors::CONTACT_PERSON => 'Zoë Ærø',
			MHBA_Auction_Donors::EMAIL          => 'zoe@example.com',
			MHBA_Auction_Donors::PHONE          => '555-0101',
			MHBA_Auction_Donors::ADDRESS        => "1 Example Street\nTromsø, MN 55000",
		),
		'Example Apiary'       => array(
			MHBA_Auction_Donors::EMAIL => 'apiary@example.com',
			MHBA_Auction_Donors::NOTES => 'Gives every year (demo).',
		),
		'Fake Honey Co (demo)' => array(),
		'Example Woodworks'    => array( MHBA_Auction_Donors::ORGANISATION => 'Example Woodworks LLC' ),
	);
	$donors        = array();
	foreach ( $donor_details as $name => $details ) {
		$donor_id = mhba_auction_seed_find_or_create(
			MHBA_Auction_Donors::POST_TYPE,
			$name,
			array(
				'title'  => $name,
				'status' => 'publish',
				'meta'   => $details,
			)
		);
		// A Donor from an older seed gets the details it's missing; none are overwritten.
		foreach ( $details as $key => $value ) {
			if ( '' === get_post_meta( $donor_id, $key, true ) ) {
				update_post_meta( $donor_id, $key, $value );
			}
		}
		$donors[] = $donor_id;
	}

	// Description, Donor (index above), estimated value, status, quantity, post status.
	$items = array(
		array( 'Café Zoë gift basket', 0, 120, 'received', 1, 'publish' ),
		array( 'Hand-poured beeswax candles', 1, 45, 'pledged', 6, 'publish' ),
		array( 'Langstroth hive, assembled', 3, 260, 'received', 1, 'publish' ),
		array( 'Smoker and hive tool set', 2, 75, 'pledged', 1, 'publish' ),
		array( 'Brød & Honning breakfast for two', 0, 60, 'pledged', 1, 'publish' ),
		array( 'Queen bee voucher', 1, 40, 'received', 2, 'publish' ),
		array( 'Honey extractor rental weekend', 2, 90, 'pledged', 1, 'publish' ),
		array( 'Bee suit, size L', 2, 110, 'received', 1, 'publish' ),
		array( 'Raw honey sampler (12 jars)', 1, 84, 'received', 1, 'publish' ),
		array( 'Pollinator garden seed kit', 3, 30, 'pledged', 3, 'publish' ),
		array( 'Mead-making class', 0, 150, 'pledged', 1, 'publish' ),
		array( 'Observation hive with a very long description that wraps onto two lines on a phone', 3, 340, 'received', 1, 'publish' ),
		array( 'Draft example: frame of comb honey', 1, 25, 'pledged', 1, 'draft' ),
	);
	foreach ( $items as $item ) {
		mhba_auction_seed_find_or_create(
			MHBA_Auction_Items::POST_TYPE,
			$item[0],
			array(
				'title'                       => $item[0],
				'status'                      => $item[5],
				MHBA_Auction_Events::TAXONOMY => array( $event_id ),
				'meta'                        => array(
					MHBA_Auction_Items::DONOR           => $donors[ $item[1] ],
					MHBA_Auction_Items::ESTIMATED_VALUE => $item[2],
					MHBA_Auction_Items::STATUS          => $item[3],
					MHBA_Auction_Items::QUANTITY        => $item[4],
				),
			)
		);
	}

	$auction = mhba_auction_seed_page( 'auction', 'Auction', 0, '' );
	$page    = mhba_auction_seed_page( 'auction/catalogue', 'Catalogue', $auction, '<!-- wp:mhba-auction-tracker/catalogue {"align":"wide"} /-->' );
	mhba_auction_seed_page( 'auction/donors', 'Donors', $auction, '<!-- wp:mhba-auction-tracker/donors {"align":"wide"} /-->' );

	mhba_auction_seed_member();

	WP_CLI::success( sprintf( 'Demo data ready: %d Items in "Demo Banquet 2027". Open %s', count( $items ), get_permalink( $page ) ) );
}

/**
 * Makes stand-ins for the s2Member Level 1 and 2 roles, and a member with Level 1.
 */
function mhba_auction_seed_member(): void {
	$caps = array( 'read' => true );
	foreach ( array( 1, 2 ) as $level ) {
		$caps[ 'access_s2member_level' . $level ] = true;
		add_role( 's2member_level' . $level, sprintf( 's2Member Level %d (stand-in)', $level ), $caps );
	}
	if ( ! username_exists( 'demo-member' ) ) {
		$member_id = wp_insert_user(
			array(
				'user_login'   => 'demo-member',
				'user_pass'    => wp_generate_password(),
				'user_email'   => 'demo-member@example.com',
				'display_name' => 'Demo Member',
				'role'         => 's2member_level1',
			)
		);
		if ( is_wp_error( $member_id ) ) {
			WP_CLI::error( $member_id );
		}
		WP_CLI::log( 'Created user demo-member' );
	}
}

/**
 * The ID of the post of this type and title, made through REST (so every
 * rule runs) if there isn't one yet.
 *
 * @param string               $post_type Post type.
 * @param string               $title     Title to find it by.
 * @param array<string, mixed> $params    REST body for creating it.
 */
function mhba_auction_seed_find_or_create( string $post_type, string $title, array $params ): int {
	$found = get_posts(
		array(
			'post_type'   => $post_type,
			'title'       => $title,
			'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}

	$request = new WP_REST_Request( 'POST', '/wp/v2/' . $post_type );
	$request->set_body_params( $params );
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		WP_CLI::error( sprintf( 'Could not create "%s": %s', $title, $response->as_error()->get_error_message() ) );
	}
	WP_CLI::log( sprintf( 'Created %s "%s"', $post_type, $title ) );
	return (int) $response->get_data()['id'];
}

/**
 * The ID of the published page at this path, made if missing.
 *
 * @param string $path    Page path, e.g. auction/catalogue.
 * @param string $title   Page title.
 * @param int    $parent_id Parent page ID, or 0.
 * @param string $content Block markup.
 */
function mhba_auction_seed_page( string $path, string $title, int $parent_id, string $content ): int {
	$page = get_page_by_path( $path );
	if ( $page ) {
		return $page->ID;
	}
	WP_CLI::log( sprintf( 'Created page /%s/', $path ) );
	return (int) wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_title'   => $title,
			'post_name'    => basename( $path ),
			'post_parent'  => $parent_id,
			'post_status'  => 'publish',
			'post_content' => $content,
		)
	);
}

mhba_auction_seed_demo();
