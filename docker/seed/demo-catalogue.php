<?php
/**
 * LOCAL ONLY: seeds fake categories and products for visual testing. Never run on production.
 */
if ( 'local' !== wp_get_environment_type() ) {
	WP_CLI::error( 'Refusing to seed: not a local environment.' );
}
$cats = array(
	'Mobiles & Gadgets' => array( 'Smartphones', 'Tablets', 'Wearables', 'Power banks' ),
	'Home & Living'     => array( 'Kitchen', 'Bedding', 'Storage', 'Lighting' ),
	'Fashion'           => array( 'Women', 'Men', 'Bags', 'Shoes' ),
	'Health & Beauty'   => array( 'Skincare', 'Makeup', 'Personal care' ),
	'Groceries'         => array( 'Snacks', 'Beverages', 'Pantry' ),
	'Babies & Kids'     => array( 'Diapers', 'Toys', 'Feeding' ),
	'Sports & Outdoors' => array( 'Fitness', 'Cycling', 'Camping' ),
	'Appliances'        => array( 'Small appliances', 'Cooling', 'Laundry' ),
	'Computers'         => array( 'Laptops', 'Accessories', 'Storage' ),
	'Automotive'        => array( 'Car care', 'Motorcycle' ),
);
$leaf_ids = array();
$order    = 0;
foreach ( $cats as $top => $children ) {
	$t = term_exists( $top, 'product_cat' ) ?: wp_insert_term( $top, 'product_cat' );
	$tid = (int) ( is_array( $t ) ? $t['term_id'] : $t );
	update_term_meta( $tid, 'order', $order++ );
	foreach ( $children as $child ) {
		$c = term_exists( $child, 'product_cat', $tid ) ?: wp_insert_term( $child, 'product_cat', array( 'parent' => $tid ) );
		$leaf_ids[] = array( $tid, (int) ( is_array( $c ) ? $c['term_id'] : $c ) );
	}
}
$names = array( 'Wireless Earbuds Pro', 'Stainless Rice Cooker 1.8L', 'Cotton Crew-neck Tee', 'Vitamin C Serum 30ml', 'Roasted Peanuts 500g', 'Baby Wipes 80s x3', 'Yoga Mat 6mm', 'Electric Fan 16"', 'USB-C Hub 7-in-1', 'Microfiber Car Towels', '20000mAh Power Bank', 'Memory Foam Pillow', 'Canvas Tote Bag', 'Sunscreen SPF50', 'Instant Coffee 3-in-1 x30', 'Building Blocks 500pcs', 'Mountain Bike Lights', 'Air Fryer 4L', 'Mechanical Keyboard', 'Helmet Visor Cleaner' );
$now = time();
foreach ( range( 0, 39 ) as $i ) {
	$p = new WC_Product_Simple();
	$p->set_name( $names[ $i % 20 ] . ( $i >= 20 ? ' (Bundle)' : '' ) );
	$regular = (string) ( 199 + ( $i * 137 ) % 4800 );
	$p->set_regular_price( $regular );
	if ( 0 === $i % 3 ) {
		$p->set_sale_price( (string) round( (float) $regular * 0.75 ) );
		$p->set_date_on_sale_from( (string) ( $now - DAY_IN_SECONDS ) );
		$p->set_date_on_sale_to( (string) ( $now + 6 * HOUR_IN_SECONDS + $i * 600 ) );
	}
	$p->set_manage_stock( true );
	$p->set_stock_quantity( 0 === $i % 7 ? 3 : 40 + $i );
	$p->set_featured( 0 === $i % 5 );
	$pair = $leaf_ids[ $i % count( $leaf_ids ) ];
	$p->set_category_ids( $pair );
	$p->set_status( 'publish' );
	// Products need a real author: Dokan treats author == current user as "own product" (not purchasable).
	add_filter( 'wp_insert_post_data', static fn( $d ) => array_merge( $d, array( 'post_author' => 1 ) ) );
	$id = $p->save();
	update_post_meta( $id, 'total_sales', ( $i * 37 ) % 500 );
	if ( 0 === $i % 2 ) {
		update_post_meta( $id, '_wc_average_rating', (string) ( 3.5 + ( $i % 4 ) * 0.4 ) );
		update_post_meta( $id, '_wc_review_count', 3 + $i );
	}
}
wc_delete_product_transients();
WP_CLI::success( 'Seeded ' . count( $cats ) . ' categories and 40 products (local only).' );
