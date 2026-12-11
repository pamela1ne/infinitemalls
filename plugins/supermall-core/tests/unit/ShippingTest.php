<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Migrations\M0013ShippingRegions;
use Supermall\Payments\CodLimit;
use Supermall\Shipping\DeliveryRates;
use Supermall\Shipping\Regions;
use Supermall\Shipping\ZoneStore;
use Supermall\Tests\unit\InMemoryStore;

/**
 * Delivery regions, rates and the Cash on Delivery limit.
 */
final class ShippingTest extends TestCase {

	/** WooCommerce 11.3.1 i18n/states.php 'PH' keys. */
	private const WC_PH_CODES = 'ABR AGN AGS AKL ALB ANT APA AUR BAS BAN BTN BTG BEN BIL BOH BUK BUL CAG CAN CAS CAM CAP CAT CAV CEB COM NCO DAV DAS DAC DAO DIN EAS GUI IFU ILN ILS ILI ISA KAL LUN LAG LAN LAS LEY MAG MAD MAS MSC MSR MOU NEC NER NSA NUE NUV MDC MDR PLW PAM PAN QUE QUI RIZ ROM WSA SAR SIQ SOR SCO SLE SUK SLU SUN SUR TAR TAW ZMB ZAN ZAS ZSI 00';

	public function test_every_province_in_exactly_one_region(): void {
		$all = array_merge( ...array_values( Regions::REGIONS ) );
		$this->assertCount( 82, $all );
		$this->assertSame( array(), array_diff_assoc( $all, array_unique( $all ) ), 'duplicates' );
		$expected = explode( ' ', self::WC_PH_CODES );
		sort( $expected );
		sort( $all );
		$this->assertSame( $expected, $all );
		$this->assertSame( array( '00' ), Regions::REGIONS['NCR (Metro Manila)'] );
		$this->assertContains( 'CEB', Regions::REGIONS['Visayas'] );
		$this->assertContains( 'DAS', Regions::REGIONS['Mindanao'] );
		$this->assertContains( 'PLW', Regions::REGIONS['Luzon'] );
	}

	public function test_migration_creates_zones_with_free_on_and_paid_off_and_skips_existing(): void {
		$zones = new class() implements ZoneStore {
			/** @var array<int, array{name: string, order: int, provinces: array<int, string>}> */
			public array $zones = array();
			/** @var array<int, array{zone: int, type: string, settings: array<string, string>, enabled: bool}> */
			public array $methods = array();
			public function zone_names(): array {
				return array_column( $this->zones, 'name' );
			}
			public function create_zone( string $name, int $order, array $provinces ): int {
				$this->zones[] = compact( 'name', 'order', 'provinces' );
				return count( $this->zones );
			}
			public function add_method( int $zone_id, string $type, array $settings, bool $enabled ): void {
				$this->methods[] = array( 'zone' => $zone_id, 'type' => $type, 'settings' => $settings, 'enabled' => $enabled );
			}
		};
		$zones->zones[] = array( 'name' => 'Luzon', 'order' => 9, 'provinces' => array() );
		$changes        = ( new M0013ShippingRegions( $zones ) )->up( new InMemoryStore() );

		$this->assertCount( 3, $changes );
		$this->assertSame( array( 'Luzon', 'NCR (Metro Manila)', 'Visayas', 'Mindanao' ), $zones->zone_names() );
		$this->assertCount( 6, $zones->methods );
		foreach ( $zones->methods as $m ) {
			if ( 'free_shipping' === $m['type'] ) {
				$this->assertTrue( $m['enabled'] );
				$this->assertSame( '1500', $m['settings']['min_amount'] );
				$this->assertSame( 'min_amount', $m['settings']['requires'] );
				$this->assertSame( 'no', $m['settings']['ignore_discounts'] );
			} else {
				$this->assertSame( 'flat_rate', $m['type'] );
				$this->assertFalse( $m['enabled'], 'paid rate must start switched off' );
				$this->assertSame( '', $m['settings']['cost'] );
			}
		}
		// Second run: nothing new.
		$this->assertSame( array(), ( new M0013ShippingRegions( $zones ) )->up( new InMemoryStore() ) );
	}

	public function test_only_free_rates_kept_when_free_offered(): void {
		$this->assertSame( array( 'free_shipping:2' ), DeliveryRates::rates_to_keep( array( 'flat_rate:1' => 'flat_rate', 'free_shipping:2' => 'free_shipping' ) ) );
		$this->assertSame( array( 'flat_rate:1' ), DeliveryRates::rates_to_keep( array( 'flat_rate:1' => 'flat_rate' ) ) );
		$this->assertSame( array(), DeliveryRates::rates_to_keep( array() ) );
	}

	public function test_cod_allowed_up_to_and_including_limit(): void {
		$this->assertTrue( CodLimit::allowed( 4999.99, 5000.0 ) );
		$this->assertTrue( CodLimit::allowed( 5000.0, 5000.0 ) );
		$this->assertTrue( CodLimit::allowed( 5000.004, 5000.0 ) );
		$this->assertFalse( CodLimit::allowed( 5000.01, 5000.0 ) );
		$this->assertFalse( CodLimit::allowed( 5001.0, 5000.0 ) );
	}
}
