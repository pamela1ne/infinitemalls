<?php
/**
 * LOCAL ONLY: fake products for visual testing, placed in the real launch categories
 * (created by supermall-core migration 0003). Never run on production.
 *
 * Usage: wp eval-file /seed/demo-catalogue.php [reset]
 *   reset = first delete all products and any product categories not in the launch tree.
 */
if ( 'local' !== wp_get_environment_type() ) {
	WP_CLI::error( 'Refusing to seed: not a local environment.' );
}
if ( ! class_exists( '\Supermall\Catalogue\CategoryTree' ) ) {
	WP_CLI::error( 'Activate supermall-core first.' );
}
\Supermall\Plugin::runner()->run(); // Ensures migration 0003 (categories) has run.

$tree = \Supermall\Catalogue\CategoryTree::definition();

if ( in_array( 'reset', $args ?? array(), true ) ) {
	$ids = get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	$keep = array_keys( $tree );
	foreach ( $tree as $dept ) {
		$keep = array_merge( $keep, array_keys( $dept['children'] ) );
	}
	$default = (int) get_option( 'default_product_cat' );
	foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) as $term ) {
		if ( (int) $term->term_id !== $default && ! in_array( $term->slug, $keep, true ) ) {
			wp_delete_term( $term->term_id, 'product_cat' );
		}
	}
	WP_CLI::log( 'Reset: deleted ' . count( $ids ) . ' products and non-launch categories.' );
}

// Subcategory slug => product names.
$products = array(
	'smartphones'            => array( 'Android Smartphone 6.7" 128GB', 'Budget Smartphone 64GB' ),
	'power-banks-chargers'   => array( '20000mAh Power Bank', '65W GaN Fast Charger' ),
	'laptops'                => array( '14" Ultrabook Laptop 16GB', 'Student Laptop 15.6"' ),
	'computer-accessories'   => array( 'Mechanical Keyboard', 'Wireless Silent Mouse' ),
	'speakers-home-audio'    => array( 'Bluetooth Party Speaker', 'Soundbar 2.1 Channel' ),
	'rice-cookers'           => array( 'Stainless Rice Cooker 1.8L' ),
	'fans-cooling'           => array( 'Electric Fan 16"', 'Tower Fan with Remote' ),
	'kitchen-appliances'     => array( 'Air Fryer 4L' ),
	'bedding'                => array( 'Memory Foam Pillow', 'Cotton Bedsheet Set Queen' ),
	'storage-organization'   => array( 'Stackable Storage Box 3pcs' ),
	'hand-tools'             => array( 'Screwdriver Set 32-in-1' ),
	'coffee-tea'             => array( 'Instant Coffee 3-in-1 x30' ),
	'snacks-sweets'          => array( 'Roasted Peanuts 500g', 'Dried Mangoes 200g' ),
	'vitamins-supplements'   => array( 'Vitamin C 500mg x100' ),
	'skincare'               => array( 'Vitamin C Serum 30ml', 'Sunscreen SPF50' ),
	'womens-bags'            => array( 'Canvas Tote Bag' ),
	'mens-clothing'          => array( 'Cotton Crew-neck Tee' ),
	'diapers-wipes'          => array( 'Baby Wipes 80s x3' ),
	'building-blocks'        => array( 'Building Blocks 500pcs' ),
	'exercise-fitness'       => array( 'Yoga Mat 6mm' ),
	'cycling'                => array( 'Mountain Bike Lights' ),
	'helmets-riding-gear'    => array( 'Helmet Visor Cleaner' ),
	'car-care'               => array( 'Microfiber Car Towels' ),
	'cat-supplies'           => array( 'Clumping Cat Litter 10L' ),
	'school-supplies'        => array( 'Notebook Pack x10' ),
);

