<?php
/**
 * Lets theme templates name attribute filters by slug instead of database ID.
 *
 * WooCommerce's Attribute Filter block (woocommerce/product-filter-attribute, WooCommerce 11.3.1) stores a numeric
 * attributeId, which differs between sites. Templates mark the block with the class "sm-attr--{slug}" and this
 * fills in the ID for the current site before the block renders (core filter 'render_block_data').
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Resolves "sm-attr--{slug}" to the attribute ID on the current site.
 */
final class FilterAttributes {

	private const BLOCK  = 'woocommerce/product-filter-attribute';
	private const PREFIX = 'sm-attr--';

	/**
	 * Hooks registration.
	 */
	public function register(): void {
		add_filter( 'render_block_data', array( $this, 'resolve' ) );
	}

	/**
	 * Sets attributeId from the slug class. The Product Filters block (WooCommerce 11.3.1,
	 * ProductFilters::render) re-renders its inner blocks from its own parsed innerBlocks, so the IDs are also
	 * filled in inside a woocommerce/product-filters block before it renders. An unknown slug gets -1 so the
	 * block renders nothing rather than WooCommerce's default (most used) attribute.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public function resolve( $block ) {
		if ( ! is_array( $block ) ) {
			return $block;
		}
		if ( ( $block['blockName'] ?? '' ) === self::BLOCK ) {
			$slug = self::slug_from_class( (string) ( $block['attrs']['className'] ?? '' ) );
			if ( null !== $slug ) {
				$id                            = function_exists( 'wc_attribute_taxonomy_id_by_name' ) ? (int) wc_attribute_taxonomy_id_by_name( $slug ) : 0;
				$block['attrs']['attributeId'] = $id > 0 ? $id : -1;
			}
		}
		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$block['innerBlocks'] = array_map( array( $this, 'resolve' ), $block['innerBlocks'] );
		}
		return $block;
	}

	/**
	 * Extracts the attribute slug from a class list.
	 *
	 * @param string $class_names Space-separated classes.
	 */
	public static function slug_from_class( string $class_names ): ?string {
		$class_list = preg_split( '/\s+/', trim( $class_names ) );
		foreach ( false === $class_list ? array() : $class_list as $class_name ) {
			if ( str_starts_with( $class_name, self::PREFIX ) ) {
				$slug = substr( $class_name, strlen( self::PREFIX ) );
				return preg_match( '/^[a-z0-9-]+$/', $slug ) ? $slug : null;
			}
		}
		return null;
	}
}
