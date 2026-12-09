<?php
/**
 * Migration 0007: bag sizes sorted by number.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Core\Migrations\OptionStore;
use Supermall\Migrations\M0007BagSizeNumericOrder;
use Supermall\Tests\unit\InMemoryAttributeStore;

/**
 * Tests.
 */
final class BagSizeOrderTest extends TestCase {

	public function test_bag_size_order_migration(): void {
		$store   = new InMemoryAttributeStore();
		$options = $this->createMock( OptionStore::class );
		$m       = new M0007BagSizeNumericOrder( $store );

		$this->assertSame( array(), $m->up( $options ), 'No attribute yet: nothing to do' );

		$store->create_attribute( 'Bag Size', 'bag-size' );
		$changes = $m->up( $options );
		$this->assertSame( 'name_num', $store->order['bag-size'] );
		$this->assertSame( 'menu_order', $changes[0]['old'] );
		$this->assertSame( array(), $m->up( $options ), 'Idempotent' );

		$store->order['bag-size'] = 'name';
		$this->assertSame( array(), $m->up( $options ), 'A choice made in wp-admin is kept' );
		$this->assertSame( 'name', $store->order['bag-size'] );
	}
}
