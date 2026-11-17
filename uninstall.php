<?php
/**
 * Runs when the plugin is deleted from wp-admin → Plugins (not on deactivate).
 * The main plugin file isn't loaded here, so require what we need.
 *
 * @package MHBA_Auction_Tracker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-mhba-auction-roles.php';

MHBA_Auction_Roles::uninstall();
