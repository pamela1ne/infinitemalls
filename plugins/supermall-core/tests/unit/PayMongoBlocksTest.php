<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Payments\PayMongoBlocks;

/**
 * PayMongo block registration guards (WooCommerce not loaded in unit tests).
 */
final class PayMongoBlocksTest extends TestCase {

	public function test_no_registration_without_the_paymongo_gateway(): void {
		$registry = new class() {
			/** @var array<int, object> */
			public array $registered = array();
			public function register( object $integration ): void {
				$this->registered[] = $integration;
			}
		};
		PayMongoBlocks::register_method( $registry );
		$this->assertSame( array(), $registry->registered );
		PayMongoBlocks::register_method( 'not a registry' );
		$this->assertNull( PayMongoBlocks::gateway() );
	}
}
