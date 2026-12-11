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
use Supermall\Migrations\M0008DokanCustomerOnlyRegistration;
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

	public function test_matching_finds_only_the_named_method_on_instances_of_the_class(): void {
		$dokan = new FakeDokanShippingHooks();
		$other = new \ArrayObject();
		$level = array(
			'a' => array(
				'function'      => array( $dokan, 'split_shipping_packages' ),
				'accepted_args' => 1,
			),
			'b' => array(
				'function'      => array( $dokan, 'something_else' ),
				'accepted_args' => 1,
			),
			'c' => array(
				'function'      => array( $other, 'split_shipping_packages' ),
				'accepted_args' => 1,
			),
			'd' => array(
				'function'      => 'split_shipping_packages',
				'accepted_args' => 1,
			),
			'e' => array(
				'function'      => array( FakeDokanShippingHooks::class, 'split_shipping_packages' ),
				'accepted_args' => 1,
			),
		);
		$found = UnifiedStore::matching( $level, FakeDokanShippingHooks::class, 'split_shipping_packages' );
		$this->assertCount( 1, $found );
		$this->assertSame( $dokan, $found[0][0] );
		$this->assertSame( array(), UnifiedStore::matching( null, FakeDokanShippingHooks::class, 'x' ) );
	}

	public function test_every_supplier_method_targets_a_dokan_class(): void {
		foreach ( UnifiedStore::SUPPLIER_METHODS as list( $hook, $class, $method, $priority ) ) {
			$this->assertStringStartsWith( 'WeDevs\\Dokan\\', $class );
			$this->assertNotSame( '', $hook );
			$this->assertNotSame( '', $method );
			$this->assertSame( 10, $priority );
		}
	}

	public function test_registration_only_allows_customers(): void {
		$this->assertSame( array( 'customer' ), UnifiedStore::customer_role_only( array( 'customer', 'seller' ) ) );
		$this->assertSame( array( 'customer' ), UnifiedStore::customer_role_only( null ) );
	}

	public function test_registration_migration_turns_off_vendor_choice_and_keeps_other_keys(): void {
		$store = new InMemoryStore();
		$store->set( 'dokan_appearance', array( 'store_header_template' => 'default' ) );
		$changes = ( new M0008DokanCustomerOnlyRegistration() )->up( $store );
		$this->assertSame(
			array(
				'store_header_template'   => 'default',
				'show_register_as_vendor' => 'off',
			),
			$store->get( 'dokan_appearance', null )
		);
		$this->assertCount( 1, $changes );
		$this->assertSame( array(), ( new M0008DokanCustomerOnlyRegistration() )->up( $store ) );
	}
}

/**
 * Stand-in for a Dokan hooks object.
 */
final class FakeDokanShippingHooks {
	public function split_shipping_packages(): void {}
	public function something_else(): void {}
}
