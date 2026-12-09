<?php
/**
 * Product category tree for navigation (cached).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Reads the two-level product category tree used by menus and tiles.
 */
final class Categories {

	private const CACHE_GROUP = 'supermall';

	/**
	 * Top-level categories with their direct children.
	 * Cached until any term changes (core bumps the "terms" last-changed key).
	 *
	 * @return array<int, array{id: int, slug: string, name: string, url: string, count: int, thumbnail_id: int, children: array<int, array{id: int, name: string, url: string}>}>
	 */
	public static function tree(): array {
		$key    = 'cat_tree:' . wp_cache_get_last_changed( 'terms' );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$exclude = array( (int) get_option( 'default_product_cat', 0 ) ); // "Uncategorized".
		$terms   = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'exclude'    => array_filter( $exclude ),
				'orderby'    => 'menu_order',
				'number'     => 200,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}

		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}

		$tree = array();
		foreach ( $by_parent[0] ?? array() as $top ) {
			$link     = get_term_link( $top );
			$children = array();
			foreach ( $by_parent[ (int) $top->term_id ] ?? array() as $child ) {
				$child_link = get_term_link( $child );
				$children[] = array(
					'id'   => (int) $child->term_id,
					'name' => $child->name,
					'url'  => is_string( $child_link ) ? $child_link : '',
				);
			}
			$tree[] = array(
				'id'           => (int) $top->term_id,
				'slug'         => (string) $top->slug,
				'name'         => $top->name,
				'url'          => is_string( $link ) ? $link : '',
				'count'        => (int) $top->count,
				'thumbnail_id' => (int) get_term_meta( $top->term_id, 'thumbnail_id', true ),
				'children'     => $children,
			);
		}

		wp_cache_set( $key, $tree, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $tree;
	}
}
