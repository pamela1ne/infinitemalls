<?php
/**
 * Phase 7 step 5: settlement rules.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Settlements\SettlementRules as R;

final class SettlementRulesTest extends TestCase {

	private function manila(): \DateTimeZone {
		return new \DateTimeZone( 'Asia/Manila' );
	}

	private function at( string $local ): int {
		return ( new \DateTimeImmutable( $local, $this->manila() ) )->getTimestamp();
	}

	public function test_weeks_run_monday_to_sunday_in_manila_time(): void {
		// Sunday 23:59:59 Manila belongs to the week that started on Monday the 7th.
		$this->assertSame( '2026-12-07', R::week_start( $this->at( '2026-12-13 23:59:59' ), $this->manila() )->format( 'Y-m-d' ) );
		// One second later (Monday 00:00 Manila = Sunday 16:00 UTC) is the next week.
		$this->assertSame( '2026-12-14', R::week_start( $this->at( '2026-12-14 00:00:00' ), $this->manila() )->format( 'Y-m-d' ) );
		// In UTC it is still Sunday, but the store's week has changed.
		$this->assertSame( 'Sun', gmdate( 'D', $this->at( '2026-12-14 00:00:00' ) ) );

		$closed = R::last_closed_week( $this->at( '2026-12-16 10:00:00' ), $this->manila() );
		$this->assertSame( '2026-12-07', $closed['week'] );
		$this->assertSame( $this->at( '2026-12-13 23:59:59' ), $closed['end'] );
		// On Monday 00:00 the week just ended is the closed one.
		$this->assertSame( '2026-12-07', R::last_closed_week( $this->at( '2026-12-14 00:00:00' ), $this->manila() )['week'] );
		// Year boundary.
		$this->assertSame( '2026-12-28', R::last_closed_week( $this->at( '2027-01-05 09:00:00' ), $this->manila() )['week'] );
		$this->assertSame( '2027-01-03', R::week_last_day( '2026-12-28' ) );
	}

	public function test_week_keys(): void {
		$this->assertSame( '2026-12-07', R::week( '2026-12-07' ) );
		$this->assertSame( '', R::week( '2026-12-08' ), 'a Tuesday is not a week key' );
		$this->assertSame( '', R::week( '2026-02-30' ) );
		$this->assertSame( '', R::week( "2026-12-07\n" ) );
		$this->assertSame( '', R::week( '1999-12-27' ) );
		$this->assertSame( '', R::week( 'x' ) );
	}

	public function test_amounts_in_centavos(): void {
		$this->assertSame( 19950, R::to_cents( '199.5' ) );
		$this->assertSame( 123450, R::to_cents( '₱1,234.50' ) );
		$this->assertSame( 7, R::to_cents( '0.07' ) );
		$this->assertNull( R::to_cents( '-20' ) );
		$this->assertSame( -2000, R::to_cents( '-20', true ) );
		$this->assertNull( R::to_cents( '1.005' ) );
		$this->assertNull( R::to_cents( '1e3' ) );
		$this->assertNull( R::to_cents( '' ) );
		$this->assertNull( R::to_cents( array() ) );
		$this->assertSame( 33, R::unit_cents( '0.33' ) );
		$this->assertSame( 30, R::unit_cents( 0.1 + 0.2 ) );
		$this->assertNull( R::unit_cents( '' ) );
		$this->assertNull( R::unit_cents( 'abc' ) );
		$this->assertNull( R::unit_cents( '-1' ) );
		$this->assertSame( 0, R::unit_cents( '0' ), 'a recorded zero cost is a cost' );
		$this->assertSame( '-1234.50', R::money( -123450 ) );
		$this->assertSame( '-0.05', R::money( -5 ) );
		$this->assertSame( '0.00', R::money( 0 ) );
	}

	public function test_hold_reasons(): void {
		$cutoff = $this->at( '2026-12-13 23:59:59' );
		$now    = $this->at( '2026-12-14 08:00:00' );
		$ok     = array(
			'delivered_at' => $this->at( '2026-12-06 10:00:00' ),
			'unit'         => '150',
			'open_request' => false,
			'held'         => 0,
			'supplier'     => 7,
		);
		$this->assertSame( '', R::hold( $ok, $cutoff, $now ) );
		// Window ends 13 Dec 10:00, inside the week: ready. Delivered on the 7th: window ends on the 14th, next week.
		$this->assertSame( R::HOLD_WINDOW, R::hold( array( 'delivered_at' => $this->at( '2026-12-07 00:00:01' ) ) + $ok, $cutoff, $now ) );
		$this->assertSame( '', R::hold( array( 'delivered_at' => $this->at( '2026-12-06 23:59:59' ) ) + $ok, $cutoff, $now ) );
		$this->assertSame( R::HOLD_WINDOW, R::hold( array( 'delivered_at' => 0 ) + $ok, $cutoff, $now ) );
		// A cutoff in the future never lets a line in before its window ends now.
		$this->assertSame( R::HOLD_WINDOW, R::hold( $ok, $this->at( '2026-12-20 23:59:59' ), $this->at( '2026-12-13 09:59:59' ) ) );
		$this->assertSame( R::HOLD_SUPPLIER, R::hold( array( 'supplier' => 0 ) + $ok, $cutoff, $now ) );
		$this->assertSame( R::HOLD_REQUEST, R::hold( array( 'open_request' => true ) + $ok, $cutoff, $now ) );
		$this->assertSame( R::HOLD_CANCEL, R::hold( array( 'held' => 1 ) + $ok, $cutoff, $now ) );
		$this->assertSame( R::HOLD_COST, R::hold( array( 'unit' => '' ) + $ok, $cutoff, $now ) );
		$this->assertSame( '', R::hold( array( 'unit' => '0' ) + $ok, $cutoff, $now ) );
	}

	public function test_quantities_and_deductions(): void {
		$this->assertSame( 3, R::payable_qty( 5, -2 ) );
		$this->assertSame( 0, R::payable_qty( 2, 3 ) );

		// Paid for 3 at ₱150; one more refunded: deduct 1.
		$this->assertSame(
			array(
				'qty'   => 1,
				'cents' => -15000,
				'level' => 1,
			),
			R::deduction( 3, 0, 5, -3, 15000 )
		);
		// Same refund seen again: nothing.
		$this->assertNull( R::deduction( 3, 1, 5, -3, 15000 ) );
		// Everything refunded later: deduct the remaining 2, level 3.
		$this->assertSame(
			array(
				'qty'   => 2,
				'cents' => -30000,
				'level' => 3,
			),
			R::deduction( 3, 1, 5, -5, 15000 )
		);
		// Refunds made before the line was recorded were already left out of it.
		$this->assertNull( R::deduction( 3, 0, 5, 2, 15000 ) );
		// A deleted refund never pays back automatically (the admin adds an adjustment).
		$this->assertNull( R::deduction( 3, 2, 5, 0, 15000 ) );
		$this->assertNull( R::deduction( 0, 0, 1, 1, 15000 ) );

		$this->assertSame( 'sale:41', R::sale_key( 41 ) );
		$this->assertSame( 'ded:41:3', R::deduction_key( 41, 3 ) );
		$this->assertSame( 'carry:9', R::carry_key( 9 ) );
	}

	public function test_totals_and_withholding(): void {
		$lines = array(
			array(
				'kind'         => R::SALE,
				'amount_cents' => 45000,
			),
			array(
				'kind'         => R::SALE,
				'amount_cents' => 19950,
			),
			array(
				'kind'         => R::DEDUCTION,
				'amount_cents' => -15000,
			),
			array(
				'kind'         => R::ADJUSTMENT,
				'amount_cents' => -500,
			),
			array(
				'kind'         => R::CARRY,
				'amount_cents' => -2000,
			),
			array(
				'kind'         => 'other',
				'amount_cents' => 99999,
			),
		);
		$this->assertSame(
			array(
				'sales'       => 64950,
				'deductions'  => -15000,
				'adjustments' => -500,
				'carried'     => -2000,
				'total'       => 47450,
				'withholding' => 0,
				'net'         => 47450,
			),
			R::totals( $lines, 0 )
		);
		// 1%: 474.50 → 4.745 → 4.75 (half up).
		$with = R::totals( $lines, 100 );
		$this->assertSame( 475, $with['withholding'] );
		$this->assertSame( 46975, $with['net'] );
		$this->assertSame( 1, R::withholding( 100, 50 ), '0.5 centavo rounds up' );
		$this->assertSame( 0, R::withholding( 99, 50 ) );
		$this->assertSame( 0, R::withholding( -5000, 100 ), 'nothing withheld on a negative week' );
		$this->assertSame( 1500, R::withholding( 10000, 9999 ), 'rate capped at 15%' );

		// Negative week: nothing to pay; closed (the difference carries).
		$neg = R::totals(
			array(
				array(
					'kind'         => R::DEDUCTION,
					'amount_cents' => -30000,
				),
				array(
					'kind'         => R::SALE,
					'amount_cents' => 10000,
				),
			),
			100
		);
		$this->assertSame( -20000, $neg['net'] );
		$this->assertSame( R::CLOSED, R::status_after_approval( $neg['net'] ) );
		$this->assertSame( R::CLOSED, R::status_after_approval( 0 ) );
		$this->assertSame( R::APPROVED, R::status_after_approval( 1 ) );
	}

	public function test_rates(): void {
		$this->assertSame( 100, R::rate_bp( '1' ) );
		$this->assertSame( 50, R::rate_bp( '0.5' ) );
		$this->assertSame( 0, R::rate_bp( '0' ) );
		$this->assertSame( 1500, R::rate_bp( '15' ) );
		$this->assertNull( R::rate_bp( '15.01' ) );
		$this->assertNull( R::rate_bp( '-1' ) );
		$this->assertNull( R::rate_bp( '1%' ) );
	}

	public function test_statuses_and_adjustments(): void {
		$this->assertTrue( R::is_open( R::OPEN ) );
		$this->assertFalse( R::is_open( R::APPROVED ) );
		$this->assertTrue( R::is_locked( R::PAID ) );
		$this->assertTrue( R::is_locked( R::CLOSED ) );
		$this->assertFalse( R::is_locked( R::APPROVED ) );

		$this->assertSame( array(), R::check_adjustment( -2500, 'Damaged in transit, courier claim', R::OPEN ) );
		$this->assertSame( array( 'not_open' ), R::check_adjustment( 100, 'x', R::APPROVED ) );
		$this->assertSame( array( 'amount', 'reason' ), R::check_adjustment( 0, '  ', R::OPEN ) );
		$this->assertSame( array( 'amount' ), R::check_adjustment( null, 'x', R::OPEN ) );
		$this->assertSame( array( 'amount' ), R::check_adjustment( R::ADJUSTMENT_MAX + 1, 'x', R::OPEN ) );
		$this->assertSame( array( 'reason' ), R::check_adjustment( 100, str_repeat( 'é', 201 ), R::OPEN ) );
		$this->assertSame( array(), R::check_adjustment( 100, str_repeat( 'é', 200 ), R::OPEN ) );
	}

	public function test_payouts(): void {
		$ok = array(
			'date'      => '2026-12-16',
			'method'    => 'gcash',
			'reference' => 'GC-778812',
			'cents'     => 47450,
		);
		$this->assertSame( array(), R::check_payout( $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ) );
		$this->assertSame( array( 'not_approved' ), R::check_payout( $ok, R::OPEN, 47450, '2026-12-07', '2026-12-16' ) );
		$this->assertSame( array( 'not_approved' ), R::check_payout( $ok, R::PAID, 47450, '2026-12-07', '2026-12-16' ) );
		$this->assertSame( array( 'amount' ), R::check_payout( array( 'cents' => 47449 ) + $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ) );
		$this->assertSame( array( 'amount' ), R::check_payout( array( 'cents' => null ) + $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ) );
		$this->assertSame( array( 'date' ), R::check_payout( array( 'date' => '2026-12-17' ) + $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ), 'no future dates' );
		$this->assertSame( array( 'date' ), R::check_payout( array( 'date' => '2026-12-06' ) + $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ), 'not before the week' );
		$this->assertSame( array( 'date' ), R::check_payout( array( 'date' => '2026-02-30' ) + $ok, R::APPROVED, 47450, '2026-02-02', '2026-12-16' ) );
		$this->assertSame( array( 'method' ), R::check_payout( array( 'method' => 'paypal' ) + $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ) );
		$this->assertSame( array( 'reference' ), R::check_payout( array( 'reference' => ' ' ) + $ok, R::APPROVED, 47450, '2026-12-07', '2026-12-16' ) );
	}

	public function test_cod_amounts(): void {
		// Parts add up to the order: each slip shows its own amount.
		$this->assertSame(
			array(
				11 => 39800,
				12 => 47300,
			),
			R::cod_amounts(
				87100,
				array(
					11 => array(
						'cents' => 39800,
						'held'  => 0,
					),
					12 => array(
						'cents' => 47300,
						'held'  => 0,
					),
				)
			)
		);
		// The delivery fee sits on the main order only: amounts do not add up, so no slip shows an amount.
		$this->assertSame(
			array(
				11 => null,
				12 => null,
			),
			R::cod_amounts(
				97100,
				array(
					11 => array(
						'cents' => 39800,
						'held'  => 0,
					),
					12 => array(
						'cents' => 47300,
						'held'  => 0,
					),
				)
			)
		);
		// Items cancelled but not refunded yet: that slip says to ask the store.
		$this->assertSame(
			array(
				11 => 39800,
				12 => null,
			),
			R::cod_amounts(
				87100,
				array(
					11 => array(
						'cents' => 39800,
						'held'  => 0,
					),
					12 => array(
						'cents' => 47300,
						'held'  => 1,
					),
				)
			)
		);
		// An order that was not split.
		$this->assertSame(
			array( 5 => 50000 ),
			R::cod_amounts(
				50000,
				array(
					5 => array(
						'cents' => 50000,
						'held'  => 0,
					),
				)
			)
		);
	}
}
