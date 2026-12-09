<?php
/**
 * Hides supplier identity on the storefront (unified-store model).
 *
 * Keys verified against Dokan Lite 5.3.8:
 * - dokan_general.enabled_more_products_tab (includes/wc-functions.php, dokan_set_more_from_seller_tab; default 'on');
 * - dokan_general.show_vendor_info (includes/wc-template.php, dokan_seller_product_tab, and
 *   includes/Product/VendorStoreInfo.php; default 'off').
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Turns off the "More Products" (from this supplier) and "Vendor Info" product tabs.
 * Storefront\UnifiedStore also removes them in code, so a later settings change cannot re-expose them.
 */
final class M0004DokanHideSuppliersOnStorefront extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0004_dokan_hide_suppliers_on_storefront';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Dokan: "More Products" and "Vendor Info" product tabs off (suppliers stay private).';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function option_keys(): array {
		return array(
			'dokan_general' => array(
				'enabled_more_products_tab' => 'off',
				'show_vendor_info'          => 'off',
			),
		);
	}
}
