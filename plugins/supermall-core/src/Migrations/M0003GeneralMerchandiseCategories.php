<?php
/**
 * Creates the launch category tree (general merchandise).
 *
 * Additive only: creates categories whose slug doesn't exist yet and never renames, moves
 * or deletes existing ones, so changes the owner makes in wp-admin are preserved.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

/**
 * All departments with their subcategories, in display order.
 */
final class M0003GeneralMerchandiseCategories extends CategoryTreeMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0003_general_merchandise_categories';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Creates the general-merchandise category tree (missing categories only).';
	}
}
