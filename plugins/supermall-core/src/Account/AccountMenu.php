<?php
/**
 * My Account menu: drops entries this store does not use.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Account;

/**
 * Removes "Downloads" (the store sells no downloadable products).
 */
final class AccountMenu {

	/**
	 * Hooks into WooCommerce.
	 */
	public function register(): void {
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_items' ), 20 );
	}

	/**
	 * Filters the My Account menu.
	 *
	 * @param mixed $items Endpoint => label.
	 * @return mixed
	 */
	public static function menu_items( $items ) {
		if ( is_array( $items ) ) {
			unset( $items['downloads'] );
		}
		return $items;
	}
}
