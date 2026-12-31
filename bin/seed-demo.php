<?php
/**
 * Fake demo data for the local site (npm run seed). Safe to run again: it
 * finds what it made before by name and only adds what's missing.
 *
 * Makes "Demo Banquet 2027" the Current Event, four Donors (one with a
 * non-ASCII name), a dozen Items saved through REST (so numbering, Packages
 * and validation all run, one of them a draft), and the Auction pages:
 * /auction/ carrying the Auction home block, /auction/catalogue/ the catalogue
 * block and /auction/donors/ the Donors block.
 *
 * Also three members at a stand-in for an s2Member level (s2Member isn't
 * installed locally), each with the password "password": demo-manager,
 * demo-volunteer, and demo-member, who has no auction role until you give it
 * one in wp-admin. And a site menu with the Auction link.
 *
 * Runs only on a local site, because of those passwords. Add to it when a ticket needs
 * more demo data; keep everything obviously fake.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Seeds the demo data and prints what it made.
 */
function mhba_auction_seed_demo(): void {
	if ( 'local' !== wp_get_environment_type() ) {
		WP_CLI::error( 'The demo seed runs only on a local site.' );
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

	$auction = mhba_auction_seed_page( 'auction', 'Auction', 0, '<!-- wp:mhba-auction-tracker/home {"align":"wide"} /-->' );
	$page    = mhba_auction_seed_page( 'auction/catalogue', 'Catalogue', $auction, '<!-- wp:mhba-auction-tracker/catalogue {"align":"wide"} /-->' );
	mhba_auction_seed_page( 'auction/donors', 'Donors', $auction, '<!-- wp:mhba-auction-tracker/donors {"align":"wide"} /-->' );

	mhba_auction_seed_users();
	mhba_auction_seed_menu();

	WP_CLI::log( 'Log in as demo-manager, demo-volunteer or demo-member, password "password".' );
	WP_CLI::success( sprintf( 'Demo data ready: %d Items in "Demo Banquet 2027". Open %s', count( $items ), get_permalink( $page ) ) );
}

/**
 * Makes stand-ins for the s2Member Level 1 and 2 roles, and three members with
 * Level 1: a plain one, an Auction manager and an Auction volunteer. Their
 * password is "password" (as admin's is), which is why this never runs on a
 * live site.
 */
function mhba_auction_seed_users(): void {
	$caps = array( 'read' => true );
	foreach ( array( 1, 2 ) as $level ) {
		$caps[ 'access_s2member_level' . $level ] = true;
		add_role( 's2member_level' . $level, sprintf( 's2Member Level %d (stand-in)', $level ), $caps );
	}
	mhba_auction_seed_user( 'demo-member', 'Demo Member' );
	mhba_auction_seed_user( 'demo-manager', 'Demo Manager', MHBA_Auction_Roles::MANAGER );
	mhba_auction_seed_user( 'demo-volunteer', 'Demo Volunteer', MHBA_Auction_Roles::VOLUNTEER );
}

/**
 * Makes a member who can log in, if there isn't one yet. One from an earlier
 * run gets the known password, and keeps the roles it has now.
 *
 * @param string $login        Login name.
 * @param string $name         Display name.
 * @param string $auction_role Auction role to add beside the level, or ''.
 */
function mhba_auction_seed_user( string $login, string $name, string $auction_role = '' ): void {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		if ( ! wp_check_password( 'password', $user->user_pass, $user->ID ) ) {
			wp_set_password( 'password', $user->ID );
		}
		return;
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => 'password',
			'user_email'   => $login . '@example.com',
			'display_name' => $name,
			'role'         => 's2member_level1',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		WP_CLI::error( $user_id );
	}
	if ( $auction_role ) {
		get_userdata( $user_id )->add_role( $auction_role );
	}
	WP_CLI::log( 'Created user ' . $login );
}

/**
 * Makes the site's menu, with Home and the Auction link: a Navigation menu for
 * a block theme (its header shows the newest one), or a classic menu in each
 * empty menu location of a classic theme.
 */
function mhba_auction_seed_menu(): void {
	$links = array(
		'Home'    => home_url( '/' ),
		'Auction' => home_url( '/auction/' ),
	);
	if ( wp_is_block_theme() ) {
		if ( get_page_by_path( 'demo-menu', OBJECT, 'wp_navigation' ) ) {
			return;
		}
		$blocks = '';
		foreach ( $links as $label => $url ) {
			$blocks .= sprintf( '<!-- wp:navigation-link {"label":"%s","url":"%s","kind":"custom","isTopLevelLink":true} /-->', $label, $url );
		}
		wp_insert_post(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Demo menu',
				'post_name'    => 'demo-menu',
				'post_status'  => 'publish',
				'post_content' => $blocks,
			)
		);
		WP_CLI::log( 'Created the Navigation menu "Demo menu"' );
		return;
	}

	$menu    = wp_get_nav_menu_object( 'Demo menu' );
	$menu_id = $menu ? $menu->term_id : wp_create_nav_menu( 'Demo menu' );
	if ( ! $menu ) {
		foreach ( $links as $label => $url ) {
			wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-title'  => $label,
					'menu-item-url'    => $url,
					'menu-item-type'   => 'custom',
					'menu-item-status' => 'publish',
				)
			);
		}
		WP_CLI::log( 'Created the classic menu "Demo menu"' );
	}
	$locations = array_filter( get_nav_menu_locations() );
	set_theme_mod( 'nav_menu_locations', $locations + array_fill_keys( array_keys( get_registered_nav_menus() ), $menu_id ) );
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
 * The ID of the published page at this path, made if missing. An empty page
 * from an earlier run gets the block.
 *
 * @param string $path    Page path, e.g. auction/catalogue.
 * @param string $title   Page title.
 * @param int    $parent_id Parent page ID, or 0.
 * @param string $content Block markup.
 */
function mhba_auction_seed_page( string $path, string $title, int $parent_id, string $content ): int {
	$page = get_page_by_path( $path );
	if ( $page ) {
		if ( '' === $page->post_content && '' !== $content ) {
			wp_update_post(
				array(
					'ID'           => $page->ID,
					'post_content' => $content,
				)
			);
			WP_CLI::log( sprintf( 'Added the block to page /%s/', $path ) );
		}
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
