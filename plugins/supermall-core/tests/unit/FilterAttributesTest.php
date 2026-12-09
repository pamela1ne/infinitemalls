<?php
/**
 * Attribute filter slug parsing tests.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use PHPUnit\Framework\TestCase;
use Supermall\Storefront\FilterAttributes;

/**
 * Only well-formed "sm-attr--{slug}" classes are used.
 */
final class FilterAttributesTest extends TestCase {

	public function test_reads_slug_among_other_classes(): void {
		$this->assertSame( 'bird-stage', FilterAttributes::slug_from_class( 'is-style-x  sm-attr--bird-stage other' ) );
	}

	public function test_ignores_missing_or_unsafe_slugs(): void {
		$this->assertNull( FilterAttributes::slug_from_class( '' ) );
		$this->assertNull( FilterAttributes::slug_from_class( 'sm-other' ) );
		$this->assertNull( FilterAttributes::slug_from_class( 'sm-attr--Bad_Slug' ) );
		$this->assertNull( FilterAttributes::slug_from_class( 'sm-attr--' ) );
	}

	public function test_other_blocks_untouched(): void {
		$block = array(
			'blockName' => 'core/heading',
			'attrs'     => array( 'className' => 'sm-attr--bird-stage' ),
		);
		$this->assertSame( $block, ( new FilterAttributes() )->resolve( $block ) );
	}

	public function test_unknown_slug_inside_filters_block_gets_negative_id(): void {
		// Without WooCommerce loaded, every slug is unknown: the nested attribute block must get -1, not stay unset.
		$block  = array(
			'blockName'   => 'woocommerce/product-filters',
			'attrs'       => array(),
			'innerBlocks' => array(
				array(
					'blockName'   => 'woocommerce/product-filter-attribute',
					'attrs'       => array( 'className' => 'sm-attr--feed-form' ),
					'innerBlocks' => array(),
				),
			),
		);
		$result = ( new FilterAttributes() )->resolve( $block );
		$this->assertSame( -1, $result['innerBlocks'][0]['attrs']['attributeId'] );
	}
}
