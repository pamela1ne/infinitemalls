<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Checkout\PhAddress;
use Supermall\Migrations\M0009CheckoutPhoneRequired;
use Supermall\Tests\unit\InMemoryStore;

/**
 * Philippine mobile number and barangay checks; phone-required migration.
 */
final class PhAddressTest extends TestCase {

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function valid_numbers(): array {
		return array(
			'local'           => array( '09171234567', '09171234567' ),
			'local spaced'    => array( '0917 123 4567', '09171234567' ),
			'local dashed'    => array( '0917-123-4567', '09171234567' ),
			'plus country'    => array( '+639171234567', '09171234567' ),
			'plus spaced'     => array( '+63 917 123 4567', '09171234567' ),
			'country no plus' => array( '639171234567', '09171234567' ),
			'brackets'        => array( '(0917) 123.4567', '09171234567' ),
			'padded'          => array( '  09991234567 ', '09991234567' ),
		);
	}

	/**
	 * @dataProvider valid_numbers
	 */
	public function test_valid_mobile_numbers( string $typed, string $normalized ): void {
		$this->assertTrue( PhAddress::is_valid_ph_mobile( $typed ) );
		$this->assertSame( $normalized, PhAddress::normalize_ph_mobile( $typed ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function invalid_numbers(): array {
		return array(
			'empty'           => array( '' ),
			'too short'       => array( '0917123456' ),
			'too long'        => array( '091712345678' ),
			'landline'        => array( '0287654321' ),
			'no leading 9'    => array( '08171234567' ),
			'other country'   => array( '+6591234567' ),
			'letters'         => array( '0917abc4567' ),
			'double plus'     => array( '++639171234567' ),
			'html'            => array( '<b>09171234567</b>' ),
			'leading 0 + +63' => array( '+6309171234567' ),
		);
	}

	/**
	 * @dataProvider invalid_numbers
	 */
	public function test_invalid_mobile_numbers( string $typed ): void {
		$this->assertFalse( PhAddress::is_valid_ph_mobile( $typed ) );
		$this->assertSame( '', PhAddress::normalize_ph_mobile( $typed ) );
	}

	public function test_barangay_values(): void {
		$this->assertTrue( PhAddress::is_valid_barangay( 'Barangay 123' ) );
		$this->assertTrue( PhAddress::is_valid_barangay( 'Santo Niño' ) );
		$this->assertTrue( PhAddress::is_valid_barangay( 'Poblacion' ) );
		$this->assertTrue( PhAddress::is_valid_barangay( str_repeat( 'ñ', 80 ) ) );
		$this->assertFalse( PhAddress::is_valid_barangay( '' ) );
		$this->assertFalse( PhAddress::is_valid_barangay( '   ' ) );
		$this->assertFalse( PhAddress::is_valid_barangay( 'a' ) );
		$this->assertFalse( PhAddress::is_valid_barangay( '--' ) );
		$this->assertFalse( PhAddress::is_valid_barangay( str_repeat( 'a', 81 ) ) );
	}

	public function test_phone_required_migration_is_idempotent(): void {
		$store = new InMemoryStore();
		$store->set( 'woocommerce_checkout_phone_field', 'optional' );

		$changes = ( new M0009CheckoutPhoneRequired() )->up( $store );

		$this->assertSame( 'required', $store->get( 'woocommerce_checkout_phone_field', null ) );
		$this->assertCount( 1, $changes );
		$this->assertSame( 'optional', $changes[0]['old'] );
		$this->assertSame( array(), ( new M0009CheckoutPhoneRequired() )->up( $store ) );
	}

	public function test_ph_locale_orders_barangay_and_relabels_without_touching_other_countries(): void {
		$locale = PhAddress::ph_locale(
			array(
				'PH' => array( 'state' => array( 'required' => true ) ),
				'US' => array( 'state' => array( 'label' => 'State' ) ),
			)
		);
		$this->assertSame( 65, $locale['PH'][ PhAddress::BARANGAY_FIELD ]['priority'] );
		$this->assertSame( 'Province', $locale['PH']['state']['label'] );
		$this->assertTrue( $locale['PH']['state']['required'] );
		$this->assertSame( 'ZIP code', $locale['PH']['postcode']['label'] );
		$this->assertSame( array( 'state' => array( 'label' => 'State' ) ), $locale['US'] );
		$this->assertSame( 'not an array', PhAddress::ph_locale( 'not an array' ) );
	}

	public function test_barangay_line_follows_apartment_line(): void {
		$this->assertSame(
			array( '{address_2}' => "Unit 5\nPoblacion" ),
			PhAddress::address_replacements( array( '{address_2}' => 'Unit 5' ), array( 'barangay' => " Poblacion\n" ) )
		);
		$this->assertSame(
			array( '{address_2}' => '' ),
			PhAddress::address_replacements( array( '{address_2}' => '' ), array( 'city' => 'Quezon City' ) )
		);
	}

	public function test_edit_address_form_puts_barangay_after_apartment_line(): void {
		$fields = PhAddress::order_edit_address_fields(
			array(
				'shipping_first_name'            => array( 'priority' => 10 ),
				'shipping_address_2'             => array( 'priority' => 60 ),
				'shipping_city'                  => array( 'priority' => 70 ),
				'shipping_phone'                 => array( 'priority' => 100 ),
				'_wc_shipping/supermall/barangay' => array( 'label' => 'Barangay' ),
			)
		);
		$this->assertSame(
			array( 'shipping_first_name', 'shipping_address_2', '_wc_shipping/supermall/barangay', 'shipping_city', 'shipping_phone' ),
			array_keys( $fields )
		);
	}
}
