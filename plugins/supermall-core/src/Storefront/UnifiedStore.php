<?php
/**
 * Keeps supplier identity off customer-facing screens.
 *
 * Hooks verified against Dokan Lite 5.3.8 (includes/wc-template.php, includes/wc-functions.php).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Removes Dokan's supplier name/link output from product tabs, cart lines and order item lines.
 * Admin screens and supplier dashboards are not affected.
 */
final class UnifiedStore {

	/**
	 * Product tab keys Dokan adds that name or link to a supplier.
	 */
	public const SUPPLIER_TABS = array( 'seller', 'more_seller_product' );

	/**
	 * Dokan callbacks that print the supplier, as hook => [callback, priority].
	 *
	 * @var array<int, array{0: string, 1: string, 2: int}>
	 */
	public const SUPPLIER_CALLBACKS = array(
		array( 'woocommerce_get_item_data', 'dokan_product_seller_info', 10 ),
		array( 'woocommerce_order_item_meta_start', 'dokan_attach_vendor_name', 10 ),
	);

	/**
	 * Hooks registration. Dokan registers its callbacks when its files load, before 'init'.
	 */
	public function register(): void {
		add_filter( 'woocommerce_product_tabs', array( self::class, 'filter_tabs' ), 99 );
		add_action( 'init', array( self::class, 'remove_supplier_callbacks' ), 1 );
	}

	/**
	 * Removes supplier tabs whatever Dokan's settings say.
	 *
	 * @param mixed $tabs Product tabs.
	 * @return mixed
	 */
	public static function filter_tabs( $tabs ) {
		if ( ! is_array( $tabs ) ) {
			return $tabs;
		}
		foreach ( self::SUPPLIER_TABS as $key ) {
			unset( $tabs[ $key ] );
		}
		return $tabs;
	}

	/**
	 * Unhooks Dokan's cart "Vendor" line and order-item "Vendor:" link.
	 */
	public static function remove_supplier_callbacks(): void {
		foreach ( self::SUPPLIER_CALLBACKS as list( $hook, $callback, $priority ) ) {
			remove_filter( $hook, $callback, $priority );
		}
	}
}
