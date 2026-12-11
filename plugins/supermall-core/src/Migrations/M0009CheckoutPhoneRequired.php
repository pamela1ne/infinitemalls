<?php
/**
 * Checkout: the phone number is required (couriers call or text the customer).
 *
 * Option verified in WooCommerce 11.3.1: `woocommerce_checkout_phone_field` (hidden | optional | required), read by
 * CartCheckoutUtils::get_phone_field_visibility() for the checkout block and the classic address forms.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Makes the checkout phone field required.
 */
final class M0009CheckoutPhoneRequired extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0009_checkout_phone_required';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Checkout: phone number required (validated as a Philippine mobile number by Checkout\PhAddress).';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function options(): array {
		return array(
			'woocommerce_checkout_phone_field' => 'required',
		);
	}
}
