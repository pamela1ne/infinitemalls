<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Account\AccountMenu;
use Supermall\Migrations\M0010NoGravatar;
use Supermall\Migrations\M0011ProductWishlist;
use Supermall\Tests\unit\InMemoryStore;

/**
 * My Account menu and avatar migration.
 */
final class AccountMenuTest extends TestCase {

	public function test_downloads_removed_others_kept_in_order(): void {
		$items = AccountMenu::menu_items(
			array(
				'dashboard'       => 'Dashboard',
				'orders'          => 'Orders',
				'downloads'       => 'Downloads',
				'edit-address'    => 'Addresses',
				'customer-logout' => 'Log out',
			)
		);
		$this->assertSame( array( 'dashboard', 'orders', 'edit-address', 'customer-logout' ), array_keys( $items ) );
		$this->assertSame( 'not an array', AccountMenu::menu_items( 'not an array' ) );
	}

	public function test_avatar_migration_is_idempotent(): void {
		$store = new InMemoryStore();
		$store->set( 'show_avatars', '1' );
		$this->assertCount( 1, ( new M0010NoGravatar() )->up( $store ) );
		$this->assertSame( '0', $store->get( 'show_avatars', null ) );
		$this->assertSame( array(), ( new M0010NoGravatar() )->up( $store ) );
	}

	public function test_wishlist_migration_turns_feature_on_and_queues_flush(): void {
		$store = new InMemoryStore();
		$store->set( 'woocommerce_product_wishlist_enabled', 'no' );
		$this->assertCount( 2, ( new M0011ProductWishlist() )->up( $store ) );
		$this->assertSame( 'yes', $store->get( 'woocommerce_product_wishlist_enabled', null ) );
		$this->assertSame( 'yes', $store->get( 'woocommerce_queue_flush_rewrite_rules', null ) );
	}
}
