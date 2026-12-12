<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Migrations\M0015AuditLogTable;
use Supermall\Suppliers\ProductRules;
use Supermall\Suppliers\SupplierAccess;
use Supermall\Suppliers\SupplierProducts;

/**
 * Supplier product rules (Phase 6 step 3): prices, status, cost, margin, routes.
 */
final class SupplierProductsTest extends TestCase {

	public function test_same_value_treats_number_formats_alike_but_not_empty_and_zero(): void {
		$this->assertTrue( ProductRules::same_value( '1200', '1200.00' ) );
		$this->assertTrue( ProductRules::same_value( ' 99.5', '99.50' ) );
		$this->assertTrue( ProductRules::same_value( '', '' ) );
		$this->assertTrue( ProductRules::same_value( null, '' ) );
		$this->assertFalse( ProductRules::same_value( '', '0' ) );
		$this->assertFalse( ProductRules::same_value( '1200', '1' ) );
		$this->assertFalse( ProductRules::same_value( '2026-12-01', '2026-12-02' ) );
		$this->assertFalse( ProductRules::same_value( array( '1' ), '1' ) );
	}

	/**
	 * @dataProvider status_cases
	 */
	public function test_supplier_status( bool $is_new, string $old, string $requested, string $expected ): void {
		$this->assertSame( $expected, ProductRules::supplier_status( $is_new, $old, $requested ) );
	}

	/**
	 * @return array<string, array{bool, string, string, string}>
	 */
	public static function status_cases(): array {
		return array(
			'new product asks to publish'        => array( true, '', 'publish', 'pending' ),
			'new product scheduled'              => array( true, '', 'future', 'pending' ),
			'new product private'                => array( true, '', 'private', 'pending' ),
			'new product draft'                  => array( true, '', 'draft', 'draft' ),
			'proposal asks to publish'           => array( false, 'pending', 'publish', 'pending' ),
			'draft asks to publish'              => array( false, 'draft', 'publish', 'pending' ),
			'on sale stays on sale'              => array( false, 'publish', 'publish', 'publish' ),
			'on sale may be hidden'              => array( false, 'publish', 'draft', 'draft' ),
			'on sale may not become private'     => array( false, 'publish', 'private', 'pending' ),
			'on sale may not be rescheduled'     => array( false, 'publish', 'future', 'pending' ),
			'trash allowed'                      => array( false, 'publish', 'trash', 'trash' ),
			'pending stays pending'              => array( false, 'pending', 'pending', 'pending' ),
		);
	}

	public function test_active_price_only_to_a_price_the_store_set(): void {
		$stored = array( '149', '199', '149' );
		$this->assertTrue( ProductRules::active_price_allowed( '149', $stored ) );
		$this->assertTrue( ProductRules::active_price_allowed( '199.00', $stored ) );
		$this->assertTrue( ProductRules::active_price_allowed( '', $stored ) );
		$this->assertFalse( ProductRules::active_price_allowed( '1', $stored ) );
		$this->assertFalse( ProductRules::active_price_allowed( '0', array( '', '', '' ) ) );
		$this->assertFalse( ProductRules::active_price_allowed( '5', array() ) );
	}

	public function test_protected_meta_covers_prices_and_costs(): void {
		foreach ( array( '_regular_price', '_sale_price', '_sale_price_dates_from', '_sale_price_dates_to', '_price', '_supermall_cost', '_supermall_cost_pending', '_supermall_cost_pending_at' ) as $key ) {
			$this->assertContains( $key, ProductRules::protected_meta() );
		}
	}

	/**
	 * @dataProvider cost_inputs
	 */
	public function test_parse_cost( string $raw, ?string $expected ): void {
		$this->assertSame( $expected, ProductRules::parse_cost( $raw ) );
	}

	/**
	 * @return array<string, array{string, ?string}>
	 */
	public static function cost_inputs(): array {
		return array(
			'plain'            => array( '1200', '1200.00' ),
			'commas'           => array( '1,250.5', '1250.50' ),
			'peso sign'        => array( '₱ 99', '99.00' ),
			'PHP prefix'       => array( 'PHP 10.25', '10.25' ),
			'empty'            => array( '  ', '' ),
			'zero'             => array( '0', null ),
			'negative'         => array( '-5', null ),
			'three decimals'   => array( '1.005', null ),
			'words'            => array( 'abc', null ),
			'exponent'         => array( '1e5', null ),
			'too large'        => array( '10000001', null ),
			'largest accepted' => array( '10000000', '10000000.00' ),
		);
	}

