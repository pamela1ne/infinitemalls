<?php
/**
 * Adds the Poultry & Farm Supplies department (owner decision 2026-12-09).
 *
 * Additive only: creates categories whose slug doesn't exist yet and never renames, moves
 * or deletes existing ones, so changes the owner makes in wp-admin are preserved.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

/**
 * Poultry & Farm Supplies and its subcategories only; other departments are left alone.
 */
final class M0005PoultryCategories extends CategoryTreeMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0005_poultry_farm_categories';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Adds the Poultry & Farm Supplies department (missing categories only).';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function only_departments(): ?array {
		return array( 'poultry-farm-supplies' );
	}
}
