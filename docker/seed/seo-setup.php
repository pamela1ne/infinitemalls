<?php
/**
 * LOCAL TEST ONLY (wp eval-file): prepares the Phase 8 step 1 SEO checks.
 * - a published product owned by supplier alpha ("SEO Test Layer Feed"), with a long HTML short description, no
 *   written SEO description, and a photo without alt text;
 * - a product category with a description holding that product;
 * - a site tagline on the local copy (the home page description falls back to it).
 * Prints one JSON line: product and category URLs, the product's name/price, and every supplier identifier
 * (logins, nicenames, display names, emails, store names) for the leak scan.
 *
 * @package Supermall
 */

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}
wp_set_current_user( 1 );
update_option( 'blogdescription', 'Everyday goods delivered across the Philippines' );

$supermall_alpha = get_user_by( 'login', 'test-supplier-alpha' );

$supermall_cat = term_exists( 'seo-test-category', 'product_cat' );
if ( ! $supermall_cat ) {
	$supermall_cat = wp_insert_term( 'SEO Test Category', 'product_cat', array( 'slug' => 'seo-test-category' ) );
}
$supermall_cat_id = (int) $supermall_cat['term_id'];
wp_update_term( $supermall_cat_id, 'product_cat', array( 'description' => '<p>Feeds for <strong>laying hens</strong>, from starter to layer mash.</p>' ) );

$supermall_existing = get_page_by_path( 'seo-test-layer-feed', OBJECT, 'product' );
$supermall_product  = $supermall_existing ? wc_get_product( $supermall_existing->ID ) : new WC_Product_Simple();
$supermall_product->set_name( 'SEO Test Layer Feed' );
$supermall_product->set_slug( 'seo-test-layer-feed' );
$supermall_product->set_status( 'publish' );
$supermall_product->set_regular_price( '1500' );
$supermall_product->set_stock_status( 'instock' );
$supermall_product->set_category_ids( array( $supermall_cat_id ) );
$supermall_product->set_short_description( '<p>Complete <em>layer mash</em> for hens from 18 weeks: calcium for strong shells, vitamins A, D3 and E, and protein for steady laying. [gallery ids="1"] Feed 110–120 g per hen per day with clean water always available.</p>' );
$supermall_product->set_description( '<p>Long description.</p>' );
// Visible attributes (Bag Size 25 kg, Feed Form Mash) for the product properties check.
$supermall_attrs = array();
foreach ( array( 'pa_bag-size' => '25 kg', 'pa_feed-form' => 'Mash' ) as $supermall_tax => $supermall_term_name ) {
	$supermall_term = get_term_by( 'name', $supermall_term_name, $supermall_tax );
	$supermall_attr = new WC_Product_Attribute();
	$supermall_attr->set_id( wc_attribute_taxonomy_id_by_name( $supermall_tax ) );
	$supermall_attr->set_name( $supermall_tax );
	$supermall_attr->set_options( array( (int) $supermall_term->term_id ) );
	$supermall_attr->set_visible( true );
	$supermall_attr->set_variation( false );
	$supermall_attrs[] = $supermall_attr;
}
$supermall_product->set_attributes( $supermall_attrs );
$supermall_product_id = $supermall_product->save();
wp_update_post(
	array(
		'ID'          => $supermall_product_id,
		'post_author' => $supermall_alpha->ID,
	)
);
wp_set_object_terms( $supermall_product_id, array( 'B-MEG' ), 'product_brand' );

// A photo with a camera file name and no alt text.
if ( ! $supermall_product->get_image_id() ) {
	$supermall_up   = wp_upload_dir();
	$supermall_file = $supermall_up['path'] . '/seo-test-photo.webp';
	copy( $supermall_up['basedir'] . '/woocommerce-placeholder.webp', $supermall_file );
	$supermall_att = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/webp',
			'post_title'     => 'seo-test-photo',
			'post_status'    => 'inherit',
		),
		$supermall_file,
		$supermall_product_id
	);
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $supermall_att, wp_generate_attachment_metadata( $supermall_att, $supermall_file ) );
	$supermall_product = wc_get_product( $supermall_product_id );
	$supermall_product->set_image_id( $supermall_att );
	$supermall_product->save();
}
delete_post_meta( $supermall_product->get_image_id(), '_wp_attachment_image_alt' );
delete_post_meta( $supermall_product_id, '_yoast_wpseo_metadesc' );

$supermall_ids = array();
foreach ( get_users( array( 'role__in' => array( 'seller', 'vendor_staff' ) ) ) as $supermall_user ) {
	$supermall_store = get_user_meta( $supermall_user->ID, 'dokan_store_name', true );
	$supermall_ids   = array_merge( $supermall_ids, array( $supermall_user->user_login, $supermall_user->user_nicename, $supermall_user->display_name, $supermall_user->user_email, (string) $supermall_store ) );
}

echo wp_json_encode(
	array(
		'product'  => get_permalink( $supermall_product_id ),
		'name'     => 'SEO Test Layer Feed',
		'price'    => '1500.00',
		'brand'    => 'B-MEG',
		'props'    => array( 'Bag Size' => '25 kg', 'Feed Form' => 'Mash' ),
		'category' => get_term_link( $supermall_cat_id, 'product_cat' ),
		'site'     => get_bloginfo( 'name' ),
		'private'  => array_map( 'get_permalink', \Supermall\Seo\Seo::private_page_ids() ),
		'leaks'    => array_values( array_unique( array_filter( $supermall_ids, static fn( $v ) => strlen( (string) $v ) >= 4 ) ) ),
	)
) . "\n";
