<?php
/**
 * LOCAL TEST ONLY (wp eval-file): creates a paid (Cash on Delivery, "Processing") order with alpha's product ×2 and
 * beta's product ×1, split by Dokan into one sub-order per supplier, with the cost recorded on each line.
 * Prints {"order":ID,"alpha":SUB_ID,"beta":SUB_ID,"number":"customer order number"} on one line.
 *
 * Usage: wp eval-file /seed/phase7-order.php [alpha_product_id] [beta_product_id]
 * A beta product of 0 makes a single-supplier order (alpha only), which Dokan does not split: the order itself is
 * then alpha's part, and "alpha" in the output is the order ID.
 *
 * @package Supermall
 */

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}
$supermall_alpha_product = isset( $args[0] ) ? (int) $args[0] : 165;
$supermall_beta_product  = isset( $args[1] ) ? (int) $args[1] : 167;
wp_set_current_user( 1 );

$supermall_order = wc_create_order();
$supermall_order->add_product( wc_get_product( $supermall_alpha_product ), 2 );
if ( $supermall_beta_product > 0 ) {
	$supermall_order->add_product( wc_get_product( $supermall_beta_product ), 1 );
}
foreach ( $supermall_order->get_items() as $supermall_item ) {
	$supermall_cost = get_post_meta( $supermall_item->get_variation_id() ? $supermall_item->get_variation_id() : $supermall_item->get_product_id(), '_supermall_cost', true );
	if ( '' !== $supermall_cost ) {
		$supermall_item->update_meta_data( '_supermall_unit_cost', $supermall_cost );
		$supermall_item->save();
	}
}
$supermall_address = array(
	'first_name' => 'Ship',
	'last_name'  => 'Tester',
	'phone'      => '09171234567',
	'address_1'  => '12 Sampaguita St',
	'address_2'  => 'Brgy. San Antonio',
	'city'       => 'Makati',
	'state'      => '00',
	'postcode'   => '1203',
	'country'    => 'PH',
);
$supermall_order->set_address( $supermall_address + array( 'email' => 'ship-tester@example.test' ), 'billing' );
$supermall_order->set_address( $supermall_address, 'shipping' );
$supermall_order->set_payment_method( 'cod' );
$supermall_order->set_payment_method_title( 'Cash on delivery' );
$supermall_order->set_customer_note( 'Please call before delivery.' );
$supermall_order->calculate_totals();
$supermall_order->save();
dokan()->order->maybe_split_orders( $supermall_order->get_id() );
wc_get_order( $supermall_order->get_id() )->update_status( 'processing' );

$supermall_subs = array();
foreach ( dokan()->order->get_child_orders( $supermall_order->get_id() ) as $supermall_sub ) {
	$supermall_subs[ (int) dokan_get_seller_id_by_order( $supermall_sub->get_id() ) ] = $supermall_sub->get_id();
}
if ( array() === $supermall_subs ) {
	$supermall_subs[ (int) dokan_get_seller_id_by_order( $supermall_order->get_id() ) ] = $supermall_order->get_id();
}
echo wp_json_encode(
	array(
		'order'  => $supermall_order->get_id(),
		'number' => (string) $supermall_order->get_order_number(),
		'alpha'  => $supermall_subs[2] ?? 0,
		'beta'   => $supermall_subs[3] ?? 0,
	)
) . "\n";
