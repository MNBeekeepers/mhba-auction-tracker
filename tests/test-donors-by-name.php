<?php
/**
 * Finding a Donor by name, or making one with that name only: the one
 * place a typed name becomes a Donor, for the Item form and the CSV import.
 * All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Donors_By_Name extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		MHBA_Auction_Donors::register();
	}

	private function create_donor( string $name, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => $name,
				'post_status' => $status,
			)
		);
	}

	private function donor_count(): int {
		return count(
			get_posts(
				array(
					'post_type'   => MHBA_Auction_Donors::POST_TYPE,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	public function test_a_name_in_any_case_with_stray_spaces_finds_the_donor() {
		$id = $this->create_donor( 'Example Apiary' );

		$this->assertSame( $id, MHBA_Auction_Donors::find_by_name( "  eXAMPLE   apiary \t" ) );
	}

	public function test_a_name_nobody_has_finds_nothing() {
		$this->create_donor( 'Example Apiary' );

		$this->assertNull( MHBA_Auction_Donors::find_by_name( 'Other Apiary' ) );
		$this->assertNull( MHBA_Auction_Donors::find_by_name( '   ' ) );
	}

	public function test_a_donor_in_the_trash_is_not_found() {
		$this->create_donor( 'Example Apiary', 'trash' );

		$this->assertNull( MHBA_Auction_Donors::find_by_name( 'Example Apiary' ) );
	}

	public function test_the_oldest_of_several_donors_with_the_name_is_found() {
		$oldest = $this->create_donor( 'Example Apiary' );
		$this->create_donor( 'EXAMPLE APIARY' );

		$this->assertSame( $oldest, MHBA_Auction_Donors::find_by_name( 'example apiary' ) );
	}

	public function test_a_name_that_only_differs_by_an_accent_is_a_different_donor() {
		$this->create_donor( 'Brod Honning' );

		$this->assertNull( MHBA_Auction_Donors::find_by_name( 'Brød Honning' ) );
	}

	public function test_non_ascii_names_and_ampersands_are_found_and_kept() {
		$id = MHBA_Auction_Donors::find_or_create_by_name( 'Brød & Honning, Åse' );

		$this->assertSame( 'Brød & Honning, Åse', get_post( $id )->post_title );
		$this->assertSame( $id, MHBA_Auction_Donors::find_by_name( 'BRØD & HONNING, åse' ) );
	}

	public function test_an_unknown_name_makes_a_published_donor_with_that_name_only() {
		$id = MHBA_Auction_Donors::find_or_create_by_name( '  New   Apiary ' );

		$donor = get_post( $id );
		$this->assertSame( MHBA_Auction_Donors::POST_TYPE, $donor->post_type );
		$this->assertSame( 'publish', $donor->post_status );
		$this->assertSame( 'New Apiary', $donor->post_title );
		foreach ( array_keys( MHBA_Auction_Donors::fields() ) as $key ) {
			$this->assertSame( '', get_post_meta( $id, $key, true ) );
		}
	}

	public function test_a_known_name_makes_no_new_donor() {
		$id = $this->create_donor( 'Example Apiary' );

		$this->assertSame( $id, MHBA_Auction_Donors::find_or_create_by_name( 'example apiary' ) );
		$this->assertSame( 1, $this->donor_count() );
	}

	public function test_a_blank_name_makes_nothing() {
		$this->assertNull( MHBA_Auction_Donors::find_or_create_by_name( " \t " ) );
		$this->assertSame( 0, $this->donor_count() );
	}
}
