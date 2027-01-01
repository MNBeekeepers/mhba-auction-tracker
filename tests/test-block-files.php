<?php
/**
 * The blocks' scripts and styles: each carries the plugin's version, so
 * browsers fetch the new files after an update instead of keeping old ones,
 * and its class names start with its area, so no page's styles reach another's.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Block_Files extends WP_UnitTestCase {

	/**
	 * The path of every script and stylesheet in blocks/.
	 *
	 * @return string[]
	 */
	private static function files(): array {
		return array_merge( glob( MHBA_AUCTION_DIR . 'blocks/*/*.js' ), glob( MHBA_AUCTION_DIR . 'blocks/*/*.css' ) );
	}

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
			self::files()
		);
		sort( $files );
		$version = get_plugin_data( MHBA_AUCTION_FILE )['Version'];

		$this->assertNotEmpty( $version );
		$this->assertSame( array_fill_keys( $files, $version ), $this->registered_versions() );
	}

	public function test_every_class_starts_with_its_blocks_area() {
		$misnamed = array();
		foreach ( self::files() as $path ) {
			$area = basename( dirname( $path ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$source = file_get_contents( $path );
			preg_match_all( '/\bmhba-auction-[a-z-]+__[a-z-]*/', $source, $classes );
			$classes = $classes[0];
			if ( str_ends_with( $path, '.css' ) ) {
				// A stylesheet's every class, but for its comments (which name files).
				preg_match_all( '/\.\K[a-z][\w-]*/i', preg_replace( '~/\*.*?\*/~s', '', $source ), $styled );
				$classes = array_merge( $classes, $styled[0] );
			}
			foreach ( array_unique( $classes ) as $class ) {
				// Besides its own: a state on one of them, or the wrapper core names after the block.
				if ( ! preg_match( "/^(mhba-auction-{$area}__|is-|has-|wp-block-mhba-auction-tracker-{$area}$)/", $class ) ) {
					$misnamed[] = "blocks/{$area}/" . basename( $path ) . ": {$class}";
				}
			}
		}

		$this->assertSame( array(), $misnamed );
	}
}
