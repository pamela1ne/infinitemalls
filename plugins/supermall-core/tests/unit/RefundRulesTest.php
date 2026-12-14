<?php
/**
 * Phase 7 step 4a: copying refunds to supplier parts (F1 fix).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Orders\RefundRules;

final class RefundRulesTest extends TestCase {

	private const MAP = array(
		// main line => part / part line / quantity not yet refunded on the part.
		11 => array( 'part' => 201, 'item' => 2011, 'qty_left' => 2 ),
		12 => array( 'part' => 202, 'item' => 2021, 'qty_left' => 1 ),
		13 => array( 'part' => 201, 'item' => 2012, 'qty_left' => 5 ),
	);

	public function test_centavos(): void {
		$this->assertSame( 19900, RefundRules::cents( '-199.00' ) );
		$this->assertSame( 33, RefundRules::cents( 0.33 ) );
		$this->assertSame( 1001, RefundRules::cents( '10.005' ) );
		$this->assertSame( 30, RefundRules::cents( 0.1 + 0.2 ) );
		$this->assertSame( '0.07', RefundRules::money( 7 ) );
		$this->assertSame( '1234.50', RefundRules::money( 123450 ) );
		$this->assertSame( '0.00', RefundRules::money( 0 ) );
	}

	public function test_lines_go_to_the_part_they_came_from(): void {
		$plan = RefundRules::plan(
			array(
				array( 'parent_item' => 11, 'qty' => -1, 'total' => '-199.00', 'taxes' => array() ),
				array( 'parent_item' => 12, 'qty' => -1, 'total' => '-473.00', 'taxes' => array() ),
				array( 'parent_item' => 13, 'qty' => -3, 'total' => '-100.05', 'taxes' => array( 4 => '-12.01' ) ),
			),
			self::MAP
		);
		$this->assertSame( array(), $plan['skipped'] );
		$this->assertSame( array( 201, 202 ), array_keys( $plan['parts'] ) );
		$this->assertSame( '311.06', $plan['parts'][201]['amount'], '199.00 + 100.05 + 12.01' );
		$this->assertSame( 31106, $plan['parts'][201]['cents'] );
		$this->assertSame(
			array(
				2011 => array( 'qty' => 1, 'refund_total' => '199.00', 'refund_tax' => array() ),
				2012 => array( 'qty' => 3, 'refund_total' => '100.05', 'refund_tax' => array( 4 => '12.01' ) ),
			),
			$plan['parts'][201]['line_items']
		);
		$this->assertSame( '473.00', $plan['parts'][202]['amount'] );
	}

	public function test_amounts_add_up_exactly_over_many_lines(): void {
		$lines = array();
		$map   = array();
		for ( $i = 1; $i <= 30; $i++ ) {
			$lines[]  = array( 'parent_item' => $i, 'qty' => 1, 'total' => '0.10', 'taxes' => array( 1 => '0.01' ) );
			$map[ $i ] = array( 'part' => 9, 'item' => 900 + $i, 'qty_left' => 1 );
		}
		$this->assertSame( '3.30', RefundRules::plan( $lines, $map )['parts'][9]['amount'] );
	}

	public function test_lines_without_a_part_or_with_too_many_are_reported_not_guessed(): void {
		$plan = RefundRules::plan(
			array(
				array( 'parent_item' => 99, 'qty' => 1, 'total' => '50', 'taxes' => array() ),
				array( 'parent_item' => 12, 'qty' => 2, 'total' => '946', 'taxes' => array() ),
				array( 'parent_item' => 11, 'qty' => 2, 'total' => '398', 'taxes' => array() ),
			),
			self::MAP
		);
		$this->assertSame( array( 99 => 'no_part', 12 => 'too_many' ), $plan['skipped'] );
		$this->assertSame( array( 201 ), array_keys( $plan['parts'] ) );
		$this->assertSame( '398.00', $plan['parts'][201]['amount'] );
	}

	public function test_empty_lines_and_no_lines_copy_nothing(): void {
		$plan = RefundRules::plan( array( array( 'parent_item' => 11, 'qty' => 0, 'total' => '0', 'taxes' => array( 1 => 0 ) ) ), self::MAP );
		$this->assertSame( array(), $plan['parts'] );
		$this->assertSame( array(), $plan['skipped'] );
		$this->assertSame( array( 'parts' => array(), 'skipped' => array() ), RefundRules::plan( array(), self::MAP ) );
	}

	public function test_amount_only_line_refund_without_quantity_is_copied_as_amount(): void {
		// Admin refunds ₱50 on a line without returning a unit (e.g. a partial price adjustment on that item).
		$plan = RefundRules::plan( array( array( 'parent_item' => 11, 'qty' => 0, 'total' => '-50.00', 'taxes' => array() ) ), self::MAP );
		$this->assertSame( array( 'qty' => 0, 'refund_total' => '50.00', 'refund_tax' => array() ), $plan['parts'][201]['line_items'][2011] );
	}
}
