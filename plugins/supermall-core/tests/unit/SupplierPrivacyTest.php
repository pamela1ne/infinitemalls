<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Content\PageStore;
use Supermall\Migrations\M0014UnpublishStoreList;
use Supermall\Storefront\SupplierPrivacy;
use Supermall\Tests\unit\InMemoryStore;

/**
 * Public supplier-leak rules and the Store List migration.
 */
final class SupplierPrivacyTest extends TestCase {

	public function test_dokan_routes_closed_to_public_and_customers(): void {
		foreach ( array( '/dokan/v1/stores', '/dokan/v1/stores/2', '/dokan/v1/stores/2/products', '/dokan/v2/products/latest', '/dokan/v1/vendor-dashboard/preferences' ) as $r ) {
			$this->assertFalse( SupplierPrivacy::dokan_route_allowed( $r, false, 0 ), $r );
			$this->assertTrue( SupplierPrivacy::dokan_route_allowed( $r, true, 0 ), 'admin ' . $r );
		}
	}

	public function test_supplier_sees_own_store_not_others_or_directory(): void {
		$this->assertTrue( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/stores/2', false, 2 ) );
		$this->assertTrue( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/stores/2/products', false, 2 ) );
		$this->assertFalse( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/stores/3', false, 2 ) );
		$this->assertFalse( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/stores/3/products', false, 2 ) );
		$this->assertFalse( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/stores/', false, 2 ) );
		$this->assertFalse( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/stores/23', false, 2 ), 'prefix of own ID' );
		$this->assertFalse( SupplierPrivacy::dokan_route_allowed( '/dokan/v2/products/165/related', false, 2 ) );
		$this->assertTrue( SupplierPrivacy::dokan_route_allowed( '/dokan/v1/vendor-dashboard/preferences', false, 2 ) );
	}

	public function test_user_routes(): void {
		$this->assertFalse( SupplierPrivacy::users_route_allowed( '/wp/v2/users', false, 0 ) );
		$this->assertFalse( SupplierPrivacy::users_route_allowed( '/wp/v2/users', false, 2 ) );
		$this->assertFalse( SupplierPrivacy::users_route_allowed( '/wp/v2/users/3', false, 2 ), 'another user' );
		$this->assertFalse( SupplierPrivacy::users_route_allowed( '/wp/v2/users/23', false, 2 ), 'prefix of own ID' );
		$this->assertFalse( SupplierPrivacy::users_route_allowed( '/wp/v2/users/me', false, 0 ) );
		$this->assertFalse( SupplierPrivacy::users_route_allowed( '/wp/v2/users/2', false, 0 ), 'signed out' );
		$this->assertTrue( SupplierPrivacy::users_route_allowed( '/wp/v2/users/me', false, 2 ) );
		$this->assertTrue( SupplierPrivacy::users_route_allowed( '/wp/v2/users/2', false, 2 ), 'own record by ID' );
		$this->assertTrue( SupplierPrivacy::users_route_allowed( '/wp/v2/users', true, 1 ) );
	}

	public function test_author_and_store_queries_become_not_found(): void {
		$this->assertSame( array( 'error' => '404' ), SupplierPrivacy::hide_query( array( 'author' => '2' ), 'store', true ) );
		$this->assertSame( array( 'error' => '404' ), SupplierPrivacy::hide_query( array( 'author_name' => 'x' ), 'store', false ) );
		$this->assertSame( array( 'error' => '404' ), SupplierPrivacy::hide_query( array( 'store' => 'alpha', 'paged' => '2' ), 'store', false ) );
		$this->assertSame( array( 'store' => 'alpha' ), SupplierPrivacy::hide_query( array( 'store' => 'alpha' ), 'store', true ) );
		$this->assertSame( array( 'pagename' => 'cart' ), SupplierPrivacy::hide_query( array( 'pagename' => 'cart' ), 'store', false ) );
	}

	public function test_store_list_migration_drafts_published_page_once(): void {
		$pages = new class() implements PageStore {
			/** @var array<int, string> */
			public array $status = array( 7 => 'publish' );
			public function status( int $page_id ): ?string {
				return $this->status[ $page_id ] ?? null;
			}
			public function set_status( int $page_id, string $status ): void {
				$this->status[ $page_id ] = $status;
			}
		};
		$options = new InMemoryStore();
		$options->set( 'dokan_pages', array( 'store_listing' => 7 ) );
		$this->assertCount( 1, ( new M0014UnpublishStoreList( $pages ) )->up( $options ) );
		$this->assertSame( 'draft', $pages->status[7] );
		$this->assertSame( array(), ( new M0014UnpublishStoreList( $pages ) )->up( $options ) );
		$this->assertSame( array(), ( new M0014UnpublishStoreList( $pages ) )->up( new InMemoryStore() ), 'no Dokan pages option' );
	}

	public function test_feeds_name_the_store_for_products(): void {
		$this->assertSame( 'infinitemalls', SupplierPrivacy::feed_author_name( true, 'product', 'test-supplier-alpha', 'infinitemalls' ) );
		$this->assertSame( 'Editor', SupplierPrivacy::feed_author_name( true, 'post', 'Editor', 'infinitemalls' ) );
		$this->assertSame( 'test-supplier-alpha', SupplierPrivacy::feed_author_name( false, 'product', 'test-supplier-alpha', 'infinitemalls' ) );
	}
}
