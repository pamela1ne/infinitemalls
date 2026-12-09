<?php
/**
 * In-memory TermStore for unit tests.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use Supermall\Catalogue\TermStore;

/**
 * Fake product category store.
 */
final class InMemoryTermStore implements TermStore {

	/**
	 * Terms by slug.
	 *
	 * @var array<string, array{id: int, name: string, parent: int, order: ?int}>
	 */
	public array $terms = array();

	/**
	 * Slug that fails on create (simulates a WordPress error).
	 *
	 * @var string|null
	 */
	public ?string $fail_on = null;

	/**
	 * Next ID.
	 *
	 * @var int
	 */
	private int $next = 100;

	/**
	 * {@inheritDoc}
	 */
	public function find( string $slug ): ?int {
		return isset( $this->terms[ $slug ] ) ? $this->terms[ $slug ]['id'] : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function create( string $name, string $slug, int $parent_id ): int {
		if ( $slug === $this->fail_on ) {
			throw new \RuntimeException( 'simulated failure' );
		}
		$id                   = $this->next++;
		$this->terms[ $slug ] = array(
			'id'     => $id,
			'name'   => $name,
			'parent' => $parent_id,
			'order'  => null,
		);
		return $id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function set_order( int $term_id, int $order ): void {
		foreach ( $this->terms as $slug => $term ) {
			if ( $term['id'] === $term_id ) {
				$this->terms[ $slug ]['order'] = $order;
			}
		}
	}

	/**
	 * Parent slug of a term ('' for top level).
	 *
	 * @param string $slug Slug.
	 */
	public function parent_slug( string $slug ): string {
		$parent_id = $this->terms[ $slug ]['parent'];
		foreach ( $this->terms as $other => $term ) {
			if ( $term['id'] === $parent_id ) {
				return $other;
			}
		}
		return '';
	}
}
