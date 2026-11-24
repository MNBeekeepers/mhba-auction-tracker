<?php
/**
 * Saving a Donor from its edit screen (post.php): the Contact details box.
 * Goes through edit_post(), which post.php calls with the submitted form.
 * All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

require_once ABSPATH . 'wp-admin/includes/post.php';

class Test_MHBA_Auction_Donors_Edit_Screen extends WP_UnitTestCase {

	private int $donor_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		$this->donor_id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
				'meta_input'  => array( MHBA_Auction_Donors::EMAIL => 'old@example.com' ),
			)
		);
	}

	public function tear_down() {
		$_POST = array();
		remove_all_filters( 'redirect_post_location' );
		parent::tear_down();
	}

	/**
	 * Submit the edit form for the Donor, as post.php does.
	 *
	 * @param array<string, string> $fields Form fields on top of the ones every submit has.
	 * @param bool                  $nonce  Whether the Contact details nonce is included.
	 */
	private function submit_edit_form( array $fields, bool $nonce = true ): void {
		$_POST = array_merge(
			array(
				'post_ID'     => (string) $this->donor_id,
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
			),
			$nonce ? array( MHBA_Auction_Donors_Admin::NONCE_FIELD => wp_create_nonce( MHBA_Auction_Donors_Admin::NONCE_ACTION ) ) : array(),
			$fields
		);
		edit_post();
	}

	private function meta( string $key ): string {
		return (string) get_post_meta( $this->donor_id, $key, true );
	}

	private function invalid_email_flagged(): bool {
		$location = apply_filters( 'redirect_post_location', 'post.php?post=' . $this->donor_id . '&action=edit', $this->donor_id );
		return str_contains( $location, MHBA_Auction_Donors_Admin::INVALID_EMAIL_ARG );
	}

	public function test_saving_the_form_stores_the_contact_details() {
		$this->submit_edit_form(
			array(
				'post_title'                             => 'Brød & Honning',
				MHBA_Auction_Donors::ORGANISATION        => 'Brød & Honning Café',
				MHBA_Auction_Donors::CONTACT_PERSON      => 'Søren <b>Testsen</b>',
				MHBA_Auction_Donors::EMAIL               => 'soren@example.org',
				MHBA_Auction_Donors::PHONE               => '555-0100',
				MHBA_Auction_Donors::ADDRESS             => "1 Hive Lane\nAnytown, MN 55555",
				MHBA_Auction_Donors::NOTES               => 'Gives bread.',
			)
		);

		$this->assertSame( 'Brød & Honning', get_post( $this->donor_id )->post_title );
		$this->assertSame( 'Brød & Honning Café', $this->meta( MHBA_Auction_Donors::ORGANISATION ) );
		$this->assertSame( 'Søren Testsen', $this->meta( MHBA_Auction_Donors::CONTACT_PERSON ) );
		$this->assertSame( 'soren@example.org', $this->meta( MHBA_Auction_Donors::EMAIL ) );
		$this->assertSame( '555-0100', $this->meta( MHBA_Auction_Donors::PHONE ) );
		$this->assertSame( "1 Hive Lane\nAnytown, MN 55555", $this->meta( MHBA_Auction_Donors::ADDRESS ) );
		$this->assertSame( 'Gives bread.', $this->meta( MHBA_Auction_Donors::NOTES ) );
		$this->assertFalse( $this->invalid_email_flagged() );
	}

	public function test_invalid_email_keeps_the_old_one_saves_the_rest_and_flags_it() {
		$this->submit_edit_form(
			array(
				MHBA_Auction_Donors::EMAIL => 'not-an-email',
				MHBA_Auction_Donors::PHONE => '555-0199',
			)
		);

		$this->assertSame( 'old@example.com', $this->meta( MHBA_Auction_Donors::EMAIL ) );
		$this->assertSame( '555-0199', $this->meta( MHBA_Auction_Donors::PHONE ) );
		$this->assertTrue( $this->invalid_email_flagged() );
	}

	public function test_email_can_be_cleared() {
		$this->submit_edit_form( array( MHBA_Auction_Donors::EMAIL => '' ) );

		$this->assertSame( '', $this->meta( MHBA_Auction_Donors::EMAIL ) );
		$this->assertFalse( $this->invalid_email_flagged() );
	}

	public function test_contact_details_are_ignored_without_the_form_nonce() {
		$this->submit_edit_form( array( MHBA_Auction_Donors::PHONE => '555-0199' ), false );

		$this->assertSame( '', $this->meta( MHBA_Auction_Donors::PHONE ) );
	}
}
