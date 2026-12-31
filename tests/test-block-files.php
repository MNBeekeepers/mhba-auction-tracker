<?php
/**
 * The blocks' scripts and styles: each carries the plugin's version, so
 * browsers fetch the new files after an update instead of keeping old ones.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Block_Files extends WP_UnitTestCase {

	/**
	 * The registered version of every file in blocks/, by path.
	 *
	 * @return array<string, string|false|null>
	 */
	private function registered_versions(): array {
		$versions = array();
		foreach ( array( wp_scripts(), wp_styles() ) as $registry ) {
			foreach ( $registry->registered as $file ) {
				if ( is_string( $file->src ) && preg_match( '~/mhba-auction-tracker/(blocks/.+)$~', $file->src, $match ) ) {
					$versions[ $match[1] ] = $file->ver;
				}
			}
		}
		ksort( $versions );
		return $versions;
	}

	public function test_every_block_script_and_style_carries_the_plugins_version() {
		$files = array_map(
			static fn( string $path ): string => substr( $path, strlen( MHBA_AUCTION_DIR ) ),
			array_merge( glob( MHBA_AUCTION_DIR . 'blocks/*/*.js' ), glob( MHBA_AUCTION_DIR . 'blocks/*/*.css' ) )
		);
		sort( $files );
		$version = get_plugin_data( MHBA_AUCTION_FILE )['Version'];

		$this->assertNotEmpty( $version );
		$this->assertSame( array_fill_keys( $files, $version ), $this->registered_versions() );
	}
}
