<?php
/**
 * The Anonymous Donor: the one Donor an Item gets when it's saved with no
 * Donor. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Anonymous_Donor extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
	}

	public function test_it_is_made_on_first_use_as_an_ordinary_donor_named_anonymous() {
		$donor = MHBA_Auction_Donors::anonymous();

		$this->assertSame( MHBA_Auction_Donors::POST_TYPE, $donor->post_type );
		$this->assertSame( 'Anonymous', $donor->post_title );
		$this->assertSame( 'publish', $donor->post_status );
	}

	public function test_it_is_reused_after_that() {
		$first = MHBA_Auction_Donors::anonymous();

		$this->assertSame( $first->ID, MHBA_Auction_Donors::anonymous()->ID );
		$this->assertCount(
			1,
			get_posts(
				array(
					'post_type'   => MHBA_Auction_Donors::POST_TYPE,
					'post_status' => 'any',
				)
			)
		);
	}

	public function test_a_remembered_id_that_is_not_a_donor_is_not_used() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( MHBA_Auction_Donors::ANONYMOUS_OPTION, $page );

		$donor = MHBA_Auction_Donors::anonymous();

		$this->assertSame( MHBA_Auction_Donors::POST_TYPE, $donor->post_type );
		$this->assertSame( 'Anonymous', $donor->post_title );
	}

	public function test_a_donor_someone_already_named_anonymous_is_used_rather_than_making_a_second() {
		$existing = self::factory()->post->create(
			array(
				'post_type'  => MHBA_Auction_Donors::POST_TYPE,
				'post_title' => 'anonymous',
			)
		);

		$this->assertSame( $existing, MHBA_Auction_Donors::anonymous()->ID );
		$this->assertSame( $existing, (int) get_option( MHBA_Auction_Donors::ANONYMOUS_OPTION ) );
	}

	/**
	 * @return array<string, array{0: callable(int): mixed}>
	 */
	public function gone(): array {
		return array(
			'deleted' => array( static fn ( int $id ) => wp_delete_post( $id, true ) ),
			'trashed' => array( static fn ( int $id ) => wp_trash_post( $id ) ),
		);
	}

	/**
	 * @dataProvider gone
	 * @param callable(int): mixed $remove
	 */
	public function test_it_is_made_afresh_if_it_was_removed( callable $remove ) {
		$old = MHBA_Auction_Donors::anonymous()->ID;
		$remove( $old );

		$fresh = MHBA_Auction_Donors::anonymous();

		$this->assertNotSame( $old, $fresh->ID );
		$this->assertSame( 'publish', $fresh->post_status );
		$this->assertSame( $fresh->ID, MHBA_Auction_Donors::anonymous()->ID );
	}
}
