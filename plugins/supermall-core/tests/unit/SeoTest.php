<?php
/**
 * SEO rules (Phase 8 step 1).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Seo\Seo;

/**
 * Checks the pure SEO rules.
 */
final class SeoTest extends TestCase {

	public function test_filtered_listing_urls(): void {
		$filtered = array(
			array( 'filter_size' => 'small' ),
			array( 'filter_stock_status' => 'instock' ),
			array( 'query_type_size' => 'or' ),
			array( 'min_price' => '100' ),
			array( 'max_price' => '900' ),
			array( 'rating_filter' => '4' ),
			array( 'orderby' => 'price' ),
			array( 'ORDERBY' => 'price-desc' ),
			array( 'order' => 'desc' ),
			array( 'filter_brand' => array( 'integra' ) ),
		);
		foreach ( $filtered as $query ) {
			$this->assertTrue( Seo::is_filtered( $query ), (string) wp_json_encode_stub( $query ) );
		}
		$plain = array(
			array(),
			array( 'orderby' => '' ),
			array( 'filter_size' => array() ),
			array( 'paged' => '2' ),
			array(
				's'         => 'feed',
				'post_type' => 'product',
			),
			array( 'utm_source' => 'fb' ),
			array( 'add-to-cart' => '5' ),
		);
		foreach ( $plain as $query ) {
			$this->assertFalse( Seo::is_filtered( $query ), (string) wp_json_encode_stub( $query ) );
		}
	}

	public function test_noindex_keeps_follow(): void {
		$yoast = array(
			'index'             => true,
			'follow'            => true,
			'max-image-preview' => 'large',
		);
		$this->assertSame(
			array(
				'follow'            => true,
				'max-image-preview' => 'large',
				'noindex'           => true,
			),
			Seo::noindex( $yoast )
		);
		$this->assertSame(
			array(
				'noindex' => true,
				'follow'  => true,
			),
			Seo::noindex( array() )
		);
		$this->assertSame(
			array(
				'nofollow' => true,
				'noindex'  => true,
			),
			Seo::noindex( array( 'nofollow' => true ) )
		);
	}

	public function test_private_page_ids(): void {
		$this->assertSame( array( 6, 7, 8, 10, 11, 12, 13 ), Seo::clean_ids( array( 6, 7, '8', -1, 0, 10, 11, '12', 13, 13, null, 'x' ) ) );
		$this->assertSame( array(), Seo::clean_ids( array( -1, -1, 0 ) ) );
	}

	public function test_yoast_titles_enforced(): void {
		$stored = array(
			'disable-author' => false,
			'disable-date'   => false,
			'separator'      => 'sc-dash',
			'title-product'  => '%%title%% %%sep%% %%sitename%%',
		);
		$out    = Seo::yoast_titles( $stored );
		$this->assertTrue( $out['disable-author'] );
		$this->assertTrue( $out['disable-date'] );
		$this->assertTrue( $out['disable-attachment'] );
		$this->assertSame( 'sc-ndash', $out['separator'] );
		$this->assertSame( '%%term_title%% %%page%% %%sep%% %%sitename%%', $out['title-tax-product_cat'] );
		$this->assertSame( '%%title%% %%sep%% %%sitename%%', $out['title-product'] );
		$this->assertSame(
			'company',
			Seo::yoast_titles(
				array(
					'company_or_person'         => 'person',
					'company_or_person_user_id' => 1,
				)
			)['company_or_person']
		);
		$this->assertFalse( Seo::yoast_titles( array( 'company_or_person_user_id' => 1 ) )['company_or_person_user_id'] );
		$this->assertSame( 'infinitemalls', Seo::yoast_titles( array( 'company_name' => 'infinitemalls' ) )['company_name'] );
		$this->assertFalse( Seo::yoast_titles( false ) );
	}

