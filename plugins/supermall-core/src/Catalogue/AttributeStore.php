<?php
/**
 * Storage for global product attributes, their terms and brands.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Catalogue;

/**
 * Lets attribute migrations run against WooCommerce or an in-memory store in tests.
 */
interface AttributeStore {

	/**
	 * Whether a global attribute with this slug (without "pa_") exists.
	 *
	 * @param string $slug Attribute slug.
	 */
	public function has_attribute( string $slug ): bool;

	/**
	 * Creates a global attribute (select type, ordered by menu order, with archives off).
	 *
	 * @param string $name Label.
	 * @param string $slug Slug without "pa_".
	 * @throws \RuntimeException When WooCommerce refuses.
	 */
	public function create_attribute( string $name, string $slug ): void;

	/**
	 * Whether a term exists in a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy, e.g. "pa_bird-stage" or "product_brand".
	 * @param string $slug     Term slug.
	 */
	public function has_term( string $taxonomy, string $slug ): bool;

	/**
	 * Creates a term with a display order.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @param string $slug     Slug.
	 * @param int    $order    Display order.
	 * @throws \RuntimeException When WordPress refuses.
	 */
	public function create_term( string $taxonomy, string $name, string $slug, int $order ): void;

	/**
	 * How an attribute's values are sorted ("menu_order", "name", "name_num" or "id"), or null if missing.
	 *
	 * @param string $slug Attribute slug without "pa_".
	 */
	public function attribute_order( string $slug ): ?string;

	/**
	 * Changes how an attribute's values are sorted, keeping its other settings.
	 *
	 * @param string $slug     Attribute slug without "pa_".
	 * @param string $order_by "menu_order", "name", "name_num" or "id".
	 * @throws \RuntimeException When WooCommerce refuses.
	 */
	public function set_attribute_order( string $slug, string $order_by ): void;
}
