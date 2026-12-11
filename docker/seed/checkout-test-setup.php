<?php
/**
 * LOCAL TESTING ONLY: two suppliers owning two products each, a test shipping rate and Cash on Delivery,
 * so a multi-supplier checkout can be tested. The real shipping/payment settings are Phase 5 steps 3 and 5.
 * Usage: wp eval-file /seed/checkout-test-setup.php
 *
 * @package Supermall
 */

// phpcs:disable WordPress.Security.EscapeOutput -- WP-CLI test helper, local only.

$suppliers = array(
	'test-supplier-alpha' => 'Alpha Test Supplier Store',
	'test-supplier-beta'  => 'Beta Test Supplier Store',
);
$products  = wc_get_products(
	array(
		'type'    => 'simple',
		'status'  => 'publish',
		'limit'   => 4,
		'orderby' => 'ID',
		'order'   => 'ASC',
		'return'  => 'ids',
	)
);
$i = 0;
foreach ( $suppliers as $login => $shop ) {
	$user = get_user_by( 'login', $login );
	$id   = $user ? $user->ID : wp_insert_user(
		array(
			'user_login' => $login,
			'user_email' => $login . '@example.test',
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => 'seller',
		)
	);
	update_user_meta( $id, 'dokan_store_name', $shop );
	update_user_meta( $id, 'dokan_enable_selling', 'yes' );
	update_user_meta( $id, 'dokan_profile_settings', array( 'store_name' => $shop ) );
	foreach ( array_slice( $products, $i, 2 ) as $pid ) {
		wp_update_post(
			array(
				'ID'          => $pid,
				'post_author' => $id,
			)
		);
		echo "product $pid -> $shop\n";
	}
	$i += 2;
}

$zone = null;
foreach ( WC_Shipping_Zones::get_zones() as $z ) {
	if ( 'LOCAL TEST Philippines' === $z['zone_name'] ) {
		$zone = new WC_Shipping_Zone( $z['id'] );
	}
}
if ( ! $zone ) {
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( 'LOCAL TEST Philippines' );
	$zone->add_location( 'PH', 'country' );
	$zone->save();
	$instance = $zone->add_shipping_method( 'flat_rate' );
	update_option(
		'woocommerce_flat_rate_' . $instance . '_settings',
		array(
			'title'      => 'Standard delivery',
			'tax_status' => 'none',
			'cost'       => '100',
		)
	);
}
$cod            = get_option( 'woocommerce_cod_settings', array() );
$cod['enabled'] = 'yes';
update_option( 'woocommerce_cod_settings', $cod );
echo "Zone + COD ready. Products: " . implode( ',', $products ) . "\n";
