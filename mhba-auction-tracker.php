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
define( 'MHBA_AUCTION_VERSION', get_file_data( __FILE__, array( 'Version' => 'Version' ) )['Version'] ); // From the header above, its one home.

require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-capabilities.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-roles.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-user-role.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-way-in.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-menu-link.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-events.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-event-numbering.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-rest-events-controller.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-rest-current-event-controller.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-donors.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-rest-catalogue-controller.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-donors-admin.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-items.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-item-intake.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-item-csv.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-item-duplicates.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-rest-item-import-controller.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-items-admin.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-packages.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-packages-admin.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-settings.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-admin.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-page-block.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-catalogue-block.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-donors-block.php';
require_once MHBA_AUCTION_DIR . 'includes/class-mhba-auction-home-block.php';

MHBA_Auction_Capabilities::init();
MHBA_Auction_Roles::init( MHBA_AUCTION_FILE );
MHBA_Auction_User_Role::init();
MHBA_Auction_Way_In::init();
MHBA_Auction_Menu_Link::init();
MHBA_Auction_Events::init();
MHBA_Auction_REST_Current_Event_Controller::init();
MHBA_Auction_Donors::init();
MHBA_Auction_Donors_Admin::init();
MHBA_Auction_Items::init();
MHBA_Auction_REST_Item_Import_Controller::init();
MHBA_Auction_Items_Admin::init();
MHBA_Auction_Packages::init();
MHBA_Auction_Packages_Admin::init();
MHBA_Auction_Settings::init();
MHBA_Auction_Admin::init();
MHBA_Auction_Catalogue_Block::init();
MHBA_Auction_Donors_Block::init();
MHBA_Auction_Home_Block::init();