	/**
	 * @dataProvider cost_decisions
	 */
	public function test_cost_decision( string $approved, string $pending, string $submitted, string $expected ): void {
		$this->assertSame( $expected, ProductRules::cost_decision( $approved, $pending, $submitted ) );
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function cost_decisions(): array {
		return array(
			'empty field'                => array( '700.00', '', '', 'none' ),
			'unchanged approved'         => array( '700.00', '', '700.00', 'none' ),
			'new value'                  => array( '700.00', '', '750.00', 'propose' ),
			'first cost'                 => array( '', '', '500.00', 'propose' ),
			'same as waiting'            => array( '700.00', '750.00', '750.00', 'none' ),
			'replace waiting'            => array( '700.00', '750.00', '760.00', 'propose' ),
			'back to approved withdraws' => array( '700.00', '750.00', '700.00', 'withdraw' ),
		);
	}

	public function test_margin(): void {
		$this->assertSame( array( 'amount' => 422.5, 'percent' => 35.2 ), ProductRules::margin( '1200', '777.50' ) );
		$this->assertSame( array( 'amount' => -100.0, 'percent' => -10.0 ), ProductRules::margin( '1000', '1100' ) );
		$this->assertNull( ProductRules::margin( '', '700' ) );
		$this->assertNull( ProductRules::margin( '1200', '' ) );
		$this->assertSame( 0.0, ProductRules::margin( '0', '0' )['percent'] ?? null );
	}

	/**
	 * @dataProvider routes
	 */
	public function test_product_routes_for_suppliers( string $route, string $method, bool $allowed ): void {
		$this->assertSame( $allowed, SupplierProducts::product_route_allowed( $route, $method ) );
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function routes(): array {
		return array(
			'wc v3 write'             => array( '/wc/v3/products/165', 'PUT', false ),
			'wc v3 read'              => array( '/wc/v3/products', 'GET', false ),
			'wc v2 variations'        => array( '/wc/v2/products/1/variations/2', 'POST', false ),
			'store api stays'         => array( '/wc/store/v1/cart', 'POST', true ),
			'wp product write'        => array( '/wp/v2/product/165', 'POST', false ),
			'wp variation delete'     => array( '/wp/v2/product_variation/9', 'DELETE', false ),
			'wp product read'         => array( '/wp/v2/product/165', 'GET', true ),
			'dokan product update'    => array( '/dokan/v1/products/165', 'PUT', false ),
			'dokan product create'    => array( '/dokan/v3/products', 'POST', false ),
			'dokan attributes create' => array( '/dokan/v1/products/attributes', 'POST', false ),
			'dokan product read'      => array( '/dokan/v1/products/165', 'GET', true ),
			'unrelated'               => array( '/dokan/v1/orders', 'GET', true ),
		);
	}

	public function test_step3_caps_denied(): void {
		foreach ( array( 'publish_products', 'dokan_import_product', 'dokan_export_product', 'dokan_duplicate_product' ) as $cap ) {
			$this->assertContains( $cap, SupplierAccess::DENIED_CAPS );
		}
		$caps = SupplierAccess::trim_caps(
			array(
				'publish_products'      => true,
				'edit_products'         => true,
				'edit_published_products' => true,
				'dokan_add_product'     => true,
			),
			array( 'seller' )
		);
		$this->assertArrayNotHasKey( 'publish_products', $caps );
		$this->assertArrayHasKey( 'edit_products', $caps, 'suppliers still edit their products' );
		$this->assertArrayHasKey( 'dokan_add_product', $caps, 'suppliers still propose products' );
	}

	public function test_audit_migration_reports_table_and_fails_loudly(): void {
		$ok = new M0015AuditLogTable( static fn(): bool => true );
		$this->assertSame( '0015_audit_log_table', $ok->id() );
		$this->assertSame( 'created', $ok->up( new InMemoryStore() )[0]['new'] );

		$this->expectException( \RuntimeException::class );
		( new M0015AuditLogTable( static fn(): bool => false ) )->up( new InMemoryStore() );
	}

	public function test_product_search_keeps_own_products_only(): void {
		$found  = array(
			165 => 'Alpha product',
			167 => 'Beta product',
			2296 => 'Alpha size',
			999 => 'Unknown',
		);
		$owners = array(
			165  => 2,
			167  => 3,
			2296 => 2,
		);
		$this->assertSame( array( 165 => 'Alpha product', 2296 => 'Alpha size' ), SupplierProducts::keep_owned( $found, $owners, 2 ) );
		$this->assertSame( array( 167 => 'Beta product' ), SupplierProducts::keep_owned( $found, $owners, 3 ) );
		$this->assertSame( array(), SupplierProducts::keep_owned( $found, $owners, 0 ), 'signed-out visitors get nothing' );
		$this->assertSame( array(), SupplierProducts::keep_owned( $found, array(), 2 ), 'unknown owner is not a match' );
	}

	public function test_size_writes_by_ajax_are_refused(): void {
		foreach ( array( 'woocommerce_save_variations', 'woocommerce_add_variation', 'woocommerce_remove_variations', 'woocommerce_bulk_edit_variations', 'woocommerce_link_all_variations', 'woocommerce_save_attributes' ) as $action ) {
			$this->assertFalse( SupplierProducts::ajax_allowed( $action ), $action );
		}
		foreach ( array( 'woocommerce_load_variations', 'upload-attachment', 'query-attachments', 'dokan_json_search_products_and_variations' ) as $action ) {
			$this->assertTrue( SupplierProducts::ajax_allowed( $action ), $action );
		}
	}
}
