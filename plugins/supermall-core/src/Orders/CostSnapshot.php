<?php
/**
 * Records the supplier's approved unit cost on each order line when the order is placed (Phase 6 step 4).
 *
 * The supplier is paid cost × quantity (D2). A cost approved later must not change what an earlier order pays, so
 * the cost is copied onto the order line at checkout (classic and block checkout both create lines through
 * WC_Checkout::create_order_line_items). Dokan copies line meta to the supplier sub-orders it creates. Hidden meta
 * (leading underscore): customers never see it. A line whose product has no approved cost gets none; it is shown
 * as "not recorded" for the admin to settle.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

use Supermall\Suppliers\OrderRules;
use Supermall\Suppliers\ProductRules;

/**
 * Copies the approved cost onto order lines.
 */
final class CostSnapshot {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'record' ), 10, 4 );
	}

	/**
	 * Copies the approved cost of the variation (or the product) onto the line.
	 *
	 * @param mixed $item          Order line.
	 * @param mixed $cart_item_key Cart item key.
	 * @param mixed $values        Cart item.
	 * @param mixed $order         Order.
	 */
	public static function record( $item, $cart_item_key, $values, $order ): void {
		unset( $cart_item_key, $values, $order );
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}
		$cost = self::approved_cost( (int) $item->get_variation_id(), (int) $item->get_product_id() );
		if ( '' !== $cost ) {
			$item->add_meta_data( OrderRules::UNIT_COST_META, $cost, true );
		}
	}

	/**
	 * Approved cost: the size's own cost, else none (a size without a cost is not given its product's cost, which
	 * may belong to a different size), or the product's cost for a product without sizes.
	 *
	 * @param int $variation_id Variation ID (0 if none).
	 * @param int $product_id   Product ID.
	 */
	public static function approved_cost( int $variation_id, int $product_id ): string {
		$id = $variation_id > 0 ? $variation_id : $product_id;
		return $id > 0 ? (string) get_post_meta( $id, ProductRules::COST_META, true ) : '';
	}
}
