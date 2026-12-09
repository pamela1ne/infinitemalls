<?php
/**
 * WooCommerce Philippine store baseline.
 *
 * Option keys verified against WooCommerce 11.3.1 (includes/admin/settings/*).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Currency, country, units, stock, accounts and review rules for the PH launch.
 * Taxes stay off and the store address is not set (owner/accountant input needed).
 */
final class M0001WooCommerceBaseline extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0001_woocommerce_baseline';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'WooCommerce PH baseline: PHP currency, PH-only selling, kg/cm, stock, accounts, verified reviews.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function options(): array {
		return array(
			// Location & currency.
			'woocommerce_default_country'                  => 'PH',
			'woocommerce_allowed_countries'                => 'specific',
			'woocommerce_specific_allowed_countries'       => array( 'PH' ),
			'woocommerce_ship_to_countries'                => '', // Ship to all countries we sell to.
			'woocommerce_currency'                         => 'PHP',
			'woocommerce_currency_pos'                     => 'left',
			'woocommerce_price_thousand_sep'               => ',',
			'woocommerce_price_decimal_sep'                => '.',
			'woocommerce_price_num_decimals'               => '2',
			'woocommerce_calc_taxes'                       => 'no', // Pending accountant (VAT handling).

			// Units.
			'woocommerce_weight_unit'                      => 'kg',
			'woocommerce_dimension_unit'                   => 'cm',

			// Inventory.
			'woocommerce_manage_stock'                     => 'yes',
			'woocommerce_hold_stock_minutes'               => '60', // Unpaid orders auto-cancel after 60 min.
			'woocommerce_notify_low_stock_amount'          => '5',

			// Accounts & checkout.
			'woocommerce_enable_guest_checkout'            => 'yes',
			'woocommerce_enable_checkout_login_reminder'   => 'yes',
			'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
			'woocommerce_enable_myaccount_registration'    => 'yes',

			// Reviews: only verified buyers, with a "verified owner" label.
			'woocommerce_enable_reviews'                   => 'yes',
			'woocommerce_review_rating_verification_label' => 'yes',
			'woocommerce_review_rating_verification_required' => 'yes',
		);
	}
}
