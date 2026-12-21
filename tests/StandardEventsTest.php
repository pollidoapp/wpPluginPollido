<?php
/**
 * Unit tests for the standard events module.
 *
 * @package Pollido
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers event mode selection and property sanitization.
 */
class StandardEventsTest extends TestCase {

	/**
	 * Coupon, login and sign-up are always sent.
	 *
	 * @return void
	 */
	public function test_base_events_are_always_enabled() {
		$events = Pollido_Standard_Events::events_for_mode( true );

		$this->assertContains( 'Coupon Applied', $events );
		$this->assertContains( 'Login', $events );
		$this->assertContains( 'Sign Up', $events );
	}

	/**
	 * Cart and page events are only sent when autoTrack is off.
	 *
	 * @return void
	 */
	public function test_ga4_sourced_events_require_auto_track_off() {
		$enabled = Pollido_Standard_Events::events_for_mode( false );
		$auto    = Pollido_Standard_Events::events_for_mode( true );

		$ga4_events = array(
			'Product Viewed',
			'Add To Cart',
			'Remove From Cart',
			'Search',
			'Category Viewed',
			'Begin Checkout',
		);

		foreach ( $ga4_events as $event ) {
			$this->assertContains( $event, $enabled );
			$this->assertNotContains( $event, $auto );
		}
	}

	/**
	 * Invalid property keys and oversized strings are dropped or trimmed.
	 *
	 * @return void
	 */
	public function test_properties_are_sanitized() {
		$clean = Pollido_Standard_Events::sanitize_properties(
			array(
				'couponCode'  => 'INDIRIM10',
				'bad key!'    => 'x',
				'long'        => str_repeat( 'a', 600 ),
				'quantity'    => 2,
				'price'       => 99.9,
				'control'     => "line1\nline2",
				'nested'      => array( 'a' ),
				'emptyString' => '   ',
			)
		);

		$this->assertSame( 'INDIRIM10', $clean['couponCode'] );
		$this->assertArrayNotHasKey( 'bad key!', $clean );
		$this->assertArrayNotHasKey( 'nested', $clean );
		$this->assertArrayNotHasKey( 'emptyString', $clean );
		$this->assertSame( 500, strlen( $clean['long'] ) );
		$this->assertSame( 2, $clean['quantity'] );
		$this->assertSame( 99.9, $clean['price'] );
		$this->assertSame( 'line1line2', $clean['control'] );
	}

	/**
	 * Non-array input yields an empty property set.
	 *
	 * @return void
	 */
	public function test_non_array_properties_are_rejected() {
		$this->assertSame( array(), Pollido_Standard_Events::sanitize_properties( 'nope' ) );
		$this->assertSame( array(), Pollido_Standard_Events::sanitize_properties( null ) );
	}

	/**
	 * Event names follow the SDK validation rules.
	 *
	 * @return void
	 */
	public function test_event_names_are_validated() {
		$this->assertSame( 'Coupon Applied', Pollido_Standard_Events::sanitize_event_name( 'Coupon Applied' ) );
		$this->assertSame( '', Pollido_Standard_Events::sanitize_event_name( "Bad\nName" ) );
		$this->assertSame( '', Pollido_Standard_Events::sanitize_event_name( '$custom' ) );
		$this->assertSame( '', Pollido_Standard_Events::sanitize_event_name( 42 ) );
		$this->assertSame( '$purchase', Pollido_Standard_Events::sanitize_event_name( '$purchase' ) );
	}
}
