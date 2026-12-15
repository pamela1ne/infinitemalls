<?php
/**
 * Richer structured data for answer engines (Phase 8 step 1b, AEO/GEO).
 *
 * - Product (WooCommerce's data, hook checked in WooCommerce 11.3.2): brand from the product's brand, and the
 *   attributes shown on the product page ("Additional information") as product properties, so an answer engine can
 *   quote bag size, bird stage, feed form… exactly as the page shows them. The store stays the seller; nothing names
 *   a supplier.
 * - Organization (Yoast SEO 29.1, printed once a logo is set): the site tagline as description and the Philippines as
 *   area served.
 *
 * Left out on purpose: a product-level return policy (the store takes back faulty or wrong items only, within
 * RequestRules::RETURN_DAYS days; schema.org's return-policy fields cannot say "faults only", and a plain 7-day window
 * would overstate it; WooCommerce links the returns page itself once that page is published), and shipping details
 * (wait for the owner's delivery fees).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Seo;

/**
 * Product and store data for structured data.
 */
final class ProductData {

	/** Most product properties listed. */
	public const MAX_PROPERTIES = 20;

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'woocommerce_structured_data_product', array( self::class, 'product' ), 10, 2 );
		add_filter( 'wpseo_schema_organization', array( self::class, 'organization' ) );
	}

	/* ------------------------------------------------------------------ rules (pure, unit tested) */

	/**
	 * Brand piece from the product's brand names (first one).
	 *
	 * @param string[] $names Brand names.
	 * @return array<string, string>|null
	 */
	public static function brand( array $names ): ?array {
		foreach ( $names as $name ) {
			$name = Seo::plain( (string) $name );
			if ( '' !== $name ) {
				return array(
					'@type' => 'Brand',
					'name'  => $name,
				);
			}
		}
		return null;
	}

	/**
	 * Product properties from label => values, in page order; empty ones skipped.
	 *
	 * @param array<string, string[]> $attributes Label => values.
	 * @return array<int, array<string, string>>
	 */
	public static function properties( array $attributes ): array {
		$out = array();
		foreach ( $attributes as $label => $values ) {
			$label  = Seo::plain( (string) $label );
			$values = array_values( array_filter( array_map( static fn( $v ) => Seo::plain( (string) $v ), (array) $values ), static fn( $v ) => '' !== $v ) );
			if ( '' === $label || array() === $values ) {
				continue;
			}
			$out[] = array(
				'@type' => 'PropertyValue',
				'name'  => $label,
				'value' => implode( ', ', $values ),
			);
			if ( count( $out ) >= self::MAX_PROPERTIES ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Adds brand and properties to a Product markup.
	 *
	 * @param array<string, mixed>    $markup     WooCommerce Product markup.
	 * @param string[]                $brands     Brand names.
	 * @param array<string, string[]> $attributes Visible attributes, label => values.
	 * @return array<string, mixed>
	 */
	public static function enrich( array $markup, array $brands, array $attributes ): array {
		$brand = self::brand( $brands );
		if ( null !== $brand && empty( $markup['brand'] ) ) {
			$markup['brand'] = $brand;
		}
		$props = self::properties( $attributes );
		if ( array() !== $props ) {
			$markup['additionalProperty'] = $props;
		}
		return $markup;
	}

	/**
	 * Adds description and area served to Yoast's Organization piece.
	 *
	 * @param mixed  $piece   Organization piece.
	 * @param string $tagline Site tagline.
	 * @return mixed
	 */
	public static function enrich_organization( $piece, string $tagline ) {
		if ( ! is_array( $piece ) ) {
			return $piece;
		}
		$tagline = Seo::plain( $tagline );
		if ( '' !== $tagline && empty( $piece['description'] ) ) {
			$piece['description'] = $tagline;
		}
		$piece['areaServed'] = array(
			'@type' => 'Country',
			'name'  => 'Philippines',
		);
		return $piece;
	}

	/* ------------------------------------------------------------------ WordPress glue */

	/**
	 * WooCommerce Product markup filter.
	 *
	 * @param mixed $markup  Markup.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function product( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $product instanceof \WC_Product ) {
			return $markup;
		}
		$brands = taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array();
		return self::enrich( $markup, is_array( $brands ) ? $brands : array(), self::visible_attributes( $product ) );
	}

	/**
	 * Attributes the product page shows, label => values.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, string[]>
	 */
	private static function visible_attributes( \WC_Product $product ): array {
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_visible() ) {
				continue;
			}
			$label = wc_attribute_label( $attribute->get_name(), $product );
			if ( $attribute->is_taxonomy() ) {
				$values = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) );
			} else {
				$values = $attribute->get_options();
			}
			$out[ $label ] = array_map( 'strval', is_array( $values ) ? $values : array() );
		}
		return $out;
	}

	/**
	 * Yoast Organization piece filter.
	 *
	 * @param mixed $piece Piece.
	 * @return mixed
	 */
	public static function organization( $piece ) {
		return self::enrich_organization( $piece, (string) get_bloginfo( 'description' ) );
	}
}
