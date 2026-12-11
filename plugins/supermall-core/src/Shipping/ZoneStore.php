<?php
/**
 * Shipping zone storage, so the regions migration can be tested without WooCommerce.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Shipping;

/**
 * Minimal access to WooCommerce shipping zones.
 */
interface ZoneStore {

	/**
	 * Names of the zones that exist.
	 *
	 * @return array<int, string>
	 */
	public function zone_names(): array;

	/**
	 * Creates a zone for Philippine provinces.
	 *
	 * @param string             $name      Zone name.
	 * @param int                $order     Zone order (lower matches first).
	 * @param array<int, string> $provinces Province codes (WooCommerce 'PH' states).
	 * @return int Zone ID.
	 */
	public function create_zone( string $name, int $order, array $provinces ): int;

	/**
	 * Adds a shipping method to a zone.
	 *
	 * @param int                   $zone_id  Zone ID.
	 * @param string                $type     Method type, e.g. "flat_rate", "free_shipping".
	 * @param array<string, string> $settings Method settings (title, cost, min_amount…).
	 * @param bool                  $enabled  Switched on.
	 */
	public function add_method( int $zone_id, string $type, array $settings, bool $enabled ): void;
}
