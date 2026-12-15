<?php
/**
 * Product "Key facts" lines (Phase 8 step 1b).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Storefront\KeyFacts;

/**
 * Checks the pure key-facts rules.
 */
final class KeyFactsTest extends TestCase {

	private static function money(): callable {
		return static fn( float $a ): string => '₱' . number_format( $a, 2 );
	}

	public function test_kg(): void {
		$this->assertSame( 25.0, KeyFacts::kg( '25 kg' ) );
		$this->assertSame( 1.0, KeyFacts::kg( '1kg' ) );
		$this->assertSame( 0.5, KeyFacts::kg( '500 g' ) );
		$this->assertSame( 2.5, KeyFacts::kg( '2,5 KG' ) );
		$this->assertSame( 50.0, KeyFacts::kg( '50 kilos' ) );
		foreach ( array( '', 'Small', '25 L', '0 kg', 'kg', '25kg bag', '1 x 25 kg' ) as $bad ) {
			$this->assertNull( KeyFacts::kg( $bad ), $bad );
		}
	}

	public function test_full_lines_for_a_one_size_bag(): void {
		$lines = KeyFacts::lines(
			array(
				'brand'       => 'B-MEG',
				'attributes'  => array(
					'Bag Size'  => array( '25 kg' ),
					'Feed Form' => array( 'Mash' ),
				),
				'price'       => 1500.0,
				'variable'    => false,
				'in_stock'    => true,
				'free_min'    => 1500.0,
				'cod_max'     => 5000.0,
				'return_days' => 7,
			),
			self::money()
		);
		$this->assertSame(
			array(
				'Brand'            => 'B-MEG',
				'Bag Size'         => '25 kg',
				'Feed Form'        => 'Mash',
				'Price per kg'     => '₱60.00',
				'Availability'     => 'In stock',
				'Delivery'         => 'Anywhere in the Philippines; free on orders of ₱1,500.00 and up',
				'Cash on delivery' => 'Available for orders up to ₱5,000.00',
				'Returns'          => 'Faulty or wrong item: request a return within 7 days of delivery',
			),
			$lines
		);
	}

	public function test_lines_left_out_when_their_setting_is_not_on(): void {
		$lines = KeyFacts::lines(
			array(
				'attributes'  => array( 'Bag Size' => array( '1 kg', '25 kg' ) ),
				'price'       => 100.0,
				'in_stock'    => false,
				'free_min'    => null,
				'cod_max'     => null,
				'return_days' => null,
			),
			self::money()
		);
		$this->assertArrayNotHasKey( 'Brand', $lines );
		$this->assertArrayNotHasKey( 'Price per kg', $lines, 'several sizes: no single price per kg' );
		$this->assertArrayNotHasKey( 'Cash on delivery', $lines );
		$this->assertArrayNotHasKey( 'Returns', $lines );
		$this->assertSame( 'Out of stock', $lines['Availability'] );
		$this->assertSame( 'Anywhere in the Philippines', $lines['Delivery'] );
		$this->assertSame( '1 kg, 25 kg', $lines['Bag Size'] );
	}

	public function test_no_price_per_kg_for_variable_or_unpriced_products(): void {
		$base = array( 'attributes' => array( 'Bag Size' => array( '25 kg' ) ) );
		$this->assertArrayNotHasKey(
			'Price per kg',
			KeyFacts::lines(
				$base + array(
					'price'    => 1500.0,
					'variable' => true,
				),
				self::money()
			)
		);
		$this->assertArrayNotHasKey( 'Price per kg', KeyFacts::lines( $base + array( 'price' => null ), self::money() ) );
		$this->assertArrayNotHasKey( 'Price per kg', KeyFacts::lines( $base + array( 'price' => 0.0 ), self::money() ) );
	}

	public function test_attribute_lines_are_capped(): void {
		$attrs = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$attrs[ "A{$i}" ] = array( 'v' );
		}
		$lines = KeyFacts::lines( array( 'attributes' => $attrs ), self::money() );
		$this->assertArrayHasKey( 'A4', $lines );
		$this->assertArrayNotHasKey( 'A5', $lines );
	}

	public function test_same_min(): void {
		$this->assertSame( 1500.0, KeyFacts::same_min( array( 1500.0, 1500.0, 1500.0, 1500.0 ) ) );
		$this->assertNull( KeyFacts::same_min( array( 1500.0, 2000.0 ) ), 'zones differ' );
		$this->assertNull( KeyFacts::same_min( array( 1500.0, null ) ), 'a zone has no free delivery' );
		$this->assertNull( KeyFacts::same_min( array() ) );
	}
}
