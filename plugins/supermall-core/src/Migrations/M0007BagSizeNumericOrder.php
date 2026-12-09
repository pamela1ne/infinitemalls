<?php
/**
 * Sort bag sizes by number (1 kg, 5 kg, 25 kg, 50 kg) instead of alphabetically (1 kg, 25 kg, 5 kg, 50 kg).
 *
 * Found by the local import test, 2026-12-09: imported bag sizes have no manual order, so WooCommerce fell back to
 * alphabetical order on product pages. "name_num" is WooCommerce's built-in numeric name sort.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Catalogue\AttributeStore;
use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Changes Bag Size's sort order only if it is still the default set by migration 0006.
 */
final class M0007BagSizeNumericOrder implements Migration {

	/**
	 * Constructor.
	 *
	 * @param AttributeStore $store Attribute storage.
	 */
	public function __construct( private readonly AttributeStore $store ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0007_bag_size_numeric_order';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Sorts Bag Size values by number (1 kg, 5 kg, 25 kg) if still on the default order.';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param OptionStore $options Unused.
	 */
	public function up( OptionStore $options ): array {
		unset( $options );
		$old = $this->store->attribute_order( 'bag-size' );
		// Missing attribute, already numeric, or changed by hand in wp-admin: leave it.
		if ( 'menu_order' !== $old ) {
			return array();
		}
		$this->store->set_attribute_order( 'bag-size', 'name_num' );
		return array(
			array(
				'option' => 'woocommerce_attribute_taxonomies',
				'key'    => 'bag-size.attribute_orderby',
				'old'    => $old,
				'new'    => 'name_num',
			),
		);
	}
}
