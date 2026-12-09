<?php
/**
 * Fixed-window rate limiter keyed by a hashed client identifier.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Search;

/**
 * Allows up to $limit requests per client per $window seconds. Best effort (not atomic): good enough to stop
 * one client from flooding the endpoint, not a security boundary on its own.
 */
final class RateLimiter {

	/**
	 * Counter storage.
	 *
	 * @var CounterStore
	 */
	private CounterStore $store;

	/**
	 * Requests allowed per window.
	 *
	 * @var int
	 */
	private int $limit;

	/**
	 * Window length in seconds.
	 *
	 * @var int
	 */
	private int $window;

	/**
	 * Constructor.
	 *
	 * @param CounterStore $store  Counter storage.
	 * @param int          $limit  Requests allowed per window.
	 * @param int          $window Window length in seconds.
	 */
	public function __construct( CounterStore $store, int $limit = 60, int $window = 60 ) {
		$this->store  = $store;
		$this->limit  = $limit;
		$this->window = $window;
	}

	/**
	 * Counts one request and says whether it is allowed.
	 *
	 * @param string $client_hash Hashed client identifier (never a raw IP address).
	 * @param int    $now         Current Unix time.
	 */
	public function allow( string $client_hash, int $now ): bool {
		$key   = 'sm_rl_' . substr( $client_hash, 0, 32 ) . '_' . intdiv( $now, $this->window );
		$count = $this->store->get( $key );
		if ( $count >= $this->limit ) {
			return false;
		}
		$this->store->set( $key, $count + 1, $this->window );
		return true;
	}
}
