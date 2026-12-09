<?php
/**
 * Transient-backed counters (uses the object cache when the host has one).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Search;

/**
 * Counters stored as transients.
 */
final class TransientCounterStore implements CounterStore {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Key.
	 */
	public function get( string $key ): int {
		return (int) get_transient( $key );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key   Key.
	 * @param int    $count Count.
	 * @param int    $ttl   Lifetime in seconds.
	 */
	public function set( string $key, int $count, int $ttl ): void {
		set_transient( $key, $count, $ttl );
	}
}