	public function test_describe(): void {
		$this->assertSame( 'Starter feed for chicks.', Seo::describe( array( '', '<p>Starter feed  for&nbsp;chicks.</p>' ) ) );
		$this->assertSame( 'Short one', Seo::describe( array( '<p>Short <strong>one</strong></p>', 'Long one' ) ) );
		$this->assertSame( 'Clean text', Seo::describe( array( '[gallery ids="1,2"]<script>alert(1)</script>Clean <style>p{}</style>text' ) ) );
		$this->assertSame( '', Seo::describe( array( '', '   ', '<p></p>' ) ) );
		$this->assertSame( 'Feeds for laying hens, from starter (day 1) to layer mash.', Seo::describe( array( '<p>Feeds for <strong>laying hens</strong>, from starter (<em>day 1</em>) to layer mash.</p>' ) ) );
		$this->assertSame( 'Tom & Jerry "best"', Seo::describe( array( 'Tom &amp; Jerry &quot;best&quot;' ) ) );

		$long = str_repeat( 'Layer feed with calcium. ', 20 );
		$out  = Seo::describe( array( $long ) );
		$this->assertLessThanOrEqual( Seo::DESCRIPTION_MAX, mb_strlen( $out ) );
		$this->assertStringEndsWith( '…', $out );
		$this->assertStringNotContainsString( '  ', $out );
		$this->assertMatchesRegularExpression( '/[a-z]…$/', $out, 'cut at a word, no trailing punctuation' );

		$one_word = str_repeat( 'a', 300 );
		$this->assertSame( Seo::DESCRIPTION_MAX, mb_strlen( Seo::describe( array( $one_word ) ) ) );
		$this->assertSame( 'Ñandú pakbet ', mb_substr( Seo::describe( array( str_repeat( 'Ñandú pakbet ', 30 ) ) ), 0, 13 ) );
	}

	public function test_scrub_graph_removes_people(): void {
		$graph = array(
			array(
				'@type'  => 'WebPage',
				'@id'    => 'https://s/p/#webpage',
				'author' => array( '@id' => 'https://s/#/schema/person/abc' ),
				'name'   => 'Feed',
			),
			array(
				'@type'     => 'Article',
				'creator'   => 'x',
				'editor'    => array( '@id' => 'https://s/#/schema/person/abc' ),
				'publisher' => array( '@id' => 'https://s/#organization' ),
			),
			array(
				'@type' => array( 'Person', 'Organization' ),
				'name'  => 'test-supplier-alpha',
			),
			array(
				'@type' => 'Person',
				'@id'   => 'https://s/#/schema/person/abc',
				'name'  => 'admin',
			),
			array(
				'@type' => 'Organization',
				'@id'   => 'https://s/#organization',
				'name'  => 'infinitemalls',
			),
		);
		$out   = Seo::scrub_graph( $graph );
		$this->assertCount( 3, $out );
		$this->assertSame(
			array(
				'@type' => 'WebPage',
				'@id'   => 'https://s/p/#webpage',
				'name'  => 'Feed',
			),
			$out[0]
		);
		$this->assertSame(
			array(
				'@type'     => 'Article',
				'publisher' => array( '@id' => 'https://s/#organization' ),
			),
			$out[1]
		);
		$this->assertSame( 'infinitemalls', $out[2]['name'] );
		$json = (string) json_encode( $out );
		foreach ( array( 'Person', 'person/', 'admin', 'test-supplier' ) as $word ) {
			$this->assertStringNotContainsString( $word, $json );
		}
		$this->assertNull( Seo::scrub_graph( null ) );
	}

	public function test_trim_title(): void {
		$this->assertSame( 'infinitemalls', Seo::trim_title( 'infinitemalls &#8211;' ) );
		$this->assertSame( 'infinitemalls', Seo::trim_title( 'infinitemalls – ' ) );
		$this->assertSame( 'infinitemalls', Seo::trim_title( ' - infinitemalls' ) );
		$this->assertSame( 'Layer Feed – infinitemalls', Seo::trim_title( 'Layer Feed – infinitemalls' ) );
		$this->assertSame( 'Feed 3-in-1 – infinitemalls', Seo::trim_title( 'Feed 3-in-1 – infinitemalls |' ) );
		$this->assertSame( 'Pro 2000', Seo::trim_title( 'Pro 2000' ) );
		$this->assertNull( Seo::trim_title( null ) );
	}

	public function test_availability(): void {
		$this->assertSame( 'in stock', Seo::availability( 'instock' ) );
		$this->assertSame( 'out of stock', Seo::availability( 'outofstock' ) );
		$this->assertSame( 'available for order', Seo::availability( 'onbackorder' ) );
		$this->assertSame( 'out of stock', Seo::availability( '' ) );
	}

	public function test_no_authors(): void {
		$this->assertSame( array(), Seo::no_authors( array( (object) array( 'ID' => 1 ) ) ) );
	}
}

/**
 * JSON for assertion messages.
 *
 * @param mixed $value Value.
 */
function wp_json_encode_stub( $value ): string {
	return (string) json_encode( $value );
}
