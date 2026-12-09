<?php
/**
 * Global product attributes for poultry supplies, plus the first brand.
 *
 * Additive only: creates missing attributes/terms and never renames or deletes, so wp-admin edits are kept.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Catalogue\AttributeStore;
use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Bird Stage and Feed Form (fixed lists, used as shop filters) and Bag Size (values added with products,
 * used for variations such as 1 kg / 25 kg). Brand "B-MEG" in WooCommerce's built-in Brands.
 */
final class M0006PoultryAttributes implements Migration {

	/**
	 * Attributes: slug => [name, terms (slug => name, in display order)].
	 */
	public const ATTRIBUTES = array(
		'bird-stage' => array(
			'name'  => 'Bird Stage',
			'terms' => array(
				'chick'        => 'Chick (starter)',
				'grower'       => 'Grower',
				'stag'         => 'Stag (developing)',
				'conditioning' => 'Conditioning',
				'adult'        => 'Adult / Breeder',
			),
		),
		'feed-form'  => array(
			'name'  => 'Feed Form',
			'terms' => array(
				'mash'    => 'Mash',
				'crumble' => 'Crumble',
				'pellet'  => 'Pellet',
			),
		),
		'bag-size'   => array(
			'name'  => 'Bag Size',
			'terms' => array(),
		),
	);

	/**
	 * Brands to create: slug => name.
	 */
	public const BRANDS = array(
		'b-meg' => 'B-MEG',
	);

	/**
	 * Attribute storage.
	 *
	 * @var AttributeStore
	 */
	private AttributeStore $store;

	/**
	 * Constructor.
	 *
	 * @param AttributeStore $store Attribute storage.
	 */
	public function __construct( AttributeStore $store ) {
		$this->store = $store;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0006_poultry_attributes';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Adds attributes Bird Stage, Feed Form, Bag Size and brand B-MEG (missing ones only).';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param OptionStore $options Unused.
	 */
	public function up( OptionStore $options ): array {
		unset( $options );
		$changes = array();
		foreach ( self::ATTRIBUTES as $slug => $attribute ) {
			if ( ! $this->store->has_attribute( $slug ) ) {
				$this->store->create_attribute( $attribute['name'], $slug );
				$changes[] = $this->change( 'attribute', $slug, $attribute['name'] );
			}
			$order = 0;
			foreach ( $attribute['terms'] as $term_slug => $term_name ) {
				$this->ensure_term( 'pa_' . $slug, $term_slug, $term_name, $order++, $changes );
			}
		}
		$order = 0;
		foreach ( self::BRANDS as $slug => $name ) {
			$this->ensure_term( 'product_brand', $slug, $name, $order++, $changes );
		}
		return $changes;
	}

	/**
	 * Creates a term if missing and records it.
	 *
	 * @param string                                                                  $taxonomy Taxonomy.
	 * @param string                                                                  $slug     Slug.
	 * @param string                                                                  $name     Name.
	 * @param int                                                                     $order    Display order.
	 * @param array<int, array{option: string, key: ?string, old: mixed, new: mixed}> $changes  Change log (by reference).
	 */
	private function ensure_term( string $taxonomy, string $slug, string $name, int $order, array &$changes ): void {
		if ( $this->store->has_term( $taxonomy, $slug ) ) {
			return;
		}
		$this->store->create_term( $taxonomy, $name, $slug, $order );
		$changes[] = $this->change( $taxonomy, $slug, $name );
	}

	/**
	 * Change-log entry.
	 *
	 * @param string $what Option/taxonomy label.
	 * @param string $key  Slug.
	 * @param string $name New name.
	 * @return array{option: string, key: ?string, old: mixed, new: mixed}
	 */
	private function change( string $what, string $key, string $name ): array {
		return array(
			'option' => $what,
			'key'    => $key,
			'old'    => null,
			'new'    => $name,
		);
	}
}
