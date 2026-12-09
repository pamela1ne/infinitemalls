<?php
/**
 * Dokan baseline for a private-supplier model.
 *
 * Keys verified against Dokan Lite 5.3.8 (includes/Admin/Settings.php,
 * includes/Utilities/AdminSettings.php, includes/functions.php).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * New suppliers need manual approval to sell; supplier contact details are hidden.
 * (New supplier products already default to "pending review" in Dokan Lite 5.3.8
 * unless the supplier is marked trusted.)
 */
final class M0002DokanBaseline extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0002_dokan_baseline';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Dokan baseline: manual supplier selling approval, supplier contact info hidden.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function option_keys(): array {
		return array(
			'dokan_selling'    => array(
				'new_seller_enable_selling' => 'manually',
			),
			'dokan_appearance' => array(
				'hide_vendor_info' => array(
					'email'   => 'email',
					'phone'   => 'phone',
					'address' => 'address',
				),
			),
		);
	}
}
