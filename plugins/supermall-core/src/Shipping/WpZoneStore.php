<?php
/**
 * WooCommerce implementation of ZoneStore.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Shipping;

/**
 * Uses WC_Shipping_Zones / WC_Shipping_Zone (WooCommerce 11.3.1).
 */
final class WpZoneStore implements ZoneStore {

	/**
	 * {@inheritDoc}
	 */
	public function zone_names(): array {
		$names = array();
		foreach ( \WC_Shipping_Zones::get_zones( 'admin' ) as $zone ) {
			$names[] = (string) $zone['zone_name'];
		}
		return $names;
	}

	/**
	 * Creates a zone for Philippine provinces.
	 *
	 * @param string             $name      Zone name.
	 * @param int                $order     Zone order.
	 * @param array<int, string> $provinces Province codes.
	 * @return int Zone ID.
	 */
	public function create_zone( string $name, int $order, array $provinces ): int {
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( $name );
		$zone->set_zone_order( $order );
		foreach ( $provinces as $code ) {
			$zone->add_location( 'PH:' . $code, 'state' );
		}
		return (int) $zone->save();
	}

	/**
	 * Adds a shipping method to a zone.
	 *
	 * @param int                   $zone_id  Zone ID.
	 * @param string                $type     Method type.
	 * @param array<string, string> $settings Method settings.
	 * @param bool                  $enabled  Switched on.
	 */
	public function add_method( int $zone_id, string $type, array $settings, bool $enabled ): void {
		$zone        = new \WC_Shipping_Zone( $zone_id );
		$instance_id = (int) $zone->add_shipping_method( $type );
		if ( ! $instance_id ) {
			return;
		}
		$method = \WC_Shipping_Zones::get_shipping_method( $instance_id );
		if ( ! $method ) {
			return;
		}
		$method->init_instance_settings();
		update_option( $method->get_instance_option_key(), array_merge( $method->instance_settings, $settings ), 'yes' );
		if ( ! $enabled ) {
			global $wpdb;
			// WooCommerce stores the on/off flag only in this table (WC_Shipping_Zone::add_shipping_method()).
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prefix . 'woocommerce_shipping_zone_methods',
				array( 'is_enabled' => 0 ),
				array( 'instance_id' => $instance_id ),
				array( '%d' ),
				array( '%d' )
			);
			do_action( 'woocommerce_shipping_zone_method_status_toggled', $instance_id, $type, $zone_id, 0 );
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
	}
}
