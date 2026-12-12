<?php
/**
 * The customer's order follows its supplier parts (Phase 7 step 3).
 *
 * When a supplier part (Dokan sub-order) changes status, the main order becomes "Shipped" once every active part is
 * sent and "Completed" once every active part is delivered (FulfilmentRules::main_status). Runs after Dokan's own
 * check (priority 99), which completes the main order only when every part is completed. Main-order statuses do not
 * flow back down to sent or delivered parts (ShippedStatus adds "Shipped" to Dokan's sub-order whitelist).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

use Supermall\Audit\AuditLog;

/**
 * Status sync hooks.
 */
final class StatusSync {

	/**
	 * Main orders being updated in this request (stops loops).
	 *
	 * @var array<int, true>
	 */
	private static array $running = array();

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_part_change' ), 100, 4 );
	}

	/**
	 * A part changed status: bring its main order in line.
	 *
	 * @param mixed $order_id   Order ID.
	 * @param mixed $old_status Old status.
	 * @param mixed $new_status New status.
	 * @param mixed $order      Order.
	 */
	public static function on_part_change( $order_id, $old_status, $new_status, $order = null ): void {
		unset( $old_status, $new_status );
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( (int) $order_id );
		}
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || $order->get_parent_id() <= 0 ) {
			return;
		}
		self::sync( $order->get_parent_id() );
	}

	/**
	 * Updates a main order from its parts. Returns the new status, or '' when nothing changed.
	 *
	 * @param int $main_id Main order ID.
	 */
	public static function sync( int $main_id ): string {
		if ( isset( self::$running[ $main_id ] ) || ! function_exists( 'dokan' ) ) {
			return '';
		}
		$main = wc_get_order( $main_id );
		if ( ! $main instanceof \WC_Order || ! $main->get_meta( 'has_sub_order' ) ) {
			return '';
		}
		$parts    = dokan()->order->get_child_orders( $main_id );
		$statuses = array();
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			if ( $part instanceof \WC_Order ) {
				// Fresh read: another hook may have changed a part earlier in this request.
				$fresh      = wc_get_order( $part->get_id() );
				$statuses[] = $fresh instanceof \WC_Order ? $fresh->get_status() : $part->get_status();
			}
		}
		$old    = $main->get_status();
		$target = FulfilmentRules::main_status( $old, $statuses );
		if ( '' === $target ) {
			return '';
		}
		self::$running[ $main_id ] = true;
		try {
			$main->update_status(
				$target,
				'completed' === $target
					? __( 'Everything has been delivered (status follows the supplier parts).', 'supermall-core' )
					: ( ShippingRules::SHIPPED === $target
						? __( 'Everything has been sent (status follows the supplier parts).', 'supermall-core' )
						: __( 'A supplier part is being prepared again (status follows the supplier parts).', 'supermall-core' ) )
			);
			AuditLog::record( 'order', $main_id, 'status_synced', $old, $target, '' );
		} finally {
			unset( self::$running[ $main_id ] );
		}
		return $target;
	}
}
