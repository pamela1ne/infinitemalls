<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Suppliers\SupplierAccess;
use Supermall\Suppliers\SupplierDashboard;

/**
 * Supplier dashboard menu, page, REST and AJAX rules.
 */
final class SupplierDashboardTest extends TestCase {

	public function test_menu_keeps_overview_products_orders(): void {
		$dokan = array(
			'dashboard' => array( 'title' => 'Dashboard' ),
			'products'  => array( 'title' => 'Products' ),
			'orders'    => array( 'title' => 'Orders', 'react_route' => 'orders' ),
			'withdraw'  => array( 'title' => 'Withdraw', 'react_route' => 'withdraw' ),
			'settings'  => array( 'title' => 'Settings' ),
			'coupons'   => array( 'title' => 'Coupons' ),
		);
		$menu  = SupplierDashboard::supplier_nav( $dokan );
		$this->assertSame( array( 'dashboard', 'products', 'orders' ), array_keys( $menu ) );
		$this->assertSame( 'Overview', $menu['dashboard']['title'] );
		$this->assertArrayNotHasKey( 'react_route', $menu['orders'], 'Orders must stay on the classic page' );
	}

	public function test_blocked_pages(): void {
		foreach ( array( 'withdraw', 'withdraw-requests', 'reverse-withdrawal', 'settings', 'account-migration', 'new' ) as $page ) {
			$this->assertTrue( SupplierDashboard::page_blocked( array( 'pagename' => 'dashboard', $page => '' ) ), $page );
		}
		foreach ( array( 'products', 'orders', 'edit-account', 'new-product' ) as $page ) {
			$this->assertFalse( SupplierDashboard::page_blocked( array( 'pagename' => 'dashboard', $page => '' ) ), $page );
		}
		$this->assertFalse( SupplierDashboard::page_blocked( array( 'pagename' => 'dashboard' ) ) );
	}

	public function test_rest_rules(): void {
		foreach ( array( '/dokan/v1/withdraw', '/dokan/v2/withdraw/balance', '/dokan/v1/settings', '/dokan/v2/settings/store/x', '/dokan/v1/vendor-settings/store', '/dokan/v1/reverse-withdrawal/transactions', '/dokan/v1/reports/withdraws' ) as $route ) {
			$this->assertFalse( SupplierDashboard::supplier_route_allowed( $route, 'GET' ), $route );
		}
		$this->assertFalse( SupplierDashboard::supplier_route_allowed( '/dokan/v1/stores/2', 'PUT' ) );
		$this->assertFalse( SupplierDashboard::supplier_route_allowed( '/dokan/v1/stores/2/status', 'post' ) );
		$this->assertTrue( SupplierDashboard::supplier_route_allowed( '/dokan/v1/stores/2', 'GET' ) );
		$this->assertTrue( SupplierDashboard::supplier_route_allowed( '/dokan/v1/orders', 'GET' ) );
		$this->assertTrue( SupplierDashboard::supplier_route_allowed( '/dokan/v1/products/165', 'PUT' ), 'product rules are step 3' );
		$this->assertTrue( SupplierDashboard::supplier_route_allowed( '/dokan/v1/settingsx', 'GET' ), 'prefix only' );
	}

	public function test_overview_cards_have_no_money_and_link_to_lists(): void {
		$cards = SupplierDashboard::overview_cards(
			array( 'to_prepare' => 3, 'on_sale' => 12, 'in_review' => 1, 'out_of_stock' => 2 ),
			array( 'orders' => 'https://x.test/dashboard/orders/', 'products' => 'https://x.test/dashboard/products/' )
		);
		$this->assertSame( array( 3, 12, 1, 2 ), array_column( $cards, 'count' ) );
		$this->assertSame( 'https://x.test/dashboard/orders/?order_status=wc-processing', $cards[0]['url'] );
		$this->assertSame( 'https://x.test/dashboard/products/?post_status=outofstock', $cards[3]['url'] );
		$this->assertDoesNotMatchRegularExpression( '/₱|sales|earning|balance|commission/i', implode( ' ', array_column( $cards, 'label' ) ) );
	}

	public function test_footer_links_have_no_store_link(): void {
		$html = SupplierDashboard::common_links( 'https://x.test/dashboard/edit-account/', 'https://x.test/logout' );
		$this->assertStringContainsString( 'edit-account', $html );
		$this->assertStringNotContainsString( 'Visit Store', $html );
		$this->assertSame( 2, substr_count( $html, '<a ' ) );
	}

	public function test_payout_and_settings_caps_removed(): void {
		$caps = SupplierAccess::trim_caps( array_fill_keys( array( 'dokandar', 'dokan_view_withdraw_menu', 'dokan_manage_withdraw', 'dokan_view_store_settings_menu', 'dokan_view_store_payment_menu', 'dokan_view_overview_menu' ), true ), array( 'seller' ) );
		$this->assertSame( array( 'dokandar', 'dokan_view_overview_menu' ), array_keys( $caps ) );
	}

	public function test_ajax_list_covers_settings_and_withdraw(): void {
		foreach ( array( 'dokan_settings', 'dokan_handle_withdraw_request', 'withdraw_ajax_submission' ) as $a ) {
			$this->assertContains( $a, SupplierDashboard::BLOCKED_AJAX );
		}
		$this->assertNotContains( 'dokan_change_status', SupplierDashboard::BLOCKED_AJAX );
	}
}
