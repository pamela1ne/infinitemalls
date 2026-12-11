<?php
/**
 * Delivery regions (owner decision 2026-12-11): one fee per order by region, free delivery from ₱1,500.
 *
 * Creates four WooCommerce shipping zones (NCR, Luzon, Visayas, Mindanao). Each gets:
 * - "Free delivery": switched on, for orders of ₱1,500 or more after discount codes;
 * - "Standard delivery": a flat rate, created switched OFF and without an amount, because the owner sets the
 *   fees in WooCommerce → Settings → Shipping ("i will set up later"). Nothing is ever charged at ₱0 by mistake.
 * A zone whose name already exists is left alone, and other zones are not touched.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;
use Supermall\Shipping\Regions;
use Supermall\Shipping\ZoneStore;

/**
 * Creates the four delivery regions.
 */
final class M0013ShippingRegions implements Migration {

	/**
	 * Constructor.
	 *
	 * @param ZoneStore $zones Zone storage.
	 */
	public function __construct( private readonly ZoneStore $zones ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0013_shipping_regions';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Delivery regions NCR, Luzon, Visayas, Mindanao: free delivery from ₱1,500 on; Standard delivery off until the owner enters fees.';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param OptionStore $options Unused.
	 */
	public function up( OptionStore $options ): array {
		unset( $options );
		$existing = $this->zones->zone_names();
		$changes  = array();
		$order    = 0;
		foreach ( Regions::REGIONS as $name => $provinces ) {
			++$order;
			if ( in_array( $name, $existing, true ) ) {
				continue;
			}
			$zone_id = $this->zones->create_zone( $name, $order, $provinces );
			$this->zones->add_method(
				$zone_id,
				'free_shipping',
				array(
					'title'            => 'Free delivery',
					'requires'         => 'min_amount',
					'min_amount'       => Regions::FREE_DELIVERY_MIN,
					'ignore_discounts' => 'no',
				),
				true
			);
			$this->zones->add_method(
				$zone_id,
				'flat_rate',
				array(
					'title'      => 'Standard delivery',
					'tax_status' => 'none',
					'cost'       => '',
				),
				false
			);
			$changes[] = array(
				'option' => 'woocommerce_shipping_zones',
				'key'    => $name,
				'old'    => null,
				'new'    => sprintf( 'zone %d: %d provinces; free delivery from %s on; standard delivery off (no fee yet)', $zone_id, count( $provinces ), Regions::FREE_DELIVERY_MIN ),
			);
		}
		return $changes;
	}
}
