<?php
/**
 * Migration contract.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core\Migrations;

/**
 * A versioned, idempotent change to site settings or schema.
 */
interface Migration {

	/**
	 * Stable unique ID, e.g. "0001_woocommerce_baseline". Never change once deployed.
	 */
	public function id(): string;

	/**
	 * One-line human description for the status page and logs.
	 */
	public function description(): string;

	/**
	 * Applies the migration. Must be safe to run more than once.
	 *
	 * @param OptionStore $store Option storage.
	 * @return array<int, array{option: string, key: ?string, old: mixed, new: mixed}> Changes made.
	 */
	public function up( OptionStore $store ): array;
}
