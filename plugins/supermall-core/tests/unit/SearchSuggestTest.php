<?php
/**
 * Search suggestion helpers: input normalisation, cache keys, rate limiting.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\unit;

use PHPUnit\Framework\TestCase;
use Supermall\Search\CounterStore;
use Supermall\Search\RateLimiter;
use Supermall\Search\SuggestQuery;

/**
 * In-memory counters (expiry is not simulated; windows are separate keys).
 */
final class MemoryCounters implements CounterStore {

	/**
	 * Counts by key.
	 *
	 * @var array<string, int>
	 */
	public array $counts = array();

	public function get( string $key ): int {
		return $this->counts[ $key ] ?? 0;
	}

	public function set( string $key, int $count, int $ttl ): void {
		$this->counts[ $key ] = $count;
	}
}

/**
 * Tests.
 */
final class SearchSuggestTest extends TestCase {

	public function test_normalize_cleans_and_bounds_input(): void {
		$this->assertSame( 'integra 2000', SuggestQuery::normalize( "  integra \n\t 2000 " ) );
		$this->assertSame( 'alert(1) xx', SuggestQuery::normalize( '<script>alert(1)</script>xx' ) );
		$this->assertNull( SuggestQuery::normalize( 'a' ) );
		$this->assertNull( SuggestQuery::normalize( '   ' ) );
		$this->assertNull( SuggestQuery::normalize( array( 'x' ) ) );
		$this->assertSame( 64, mb_strlen( (string) SuggestQuery::normalize( str_repeat( 'ñ', 200 ) ) ) );
	}

	public function test_cache_key_ignores_case_and_changes_with_version(): void {
		$this->assertSame( SuggestQuery::cache_key( 'Integra', 3 ), SuggestQuery::cache_key( 'integra', 3 ) );
		$this->assertNotSame( SuggestQuery::cache_key( 'integra', 3 ), SuggestQuery::cache_key( 'integra', 4 ) );
		$this->assertLessThanOrEqual( 172, strlen( SuggestQuery::cache_key( str_repeat( 'x', 64 ), PHP_INT_MAX ) ) );
	}

	public function test_rate_limiter_blocks_after_limit_per_client_and_window(): void {
		$counters = new MemoryCounters();
		$limiter  = new RateLimiter( $counters, 3, 60 );
		$now      = 1_800_000_000;

		$this->assertTrue( $limiter->allow( 'client-a', $now ) );
		$this->assertTrue( $limiter->allow( 'client-a', $now ) );
		$this->assertTrue( $limiter->allow( 'client-a', $now ) );
		$this->assertFalse( $limiter->allow( 'client-a', $now ), '4th request in the window is refused' );
		$this->assertTrue( $limiter->allow( 'client-b', $now ), 'other clients are not affected' );
		$this->assertTrue( $limiter->allow( 'client-a', $now + 60 ), 'next window starts fresh' );
	}
}
