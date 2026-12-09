<?php
/**
 * Tests for migration 0003 (category tree) and the tree definition.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use PHPUnit\Framework\TestCase;
use Supermall\Catalogue\CategoryTree;
use Supermall\Migrations\M0003GeneralMerchandiseCategories;
use Supermall\Storefront\CategoryIcons;

/**
 * Category migration behaviour.
 */
final class CategoriesMigrationTest extends TestCase {

	public function test_definition_has_unique_url_safe_slugs(): void {
		$slugs = array();
		foreach ( CategoryTree::definition() as $slug => $dept ) {
			$slugs[] = $slug;
			$this->assertNotEmpty( $dept['children'], "$slug has subcategories" );
			foreach ( array_keys( $dept['children'] ) as $child ) {
				$slugs[] = $child;
			}
		}
		$this->assertSame( count( $slugs ), count( array_unique( $slugs ) ), 'slugs are unique' );
		foreach ( $slugs as $slug ) {
			$this->assertMatchesRegularExpression( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug );
		}
	}

	public function test_every_department_has_an_icon(): void {
		foreach ( array_keys( CategoryTree::definition() ) as $slug ) {
			$this->assertStringStartsWith( '<svg class="sm-caticon"', CategoryIcons::svg( $slug ), $slug );
		}
		$this->assertSame( '', CategoryIcons::svg( 'not-a-department' ) );
	}

	public function test_creates_full_tree_with_parents_and_order(): void {
		$store   = new InMemoryTermStore();
		$changes = ( new M0003GeneralMerchandiseCategories( $store ) )->up( new InMemoryStore() );

		$tree     = CategoryTree::definition();
		$expected = count( $tree );
		foreach ( $tree as $dept ) {
			$expected += count( $dept['children'] );
		}
		$this->assertCount( $expected, $changes );
		$this->assertCount( $expected, $store->terms );

		$this->assertSame( '', $store->parent_slug( 'mobiles-gadgets' ) );
		$this->assertSame( 0, $store->terms['mobiles-gadgets']['order'] );
		$this->assertSame( 'mobiles-gadgets', $store->parent_slug( 'smartphones' ) );
		$this->assertSame( 'home-appliances', $store->parent_slug( 'rice-cookers' ) );
		$this->assertSame( 1, $store->terms['tablets']['order'] );
		$this->assertSame( 'product_cat', $changes[0]['option'] );
		$this->assertNull( $changes[0]['old'] );
	}

	public function test_is_idempotent(): void {
		$store     = new InMemoryTermStore();
		$migration = new M0003GeneralMerchandiseCategories( $store );
		$migration->up( new InMemoryStore() );
		$count = count( $store->terms );

		$this->assertSame( array(), $migration->up( new InMemoryStore() ) );
		$this->assertCount( $count, $store->terms );
	}

	public function test_never_changes_existing_terms(): void {
		$store                    = new InMemoryTermStore();
		$store->terms['beauty']   = array(
			'id'     => 5,
			'name'   => 'Beauty & Wellness (renamed by owner)',
			'parent' => 0,
			'order'  => 9,
		);
		$store->terms['skincare'] = array(
			'id'     => 6,
			'name'   => 'Skin',
			'parent' => 77,
			'order'  => 3,
		);
		$changes                  = ( new M0003GeneralMerchandiseCategories( $store ) )->up( new InMemoryStore() );

		$this->assertSame( 'Beauty & Wellness (renamed by owner)', $store->terms['beauty']['name'] );
		$this->assertSame( 9, $store->terms['beauty']['order'] );
		$this->assertSame( 77, $store->terms['skincare']['parent'], 'existing term not moved' );
		$this->assertSame( 5, $store->terms['makeup']['parent'], 'new child attached to existing department' );
		$this->assertNotContains( 'beauty', array_column( $changes, 'key' ) );
	}

	public function test_failure_stops_and_rerun_completes(): void {
		$store          = new InMemoryTermStore();
		$store->fail_on = 'groceries';
		$migration      = new M0003GeneralMerchandiseCategories( $store );
		try {
			$migration->up( new InMemoryStore() );
			$this->fail( 'expected exception' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'simulated failure', $e->getMessage() );
		}
		$this->assertArrayNotHasKey( 'groceries', $store->terms );

		$store->fail_on = null;
		$migration->up( new InMemoryStore() );
		$this->assertArrayHasKey( 'groceries', $store->terms );
		$this->assertArrayHasKey( 'beverages', $store->terms );
	}
}
