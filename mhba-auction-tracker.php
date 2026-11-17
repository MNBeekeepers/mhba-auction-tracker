<?php
/**
 * Plugin Name:       MHBA Auction Tracker
 * Plugin URI:        https://mnbeekeepers.com
 * Description:       Catalogue and run the silent/live auction at the MHBA annual banquet.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.4
 * Author:            Minnesota Hobby Beekeepers Association
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mhba-auction-tracker
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'ABSPATH' ) || exit;

define( 'MHBA_AUCTION_FILE', __FILE__ );
define( 'MHBA_AUCTION_DIR', plugin_dir_path( __FILE__ ) );

require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-roles.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-text.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-sequence.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-fixed-meta.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-installer.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-rest-posts-controller.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-rest-terms-controller.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-admin.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-event.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-item.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-donor.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-package.php';

register_activation_hook( __FILE__, array( 'MHBA_Auction_Installer', 'install' ) );

// Activation hooks don't fire when a plugin is updated by uploading a new zip,
// so also check the stored schema version on every load and upgrade if needed.
add_action( 'plugins_loaded', array( 'MHBA_Auction_Installer', 'maybe_upgrade' ) );

MHBA_Auction_Admin::init();
MHBA_Auction_Event::init();
// Post types appear in the Auction menu in this order.
MHBA_Auction_Item::init();
MHBA_Auction_Donor::init();
MHBA_Auction_Package::init();
