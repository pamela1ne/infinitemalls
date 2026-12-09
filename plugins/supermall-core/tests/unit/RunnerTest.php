<?php
declare( strict_types=1 );

namespace Supermall\Tests\unit;

use PHPUnit\Framework\TestCase;
use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;
use Supermall\Core\Migrations\Runner;
use Supermall\Migrations\M0001WooCommerceBaseline;
use Supermall\Migrations\M0002DokanBaseline;

final class RunnerTest extends TestCase {

	private function migration( string $id, ?\Throwable $fail = null ): Migration {
		return new class( $id, $fail ) implements Migration {
			public int $runs = 0;
			public function __construct( private string $mid, private ?\Throwable $fail ) {}
			public function id(): string {
				return $this->mid; }
			public function description(): string {
				return 'test ' . $this->mid; }
			public function up( OptionStore $store ): array {
				++$this->runs;
				if ( $this->fail ) {
					throw $this->fail; }
				$store->set( 'touched_' . $this->mid, true );
				return array();
			}
		};
	}

	public function test_runs_pending_once_in_order(): void {
		$store = new InMemoryStore();
		$a     = $this->migration( 'a' );
		$b     = $this->migration( 'b' );
		$r     = new Runner( array( $a, $b ), $store, fn() => 1000 );

		$this->assertSame( array( 'a', 'b' ), $r->pending_ids() );
		$this->assertSame( array( 'a', 'b' ), $r->run()['applied'] );
		$this->assertFalse( $r->has_pending() );
		$this->assertSame( array(), $r->run()['applied'] );
		$this->assertSame( 1, $a->runs );
		$this->assertSame( 1000, $r->applied()['a']['applied_at'] );
		$this->assertArrayNotHasKey( Runner::LOCK_OPTION, $store->data, 'lock released' );
	}

	public function test_failure_stops_and_keeps_earlier_results(): void {
		$store = new InMemoryStore();
		$a     = $this->migration( 'a' );
		$b     = $this->migration( 'b', new \RuntimeException( 'boom' ) );
		$c     = $this->migration( 'c' );
		$res   = ( new Runner( array( $a, $b, $c ), $store ) )->run();

		$this->assertSame( array( 'a' ), $res['applied'] );
		$this->assertSame( 'b', $res['failed'] );
		$this->assertSame( 'boom', $res['error'] );
		$this->assertSame( 0, $c->runs );
		$this->assertArrayNotHasKey( Runner::LOCK_OPTION, $store->data, 'lock released after failure' );
		// Retry after the fix: only b and c run.
		$this->assertSame( array( 'b', 'c' ), ( new Runner( array( $a, $this->migration( 'b' ), $c ), $store ) )->run()['applied'] );
		$this->assertSame( 1, $a->runs );
	}

	public function test_lock_blocks_concurrent_run_and_stale_lock_is_cleared(): void {
		$store                              = new InMemoryStore();
		$store->data[ Runner::LOCK_OPTION ] = 1000;
		$this->assertNull( ( new Runner( array( $this->migration( 'a' ) ), $store, fn() => 1100 ) )->run() );
		$this->assertNotNull( ( new Runner( array( $this->migration( 'a' ) ), $store, fn() => 1000 + Runner::LOCK_TTL + 1 ) )->run() );
	}

	public function test_duplicate_ids_rejected(): void {
		$this->expectException( \InvalidArgumentException::class );
		new Runner( array( $this->migration( 'a' ), $this->migration( 'a' ) ), new InMemoryStore() );
	}

	public function test_woocommerce_baseline_changes_only_differences_and_records_old_values(): void {
		$store                                  = new InMemoryStore();
		$store->data['woocommerce_currency']    = 'USD';
		$store->data['woocommerce_weight_unit'] = 'kg';
		$changes                                = ( new M0001WooCommerceBaseline() )->up( $store );
		$by_option                              = array_column( $changes, null, 'option' );

		$this->assertSame( 'PHP', $store->data['woocommerce_currency'] );
		$this->assertSame( 'USD', $by_option['woocommerce_currency']['old'] );
		$this->assertArrayNotHasKey( 'woocommerce_weight_unit', $by_option, 'unchanged value not rewritten' );
		$this->assertSame( array( 'PH' ), $store->data['woocommerce_specific_allowed_countries'] );
		$this->assertSame( 'no', $store->data['woocommerce_calc_taxes'] );
		$this->assertSame( array(), ( new M0001WooCommerceBaseline() )->up( $store ), 'idempotent' );
	}

	public function test_dokan_baseline_merges_keys_without_dropping_others(): void {
		$store                        = new InMemoryStore();
		$store->data['dokan_selling'] = array(
			'new_seller_enable_selling' => 'automatically',
			'order_status_change'       => 'on',
		);
		$changes                      = ( new M0002DokanBaseline() )->up( $store );

		$this->assertSame( 'manually', $store->data['dokan_selling']['new_seller_enable_selling'] );
		$this->assertSame( 'on', $store->data['dokan_selling']['order_status_change'], 'other keys preserved' );
		$this->assertSame( 'email', $store->data['dokan_appearance']['hide_vendor_info']['email'] );
		$this->assertCount( 2, $changes );
		$this->assertSame( array(), ( new M0002DokanBaseline() )->up( $store ), 'idempotent' );
	}
}
