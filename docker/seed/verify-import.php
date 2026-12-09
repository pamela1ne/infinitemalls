<?php
/**
 * Prints what an import batch created (local testing only).
 * Usage: wp eval-file /seed/verify-import.php BATCH
 *
 * @package Supermall
 */

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.DB -- WP-CLI test helper, local only.

global $wpdb;
$batch = $args[0] ?? 'test-load';
$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_type, p.post_status FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sm_import_batch' AND m.meta_value = %s", $batch ) );
$by    = array();
foreach ( $rows as $r ) {
	$k        = $r->post_type . '/' . $r->post_status;
	$by[ $k ] = ( $by[ $k ] ?? 0 ) + 1;
}
echo "Batch $batch: " . wp_json_encode( $by ) . "\n";

$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'names' ) );
echo 'product_cat terms: ' . count( $cats ) . "\n";
foreach ( $cats as $c ) {
	if ( str_contains( $c, '\\' ) ) {
		echo "  SUSPICIOUS category name: $c\n";
	}
}
echo 'Brands: ' . implode( ', ', get_terms( array( 'taxonomy' => 'product_brand', 'hide_empty' => false, 'fields' => 'names' ) ) ) . "\n";
foreach ( array( 'pa_bag-size', 'pa_bird-stage', 'pa_feed-form' ) as $tax ) {
	echo "$tax: " . implode( ', ', get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'names' ) ) ) . "\n";
}

foreach ( array( 'TST-S0001', 'TST-S0005', 'TST-S0007', 'TST-S0026', 'TST-V001' ) as $sku ) {
	$p = wc_get_product( wc_get_product_id_by_sku( $sku ) );
	if ( ! $p ) {
		echo "$sku: NOT FOUND\n";
		continue;
	}
	printf(
		"%s: %s %s status=%s price=%s reg=%s sale=%s manage=%s stock=%s status=%s weight=%s cats=[%s] brand=[%s]\n",
		$sku,
		$p->get_type(),
		$p->get_name(),
		$p->get_status(),
		$p->get_price(),
		$p->get_regular_price(),
		$p->get_sale_price(),
		$p->get_manage_stock() ? 'yes' : 'no',
		var_export( $p->get_stock_quantity(), true ),
		$p->get_stock_status(),
		$p->get_weight(),
		implode( ' | ', wp_list_pluck( wc_get_object_terms( $p->get_id(), 'product_cat' ), 'name' ) ),
		implode( ' | ', wp_list_pluck( wc_get_object_terms( $p->get_id(), 'product_brand' ), 'name' ) )
	);
	if ( 'TST-S0001' === $sku ) {
		echo '  description: ' . wp_json_encode( $p->get_description() ) . "\n";
	}
	if ( $p->is_type( 'variable' ) ) {
		foreach ( $p->get_attributes() as $a ) {
			printf( "  attr %s global=%d variation=%d visible=%d values=%s\n", $a->get_name(), $a->is_taxonomy(), $a->get_variation(), $a->get_visible(), implode( ', ', $a->is_taxonomy() ? wp_list_pluck( $a->get_terms(), 'name' ) : $a->get_options() ) );
		}
		foreach ( $p->get_children() as $cid ) {
			$v = wc_get_product( $cid );
			printf( "  variation %s status=%s attrs=%s price=%s stock=%s weight=%s\n", $v->get_sku(), $v->get_status(), wp_json_encode( $v->get_attributes() ), $v->get_price(), var_export( $v->get_stock_quantity(), true ), $v->get_weight() );
		}
		echo '  price range (prices of variations): ' . wp_json_encode( $p->get_variation_prices()['price'] ) . "\n";
	}
}
$kb = wc_get_product( wc_get_product_id_by_sku( 'TST-S0008' ) );
