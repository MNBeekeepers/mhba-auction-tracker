<?php
/**
 * Runs when the plugin is deleted from wp-admin (not on deactivation).
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-mhba-auction-roles.php';
require_once __DIR__ . '/includes/class-mhba-auction-installer.php';
require_once __DIR__ . '/includes/class-mhba-auction-event.php';

MHBA_Auction_Installer::uninstall();
