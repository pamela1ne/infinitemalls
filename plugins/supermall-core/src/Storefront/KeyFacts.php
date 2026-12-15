<?php
/**
 * "Key facts" on the product page (Phase 8 step 1b, AEO/GEO): a short, server-rendered list near the top of the page
 * that people and answer engines can quote: brand, the main attributes, price per kg for one-size bags, stock,
 * delivery, cash on delivery and returns.
 *
 * Every line comes from a live setting, never from typed-in text: free-delivery minimum from the shipping zones
 * (shown only when every zone has free delivery at the same minimum), Cash on Delivery only while that payment method is on (limit CodLimit), and the
 * return rule (RequestRules::RETURN_DAYS, faulty or wrong items) only once the returns policy page is published
 * (the policy text waits for the lawyer). Nothing names a supplier.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

use Supermall\Orders\RequestRules;
use Supermall\Payments\CodLimit;

/**
 * Key facts block (supermall/key-facts).
 */
final class KeyFacts {

	/** Most attribute lines shown (the full list stays in "Additional information"). */
	public const MAX_ATTRIBUTES = 4;

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Registers the block.
	 */
	public function register_block(): void {
		register_block_type(
			'supermall/key-facts',
			array(
				'api_version'     => 3,
				'title'           => __( 'Product key facts', 'supermall-core' ),
				'category'        => 'widgets',
				'editor_script'   => 'supermall-blocks-editor',
				'render_callback' => array( $this, 'render' ),
				'supports'        => array( 'html' => false ),
			)
		);
	}

	/* ------------------------------------------------------------------ rules (pure, unit tested) */

	/**
	 * Kilograms in a bag size such as "25 kg", "1kg" or "500 g"; null if it is not a weight.
	 *
	 * @param string $size Bag size.
	 */
	public static function kg( string $size ): ?float {
		if ( ! preg_match( '/^\s*(\d+(?:[.,]\d+)?)\s*(kg|kgs|kilo|kilos|g|grams?)\s*$/i', $size, $m ) ) {
			return null;
		}
		$n = (float) str_replace( ',', '.', $m[1] );
		if ( $n <= 0 ) {
			return null;
		}
		return str_starts_with( strtolower( $m[2] ), 'k' ) ? $n : $n / 1000;
	}

	/**
	 * Fact lines (label => text), in display order.
	 *
	 * @param array{brand?: string, attributes?: array<string, string[]>, price?: ?float, variable?: bool, in_stock?: bool, free_min?: ?float, cod_max?: ?float, return_days?: ?int} $in     Facts.
	 * @param callable(float): string                                                                                                                                                $money Formats an amount ("₱1,500.00").
	 * @return array<string, string>
	 */
	public static function lines( array $in, callable $money ): array {
		$out   = array();
		$brand = trim( (string) ( $in['brand'] ?? '' ) );
		if ( '' !== $brand ) {
			$out['Brand'] = $brand;
		}
		$attributes = (array) ( $in['attributes'] ?? array() );
		foreach ( array_slice( $attributes, 0, self::MAX_ATTRIBUTES, true ) as $label => $values ) {
			$values = array_values( array_filter( array_map( 'trim', (array) $values ), static fn( $v ) => '' !== $v ) );
			if ( '' !== trim( (string) $label ) && array() !== $values && ! isset( $out[ $label ] ) ) {
				$out[ (string) $label ] = implode( ', ', $values );
			}
		}
		$price = $in['price'] ?? null;
		if ( empty( $in['variable'] ) && null !== $price && $price > 0 ) {
			foreach ( $attributes as $label => $values ) {
				if ( 'bag size' === strtolower( (string) $label ) && 1 === count( (array) $values ) ) {
					$kg = self::kg( (string) array_values( (array) $values )[0] );
					if ( null !== $kg ) {
						$out['Price per kg'] = $money( round( $price / $kg, 2 ) );
					}
				}
			}
		}
		if ( array_key_exists( 'in_stock', $in ) ) {
			$out['Availability'] = $in['in_stock'] ? 'In stock' : 'Out of stock';
		}
		$free            = $in['free_min'] ?? null;
		$out['Delivery'] = null !== $free
			? sprintf( 'Anywhere in the Philippines; free on orders of %s and up', $money( (float) $free ) )
			: 'Anywhere in the Philippines';
		$cod             = $in['cod_max'] ?? null;
		if ( null !== $cod && $cod > 0 ) {
			$out['Cash on delivery'] = sprintf( 'Available for orders up to %s', $money( (float) $cod ) );
		}
		$days = $in['return_days'] ?? null;
		if ( null !== $days && $days > 0 ) {
			$out['Returns'] = sprintf( 'Faulty or wrong item: request a return within %d days of delivery', $days );
		}
		return $out;
	}

