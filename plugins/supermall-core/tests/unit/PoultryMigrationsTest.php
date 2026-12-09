<?php
/**
 * Poultry department and attribute migration tests.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use PHPUnit\Framework\TestCase;
use Supermall\Catalogue\CategoryTree;
use Supermall\Migrations\M0003GeneralMerchandiseCategories;
use Supermall\Migrations\M0005PoultryCategories;
use Supermall\Migrations\M0006PoultryAttributes;

/**
 * 0005 adds only the poultry department; 0006 adds attributes, terms and the brand; both are additive and idempotent.
 */
final class PoultryMigrationsTest extends TestCase {

	public function test_poultry_department_is_last_in_tree(): void {
		$slugs = array_keys( CategoryTree::definition() );
		$this->assertSame( 'poultry-farm-supplies', end( $slugs ) );
	}

	public function test_0005_creates_only_poultry_with_its_tree_position(): void {
		$store   = new InMemoryTermStore();
		$changes = ( new M0005PoultryCategories( $store ) )->up( new InMemoryStore() );

		$children = CategoryTree::definition()['poultry-farm-supplies']['children'];
		$this->assertCount( 1 + count( $children ), $changes );
		$this->assertCount( 1 + count( $children ), $store->terms );
		$this->assertSame( count( CategoryTree::definition() ) - 1, $store->terms['poultry-farm-supplies']['order'] );
		$this->assertSame( 'poultry-farm-supplies', $store->parent_slug( 'gamefowl-feeds' ) );
		$this->assertSame( 0, $store->terms['gamefowl-feeds']['order'] );
	}

	public function test_0005_does_not_recreate_categories_the_owner_deleted(): void {
		$store = new InMemoryTermStore();
		( new M0003GeneralMerchandiseCategories( $store ) )->up( new InMemoryStore() );
		unset( $store->terms['poultry-equipment'], $store->terms['beauty'] );

		$changes = ( new M0005PoultryCategories( $store ) )->up( new InMemoryStore() );

		$this->assertSame( array( 'poultry-equipment' ), array_column( $changes, 'key' ) );
		$this->assertArrayNotHasKey( 'beauty', $store->terms );
	}

	public function test_0006_creates_attributes_terms_and_brand(): void {
		$store   = new InMemoryAttributeStore();
		$changes = ( new M0006PoultryAttributes( $store ) )->up( new InMemoryStore() );

		$this->assertSame(
			array(
				'bird-stage' => 'Bird Stage',
				'feed-form'  => 'Feed Form',
				'bag-size'   => 'Bag Size',
			),
			$store->attributes
		);
		$this->assertSame( array( 'chick', 'grower', 'stag', 'conditioning', 'adult' ), array_keys( $store->terms['pa_bird-stage'] ) );
		$this->assertSame( 2, $store->terms['pa_feed-form']['pellet']['order'] );
		$this->assertSame( 'B-MEG', $store->terms['product_brand']['b-meg']['name'] );
		$this->assertCount( 3 + 5 + 3 + 1, $changes );
	}

	public function test_0006_is_idempotent_and_keeps_existing(): void {
		$store                                   = new InMemoryAttributeStore();
		$store->attributes['feed-form']          = 'Feed Type (renamed by owner)';
		$store->terms['pa_feed-form']['crumble'] = array(
			'name'  => 'Crumbles',
			'order' => 9,
		);
		$migration                               = new M0006PoultryAttributes( $store );
		$migration->up( new InMemoryStore() );

		$this->assertSame( 'Feed Type (renamed by owner)', $store->attributes['feed-form'] );
		$this->assertSame( 'Crumbles', $store->terms['pa_feed-form']['crumble']['name'] );
		$this->assertSame( array(), $migration->up( new InMemoryStore() ) );
	}
}
