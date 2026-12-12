<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Migrations\M0016DokanEarningsPage;
use Supermall\Suppliers\EarningsRules;
use Supermall\Suppliers\SupplierEarnings;

/**
 * Supplier earnings rules (Phase 6 step 5).
 */
final class SupplierEarningsTest extends TestCase {

	/**
	 * Order record helper.
	 *
	 * @param array<string, mixed> $over Values to change.
	 * @return array<string, mixed>
	 */
	private static function order( array $over = array() ): array {
		return $over + array(
			'id'      => 1,
			'status'  => 'completed',
			'month'   => '2026-12',
			'ts'      => 100,
			'items'   => 2,
			'total'   => 150.5,
			'missing' => 0,
		);
	}

	public function test_completed_counts_in_its_month_and_all_time(): void {
		$s = EarningsRules::add( EarningsRules::empty_summary(), self::order() );
		$s = EarningsRules::add(
			$s,
			self::order(
				array(
					'id'    => 2,
					'ts'    => 200,
					'items' => 1,
					'total' => 49.5,
				)
			)
		);
		$this->assertSame(
			array(
				'orders'  => 2,
				'items'   => 3,
				'total'   => 200.0,
				'missing' => 0,
			),
			$s['delivered']
		);
		$this->assertSame( 2, $s['months']['2026-12']['orders'] );
		$this->assertSame( 200.0, $s['months']['2026-12']['total'] );
		$this->assertSame(
			array(
				1 => 100,
				2 => 200,
			),
			$s['months']['2026-12']['ids']
		);
		$this->assertSame( 0, $s['preparing']['orders'] );
	}

	public function test_processing_is_being_prepared_not_earned(): void {
		$s = EarningsRules::add(
			EarningsRules::empty_summary(),
			self::order(
				array(
					'status' => 'processing',
					'month'  => '',
				)
			)
		);
		$this->assertSame( 1, $s['preparing']['orders'] );
		$this->assertSame( 150.5, $s['preparing']['total'] );
		$this->assertSame( 0, $s['delivered']['orders'] );
		$this->assertSame( array(), $s['months'] );
	}

