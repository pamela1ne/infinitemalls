<?php
/**
 * WooCommerce's own wishlist on (owner approved 2026-12-11).
 *
 * Verified in WooCommerce 11.3.1: feature `product_wishlist` (experimental) is stored in option
 * `woocommerce_product_wishlist_enabled` (FeaturesController::change_feature_enable() only updates that option);
 * its My Account endpoint needs a rewrite flush, which WooCommerce queues through
 * `woocommerce_queue_flush_rewrite_rules` (ShopperListsController::maybe_flush_rewrite_rules()).
 * Signed-in customers only. To turn off: WooCommerce → Settings → Advanced → Features → Wishlists.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Turns on the WooCommerce wishlist and queues the rewrite flush its page needs.
 */
final class M0011ProductWishlist extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0011_product_wishlist';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'WooCommerce wishlist (experimental feature) on for signed-in customers.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function options(): array {
		return array(
			'woocommerce_product_wishlist_enabled'  => 'yes',
			'woocommerce_queue_flush_rewrite_rules' => 'yes',
		);
	}
}
