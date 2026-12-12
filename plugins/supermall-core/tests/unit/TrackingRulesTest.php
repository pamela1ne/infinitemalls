<?php
/**
 * Phase 7 step 2: what the customer sees of their order's delivery.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Orders\TrackingRules;

final class TrackingRulesTest extends TestCase {

	/**
	 * @param mixed $parcels Stored parcels meta.
	 * @return array{status: string, parcels: mixed}
	 */
	private static function part( string $status, $parcels = array() ): array {
		return array( 'status' => $status, 'parcels' => $parcels );
	}

	public function test_parcels_of_all_parts_are_numbered_in_sending_order_without_suppliers(): void {
		$parts = array(
			self::part( 'shipped', array( array( 'courier' => 'lbc', 'tracking' => 'LBC222222', 'shipped_at' => 200, 'by' => 2 ) ) ),
			self::part(
				'completed',
				array(
					array( 'courier' => 'jnt', 'tracking' => 'JT111111', 'shipped_at' => 100, 'by' => 3 ),
					array( 'courier' => 'other', 'courier_name' => 'Lalamove', 'tracking' => 'LM333333', 'shipped_at' => 300, 'by' => 3 ),
				)
			),
		);
		$parcels = TrackingRules::parcels( $parts );
		$this->assertSame( array( 1, 2, 3 ), array_column( $parcels, 'number' ) );
		$this->assertSame( array( 'JT111111', 'LBC222222', 'LM333333' ), array_column( $parcels, 'tracking' ) );
		$this->assertSame( array( 'J&T Express', 'LBC', 'Lalamove' ), array_column( $parcels, 'courier' ) );
		$this->assertSame( array( true, false, true ), array_column( $parcels, 'delivered' ) );
		foreach ( $parcels as $parcel ) {
			$this->assertSame( array( 'number', 'courier', 'tracking', 'url', 'shipped_at', 'delivered', 'problem' ), array_keys( $parcel ) );
			$this->assertSame( '', $parcel['url'] );
		}
	}

	public function test_cancelled_refunded_and_broken_parcels_are_left_out(): void {
		$parcel = array( 'courier' => 'jnt', 'tracking' => 'JT111111', 'shipped_at' => 1 );
		$parts  = array(
			self::part( 'cancelled', array( $parcel ) ),
			self::part( 'refunded', array( $parcel ) ),
			self::part( 'shipped', array( array( 'courier' => 'dhl', 'tracking' => 'X1234567' ), array( 'courier' => 'jnt', 'tracking' => '<b>1</b>' ), 'junk' ) ),
			self::part( 'shipped', 'not an array' ),
		);
		$this->assertSame( array(), TrackingRules::parcels( $parts ) );
	}

	public function test_progress(): void {
		$p = array( array( 'courier' => 'jnt', 'tracking' => 'JT111111', 'shipped_at' => 1 ) );
		$this->assertSame( '', TrackingRules::progress( array() ) );
		$this->assertSame( '', TrackingRules::progress( array( self::part( 'pending' ), self::part( 'cancelled' ) ) ) );
		$this->assertSame( 'preparing', TrackingRules::progress( array( self::part( 'processing' ), self::part( 'processing' ) ) ) );
		$this->assertSame( 'partly_shipped', TrackingRules::progress( array( self::part( 'processing', $p ), self::part( 'processing' ) ) ) );
		$this->assertSame( 'partly_shipped', TrackingRules::progress( array( self::part( 'shipped', $p ), self::part( 'processing' ) ) ) );
		$this->assertSame( 'shipped', TrackingRules::progress( array( self::part( 'shipped', $p ), self::part( 'completed', $p ) ) ) );
		$this->assertSame( 'shipped', TrackingRules::progress( array( self::part( 'shipped', $p ), self::part( 'cancelled' ) ) ) );
		$this->assertSame( 'delivered', TrackingRules::progress( array( self::part( 'completed', $p ), self::part( 'refunded' ) ) ) );
	}

	public function test_more_to_follow_while_any_part_is_being_prepared(): void {
		$this->assertTrue( TrackingRules::more_to_follow( array( self::part( 'shipped' ), self::part( 'processing' ) ) ) );
		$this->assertFalse( TrackingRules::more_to_follow( array( self::part( 'shipped' ), self::part( 'completed' ), self::part( 'cancelled' ) ) ) );
	}

	public function test_tracking_links_only_for_confirmed_couriers(): void {
		$this->assertSame( array(), TrackingRules::TRACKING_URLS, 'No courier page is confirmed yet' );
		$this->assertSame( '', TrackingRules::tracking_url( 'jnt', 'JT111111' ) );
		$urls = array( 'jnt' => 'https://track.example/?n={tracking}' );
		$this->assertSame( 'https://track.example/?n=JT-111111', TrackingRules::tracking_url( 'jnt', 'JT-111111', $urls ) );
		$this->assertSame( '', TrackingRules::tracking_url( 'lbc', 'LBC111111', $urls ) );
		$this->assertSame( '', TrackingRules::tracking_url( 'jnt', '<x>1234567', $urls ) );
	}
}
