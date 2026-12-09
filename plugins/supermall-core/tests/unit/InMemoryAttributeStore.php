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

	public function has_attribute( string $slug ): bool {
		return isset( $this->attributes[ $slug ] );
	}

	public function create_attribute( string $name, string $slug ): void {
		$this->attributes[ $slug ] = $name;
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