	/**
	 * The free-delivery minimum when every zone has the same one; null when a zone has none or they differ.
	 *
	 * @param array<int, ?float> $per_zone Each zone's switched-on free-delivery minimum (null if none).
	 */
	public static function same_min( array $per_zone ): ?float {
		if ( array() === $per_zone ) {
			return null;
		}
		$first = reset( $per_zone );
		foreach ( $per_zone as $min ) {
			if ( null === $min || abs( (float) $min - (float) $first ) > 0.001 ) {
				return null;
			}
		}
		return (float) $first;
	}

	/* ------------------------------------------------------------------ WordPress glue */

	/**
	 * Renders the list for the product being shown.
	 *
	 * @return string
	 */
	public function render(): string {
		$product = wc_get_product( get_the_ID() );
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}
		$brands = taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array();
		$price  = $product->get_price();
		$lines  = self::lines(
			array(
				'brand'       => is_array( $brands ) && $brands ? (string) $brands[0] : '',
				'attributes'  => self::attributes( $product ),
				'price'       => is_numeric( $price ) ? (float) $price : null,
				'variable'    => $product->is_type( 'variable' ),
				'in_stock'    => $product->is_in_stock(),
				'free_min'    => self::uniform_free_min(),
				'cod_max'     => self::cod_enabled() ? CodLimit::max_total() : null,
				'return_days' => self::returns_page_url() ? RequestRules::RETURN_DAYS : null,
			),
			static fn( float $amount ): string => html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' )
		);
		$rows   = '';
		foreach ( $lines as $label => $text ) {
			$value = esc_html( $text );
			if ( 'Returns' === $label ) {
				$value = sprintf( '<a href="%s">%s</a>', esc_url( self::returns_page_url() ), $value );
			}
			$rows .= sprintf( '<div class="sm-facts__row"><dt>%s</dt><dd>%s</dd></div>', esc_html( $label ), $value );
		}
		return sprintf(
			'<section class="sm-facts" aria-labelledby="sm-facts-title"><h2 id="sm-facts-title" class="sm-facts__title">%s</h2><dl class="sm-facts__list">%s</dl></section>',
			esc_html__( 'Key facts', 'supermall-core' ),
			$rows
		);
	}

	/**
	 * Attributes the product page shows, label => values (same as "Additional information").
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, string[]>
	 */
	private static function attributes( \WC_Product $product ): array {
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_visible() ) {
				continue;
			}
			$values = $attribute->is_taxonomy()
				? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) )
				: $attribute->get_options();
			$out[ wc_attribute_label( $attribute->get_name(), $product ) ] = array_map( 'strval', is_array( $values ) ? $values : array() );
		}
		return $out;
	}

	/**
	 * Free-delivery minimum shared by every shipping zone, or null.
	 */
	private static function uniform_free_min(): ?float {
		$per_zone = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
			$min = null;
			foreach ( $zone['shipping_methods'] as $method ) {
				if ( 'free_shipping' === $method->id && 'yes' === $method->enabled && 'min_amount' === $method->get_option( 'requires' ) ) {
					$amount = (float) wc_format_decimal( $method->get_option( 'min_amount' ) );
					$min    = $amount > 0 ? $amount : $min;
				}
			}
			$per_zone[] = $min;
		}
		return self::same_min( $per_zone );
	}

	/**
	 * Cash on Delivery is switched on.
	 */
	private static function cod_enabled(): bool {
		$settings = get_option( 'woocommerce_cod_settings', array() );
		return is_array( $settings ) && 'yes' === ( $settings['enabled'] ?? 'no' );
	}

	/**
	 * Link to the published returns policy page, or '' while it is not published.
	 */
	private static function returns_page_url(): string {
		$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'refund_returns' ) : 0;
		return ( $id > 0 && 'publish' === get_post_status( $id ) ) ? (string) get_permalink( $id ) : '';
	}
}
