<?php
/**
 * Minimal product-category storage used by catalogue migrations (testable without WordPress).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Catalogue;

/**
 * Reads and creates product categories.
 */
interface TermStore {

	/**
	 * Term ID for a slug, or null when it doesn't exist.
	 *
	 * @param string $slug Term slug.
	 */
	public function find( string $slug ): ?int;

	/**
	 * Creates a term and returns its ID.
	 *
	 * @param string $name   Display name.
	 * @param string $slug   Slug.
	 * @param int    $parent_id Parent term ID (0 for top level).
	 * @throws \RuntimeException When the term can't be created.
	 */
	public function create( string $name, string $slug, int $parent_id ): int;

	/**
	 * Sets the display order (WooCommerce "order" term meta).
	 *
	 * @param int $term_id Term ID.
	 * @param int $order   Position.
	 */
	public function set_order( int $term_id, int $order ): void;
}
