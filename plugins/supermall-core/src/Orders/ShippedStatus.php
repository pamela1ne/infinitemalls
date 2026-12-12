<?php
/**
 * The "Shipped" order status (Phase 7 step 1).
 *
 * Registered with WooCommerce 11.3.2 as `wc-shipped` (works with HPOS and the classic order table), counted as paid
 * (WooCommerce's paid statuses and its legacy reports), and added to Dokan Lite 5.3.8's sub-order status list so a
 * main-order status change never overwrites a supplier's shipping progress (step 0 finding F2: Dokan copies unknown
 * statuses to every sub-order).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Registers and wires the "Shipped" status.
 */
final class ShippedStatus {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'woocommerce_register_shop_order_post_statuses', array( self::class, 'post_status' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'statuses' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( self::class, 'paid' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( self::class, 'reports' ) );
		add_filter( 'dokan_sub_order_status_update_whitelist', array( ShippingRules::class, 'dokan_whitelist' ) );
	}

	/**
	 * Label of the status.
	 */
	public static function label(): string {
		return __( 'Shipped', 'supermall-core' );
	}

	/**
	 * Registers the post status (also used for HPOS labels and counts).
	 *
	 * @param mixed $statuses Status => args.
	 * @return mixed
	 */
	public static function post_status( $statuses ) {
		if ( ! is_array( $statuses ) ) {
			return $statuses;
		}
		$statuses['wc-shipped'] = array(
			'label'                     => _x( 'Shipped', 'Order status', 'supermall-core' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders */
			'label_count'               => _n_noop( 'Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>', 'supermall-core' ),
		);
		return $statuses;
	}

	/**
	 * Adds the status to WooCommerce's list, after "Processing".
	 *
	 * @param mixed $statuses Key => label.
	 * @return mixed
	 */
	public static function statuses( $statuses ) {
		return is_array( $statuses ) ? ShippingRules::with_shipped( $statuses, self::label() ) : $statuses;
	}

	/**
	 * Shipped orders are paid (or confirmed Cash on Delivery).
	 *
	 * @param mixed $statuses Paid statuses without "wc-".
	 * @return mixed
	 */
	public static function paid( $statuses ) {
		if ( is_array( $statuses ) && ! in_array( ShippingRules::SHIPPED, $statuses, true ) ) {
			$statuses[] = ShippingRules::SHIPPED;
		}
		return $statuses;
	}

	/**
	 * Legacy reports count shipped orders wherever they count processing ones.
	 *
	 * @param mixed $statuses Statuses without "wc-", or false.
	 * @return mixed
	 */
	public static function reports( $statuses ) {
		if ( is_array( $statuses ) && in_array( 'processing', $statuses, true ) && ! in_array( ShippingRules::SHIPPED, $statuses, true ) ) {
			$statuses[] = ShippingRules::SHIPPED;
		}
		return $statuses;
	}
}
