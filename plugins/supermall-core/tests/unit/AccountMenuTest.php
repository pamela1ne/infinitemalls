<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Account\AccountMenu;
use Supermall\Migrations\M0010NoGravatar;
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
}
