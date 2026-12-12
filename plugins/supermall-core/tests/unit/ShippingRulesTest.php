<?php
/**
 * Phase 7 step 1: shipping rules.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Orders\ShippingRules;
use Supermall\Suppliers\OrderRules;

final class ShippingRulesTest extends TestCase {

	public function test_tracking_numbers_are_normalised_or_refused(): void {
		$this->assertSame( 'JT0012345678', ShippingRules::tracking( ' jt 0012 3456 78 ' ) );
		$this->assertSame( 'NV-PH-123456', ShippingRules::tracking( 'nv-ph-123456' ) );
		foreach ( array( '', '12345', 'ABCDEFGH', str_repeat( '1', 31 ), 'AB12<script>', "AB12'34", 'AB12;DROP', 'AB_123456', '１２３４５６' ) as $bad ) {
			$this->assertSame( '', ShippingRules::tracking( $bad ), $bad );
		}
	}

	public function test_couriers_and_other_names(): void {
		$this->assertSame( 'jnt', ShippingRules::courier_key( 'jnt' ) );
		$this->assertSame( '', ShippingRules::courier_key( 'JNT' ) );
		$this->assertSame( '', ShippingRules::courier_key( 'dhl' ) );
		$this->assertSame( 'Lalamove', ShippingRules::other_name( '  Lalamove ' ) );
		$this->assertSame( "2GO Express & Co.", ShippingRules::other_name( "2GO   Express & Co." ) );
		foreach ( array( '', 'A', str_repeat( 'a', 41 ), '<b>x</b>', 'x"y', 'ship@me' ) as $bad ) {
			$this->assertSame( '', ShippingRules::other_name( $bad ), $bad );
		}
		$this->assertSame( 'J&T Express', ShippingRules::courier_label( array( 'courier' => 'jnt' ) ) );
		$this->assertSame( 'Lalamove', ShippingRules::courier_label( array( 'courier' => 'other', 'courier_name' => 'Lalamove' ) ) );
		$this->assertSame( '', ShippingRules::courier_label( array( 'courier' => 'nope' ) ) );
	}

	public function test_check_new_and_corrected_parcels(): void {
		$ok = ShippingRules::check( 'lbc', '', 'lbc 123456', array(), null );
		$this->assertTrue( $ok['ok'] );
		$this->assertSame( array( 'courier' => 'lbc', 'courier_name' => '', 'tracking' => 'LBC123456' ), $ok['parcel'] );

		$this->assertSame( 'courier', ShippingRules::check( '', '', 'LBC123456', array(), null )['problem'] );
		$this->assertSame( 'courier_name', ShippingRules::check( 'other', '', 'LBC123456', array(), null )['problem'] );
		$this->assertSame( 'tracking', ShippingRules::check( 'lbc', '', 'abc', array(), null )['problem'] );
		$this->assertSame( '', ShippingRules::check( 'jnt', 'ignored', 'JT123456', array(), null )['parcel']['courier_name'], 'name only kept for other' );

		$one = array( array( 'courier' => 'jnt', 'courier_name' => '', 'tracking' => 'JT123456' ) );
		$this->assertSame( 'duplicate', ShippingRules::check( 'lbc', '', 'jt123456', $one, null )['problem'] );
		$this->assertTrue( ShippingRules::check( 'lbc', '', 'JT123456', $one, 0 )['ok'], 'correcting the same parcel keeps its number' );
		$this->assertSame( 'no_parcel', ShippingRules::check( 'lbc', '', 'JT999999', $one, 3 )['problem'] );

		$full = array_fill( 0, ShippingRules::MAX_PARCELS, array( 'tracking' => 'X' ) );
		$this->assertSame( 'too_many', ShippingRules::check( 'lbc', '', 'LBC123456', $full, null )['problem'] );
	}

	public function test_stored_parcels_are_cleaned(): void {
		$stored = array(
			array( 'courier' => 'jnt', 'tracking' => 'jt123456', 'shipped_at' => '1797000000', 'by' => '2' ),
			array( 'courier' => 'dhl', 'tracking' => 'DH123456' ),
			array( 'courier' => 'other', 'courier_name' => '', 'tracking' => 'OT123456' ),
			'junk',
			array( 'courier' => 'other', 'courier_name' => 'Lalamove', 'tracking' => 'LM123456' ),
		);
		$parcels = ShippingRules::parcels( $stored );
		$this->assertCount( 2, $parcels );
		$this->assertSame( 'JT123456', $parcels[0]['tracking'] );
		$this->assertSame( 1797000000, $parcels[0]['shipped_at'] );
		$this->assertSame( 'Lalamove', $parcels[1]['courier_name'] );
		$this->assertSame( array(), ShippingRules::parcels( 'a:1:{}' ) );
		$this->assertCount( ShippingRules::MAX_PARCELS, ShippingRules::parcels( array_fill( 0, 15, array( 'courier' => 'lbc', 'tracking' => 'LBC123456' ) ) ) );
	}

	public function test_status_steps(): void {
		$this->assertTrue( ShippingRules::can_add_parcel( 'processing' ) );
		foreach ( array( 'shipped', 'completed', 'cancelled', 'refunded', 'on-hold', 'pending' ) as $status ) {
			$this->assertFalse( ShippingRules::can_add_parcel( $status ), $status );
		}
		$this->assertTrue( ShippingRules::can_edit_parcels( 'processing' ) );
		$this->assertTrue( ShippingRules::can_edit_parcels( 'shipped' ) );
		$this->assertFalse( ShippingRules::can_edit_parcels( 'completed' ) );
		$this->assertFalse( ShippingRules::can_edit_parcels( 'cancelled' ) );

		$this->assertSame( 'shipped', ShippingRules::status_after_parcel( 'processing', true ) );
		$this->assertSame( 'processing', ShippingRules::status_after_parcel( 'processing', false ) );
		$this->assertSame( 'shipped', ShippingRules::status_after_parcel( 'shipped', true ) );

		$this->assertSame( 'to_prepare', ShippingRules::progress( 'processing', 0 ) );
		$this->assertSame( 'partly_shipped', ShippingRules::progress( 'processing', 1 ) );
		$this->assertSame( 'shipped', ShippingRules::progress( 'shipped', 2 ) );
		$this->assertSame( 'delivered', ShippingRules::progress( 'completed', 2 ) );

		$this->assertFalse( OrderRules::can_complete( 'processing' ), 'delivered only after shipping' );
		$this->assertTrue( OrderRules::can_complete( 'shipped' ) );
		$this->assertTrue( OrderRules::visible( 'shipped', false ) );
	}

	public function test_dokan_never_copies_main_order_shipping_status(): void {
		// Dokan Lite 5.3.8 default list (Order\Hooks::is_status_change_allowed) plus ours.
		$list = ShippingRules::dokan_whitelist(
			array(
				'wc-pending'    => array( 'any' ),
				'wc-processing' => array( 'wc-completed', 'wc-failed', 'wc-cancelled', 'wc-refunded' ),
				'wc-completed'  => array( 'wc-refunded' ),
			)
		);
		$allowed = static function ( array $list, string $from, string $to ): bool {
			// Same decision as Dokan: unknown statuses pass; "any" passes; else must be listed.
			if ( ! array_key_exists( $from, $list ) || ! array_key_exists( $to, $list ) ) {
				return true;
			}
			return in_array( 'any', $list[ $from ], true ) || in_array( $to, $list[ $from ], true );
		};
		$this->assertFalse( $allowed( $list, 'wc-processing', 'wc-shipped' ), 'main order shipped does not ship every supplier part' );
		$this->assertFalse( $allowed( $list, 'wc-shipped', 'wc-processing' ), 'main order back to processing keeps a shipped part' );
		$this->assertTrue( $allowed( $list, 'wc-shipped', 'wc-completed' ) );
		$this->assertTrue( $allowed( $list, 'wc-shipped', 'wc-refunded' ) );
		$this->assertTrue( $allowed( $list, 'wc-shipped', 'wc-cancelled' ) );
	}

	public function test_status_list_puts_shipped_after_processing(): void {
		$list = ShippingRules::with_shipped(
			array(
				'wc-pending'    => 'Pending',
				'wc-processing' => 'Processing',
				'wc-completed'  => 'Completed',
			),
			'Shipped'
		);
		$this->assertSame( array( 'wc-pending', 'wc-processing', 'wc-shipped', 'wc-completed' ), array_keys( $list ) );
		$this->assertSame( $list, ShippingRules::with_shipped( $list, 'Shipped' ) );
		$this->assertArrayHasKey( 'wc-shipped', ShippingRules::with_shipped( array( 'wc-x' => 'X' ), 'Shipped' ) );
	}

	public function test_order_tabs_include_shipped(): void {
		$this->assertSame( 'wc-shipped', OrderRules::tab( 'wc-shipped' ) );
		$this->assertSame( array( 'shipped' ), OrderRules::TABS['wc-shipped'] );
		$this->assertContains( 'shipped', OrderRules::RELEASE_STATUSES );
	}
}
