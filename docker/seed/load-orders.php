<?php
/**
 * LOCAL TEST ONLY (wp eval-file): load data for the Phase 7 load check. Creates N two-supplier cash-on-delivery
 * orders (alpha's product ×2, beta's ×1, costs recorded), split by Dokan, and marks both parts delivered at the
 * given time. No emails are sent. Take a database snapshot first and restore it afterwards: these orders would
 * get in the way of the other test suites.
 *
 * Usage: wp eval-file /seed/load-orders.php <count> <delivered_unix_time> [<status: completed|processing>]
 * Prints {"orders":N,"first":ID,"last":ID,"seconds":S} on one line.
 *
 * @package Supermall
 */

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}
$supermall_count     = isset( $args[0] ) ? max( 1, (int) $args[0] ) : 10;
$supermall_delivered = isset( $args[1] ) ? (int) $args[1] : time();
$supermall_status    = isset( $args[2] ) && 'processing' === $args[2] ? 'processing' : 'completed';
wp_set_current_user( 1 );
remove_all_filters( 'pre_wp_mail' );
add_filter( 'pre_wp_mail', '__return_false' );
wp_defer_term_counting( true );

$supermall_alpha = wc_get_product( 165 );
$supermall_beta  = wc_get_product( 167 );
$supermall_start = microtime( true );
$supermall_first = 0;
$supermall_last  = 0;
for ( $supermall_i = 0; $supermall_i < $supermall_count; $supermall_i++ ) {
	$supermall_order = wc_create_order();
	$supermall_order->add_product( $supermall_alpha, 2 );
	$supermall_order->add_product( $supermall_beta, 1 );
	foreach ( $supermall_order->get_items() as $supermall_item ) {
		$supermall_item->update_meta_data( '_supermall_unit_cost', 165 === $supermall_item->get_product_id() ? '700.00' : '450.00' );
		$supermall_item->save();
	}
	$supermall_address = array(
		'first_name' => 'Load',
		'last_name'  => 'Tester ' . $supermall_i,
		'phone'      => '09170000000',
		'address_1'  => $supermall_i . ' Load St',
		'city'       => 'Pasig',
		'state'      => '00',
		'postcode'   => '1600',
		'country'    => 'PH',
	);
	$supermall_order->set_address( $supermall_address + array( 'email' => 'load-tester@example.test' ), 'billing' );
	$supermall_order->set_address( $supermall_address, 'shipping' );
	$supermall_order->set_payment_method( 'cod' );
	$supermall_order->set_payment_method_title( 'Cash on delivery' );
	$supermall_order->calculate_totals();
	$supermall_order->save();
	dokan()->order->maybe_split_orders( $supermall_order->get_id() );
	wc_get_order( $supermall_order->get_id() )->update_status( 'processing' );
	if ( 'completed' === $supermall_status ) {
		foreach ( dokan()->order->get_child_orders( $supermall_order->get_id() ) as $supermall_sub ) {
			$supermall_part = wc_get_order( $supermall_sub->get_id() );
			$supermall_part->update_status( 'completed' );
			$supermall_part = wc_get_order( $supermall_sub->get_id() );
			$supermall_part->set_date_completed( $supermall_delivered );
			$supermall_part->save();
		}
	}
	$supermall_first = $supermall_first ? $supermall_first : $supermall_order->get_id();
	$supermall_last  = $supermall_order->get_id();
	if ( 0 === $supermall_i % 50 ) {
		wp_cache_flush_runtime();
	}
}
echo wp_json_encode(
	array(
		'orders'  => $supermall_count,
		'first'   => $supermall_first,
		'last'    => $supermall_last,
		'seconds' => round( microtime( true ) - $supermall_start, 1 ),
	)
) . "\n";
