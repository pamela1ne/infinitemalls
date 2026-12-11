<?php
/**
 * Dokan: no "I am a customer / I am a vendor" choice on the shop's registration form.
 *
 * Setting verified in Dokan Lite 5.3.8 (templates/global/seller-registration-form.php and
 * includes/Registration.php::get_allowed_registration_roles: with "off" the form only accepts "customer").
 * Storefront\UnifiedStore also limits registration to customers in code.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Turns off "Show vendor registration on My Account".
 */
final class M0008DokanCustomerOnlyRegistration extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0008_dokan_customer_only_registration';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Dokan: registration form signs up customers only (no "I am a vendor" choice).';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function option_keys(): array {
		return array(
			'dokan_appearance' => array(
				'show_register_as_vendor' => 'off',
			),
		);
	}
}
