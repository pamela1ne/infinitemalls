<?php
/**
 * Short-lived counters for rate limiting.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Search;

/**
 * Lets the rate limiter run on transients or in memory (tests).
 */
interface CounterStore {

	/**
	 * Current count for a key (0 when missing or expired).
	 *
	 * @param string $key Key.
	 */
	public function get( string $key ): int;

	/**
	 * Stores a count that expires after $ttl seconds.
	 *
	 * @param string $key   Key.
	 * @param int    $count Count.
	 * @param int    $ttl   Lifetime in seconds.
	 */
	public function set( string $key, int $count, int $ttl ): void;
}