	/**
	 * @dataProvider not_earned
	 */
	public function test_other_statuses_earn_nothing( string $status ): void {
		$s = EarningsRules::add( EarningsRules::empty_summary(), self::order( array( 'status' => $status ) ) );
		$this->assertSame( EarningsRules::empty_summary(), $s );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function not_earned(): array {
		return array(
			'refunded'  => array( 'refunded' ),
			'cancelled' => array( 'cancelled' ),
			'pending'   => array( 'pending' ),
			'on-hold'   => array( 'on-hold' ),
			'failed'    => array( 'failed' ),
			'draft'     => array( 'checkout-draft' ),
			'empty'     => array( '' ),
		);
	}

	public function test_completed_without_a_valid_month_is_skipped(): void {
		$s = EarningsRules::add( EarningsRules::empty_summary(), self::order( array( 'month' => 'garbage' ) ) );
		$this->assertSame( 0, $s['delivered']['orders'] );
	}

	public function test_missing_costs_and_negative_values(): void {
		$s = EarningsRules::add(
			EarningsRules::empty_summary(),
			self::order(
				array(
					'missing' => 2,
					'items'   => -5,
				)
			)
		);
		$this->assertSame( 2, $s['delivered']['missing'] );
		$this->assertSame( 0, $s['delivered']['items'] );
	}

	public function test_months_are_newest_first(): void {
		$s = EarningsRules::add( EarningsRules::empty_summary(), self::order( array( 'month' => '2026-10' ) ) );
		$s = EarningsRules::add(
			$s,
			self::order(
				array(
					'id'    => 2,
					'month' => '2026-12',
				)
			)
		);
		$s = EarningsRules::add(
			$s,
			self::order(
				array(
					'id'    => 3,
					'month' => '2026-11',
				)
			)
		);
		$this->assertSame( array( '2026-12', '2026-11', '2026-10' ), array_keys( $s['months'] ) );
	}

	/**
	 * @dataProvider months
	 */
	public function test_month_validation( string $value, string $expected ): void {
		$this->assertSame( $expected, EarningsRules::month( $value ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function months(): array {
		return array(
			'valid'      => array( '2026-12', '2026-12' ),
			'january'    => array( '2027-01', '2027-01' ),
			'month 13'   => array( '2026-13', '' ),
			'month 00'   => array( '2026-00', '' ),
			'no padding' => array( '2026-1', '' ),
			'date'       => array( '2026-12-01', '' ),
			'script'     => array( '<script>', '' ),
			'empty'      => array( '', '' ),
			'too old'    => array( '1999-12', '' ),
			'sql'        => array( "2026-12' OR 1=1", '' ),
		);
	}

	public function test_month_of_uses_manila_time(): void {
		$zone = new \DateTimeZone( 'Asia/Manila' );
		// 2026-11-30 16:30 UTC is 2026-12-01 00:30 in Manila.
		$this->assertSame( '2026-12', EarningsRules::month_of( (int) gmmktime( 16, 30, 0, 11, 30, 2026 ), $zone ) );
		$this->assertSame( '2026-11', EarningsRules::month_of( (int) gmmktime( 15, 59, 0, 11, 30, 2026 ), $zone ) );
	}

	public function test_table_months_current_plus_months_with_deliveries(): void {
		$this->assertSame( array( '2026-12', '2024-05' ), EarningsRules::table_months( '2026-12', array( '2024-05' => array() ) ) );
		$this->assertSame( array( '2026-12' ), EarningsRules::table_months( '2026-12', array( '2026-12' => array() ) ) );
		$this->assertSame( array( '2026-12' ), EarningsRules::table_months( '2026-12', array( 'bad' => array() ) ) );
	}

	public function test_amount_text(): void {
		$this->assertSame( 'Not recorded *', EarningsRules::amount_text( 0.0, 3, '₱0.00', 'Not recorded' ) );
		$this->assertSame( '₱10.00 *', EarningsRules::amount_text( 10.0, 1, '₱10.00', 'Not recorded' ) );
		$this->assertSame( '₱0.00', EarningsRules::amount_text( 0.0, 0, '₱0.00', 'Not recorded' ) );
		$this->assertSame( '₱10.00', EarningsRules::amount_text( 10.0, 0, '₱10.00', 'Not recorded' ) );
	}

	public function test_page_ids_newest_first(): void {
		$ids = array(
			10 => 300,
			11 => 100,
			12 => 200,
		);
		$this->assertSame( array( 10, 12 ), EarningsRules::page_ids( $ids, 1, 2 ) );
		$this->assertSame( array( 11 ), EarningsRules::page_ids( $ids, 2, 2 ) );
		$this->assertSame( array(), EarningsRules::page_ids( $ids, 3, 2 ) );
		$this->assertSame( array( 10, 12 ), EarningsRules::page_ids( $ids, 0, 2 ) );
	}

	public function test_menu_entry_after_orders(): void {
		$menus = SupplierEarnings::with_menu(
			array(
				'dashboard' => array( 'pos' => 10 ),
				'orders'    => array( 'pos' => 50 ),
			),
			'https://example.test/dashboard/earnings/'
		);
		$this->assertSame( 51, $menus['earnings']['pos'] );
		$this->assertSame( 'Earnings', $menus['earnings']['title'] );
		$this->assertSame( 'https://example.test/dashboard/earnings/', $menus['earnings']['url'] );
		$this->assertArrayNotHasKey( 'react_route', $menus['earnings'] );
	}

	public function test_query_var_added_once(): void {
		$vars = SupplierEarnings::query_vars( array( 'orders' ) );
		$this->assertSame( array( 'orders', 'earnings' ), $vars );
		$this->assertSame( $vars, SupplierEarnings::query_vars( $vars ) );
		$this->assertSame( 'x', SupplierEarnings::query_vars( 'x' ) );
	}

	public function test_migration_asks_dokan_to_rebuild_addresses(): void {
		$store = new InMemoryStore();
		$m     = new M0016DokanEarningsPage();
		$this->assertSame( '0016_dokan_earnings_page', $m->id() );
		$m->up( $store );
		$this->assertSame( 'yes', $store->get( 'dokan_rewrite_rules_needs_flashing', null ) );
	}
}
