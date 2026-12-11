<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Suppliers\SupplierAccess;

/**
 * Supplier role trimming and two-step sign-in.
 */
final class SupplierAccessTest extends TestCase {

	/** @return array<string, bool> */
	private static function dokan_seller_caps(): array {
		$caps = array( 'read', 'upload_files', 'publish_posts', 'edit_posts', 'delete_posts', 'edit_published_posts', 'delete_published_posts', 'manage_categories', 'moderate_comments', 'edit_shop_orders', 'manage_product_terms', 'delete_product_terms', 'assign_product_terms', 'edit_products', 'edit_product', 'read_product', 'dokandar', 'dokan_view_order', 'dokan_manage_order', 'dokan_add_product' );
		return array_fill_keys( $caps, true );
	}

	public function test_supplier_loses_denied_caps_and_keeps_dashboard_caps(): void {
		$caps = SupplierAccess::trim_caps( self::dokan_seller_caps(), array( 'seller' ) );
		foreach ( SupplierAccess::DENIED_CAPS as $denied ) {
			$this->assertArrayNotHasKey( $denied, $caps, $denied );
		}
		foreach ( array( 'read', 'upload_files', 'assign_product_terms', 'edit_products', 'dokandar', 'dokan_view_order', 'dokan_manage_order', 'dokan_add_product' ) as $kept ) {
			$this->assertTrue( $caps[ $kept ], $kept );
		}
	}

	public function test_admins_and_customers_untouched(): void {
		$admin = self::dokan_seller_caps() + array( 'manage_woocommerce' => true );
		$this->assertSame( $admin, SupplierAccess::trim_caps( $admin, array( 'administrator', 'seller' ) ) );
		$this->assertSame( array( 'read' => true, 'edit_posts' => true ), SupplierAccess::trim_caps( array( 'read' => true, 'edit_posts' => true ), array( 'customer' ) ) );
	}

	public function test_supplier_with_extra_role_still_trimmed(): void {
		$caps = SupplierAccess::trim_caps( self::dokan_seller_caps(), array( 'customer', 'seller' ) );
		$this->assertArrayNotHasKey( 'publish_posts', $caps );
	}

	public function test_filter_ignores_odd_input(): void {
		$this->assertSame( 'x', SupplierAccess::filter_caps( 'x', array(), array(), null ) );
		$user        = new \stdClass();
		$user->roles = array( 'seller' );
		$this->assertArrayNotHasKey( 'edit_posts', SupplierAccess::filter_caps( array( 'edit_posts' => true ), array(), array(), $user ) );
	}

	public function test_email_code_always_on_for_suppliers(): void {
		$this->assertSame( array( 'Two_Factor_Email' ), SupplierAccess::with_email_method( array(), true ) );
		$this->assertSame( array( 'Two_Factor_Totp', 'Two_Factor_Email' ), SupplierAccess::with_email_method( array( 'Two_Factor_Totp' ), true ) );
		$this->assertSame( array( 'Two_Factor_Email' ), SupplierAccess::with_email_method( array( 'Two_Factor_Email' ), true ) );
		$this->assertSame( array(), SupplierAccess::with_email_method( array(), false ) );
	}

	public function test_upload_endpoints_stay_open_to_suppliers_only(): void {
		$this->assertFalse( SupplierAccess::prevent_admin_access( true, true, 'async-upload.php' ) );
		$this->assertFalse( SupplierAccess::prevent_admin_access( true, true, 'media-upload.php' ) );
		$this->assertTrue( SupplierAccess::prevent_admin_access( true, true, 'edit.php' ) );
		$this->assertTrue( SupplierAccess::prevent_admin_access( true, true, 'index.php' ) );
		$this->assertTrue( SupplierAccess::prevent_admin_access( true, false, 'async-upload.php' ), 'customers stay out' );
		$this->assertFalse( SupplierAccess::prevent_admin_access( false, false, 'edit.php' ) );
	}
}
