<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Suppliers\OrderRules;
use Supermall\Suppliers\SupplierOrders;

/**
 * Supplier order rules (Phase 6 step 4).
 */
final class SupplierOrdersTest extends TestCase {

	/**
	 * @dataProvider visibility
	 */
	public function test_visible( string $status, bool $released, bool $expected ): void {
		$this->assertSame( $expected, OrderRules::visible( $status, $released ) );
	}

	/**
	 * @return array<string, array{string, bool, bool}>
	 */
	public static function visibility(): array {
		return array(
			'processing'                 => array( 'processing', false, true ),
			'completed'                  => array( 'completed', false, true ),
			'pending payment'            => array( 'pending', false, false ),
			'on hold (awaiting payment)' => array( 'on-hold', false, false ),
			'on hold after release'      => array( 'on-hold', true, false ),
			'failed'                     => array( 'failed', false, false ),
			'draft'                      => array( 'checkout-draft', false, false ),
			'cancelled before payment'   => array( 'cancelled', false, false ),
			'cancelled after release'    => array( 'cancelled', true, true ),
			'refunded after release'     => array( 'refunded', true, true ),
			'refunded never released'    => array( 'refunded', false, false ),
		);
	}

	public function test_tabs(): void {
		$this->assertSame( 'wc-processing', OrderRules::tab( '' ) );
		$this->assertSame( 'wc-processing', OrderRules::tab( 'wc-pending' ) );
		$this->assertSame( 'wc-completed', OrderRules::tab( 'wc-completed' ) );
		$this->assertTrue( OrderRules::tab_needs_release( 'cancelled-refunded' ) );
		$this->assertFalse( OrderRules::tab_needs_release( 'wc-processing' ) );
		foreach ( OrderRules::TABS as $statuses ) {
			$this->assertNotContains( 'pending', $statuses );
			$this->assertNotContains( 'on-hold', $statuses );
		}
	}

	public function test_only_shipped_orders_can_be_completed(): void {
		// Phase 7 step 1: an order is shipped (parcels with tracking) before it can be marked delivered.
		$this->assertTrue( OrderRules::can_complete( 'shipped' ) );
		foreach ( array( 'processing', 'completed', 'pending', 'on-hold', 'cancelled', 'refunded', 'failed' ) as $status ) {
			$this->assertFalse( OrderRules::can_complete( $status ), $status );
		}
	}

	public function test_amounts(): void {
		$this->assertSame( 3, OrderRules::net_quantity( 4, -1 ) );
		$this->assertSame( 0, OrderRules::net_quantity( 2, -5 ) );
		$this->assertSame( 4, OrderRules::net_quantity( 4, 3 ), 'positive refund values are ignored' );
		$this->assertSame( 3110.0, OrderRules::line_amount( '777.50', 4 ) );
		$this->assertNull( OrderRules::line_amount( '', 4 ) );
		$this->assertNull( OrderRules::line_amount( 'abc', 4 ) );
		$this->assertSame( array( 'total' => 3110.0, 'missing' => 1 ), OrderRules::total( array( 3110.0, null ) ) );
		$this->assertSame( 'Not recorded *', SupplierOrders::amount_text( 0.0, 2, 2 ) );
		$this->assertSame( '₱3,110.00 *', SupplierOrders::amount_text( 3110.0, 1, 2 ) );
		$this->assertSame( '₱3,110.00', SupplierOrders::amount_text( 3110.0, 0, 1 ) );
	}

	public function test_delivery_contact_uses_shipping_then_billing_never_email(): void {
		$billing  = array( 'name' => 'Juan Dela Cruz', 'phone' => '09171234567', 'address' => "1 Rizal St\nQuezon City" );
		$shipping = array( 'name' => 'Maria Santos', 'phone' => '', 'address' => "2 Mabini St\nCebu City" );
		$this->assertSame( array( 'name' => 'Maria Santos', 'phone' => '09171234567', 'address' => "2 Mabini St\nCebu City" ), OrderRules::delivery_contact( $shipping, $billing ) );
		$this->assertSame( $billing, OrderRules::delivery_contact( array( 'name' => '', 'phone' => '', 'address' => '' ), $billing ) );
		$this->assertSame( array( 'name', 'phone', 'address' ), array_keys( OrderRules::delivery_contact( $shipping, $billing + array( 'email' => 'x@example.test' ) ) ) );
	}

	/**
	 * @dataProvider routes
	 */
	public function test_order_routes( string $route, bool $allowed ): void {
		$this->assertSame( $allowed, SupplierOrders::order_route_allowed( $route ) );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function routes(): array {
		return array(
			'orders list'        => array( '/dokan/v1/orders', false ),
			'order v3'           => array( '/dokan/v3/orders/12', false ),
			'order notes'        => array( '/dokan/v2/orders/12/notes', false ),
			'bulk'               => array( '/dokan/v2/orders/bulk-actions', false ),
			'customers search'   => array( '/dokan/v1/customers/search', false ),
			'reports export'     => array( '/dokan/v1/reports/sales/export', false ),
			'dashboard sales'    => array( '/dokan/v1/vendor-dashboard/sales', false ),
			'dashboard'          => array( '/dokan/v1/vendor-dashboard', false ),
			'own store'          => array( '/dokan/v1/stores/2', true ),
			'store api checkout' => array( '/wc/store/v1/checkout', true ),
		);
	}

	public function test_email_templates_replace_both_supplier_order_emails(): void {
		foreach ( array( 'emails/vendor-new-order.php', 'emails/plain/vendor-new-order.php', 'emails/vendor-completed-order.php', 'emails/plain/vendor-completed-order.php' ) as $name ) {
			$this->assertArrayHasKey( $name, SupplierOrders::EMAIL_TEMPLATES );
		}
		$this->assertSame( '/x.php', SupplierOrders::email_template( '/x.php', 'emails/customer-processing-order.php' ), 'customer emails untouched' );
	}
}
