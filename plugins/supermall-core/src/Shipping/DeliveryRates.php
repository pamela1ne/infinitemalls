<?php
/**
 * Delivery rates at checkout and the "add ₱X more for free delivery" note in the cart.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Shipping;

use Supermall\Payments\CodLimit;

/**
 * When free delivery applies, only free delivery is offered; the cart and checkout get short notes.
 */
final class DeliveryRates {

	public const HANDLE = 'supermall-delivery-notes';

	/**
	 * Hooks into WooCommerce.
	 */
	public function register(): void {
		add_filter( 'woocommerce_package_rates', array( self::class, 'only_free_when_free' ), 100 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Removes paid rates when a free-delivery rate is offered (also applies to the Store API).
	 *
	 * @param mixed $rates Rate ID => WC_Shipping_Rate.
	 * @return mixed
	 */
	public static function only_free_when_free( $rates ) {
		if ( ! is_array( $rates ) ) {
			return $rates;
		}
		$methods = array();
		foreach ( $rates as $id => $rate ) {
			$methods[ $id ] = is_object( $rate ) && method_exists( $rate, 'get_method_id' ) ? (string) $rate->get_method_id() : '';
		}
		$keep = self::rates_to_keep( $methods );
		return array_intersect_key( $rates, array_flip( $keep ) );
	}

	/**
	 * The rule, without WordPress: if any free_shipping rate exists, keep only those.
	 *
	 * @param array<string|int, string> $methods Rate ID => method ID.
	 * @return array<int, string|int> Rate IDs to keep.
	 */
	public static function rates_to_keep( array $methods ): array {
		$free = array_keys( array_filter( $methods, static fn( $m ) => 'free_shipping' === $m ) );
		return $free ? $free : array_keys( $methods );
	}

	/**
	 * Lowest "minimum order amount" of the switched-on free-delivery methods, or null if none.
	 */
	public static function free_delivery_min(): ?float {
		$min = null;
		foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
			foreach ( $zone['shipping_methods'] as $method ) {
				if ( 'free_shipping' !== $method->id || 'yes' !== $method->enabled ) {
					continue;
				}
				if ( 'min_amount' !== $method->get_option( 'requires' ) ) {
					continue;
				}
				$amount = (float) wc_format_decimal( $method->get_option( 'min_amount' ) );
				if ( $amount > 0 && ( null === $min || $amount < $min ) ) {
					$min = $amount;
				}
			}
		}
		return $min;
	}

	/**
	 * Loads the notes script on the cart and checkout pages.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || ( is_checkout() && ! is_wc_endpoint_url() ) ) ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/delivery-notes.js', SUPERMALL_CORE_FILE ),
			array( 'wp-data', 'wc-blocks-data-store' ),
			SUPERMALL_CORE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/delivery-notes.css', SUPERMALL_CORE_FILE ), array(), SUPERMALL_CORE_VERSION );
		$config = array(
			'page'    => is_cart() ? 'cart' : 'checkout',
			'freeMin' => self::free_delivery_min(),
			'codMax'  => CodLimit::max_total(),
			'incTax'  => WC()->cart ? WC()->cart->display_prices_including_tax() : false,
			'text'    => array(
				/* translators: %s: amount still needed, e.g. ₱350.00 */
				'addMore' => __( 'Add %s more to your cart for free delivery.', 'supermall-core' ),
				'reached' => __( 'Your order gets free delivery.', 'supermall-core' ),
				/* translators: %s: cash on delivery limit, e.g. ₱5,000 */
				'codOver' => __( 'Cash on delivery is available for orders up to %s. Please choose another payment method.', 'supermall-core' ),
			),
		);
		wp_add_inline_script( self::HANDLE, 'window.supermallDelivery = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
