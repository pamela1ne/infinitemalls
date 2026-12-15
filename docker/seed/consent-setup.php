<?php
/**
 * LOCAL ONLY (Phase 8 step 2 e2e): Google Analytics for WooCommerce with a fake measurement ID, so the consent tests
 * can see what would be sent. Every request to Google is blocked by the test browser; nothing leaves the machine.
 * Run after seo-setup.php (uses its product). Outputs JSON for tests/e2e/consent.js.
 *
 * @package Supermall
 */

if ( ! defined( 'ABSPATH' ) || false === strpos( (string) home_url(), 'localhost' ) ) {
	fwrite( STDERR, "Local stack only.\n" );
	exit( 1 );
}

$settings = array(
	'ga_id'                                   => 'G-TEST000000',
	'ga_product_identifier'                   => 'product_id',
	'ga_ecommerce_tracking_enabled'           => 'yes',
	'ga_event_tracking_enabled'               => 'yes',
	'ga_enhanced_checkout_process_enabled'    => 'yes',
	'ga_enhanced_product_detail_view_enabled' => 'yes',
	'ga_enhanced_view_cart_enabled'           => 'yes',
	'ga_enhanced_remove_from_cart_enabled'    => 'yes',
	'ga_enhanced_product_impression_enabled'  => 'yes',
	'ga_enhanced_product_click_enabled'       => 'yes',
	'ga_404_tracking_enabled'                 => 'yes',
	'ga_support_display_advertising'          => 'yes', // supermall-core must turn this off.
);
update_option( 'woocommerce_google_analytics_settings', $settings );

$product = get_page_by_path( 'seo-test-layer-feed', OBJECT, 'product' );
if ( ! $product ) {
	fwrite( STDERR, "Run seo-setup.php first.\n" );
	exit( 1 );
}
update_post_meta( $product->ID, '_supermall_cost', '1111.37' ); // Distinctive value for the leak scan.
$wc = wc_get_product( $product->ID );

echo wp_json_encode(
	array(
		'product'   => $product->ID,
		'price'     => (float) $wc->get_price(),
		'url'       => get_permalink( $product->ID ),
		'category'  => get_term_link( 'seo-test-category', 'product_cat' ),
		'privacy'   => (string) get_privacy_policy_url(),
		'cost'      => (string) $wc->get_meta( '_supermall_cost' ),
		'leaks'     => array( 'Alpha Test Supplier', 'Beta Test Supplier', 'test-supplier-alpha', 'test-supplier-beta' ),
	)
) . "\n";
