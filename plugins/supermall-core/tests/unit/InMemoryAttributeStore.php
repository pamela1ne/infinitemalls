<?php
/**
 * In-memory attribute store for unit tests.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use Supermall\Catalogue\AttributeStore;

/**
 * Attributes and terms in arrays.
 */
final class InMemoryAttributeStore implements AttributeStore {

	/**
	 * Attributes: slug => name.
	 *
	 * @var array<string, string>
	 */
	public array $attributes = array();

	/**
	 * Terms: taxonomy => slug => [name, order].
	 *
	 * @var array<string, array<string, array{name: string, order: int}>>
	 */
	public array $terms = array();

	/**
	 * Sort order per attribute: slug => order_by.
	 *
	 * @var array<string, string>
	 */
	public array $order = array();

	public function has_attribute( string $slug ): bool {
		return isset( $this->attributes[ $slug ] );
	}

	public function create_attribute( string $name, string $slug ): void {
		$this->attributes[ $slug ] = $name;
		$this->order[ $slug ]      = 'menu_order';
	}

	public function attribute_order( string $slug ): ?string {
		return $this->order[ $slug ] ?? null;
	}

	public function set_attribute_order( string $slug, string $order_by ): void {
		$this->order[ $slug ] = $order_by;
	}

	public function has_term( string $taxonomy, string $slug ): bool {
		return isset( $this->terms[ $taxonomy ][ $slug ] );
	}

	public function create_term( string $taxonomy, string $name, string $slug, int $order ): void {
		$this->terms[ $taxonomy ][ $slug ] = array(
			'name'  => $name,
			'order' => $order,
		);
	}
}
