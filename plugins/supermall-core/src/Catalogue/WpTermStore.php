<?php
/**
 * WordPress implementation of TermStore for the product_cat taxonomy.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Catalogue;

/**
 * Product categories via core term APIs.
 */
final class WpTermStore implements TermStore {

	private const TAXONOMY = 'product_cat';

	/**
	 * Term ID for a slug, or null when it doesn't exist.
	 *
	 * @param string $slug Term slug.
	 */
	public function find( string $slug ): ?int {
		$term = get_term_by( 'slug', $slug, self::TAXONOMY );
		return $term instanceof \WP_Term ? (int) $term->term_id : null;
	}

	/**
	 * Creates a term and returns its ID.
	 *
	 * @param string $name      Display name.
	 * @param string $slug      Slug.
	 * @param int    $parent_id Parent term ID (0 for top level).
	 * @throws \RuntimeException When WordPress refuses the term.
	 */
	public function create( string $name, string $slug, int $parent_id ): int {
		$result = wp_insert_term(
			$name,
			self::TAXONOMY,
			array(
				'slug'   => $slug,
				'parent' => $parent_id,
			)
		);
		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( esc_html( sprintf( 'Could not create category "%s": %s', $slug, $result->get_error_message() ) ) );
		}
		return (int) $result['term_id'];
	}

	/**
	 * Sets the display order (WooCommerce "order" term meta).
	 *
	 * @param int $term_id Term ID.
	 * @param int $order   Position.
	 */
	public function set_order( int $term_id, int $order ): void {
		update_term_meta( $term_id, 'order', (string) $order );
	}
}
