<?php
/**
 * Phase 7 step 3: order status sync, late parts, delivery problems.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Orders\FulfilmentRules;
use Supermall\Orders\ShippingRules;
use Supermall\Orders\TrackingRules;

final class FulfilmentRulesTest extends TestCase {

	public function test_main_order_follows_its_active_parts(): void {
		$cases = array(
			// main, parts, expected ('' = no change).
			array( 'processing', array( 'processing', 'processing' ), '' ),
			array( 'processing', array( 'shipped', 'processing' ), '' ),
			array( 'processing', array( 'shipped', 'shipped' ), 'shipped' ),
			array( 'processing', array( 'shipped', 'completed' ), 'shipped' ),
			array( 'shipped', array( 'completed', 'completed' ), 'completed' ),
			array( 'processing', array( 'completed', 'completed' ), 'completed' ),
			// A cancelled or refunded part does not hold the order back (Dokan alone never completes it).
			array( 'shipped', array( 'completed', 'cancelled' ), 'completed' ),
			array( 'processing', array( 'shipped', 'refunded' ), 'shipped' ),
			// A part sent back to "being prepared" (e.g. returned to sender, to be sent again).
			array( 'shipped', array( 'processing', 'completed' ), 'processing' ),
			array( 'shipped', array( 'shipped', 'shipped' ), '' ),
			// Nothing active: left to the admin (step 4 handles cancellations).
			array( 'processing', array( 'cancelled', 'refunded' ), '' ),
			array( 'processing', array(), '' ),
			// Main statuses the sync never touches.
			array( 'completed', array( 'processing' ), '' ),
			array( 'on-hold', array( 'completed' ), '' ),
			array( 'pending', array( 'completed' ), '' ),
			array( 'cancelled', array( 'completed' ), '' ),
			array( 'refunded', array( 'completed' ), '' ),
			// Unknown part statuses are ignored.
			array( 'processing', array( 'on-hold', 'shipped' ), 'shipped' ),
		);
		foreach ( $cases as $i => list( $main, $parts, $want ) ) {
			$this->assertSame( $want, FulfilmentRules::main_status( $main, $parts ), "case $i: $main <- " . implode( ',', $parts ) );
		}
	}

	public function test_days_and_late(): void {
		$now = 1797000000;
		$this->assertSame( 0, FulfilmentRules::days( 0, $now ) );
		$this->assertSame( 0, FulfilmentRules::days( $now + 50, $now ) );
		$this->assertSame( 1, FulfilmentRules::days( $now - 86400 - 5, $now ) );
		$this->assertFalse( FulfilmentRules::late_to_ship( $now - 2 * 86400 + 60, $now ) );
		$this->assertTrue( FulfilmentRules::late_to_ship( $now - 2 * 86400, $now ) );
		$this->assertFalse( FulfilmentRules::late_to_ship( 0, $now ) );
		$this->assertFalse( FulfilmentRules::late_delivery( $now - 6 * 86400, $now ) );
		$this->assertTrue( FulfilmentRules::late_delivery( $now - 7 * 86400, $now ) );
		$this->assertFalse( FulfilmentRules::late_delivery( 0, $now ) );
	}

	public function test_problems(): void {
		$this->assertSame( 'returned', FulfilmentRules::problem( 'returned' ) );
		$this->assertSame( 'failed_attempt', FulfilmentRules::problem( 'failed_attempt' ) );
		$this->assertSame( '', FulfilmentRules::problem( '' ) );
		foreach ( array( 'lost', 'RETURNED', 'returned ', '<b>', 'delivered' ) as $bad ) {
			$this->assertNull( FulfilmentRules::problem( $bad ), $bad );
		}
		$this->assertTrue( FulfilmentRules::can_set_problem( 'shipped' ) );
		$this->assertTrue( FulfilmentRules::can_set_problem( 'processing' ) );
		foreach ( array( 'completed', 'cancelled', 'refunded', 'pending', 'on-hold' ) as $status ) {
			$this->assertFalse( FulfilmentRules::can_set_problem( $status ), $status );
		}
	}

	public function test_parcels_keep_problems_and_drop_unknown_ones(): void {
		$parcels = ShippingRules::parcels(
			array(
				array( 'courier' => 'jnt', 'tracking' => 'JT111111', 'shipped_at' => 100, 'problem' => 'returned', 'problem_at' => 200 ),
				array( 'courier' => 'lbc', 'tracking' => 'LBC222222', 'shipped_at' => 300, 'problem' => 'lost<script>' ),
			)
		);
		$this->assertSame( 'returned', $parcels[0]['problem'] );
		$this->assertSame( 200, $parcels[0]['problem_at'] );
		$this->assertSame( '', $parcels[1]['problem'] );
		$this->assertTrue( FulfilmentRules::has_problem( $parcels ) );
		$this->assertFalse( FulfilmentRules::has_problem( array( $parcels[1] ) ) );
		$this->assertSame( 300, FulfilmentRules::last_sent( $parcels ) );
		$this->assertSame( 0, FulfilmentRules::last_sent( array() ) );
	}

	public function test_customer_sees_problems_and_a_returned_parcel_is_never_delivered(): void {
		$parcel = static fn( string $tracking, string $problem ): array => array( 'courier' => 'jnt', 'tracking' => $tracking, 'shipped_at' => 1, 'problem' => $problem );
		$shipped = TrackingRules::parcels( array( array( 'status' => 'shipped', 'parcels' => array( $parcel( 'JT111111', 'failed_attempt' ), $parcel( 'JT222222', 'returned' ) ) ) ) );
		$this->assertSame( array( 'failed_attempt', 'returned' ), array_column( $shipped, 'problem' ) );
		$this->assertSame( array( false, false ), array_column( $shipped, 'delivered' ) );
		$done = TrackingRules::parcels( array( array( 'status' => 'completed', 'parcels' => array( $parcel( 'JT111111', 'failed_attempt' ), $parcel( 'JT222222', 'returned' ) ) ) ) );
		// Delivered later after a failed attempt: the old problem is no longer shown.
		$this->assertSame( array( '', 'returned' ), array_column( $done, 'problem' ) );
		$this->assertSame( array( true, false ), array_column( $done, 'delivered' ) );
	}
}
