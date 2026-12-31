<?php
/**
 * Item intake: the rules an Item must pass, whichever way it arrives. The
 * routes (REST, the edit screen) only show its problems their own way, so
 * the rules are tested here. All data is fake.
 *
 * @package MHBA_Auction_Tracker
 */

class Test_MHBA_Auction_Item_Intake extends WP_UnitTestCase {

	const EVENT = MHBA_Auction_Events::TAXONOMY;

	private int $donor_id;

	public function set_up() {
		parent::set_up();
		MHBA_Auction_Roles::install();
		// Core drops tax_input (the Event) for a user who can't assign terms.
		wp_set_current_user( self::factory()->user->create( array( 'role' => MHBA_Auction_Roles::MANAGER ) ) );
		// The test library unregisters every meta key after each test.
		MHBA_Auction_Donors::register();
		MHBA_Auction_Items::register();
		$this->donor_id = self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Donors::POST_TYPE,
				'post_title'  => 'Example Apiary',
				'post_status' => 'publish',
			)
		);
	}

	private function create_event( string $name ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => self::EVENT,
				'name'     => $name,
			)
		);
	}

	/**
	 * Problems with a new Item that has a description, so only the other
	 * details under test can have any.
	 *
	 * @param array<string, mixed> $details
	 * @return array<string, string>
	 */
	private function new_item_problems( array $details ): array {
		return MHBA_Auction_Item_Intake::problems( array( MHBA_Auction_Items::DESCRIPTION => 'Jar of honey' ) + $details );
	}

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public function invalid_details(): array {
		return array(
			'zero quantity'               => array( MHBA_Auction_Items::QUANTITY, 0 ),
			'negative quantity'           => array( MHBA_Auction_Items::QUANTITY, -2 ),
			'fractional quantity'         => array( MHBA_Auction_Items::QUANTITY, 1.5 ),
			'typed fractional quantity'   => array( MHBA_Auction_Items::QUANTITY, '1.5' ),
			'negative estimated value'    => array( MHBA_Auction_Items::ESTIMATED_VALUE, -0.01 ),
			'estimated value not a sum'   => array( MHBA_Auction_Items::ESTIMATED_VALUE, 'lots' ),
			'status not pledged/received' => array( MHBA_Auction_Items::STATUS, 'sold' ),
			'no such donor'               => array( MHBA_Auction_Items::DONOR, 999999 ),
			'donor not a number'          => array( MHBA_Auction_Items::DONOR, 'Example Apiary' ),
			'no such photo'               => array( MHBA_Auction_Items::PHOTO, 999999 ),
			'photo not a number'          => array( MHBA_Auction_Items::PHOTO, 'photo.jpg' ),
		);
	}

	/**
	 * @dataProvider invalid_details
	 * @param mixed $value
	 */
	public function test_an_invalid_detail_is_a_problem_with_that_detail( string $key, $value ) {
		$problems = $this->new_item_problems( array( $key => $value ) );

		$this->assertSame( array( $key ), array_keys( $problems ) );
	}

	public function test_valid_details_have_no_problems() {
		$problems = $this->new_item_problems(
			array(
				MHBA_Auction_Items::DONOR           => $this->donor_id,
				MHBA_Auction_Items::QUANTITY        => '6',
				MHBA_Auction_Items::ESTIMATED_VALUE => 0,
				MHBA_Auction_Items::STATUS          => 'received',
				MHBA_Auction_Items::LOCATION        => 'Shed',
			)
		);

		$this->assertSame( array(), $problems );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public function no_donor(): array {
		return array(
			'0'       => array( 0 ),
			"'0'"     => array( '0' ),
			'empty'   => array( '' ),
			'nothing' => array( null ),
		);
	}

	/**
	 * No Donor isn't a problem: the Item gets the Anonymous Donor once saved.
	 *
	 * @dataProvider no_donor
	 * @param mixed $donor
	 */
	public function test_no_donor_is_not_a_problem( $donor ) {
		$this->assertSame( array(), $this->new_item_problems( array( MHBA_Auction_Items::DONOR => $donor ) ) );
	}

	public function test_a_trashed_donor_is_a_problem() {
		wp_trash_post( $this->donor_id );

		$this->assertSame( array( MHBA_Auction_Items::DONOR ), array_keys( $this->new_item_problems( array( MHBA_Auction_Items::DONOR => $this->donor_id ) ) ) );
	}

	public function test_every_problem_is_returned_at_once() {
		$problems = $this->new_item_problems(
			array(
				MHBA_Auction_Items::QUANTITY        => 0,
				MHBA_Auction_Items::ESTIMATED_VALUE => -5,
				MHBA_Auction_Items::STATUS          => 'received',
			)
		);

		$this->assertSame(
			array(
				MHBA_Auction_Items::QUANTITY        => 'Quantity must be a whole number, 1 or more.',
				MHBA_Auction_Items::ESTIMATED_VALUE => 'Estimated value must be an amount of 0 or more.',
			),
			$problems
		);
	}

	public function test_an_item_number_is_never_accepted() {
		$problems = $this->new_item_problems( array( MHBA_Auction_Items::NUMBER => 42 ) );

		$this->assertSame( array( MHBA_Auction_Items::NUMBER ), array_keys( $problems ) );
	}

	public function test_an_item_is_in_one_event() {
		$problems = $this->new_item_problems( array( self::EVENT => array( $this->create_event( '2027 Banquet' ), $this->create_event( '2028 Banquet' ) ) ) );

		$this->assertSame( array( self::EVENT => 'An Item belongs to one Event.' ), $problems );
	}

	public function test_an_event_that_does_not_exist_is_a_problem() {
		$problems = $this->new_item_problems( array( self::EVENT => array( 999999 ) ) );

		$this->assertSame( array( self::EVENT ), array_keys( $problems ) );
	}

	/**
	 * No Event means the Current Event, so it isn't a problem.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function accepted_events(): array {
		return array(
			'none'           => array( array() ),
			'none, as 0'     => array( 0 ),
			'none, as empty' => array( '' ),
			'an Event'       => array( 'existing' ),
		);
	}

	/**
	 * @dataProvider accepted_events
	 * @param mixed $event
	 */
	public function test_one_existing_event_or_none_is_accepted( $event ) {
		if ( 'existing' === $event ) {
			$event = array( $this->create_event( '2027 Banquet' ) );
		}

		$this->assertSame( array(), $this->new_item_problems( array( self::EVENT => $event ) ) );
	}

	/**
	 * An Item saved in an Event; it gets a Package of one.
	 */
	private function item_in( int $event_id ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => MHBA_Auction_Items::POST_TYPE,
				'post_title'  => 'Smoker',
				'post_status' => 'publish',
				'tax_input'   => array( self::EVENT => array( $event_id ) ),
				'meta_input'  => array( MHBA_Auction_Items::DONOR => $this->donor_id ),
			)
		);
	}

	public function test_a_package_must_be_in_the_event_the_item_is_going_into() {
		$this_year = $this->create_event( '2027 Banquet' );
		$next_year = $this->create_event( '2028 Banquet' );
		$basket    = MHBA_Auction_Packages::package_id( $this->item_in( $next_year ) );

		$into_this_year = $this->new_item_problems(
			array(
				self::EVENT                 => array( $this_year ),
				MHBA_Auction_Items::PACKAGE => $basket,
			)
		);
		$into_next_year = $this->new_item_problems(
			array(
				self::EVENT                 => array( $next_year ),
				MHBA_Auction_Items::PACKAGE => $basket,
			)
		);

		$this->assertSame( array( MHBA_Auction_Items::PACKAGE => "An Item can only join a Package in the Item's own Event." ), $into_this_year );
		$this->assertSame( array(), $into_next_year );
	}

	public function test_with_no_event_sent_a_new_item_goes_into_the_current_event_and_an_existing_one_stays_in_its_own() {
		$this->create_event( '2027 Banquet' ); // The first Event is the Current Event.
		$next_year = $this->create_event( '2028 Banquet' );
		$basket    = MHBA_Auction_Packages::package_id( $this->item_in( $next_year ) );
		$existing  = $this->item_in( $next_year );

		$new_item      = $this->new_item_problems( array( MHBA_Auction_Items::PACKAGE => $basket ) );
		$existing_item = MHBA_Auction_Item_Intake::problems( array( MHBA_Auction_Items::PACKAGE => $basket ), $existing );

		$this->assertSame( array( MHBA_Auction_Items::PACKAGE ), array_keys( $new_item ) );
		$this->assertSame( array(), $existing_item );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public function blank_descriptions(): array {
		return array(
			'empty'               => array( '' ),
			'only spaces'         => array( "  \t " ),
			'only a no-break one' => array( "\u{00A0}" ),
			'only markup'         => array( '<b> </b>' ),
			'nothing'             => array( null ),
			'not text'            => array( array( 'Jar of honey' ) ),
		);
	}

	/**
	 * @dataProvider blank_descriptions
	 * @param mixed $description
	 */
	public function test_a_blank_description_is_a_problem( $description ) {
		$details  = array( MHBA_Auction_Items::DESCRIPTION => $description );
		$expected = array( MHBA_Auction_Items::DESCRIPTION => 'Please describe the Item.' );

		$this->assertSame( $expected, MHBA_Auction_Item_Intake::problems( $details ) );
		$this->assertSame( $expected, MHBA_Auction_Item_Intake::problems( $details, $this->item_in( $this->create_event( '2027 Banquet' ) ) ) );
	}

	public function test_a_new_item_sent_with_no_description_is_a_problem() {
		$problems = MHBA_Auction_Item_Intake::problems( array( MHBA_Auction_Items::QUANTITY => 2 ) );

		$this->assertSame( array( MHBA_Auction_Items::DESCRIPTION => 'Please describe the Item.' ), $problems );
	}

	public function test_an_existing_item_is_checked_only_on_the_details_sent() {
		$existing = $this->item_in( $this->create_event( '2027 Banquet' ) );
		update_post_meta( $existing, MHBA_Auction_Items::QUANTITY, 0 ); // Saved before the rule, say.

		$this->assertSame( array(), MHBA_Auction_Item_Intake::problems( array( MHBA_Auction_Items::LOCATION => 'Shed' ), $existing ) );
	}
}
