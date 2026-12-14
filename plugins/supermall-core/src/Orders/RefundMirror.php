<?php
/**
 * Copies refunds from a customer's order to its supplier parts (Phase 7 step 4a; rules in RefundRules).
 *
 * The copy is a record only: no payment is sent (refund_payment false) and no stock is put back (restock_items false;
 * the admin's refund on the customer's order already restocked if asked). WooCommerce's refund emails for the part are
 * not sent to the customer (CustomerEmails turns off customer emails for sub-orders). Deleting the refund on the
 * customer's order deletes its copies. Every copy is logged; anything that cannot be copied is noted on the order for
 * the admin.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

use Supermall\Audit\AuditLog;

/**
 * Refund copy hooks.
 */
final class RefundMirror {

	/**
	 * Refunds being copied in this request (stops loops).
	 *
	 * @var array<int, true>
	 */
	private static array $running = array();

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_order_refunded', array( self::class, 'copy' ), 20, 2 );
		add_action( 'woocommerce_refund_deleted', array( self::class, 'delete_copies' ), 10, 2 );
		// WooCommerce's refund email switches its ID for partial refunds.
		add_filter( 'woocommerce_email_enabled_customer_refunded_order', array( self::class, 'no_part_email' ), 10, 2 );
		add_filter( 'woocommerce_email_enabled_customer_partially_refunded_order', array( self::class, 'no_part_email' ), 10, 2 );
	}

	/**
	 * The customer is emailed about refunds of their own order only, never about a supplier part (sub-order): the
	 * copy would be a second email showing a sub-order number.
	 *
	 * @param mixed $enabled Enabled.
	 * @param mixed $order   Order being emailed about.
	 * @return mixed
	 */
	public static function no_part_email( $enabled, $order ) {
		return $order instanceof \WC_Order && $order->get_parent_id() > 0 ? false : $enabled;
	}

	/**
	 * Supplier parts of a split main order (empty when not split).
	 *
	 * @param \WC_Order $main Main order.
	 * @return list<\WC_Order>
	 */
	private static function parts( \WC_Order $main ): array {
		if ( 0 !== $main->get_parent_id() || ! $main->get_meta( 'has_sub_order' ) || ! function_exists( 'dokan' ) ) {
			return array();
		}
		$children = dokan()->order->get_child_orders( $main->get_id() );
		return array_values( array_filter( is_array( $children ) ? $children : array(), static fn( $o ): bool => $o instanceof \WC_Order && ! $o instanceof \WC_Order_Refund ) );
	}

	/**
	 * Copies a main-order refund to the supplier parts.
	 *
	 * @param mixed $order_id  Order refunded.
	 * @param mixed $refund_id New refund.
	 */
	public static function copy( $order_id, $refund_id ): void {
		$refund_id = (int) $refund_id;
		if ( isset( self::$running[ $refund_id ] ) ) {
			return;
		}
		$main   = wc_get_order( (int) $order_id );
		$refund = wc_get_order( $refund_id );
		if ( ! $main instanceof \WC_Order || ! $refund instanceof \WC_Order_Refund || '' !== (string) $refund->get_meta( RefundRules::COPIES_META ) ) {
			return;
		}
		$parts = self::parts( $main );
		if ( array() === $parts ) {
			return;
		}
		self::$running[ $refund_id ] = true;
		try {
			self::make_copies( $main, $refund, $parts );
		} finally {
			unset( self::$running[ $refund_id ] );
		}
	}

	/**
	 * Builds the plan and creates the copies.
	 *
	 * @param \WC_Order        $main   Main order.
	 * @param \WC_Order_Refund $refund Refund on the main order.
	 * @param \WC_Order[]      $parts  Supplier parts.
	 */
	private static function make_copies( \WC_Order $main, \WC_Order_Refund $refund, array $parts ): void {
		$lines = array();
		foreach ( $refund->get_items( 'line_item' ) as $item ) {
			$taxes   = $item->get_taxes();
			$lines[] = array(
				'parent_item' => (int) $item->get_meta( '_refunded_item_id' ),
				'qty'         => (int) $item->get_quantity(),
				'total'       => $item->get_total(),
				'taxes'       => is_array( $taxes['total'] ?? null ) ? $taxes['total'] : array(),
			);
		}
		$map = array();
		foreach ( $parts as $part ) {
			foreach ( $part->get_items( 'line_item' ) as $item_id => $item ) {
				$parent = (int) $item->get_meta( '_dokan_parent_order_item_id' );
				if ( $parent > 0 ) {
					$map[ $parent ] = array(
						'part'     => $part->get_id(),
						'item'     => (int) $item_id,
						'qty_left' => (int) $item->get_quantity() - abs( (int) $part->get_qty_refunded_for_item( $item_id ) ),
					);
				}
			}
		}
		$plan   = RefundRules::plan( $lines, $map );
		$copies = array();
		foreach ( $plan['parts'] as $part_id => $copy ) {
			$made = wc_create_refund(
				array(
					'order_id'       => $part_id,
					'amount'         => $copy['amount'],
					/* translators: 1: refund ID, 2: customer order number */
					'reason'         => sprintf( __( 'Copy of refund #%1$d on customer order #%2$s', 'supermall-core' ), $refund->get_id(), $main->get_order_number() ),
					'line_items'     => $copy['line_items'],
					'refund_payment' => false,
					'restock_items'  => false,
				)
			);
			if ( $made instanceof \WC_Order_Refund ) {
				$made->update_meta_data( RefundRules::COPY_OF_META, (string) $refund->get_id() );
				$made->save();
				$copies[] = $made->get_id();
				AuditLog::record( 'order', $part_id, 'refund_copied', '', $copy['amount'], 'refund ' . $refund->get_id() );
			} else {
				/* translators: 1: refund ID, 2: supplier part number, 3: error */
				$main->add_order_note( sprintf( __( 'Refund #%1$d could not be copied to supplier part #%2$d (%3$s). Check the part and the supplier\'s earnings.', 'supermall-core' ), $refund->get_id(), $part_id, is_wp_error( $made ) ? $made->get_error_message() : '?' ) );
			}
		}
		foreach ( $plan['skipped'] as $line => $why ) {
			/* translators: 1: refund ID, 2: order line ID, 3: reason code */
			$main->add_order_note( sprintf( __( 'Refund #%1$d: line %2$d was not copied to a supplier part (%3$s). Check the supplier\'s earnings.', 'supermall-core' ), $refund->get_id(), $line, $why ) );
		}
		$refund->update_meta_data( RefundRules::COPIES_META, array() === $copies ? 'none' : implode( ',', $copies ) );
		$refund->save();
	}

	/**
	 * Deletes the copies of a deleted main-order refund.
	 *
	 * @param mixed $refund_id Deleted refund.
	 * @param mixed $order_id  Order it belonged to.
	 */
	public static function delete_copies( $refund_id, $order_id ): void {
		$main = wc_get_order( (int) $order_id );
		if ( ! $main instanceof \WC_Order ) {
			return;
		}
		foreach ( self::parts( $main ) as $part ) {
			foreach ( $part->get_refunds() as $copy ) {
				if ( (string) $copy->get_meta( RefundRules::COPY_OF_META ) !== (string) (int) $refund_id ) {
					continue;
				}
				$amount = (string) $copy->get_amount();
				$copy->delete( true );
				wc_delete_shop_order_transients( $part->get_id() );
				AuditLog::record( 'order', $part->get_id(), 'refund_copy_deleted', $amount, '', 'refund ' . (int) $refund_id );
				$fresh = wc_get_order( $part->get_id() );
				if ( $fresh instanceof \WC_Order && 'refunded' === $fresh->get_status() ) {
					/* translators: %d: refund ID */
					$main->add_order_note( sprintf( __( 'Refund #%d was deleted; a supplier part is still marked Refunded. Set its status by hand.', 'supermall-core' ), (int) $refund_id ) );
				}
			}
		}
	}
}
