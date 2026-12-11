<?php
/**
 * LOCAL TESTING ONLY: puts the local store in the state tests/e2e/phase5.js expects.
 * Run after checkout-test-setup.php (two suppliers, COD). Prints JSON with the product IDs used.
 * - the old "LOCAL TEST Philippines" zone is switched off, so the real regions (migration 0013) are used;
 * - test fees (NOT the owner's prices): NCR ₱100, Visayas ₱200; Luzon and Mindanao stay off, as on live;
 * - coupon "test10" (10%), stock 100 on the test products.
 * Usage: wp eval-file /path/phase5-test-setup.php
 *
 * @package Supermall
 */

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.DB.DirectDatabaseQuery -- WP-CLI test helper, local only.
global $wpdb;
$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
$fees  = array(
	'NCR (Metro Manila)' => '100',
	'Visayas'            => '200',
);
foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $z ) {
	$zone = new WC_Shipping_Zone( $z['id'] );
	foreach ( $zone->get_shipping_methods() as $iid => $m ) {
		if ( 'LOCAL TEST Philippines' === $z['zone_name'] ) {
			$wpdb->update( $table, array( 'is_enabled' => 0 ), array( 'instance_id' => $iid ) );
		} elseif ( 'flat_rate' === $m->id && isset( $fees[ $z['zone_name'] ] ) ) {
			$s         = (array) get_option( $m->get_instance_option_key(), array() );
			$s['cost'] = $fees[ $z['zone_name'] ];
			update_option( $m->get_instance_option_key(), $s );
			$wpdb->update( $table, array( 'is_enabled' => 1 ), array( 'instance_id' => $iid ) );
		}
	}
}
WC_Cache_Helper::get_transient_version( 'shipping', true );

$coupon = new WC_Coupon( 'test10' );
if ( ! $coupon->get_id() ) {
	$coupon->set_code( 'test10' );
	$coupon->set_discount_type( 'percent' );
	$coupon->set_amount( 10 );
	$coupon->save();
}

$ids = array();
foreach ( array( 'test-supplier-alpha', 'test-supplier-beta' ) as $login ) {
	$user = get_user_by( 'login', $login );
	$pid  = $user ? (int) ( get_posts(
		array(
			'post_type'   => 'product',
			'author'      => $user->ID,
			'numberposts' => 1,
			'fields'      => 'ids',
			'orderby'     => 'ID',
			'order'       => 'ASC',
		)
	)[0] ?? 0 ) : 0;
	if ( $pid ) {
		$p = wc_get_product( $pid );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 100 );
		$p->save();
		$ids[ $login ] = array(
			'id'    => $pid,
			'price' => (float) $p->get_price(),
		);
	}
}
echo wp_json_encode( $ids ) . "\n";
