<?php
/**
 * The scripts view.js uses: import.js, packages.js, shared.js and WordPress's
 * own. A build step would generate this file; the plugin has none, so it is
 * kept by hand (see CODING_STANDARDS.md).
 *
 * @package MHBA_Auction_Tracker
 */

return array(
	'dependencies' => array( 'mhba-auction-catalogue-import', 'mhba-auction-catalogue-packages', 'mhba-auction-catalogue-shared', 'wp-api-fetch', 'wp-element', 'wp-html-entities', 'wp-i18n', 'wp-url' ),
);
