<?php
/**
 * Local test only (Phase 6 step 6): runs WooCommerce's own product CSV importer on a small file with the
 * "Supplier" and "Supplier cost" columns, and reports what happened as JSON. Run as an admin:
 *   wp --user=1 eval-file /seed/import-test.php run
 *   wp --user=1 eval-file /seed/import-test.php cleanup
 *
 * @package Supermall
 */

// phpcs:disable

$mode   = $args[0] ?? 'run';
$prefix = 'E2E-IMP-';

$cleanup = static function () use ( $prefix ): int {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
	$n   = 0;
	foreach ( $ids as $id ) {
		$p = wc_get_product( (int) $id );
		if ( $p && ! $p->is_type( 'variation' ) ) {
			$p->delete( true );
			++$n;
		}
	}
	return $n;
};

if ( 'cleanup' === $mode ) {
	echo $cleanup();
	return;
}
$cleanup();

$alpha = get_user_by( 'login', 'test-supplier-alpha' );
$beta  = get_user_by( 'login', 'test-supplier-beta' );

$csv = "Type,SKU,Name,Published,Regular price,Parent,Attribute 1 name,Attribute 1 value(s),Attribute 1 visible,Attribute 1 global,Supplier,Supplier cost\n"
	. "simple,{$prefix}S,E2E import simple,-1,250,,,,,,test-supplier-alpha,120\n"
	. "simple,{$prefix}BAD,E2E import bad supplier,-1,250,,,,,,no-such-supplier,\n"
	. "simple,{$prefix}BADCOST,E2E import bad cost,-1,250,,,,,,,12abc\n"
	. "variable,{$prefix}V,E2E import sized,-1,,,Size,\"Small, Large\",1,0,test-supplier-beta,\n"
	. "variation,{$prefix}V1,,1,300,{$prefix}V,Size,Small,,0,,150\n"
	. "variation,{$prefix}V2,,1,320,{$prefix}V,Size,Large,,0,,\n";
$file = get_temp_dir() . 'e2e-import-' . wp_generate_password( 8, false ) . '.csv';
file_put_contents( $file, $csv );

require_once WC_ABSPATH . 'includes/import/class-wc-product-csv-importer.php';
$importer = new WC_Product_CSV_Importer(
	$file,
	array(
		'parse'   => true,
		'mapping' => array(
			'Type'                     => 'type',
			'SKU'                      => 'sku',
			'Name'                     => 'name',
			'Published'                => 'published',
			'Regular price'            => 'regular_price',
			'Parent'                   => 'parent_id',
			'Attribute 1 name'         => 'attributes:name1',
			'Attribute 1 value(s)'     => 'attributes:value1',
			'Attribute 1 visible'      => 'attributes:visible1',
			'Attribute 1 global'       => 'attributes:taxonomy1',
			'Supplier'                 => 'supermall_supplier',
			'Supplier cost'            => 'supermall_cost',
		),
	)
);
$result = $importer->import();
unlink( $file );

$by_sku = static function ( string $sku ): int {
	return (int) wc_get_product_id_by_sku( $sku );
};
$info = array();
foreach ( array( 'S', 'BAD', 'BADCOST', 'V', 'V1', 'V2' ) as $key ) {
	$id = $by_sku( $prefix . $key );
	$p  = $id ? wc_get_product( $id ) : null;
	$info[ $key ] = array(
		'id'       => $id,
		'author'   => $id ? (int) get_post_field( 'post_author', $id ) : 0,
		'cost'     => $id ? (string) get_post_meta( $id, '_supermall_cost', true ) : '',
		'export_s' => $p ? (string) apply_filters( 'woocommerce_product_export_product_column_supermall_supplier', '', $p, 'supermall_supplier' ) : '',
		'export_c' => $p ? (string) apply_filters( 'woocommerce_product_export_product_column_supermall_cost', '', $p, 'supermall_cost' ) : '',
	);
}
global $wpdb;
$audit = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, action, old_value, new_value, note FROM {$wpdb->prefix}supermall_audit WHERE object_id IN (%d, %d, %d) ORDER BY id", $info['S']['id'], $info['V']['id'], $info['V1']['id'] ), ARRAY_A );

echo wp_json_encode(
	array(
		'alpha'    => (int) $alpha->ID,
		'beta'     => (int) $beta->ID,
		'failed'   => array_map( static fn( $e ) => $e->get_error_message(), $result['failed'] ),
		'imported' => count( $result['imported'] ),
		'info'     => $info,
		'audit'    => $audit,
		'columns'  => array_keys( (array) apply_filters( 'woocommerce_product_export_column_names', array() ) ),
	)
);
