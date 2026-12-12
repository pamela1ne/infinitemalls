<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Admin\ReviewRules;
use Supermall\Admin\SupplierImport;

/**
 * Admin supplier tools (Phase 6 step 6).
 */
final class SupplierReviewTest extends TestCase {

	public function test_whitelisted_filters(): void {
		$this->assertSame( 'waiting', ReviewRules::tab( '' ) );
		$this->assertSame( 'margins', ReviewRules::tab( 'margins' ) );
		$this->assertSame( 'waiting', ReviewRules::tab( '<script>' ) );
		$this->assertSame( 'negative', ReviewRules::margin_filter( 'negative' ) );
		$this->assertSame( 'all', ReviewRules::margin_filter( "1' OR 1=1" ) );
		$this->assertSame( 'cost_approved', ReviewRules::log_action( 'cost_approved' ) );
		$this->assertSame( '', ReviewRules::log_action( 'drop_table' ) );
	}

	public function test_every_logged_action_has_a_label(): void {
		foreach ( array( 'cost_proposed', 'cost_withdrawn', 'cost_approved', 'cost_rejected', 'cost_set', 'cost_blocked', 'price_blocked', 'status_held', 'type_blocked', 'supplier_set' ) as $action ) {
			$this->assertNotSame( $action, ReviewRules::action_label( $action ), $action );
		}
		$this->assertSame( 'something_new', ReviewRules::action_label( 'something_new' ) );
	}

	/**
	 * @dataProvider logins
	 */
	public function test_supplier_login( string $value, ?string $expected ): void {
		$this->assertSame( $expected, ReviewRules::supplier_login( $value ) );
	}

	/**
	 * @return array<string, array{string, string|null}>
	 */
	public static function logins(): array {
		return array(
			'login'      => array( 'test-supplier-alpha', 'test-supplier-alpha' ),
			'trimmed'    => array( '  abc ', 'abc' ),
			'email-like' => array( 'shop@example.com', 'shop@example.com' ),
			'empty'      => array( '', '' ),
			'markup'     => array( '<b>x</b>', null ),
			'quote'      => array( "o'neil", null ),
			'too long'   => array( str_repeat( 'a', 61 ), null ),
		);
	}

	/**
	 * @dataProvider rows
	 */
	public function test_row_problem( string $type, string $supplier, string $cost, string $column, string $contains ): void {
		$problem = ReviewRules::row_problem( $type, $supplier, $cost );
		if ( '' === $contains ) {
			$this->assertSame( '', $problem['message'] );
			return;
		}
		$this->assertSame( $column, $problem['column'] );
		$this->assertStringContainsString( $contains, $problem['message'] );
	}

	/**
	 * @return array<string, array{string, string, string, string, string}>
	 */
	public static function rows(): array {
		return array(
			'simple ok'             => array( 'simple', 'alpha', '120.50', '', '' ),
			'empty ok'              => array( 'simple', '', '', '', '' ),
			'variable supplier ok'  => array( 'variable', 'alpha', '', '', '' ),
			'variation cost ok'     => array( 'variation', '', '95', '', '' ),
			'bad login'             => array( 'simple', 'a b<c', '', 'Supplier', 'username' ),
			'supplier on variation' => array( 'variation', 'alpha', '', 'Supplier', 'main product row' ),
			'cost on variable'      => array( 'Variable', '', '10', 'Supplier cost', 'each variation row' ),
			'comma'                 => array( 'simple', '', '1,200', 'Supplier cost', 'plain amount' ),
			'peso sign'             => array( 'simple', '', '₱100', 'Supplier cost', 'plain amount' ),
			'three decimals'        => array( 'simple', '', '1.234', 'Supplier cost', 'plain amount' ),
			'negative'              => array( 'simple', '', '-5', 'Supplier cost', 'plain amount' ),
			'zero'                  => array( 'simple', '', '0.00', 'Supplier cost', 'is 0' ),
			'too high'              => array( 'simple', '', '10000001', 'Supplier cost', 'too high' ),
		);
	}

	public function test_import_mapping(): void {
		$options = SupplierImport::mapping_options( array( 'sku' => 'SKU' ) );
		$this->assertSame( 'Supplier', $options['supermall_supplier'] );
		$this->assertSame( 'Supplier cost', $options['supermall_cost'] );
		$columns = SupplierImport::default_columns( array() );
		$this->assertSame( 'supermall_supplier', $columns['Supplier'] );
		$this->assertSame( 'supermall_supplier', $columns['supplier'] );
		$this->assertSame( 'supermall_cost', $columns['Supplier cost'] );
		$this->assertSame( 'x', SupplierImport::default_columns( 'x' ) );
	}
}
