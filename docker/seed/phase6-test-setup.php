<?php
/**
 * LOCAL TEST ONLY (wp eval-file): Phase 6 test data. Ensures test-supplier-alpha owns a product with sizes
 * ("E2E Sized Feed", variable, 25 kg ₱1,200 and 50 kg ₱2,300) and prints its IDs as JSON:
 * {"variable":ID,"variations":[ID,ID]}. Recreates the variations if they are missing.
 *
 * @package Supermall
 */

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}

$supermall_alpha = get_user_by( 'login', 'test-supplier-alpha' );
if ( ! $supermall_alpha ) {
	WP_CLI::error( 'Run checkout-test-setup.php first.' );
}

$supermall_found = get_posts(
	array(
		'post_type'   => 'product',
		'post_status' => 'any',
		'title'       => 'E2E Sized Feed',
		'numberposts' => 1,
		'fields'      => 'ids',
	)
);
$supermall_product = $supermall_found ? wc_get_product( $supermall_found[0] ) : null;
if ( ! $supermall_product || 'variable' !== $supermall_product->get_type() ) {
	if ( $supermall_product ) {
		$supermall_product->delete( true );
	}
	$supermall_attr = new WC_Product_Attribute();
	$supermall_attr->set_name( 'Size' );
	$supermall_attr->set_options( array( '25 kg', '50 kg' ) );
	$supermall_attr->set_visible( true );
	$supermall_attr->set_variation( true );
	$supermall_product = new WC_Product_Variable();
	$supermall_product->set_name( 'E2E Sized Feed' );
	$supermall_product->set_status( 'publish' );
	$supermall_product->set_attributes( array( $supermall_attr ) );
	$supermall_product->save();
}
wp_update_post(
	array(
		'ID'          => $supermall_product->get_id(),
		'post_author' => $supermall_alpha->ID,
		'post_status' => 'publish',
	)
);

$supermall_ids = array();
foreach ( array( '25 kg' => '1200', '50 kg' => '2300' ) as $supermall_size => $supermall_price ) {
	$supermall_existing = null;
	foreach ( $supermall_product->get_children() as $supermall_child ) {
		$supermall_v = wc_get_product( $supermall_child );
		if ( $supermall_v && $supermall_v->get_attribute( 'size' ) === $supermall_size ) {
			$supermall_existing = $supermall_v;
		}
	}
	if ( ! $supermall_existing ) {
		$supermall_existing = new WC_Product_Variation();
		$supermall_existing->set_parent_id( $supermall_product->get_id() );
		$supermall_existing->set_attributes( array( 'size' => $supermall_size ) );
	}
	$supermall_existing->set_regular_price( $supermall_price );
	$supermall_existing->set_status( 'publish' );
	$supermall_existing->save();
	wp_update_post(
		array(
			'ID'          => $supermall_existing->get_id(),
			'post_author' => $supermall_alpha->ID,
		)
	);
	$supermall_ids[] = $supermall_existing->get_id();
}
WC_Product_Variable::sync( $supermall_product->get_id() );
echo wp_json_encode(
	array(
		'variable'   => $supermall_product->get_id(),
		'variations' => $supermall_ids,
	)
) . "\n";
