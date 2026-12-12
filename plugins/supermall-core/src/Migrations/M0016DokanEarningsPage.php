<?php
/**
 * Migration 0016: asks Dokan to rebuild its dashboard addresses once, so /dashboard/earnings/ (Phase 6 step 5) opens.
 *
 * Dokan Lite 5.3.8 adds a dashboard address for each name in `dokan_query_var_filter`, but WordPress only knows a
 * new address after its rewrite rules are rebuilt. Dokan's own flag `dokan_rewrite_rules_needs_flashing` = "yes"
 * makes Dokan rebuild them on the next page view and set the flag back to "no" (Rewrites::maybe_flash_rewrite_rules).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Sets Dokan's rewrite-rebuild flag.
 */
final class M0016DokanEarningsPage extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0016_dokan_earnings_page';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Dokan dashboard addresses rebuilt once so the supplier Earnings page opens.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function options(): array {
		return array(
			'dokan_rewrite_rules_needs_flashing' => 'yes',
		);
	}
}