$now = time();
$i   = 0;
add_filter( 'wp_insert_post_data', static fn( $d ) => array_merge( $d, array( 'post_author' => 1 ) ) ); // Dokan: author must not equal the visitor.
foreach ( $products as $slug => $names ) {
	$child = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $child ) {
		WP_CLI::warning( "Missing category $slug" );
		continue;
	}
	foreach ( $names as $name ) {
		$p       = new WC_Product_Simple();
		$regular = (string) ( 199 + ( $i * 137 ) % 4800 );
		$p->set_name( $name );
		$p->set_sku( sprintf( 'DEMO-%04d', $i + 1 ) );
		$p->set_short_description( 'Demo product for local testing. Quality-checked and packed by infinitemalls.' );
		$p->set_description( "<p>Demo description for {$name}. Real copy comes with the catalogue import.</p><ul><li>Local demo data only</li><li>Not for sale</li></ul>" );
		$p->set_regular_price( $regular );
		if ( 0 === $i % 3 ) {
			$p->set_sale_price( (string) round( (float) $regular * 0.75 ) );
			$p->set_date_on_sale_from( (string) ( $now - DAY_IN_SECONDS ) );
			$p->set_date_on_sale_to( (string) ( $now + 6 * HOUR_IN_SECONDS + $i * 600 ) );
		}
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 0 === $i % 7 ? 3 : 40 + $i );
		$p->set_featured( 0 === $i % 4 );
		$p->set_category_ids( array( (int) $child->parent, (int) $child->term_id ) );
		$p->set_status( 'publish' );
		$id = $p->save();
		update_post_meta( $id, 'total_sales', ( $i * 37 ) % 500 );
		if ( 0 === $i % 2 ) {
			update_post_meta( $id, '_wc_average_rating', (string) ( 3.5 + ( $i % 4 ) * 0.4 ) );
			update_post_meta( $id, '_wc_review_count', 3 + $i );
		}
		++$i;
	}
}
// Poultry samples (owner 2026-12-09): B-MEG Integra gamefowl feeds as variable products by bag size.
// Stages follow reseller listings and are NOT confirmed; prices, weights and stock are placeholders (local only).
$gamefowl = get_term_by( 'slug', 'gamefowl-feeds', 'product_cat' );
$integra  = array(
	'Integra 1000' => array( 'chick', 'Starter feed for chicks.' ),
	'Integra 2000' => array( 'grower', 'Grower feed for young chickens.' ),
	'Integra 2500' => array( 'stag', 'For developing stags; supports muscle building.' ),
	'Integra 3000' => array( 'conditioning', 'Conditioning feed.' ),
	'Integra 4000' => array( 'adult', 'For mature birds.' ),
);
$sizes = array(
	'1-kg'  => array( '1 kg', 1.0 ),
	'25-kg' => array( '25 kg', 25.0 ),
);
foreach ( $sizes as $size_slug => $size ) {
	if ( ! get_term_by( 'slug', $size_slug, 'pa_bag-size' ) ) {
		wp_insert_term( $size[0], 'pa_bag-size', array( 'slug' => $size_slug ) );
	}
}
$n = 0;
foreach ( $integra as $name => $info ) {
	list( $stage, $line ) = $info;
	$product = new WC_Product_Variable();
	$product->set_name( 'B-MEG ' . $name );
	$product->set_sku( 'DEMO-INT-' . ( 1000 + $n ) );
	$product->set_short_description( $line . ' (Age range to be confirmed from the bag label.)' );
	$product->set_description( '<p>Sample listing for local testing. Age range, feed form and prices to be confirmed by the owner.</p>' );
	$product->set_category_ids( array( (int) $gamefowl->parent, (int) $gamefowl->term_id ) );
	$size_attr = new WC_Product_Attribute();
	$size_attr->set_id( wc_attribute_taxonomy_id_by_name( 'bag-size' ) );
	$size_attr->set_name( 'pa_bag-size' );
	$size_attr->set_options( array_map( static fn( $s ) => get_term_by( 'slug', $s, 'pa_bag-size' )->term_id, array_keys( $sizes ) ) );
	$size_attr->set_visible( true );
	$size_attr->set_variation( true );
	$stage_attr = new WC_Product_Attribute();
	$stage_attr->set_id( wc_attribute_taxonomy_id_by_name( 'bird-stage' ) );
	$stage_attr->set_name( 'pa_bird-stage' );
	$stage_attr->set_options( array( get_term_by( 'slug', $stage, 'pa_bird-stage' )->term_id ) );
	$stage_attr->set_visible( true );
	$stage_attr->set_variation( false );
	$product->set_attributes( array( $size_attr, $stage_attr ) );
	$product->set_status( 'publish' );
	$parent_id = $product->save();
	wp_set_object_terms( $parent_id, 'b-meg', 'product_brand' );
	foreach ( $sizes as $size_slug => $size ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_attributes( array( 'pa_bag-size' => $size_slug ) );
		$variation->set_regular_price( (string) ( '1-kg' === $size_slug ? 90 + $n * 10 : 1800 + $n * 150 ) ); // Placeholder.
		$variation->set_weight( (string) $size[1] );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( 20 );
		$variation->save();
	}
	WC_Product_Variable::sync( $parent_id );
	++$n;
	++$i;
}
wc_delete_product_transients();
WP_CLI::success( "Seeded $i products across the launch categories (local only)." );
