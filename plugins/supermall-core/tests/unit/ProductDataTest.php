<?php
/**
 * Product and store structured data (Phase 8 step 1b).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Seo\ProductData;

/**
 * Checks the pure structured-data builders.
 */
final class ProductDataTest extends TestCase {

	public function test_brand(): void {
		$this->assertSame(
			array(
				'@type' => 'Brand',
				'name'  => 'B-MEG',
			),
			ProductData::brand( array( '', 'B-MEG', 'Other' ) )
		);
		$this->assertSame(
			array(
				'@type' => 'Brand',
				'name'  => 'Tom & Jerry',
			),
			ProductData::brand( array( 'Tom &amp; Jerry' ) )
		);
		$this->assertNull( ProductData::brand( array() ) );
		$this->assertNull( ProductData::brand( array( '  ', '<b></b>' ) ) );
	}

	public function test_properties(): void {
		$props = ProductData::properties(
			array(
				'Bag Size'   => array( '25kg', '50kg' ),
				'Bird Stage' => array( 'Layer' ),
				'Empty'      => array(),
				''           => array( 'x' ),
				'Feed Form'  => array( '<em>Mash</em>', '' ),
			)
		);
		$this->assertSame(
			array(
				array(
					'@type' => 'PropertyValue',
					'name'  => 'Bag Size',
					'value' => '25kg, 50kg',
				),
				array(
					'@type' => 'PropertyValue',
					'name'  => 'Bird Stage',
					'value' => 'Layer',
				),
				array(
					'@type' => 'PropertyValue',
					'name'  => 'Feed Form',
					'value' => 'Mash',
				),
			),
			$props
		);
		$many = array();
		for ( $i = 0; $i < 30; $i++ ) {
			$many[ "A{$i}" ] = array( 'v' );
		}
		$this->assertCount( ProductData::MAX_PROPERTIES, ProductData::properties( $many ) );
	}

	public function test_enrich_keeps_store_as_seller_and_existing_brand(): void {
		$markup = array(
			'@type'  => 'Product',
			'offers' => array(
				array(
					'seller' => array(
						'@type' => 'Organization',
						'name'  => 'infinitemalls',
					),
				),
			),
		);
		$out    = ProductData::enrich( $markup, array( 'B-MEG' ), array( 'Bag Size' => array( '50kg' ) ) );
		$this->assertSame( 'B-MEG', $out['brand']['name'] );
		$this->assertSame( 'Bag Size', $out['additionalProperty'][0]['name'] );
		$this->assertSame( $markup['offers'], $out['offers'] );
		$this->assertSame( 'Kept', ProductData::enrich( array( 'brand' => 'Kept' ), array( 'B-MEG' ), array() )['brand'] );
		$this->assertArrayNotHasKey( 'additionalProperty', ProductData::enrich( array(), array(), array() ) );
	}

	public function test_organization(): void {
		$out = ProductData::enrich_organization(
			array(
				'@type' => 'Organization',
				'name'  => 'infinitemalls',
			),
			'Everyday goods <b>delivered</b>'
		);
		$this->assertSame( 'Everyday goods delivered', $out['description'] );
		$this->assertSame(
			array(
				'@type' => 'Country',
				'name'  => 'Philippines',
			),
			$out['areaServed']
		);
		$this->assertArrayNotHasKey( 'description', ProductData::enrich_organization( array(), '' ) );
		$this->assertSame( 'Own', ProductData::enrich_organization( array( 'description' => 'Own' ), 'Tagline' )['description'] );
		$this->assertNull( ProductData::enrich_organization( null, 'x' ) );
	}
}
