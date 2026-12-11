<?php
/**
 * Cash on Delivery only up to ₱5,000 (owner decision 2026-12-11).
 *
 * Hides the "cod" gateway when the total is above the limit. WooCommerce 11.3.1 uses
 * get_available_payment_gateways() for the classic checkout, the Store API cart's payment_methods list and
 * the Store API checkout's payment-method check, so the limit is enforced on the server, not only hidden.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Payments;

/**
 * Removes Cash on Delivery above the limit.
 */
final class CodLimit {

	/**
	 * Highest order total (pesos, including delivery) for which Cash on Delivery is offered.
	 */
	public const MAX_TOTAL = 5000.0;

	/**
	 * Hooks into WooCommerce.
	 */
	public function register(): void {
		add_filter( 'woocommerce_available_payment_gateways', array( self::class, 'filter_gateways' ), 20 );
	}

	/**
	 * The limit; filterable for a later owner change ("supermall_cod_max_total").
	 */
	public static function max_total(): float {
		return (float) apply_filters( 'supermall_cod_max_total', self::MAX_TOTAL );
	}

	/**
	 * Filters the gateways offered to the customer.
	 *
	 * @param mixed $gateways Gateway ID => gateway.
	 * @return mixed
	 */
	public static function filter_gateways( $gateways ) {
		if ( ! is_array( $gateways ) || ! isset( $gateways['cod'] ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $gateways;
		}
		$total = self::current_total();
		if ( null !== $total && ! self::allowed( $total, self::max_total() ) ) {
			unset( $gateways['cod'] );
		}
		return $gateways;
	}

	/**
	 * The rule, without WordPress: allowed up to and including the limit.
	 *
	 * @param float $total Order total.
	 * @param float $max   Limit.
	 */
	public static function allowed( float $total, float $max ): bool {
		return round( $total, 2 ) <= round( $max, 2 );
	}

	/**
	 * Total of the order being paid ("Pay for order" page) or of the cart; null if unknown.
	 */
	private static function current_total(): ?float {
		$order_id = absint( get_query_var( 'order-pay' ) );
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			return $order ? (float) $order->get_total() : null;
		}
		if ( function_exists( 'WC' ) && WC()->cart ) {
			return (float) WC()->cart->get_total( 'edit' );
		}
		return null;
	}
}
