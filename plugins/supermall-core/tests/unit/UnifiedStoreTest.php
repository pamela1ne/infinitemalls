<?php
/**
 * Unified-store guard tests.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use PHPUnit\Framework\TestCase;
use Supermall\Migrations\M0004DokanHideSuppliersOnStorefront;
use Supermall\Storefront\UnifiedStore;

/**
 * Supplier tabs are removed and the Dokan settings migration turns them off without touching other keys.
 */
final class UnifiedStoreTest extends TestCase {

	public function test_supplier_tabs_are_removed_and_others_kept(): void {
		$tabs = array(
			'description'         => array( 'title' => 'Description' ),
			'seller'              => array( 'title' => 'Vendor Info' ),
			'more_seller_product' => array( 'title' => 'More Products' ),
			'reviews'             => array( 'title' => 'Reviews' ),
		);

		$this->assertSame( array( 'description', 'reviews' ), array_keys( UnifiedStore::filter_tabs( $tabs ) ) );
	}

	public function test_non_array_tabs_pass_through(): void {
		$this->assertNull( UnifiedStore::filter_tabs( null ) );
	}

	public function test_migration_turns_off_supplier_tabs_and_keeps_other_keys(): void {
		$store = new InMemoryStore();
		$store->set(
			'dokan_general',
			array(
				'enabled_more_products_tab' => 'on',
				'custom_store_url'          => 'store',
			)
		);

		$changes = ( new M0004DokanHideSuppliersOnStorefront() )->up( $store );

		$this->assertSame(
			array(
				'enabled_more_products_tab' => 'off',
				'custom_store_url'          => 'store',
				'show_vendor_info'          => 'off',
			),
			$store->get( 'dokan_general', null )
		);
		$this->assertCount( 2, $changes );
		$this->assertSame( array(), ( new M0004DokanHideSuppliersOnStorefront() )->up( $store ), 'Second run changes nothing.' );
	}
}
