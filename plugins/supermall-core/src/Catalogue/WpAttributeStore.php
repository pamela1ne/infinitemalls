<?php
/**
 * WooCommerce-backed attribute storage.
 *
 * APIs verified against WooCommerce 11.3.1 (includes/wc-attribute-functions.php: wc_create_attribute,
 * wc_attribute_taxonomy_id_by_name, wc_attribute_taxonomy_name; includes/class-wc-brands.php: product_brand).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Catalogue;

/**
 * Creates attributes with wc_create_attribute() and terms with wp_insert_term().
 */
final class WpAttributeStore implements AttributeStore {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $slug Attribute slug.
	 */
	public function has_attribute( string $slug ): bool {
		return wc_attribute_taxonomy_id_by_name( $slug ) > 0;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name Label.
	 * @param string $slug Slug without "pa_".
	 * @throws \RuntimeException When WooCommerce refuses.
	 */
	public function create_attribute( string $name, string $slug ): void {
		$id = wc_create_attribute(
			array(
				'name'         => $name,
				'slug'         => $slug,
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			)
		);
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( "Attribute {$slug}: " . $id->get_error_message() ) );
		}
		// WooCommerce registers attribute taxonomies early on 'init'; register this new one for the current request
		// so its terms can be created now. Later requests use WooCommerce's own registration.
		$taxonomy = wc_attribute_taxonomy_name( $slug );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy(
				$taxonomy,
				array( 'product' ),
				array(
					'hierarchical' => false,
					'public'       => false,
					'rewrite'      => false,
				)
			);
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Term slug.
	 */
	public function has_term( string $taxonomy, string $slug ): bool {
		return false !== get_term_by( 'slug', $slug, $taxonomy );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @param string $slug     Slug.
	 * @param int    $order    Display order.
	 * @throws \RuntimeException When WordPress refuses.
	 */
	public function create_term( string $taxonomy, string $name, string $slug, int $order ): void {
		$result = wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( esc_html( "Term {$taxonomy}/{$slug}: " . $result->get_error_message() ) );
		}
		update_term_meta( (int) $result['term_id'], 'order', (string) $order );
	}
}
