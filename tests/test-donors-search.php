<?php
/**
 * Searching Donors: the Donor list (and REST ?search=) finds Donors by name,
 * organisation, contact person or email. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Donors_Search extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();

		$this->make_donor(
			'Example Apiary',
			array(
				MHBA_Auction_Donors::ORGANISATION   => 'Hive Supply Co',
				MHBA_Auction_Donors::CONTACT_PERSON => 'Pat Sample',
				MHBA_Auction_Donors::EMAIL          => 'pat@example.com',
				MHBA_Auction_Donors::NOTES          => 'Prefers a phone call',
			)
		);
		$this->make_donor(
			'Brød & Honning',
			array(
				MHBA_Auction_Donors::ORGANISATION   => 'Nordic Bakery',
				MHBA_Auction_Donors::CONTACT_PERSON => 'Søren Testsen',
				MHBA_Auction_Donors::EMAIL          => 'soren@example.org',
			)
		);
	}

	/**
	 * @param array<string, string> $meta
	 */
	private function make_donor( string $name, array $meta ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => $name,
				'post_status' => 'publish',
				'meta_input'  => $meta,
			)
		);
	}

	/**
	 * Names of the Donors a search finds, the way the Donor list queries them.
	 *
	 * @return string[]
	 */
	private function search( string $term ): array {
		$query = new WP_Query(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_status' => 'any',
				's'           => $term,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		return wp_list_pluck( $query->posts, 'post_title' );
	}

	/**
	 * @dataProvider searches
	 */
	public function test_search_finds_donors_by_name_organisation_contact_person_or_email( string $term, array $expected ) {
		$this->assertSame( $expected, $this->search( $term ) );
	}

	public static function searches(): array {
		return array(
			'name'                   => array( 'Apiary', array( 'Example Apiary' ) ),
			'non-ASCII name'         => array( 'Brød', array( 'Brød & Honning' ) ),
			'organisation'           => array( 'Nordic', array( 'Brød & Honning' ) ),
			'contact person'         => array( 'Pat Sample', array( 'Example Apiary' ) ),
			'email'                  => array( 'soren@example.org', array( 'Brød & Honning' ) ),
			'shared email domain'    => array( 'example', array( 'Brød & Honning', 'Example Apiary' ) ),
			'no match'               => array( 'Zzyzx', array() ),
			'notes are not searched' => array( 'phone call', array() ),
		);
	}

	public function test_searching_other_post_types_does_not_match_donor_details() {
		self::factory()->post->create( array( 'post_title' => 'Spring newsletter' ) );

		$query = new WP_Query( array( 's' => 'Nordic' ) );

		$this->assertSame( array(), $query->posts );
	}
}
