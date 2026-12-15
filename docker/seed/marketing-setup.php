<?php
/**
 * LOCAL ONLY: MailPoet settings agreed for step 3 (docs/settings-log.md), sending to the local Mailpit catcher.
 * On the live site the owner sets these in MailPoet → Settings; the sending method there is MailPoet's Sending Service.
 * Run: wp eval-file /seed/marketing-setup.php
 */
use MailPoet\Settings\SettingsController;

$s = SettingsController::getInstance();
$s->set( 'tracking.level', 'partial' );
$s->set( 'signup_confirmation.enabled', true );
$s->set( 'subscribe.on_register.enabled', true );
$s->set( 'subscribe.on_register.label', 'Email me offers and tips from infinitemalls (you can unsubscribe at any time)' );
$s->set( 'woocommerce.optin_on_checkout.enabled', true );
$s->set( 'woocommerce.optin_on_checkout.message', 'Email me offers and tips from infinitemalls (you can unsubscribe at any time)' );
$s->set( 'mailpoet_subscribe_old_woocommerce_customers.enabled', false );
$newsletter_list = (int) $GLOBALS['wpdb']->get_var( "SELECT id FROM {$GLOBALS['wpdb']->prefix}mailpoet_segments WHERE type = 'default' AND deleted_at IS NULL ORDER BY id LIMIT 1" );
$s->set( 'woocommerce.optin_on_checkout.segments', array( (string) $newsletter_list ) );
$s->set( 'subscribe.on_register.segments', array( (string) $newsletter_list ) );
$s->set( 'woocommerce.use_mailpoet_editor', false );
$s->set( 'sender', array( 'name' => 'infinitemalls', 'address' => 'hello@infinitemalls.test' ) );
$s->set( 'reply_to', array( 'name' => 'infinitemalls', 'address' => 'hello@infinitemalls.test' ) );
$s->set( 'mta_group', 'smtp' );
$s->set(
	'mta',
	array(
		'method'         => 'SMTP',
		'host'           => 'mailpit',
		'port'           => '1025',
		'encryption'     => '',
		'authentication' => '-1',
		'login'          => '',
		'password'       => '',
		'frequency'      => array( 'emails' => 100, 'interval' => 1 ),
	)
);
$s->set( 'mailpoet_sending_frequency', 'auto' );
$s->set( 'version', MAILPOET_VERSION ); // Skips the welcome wizard locally.

update_option( 'woocommerce_customer_stock_notifications_allow_signups', 'yes' );

global $wpdb;
$drift   = \Supermall\Marketing\MailPoetRules::settings_drift( static fn( string $k ) => $s->get( $k ) );
$product = get_page_by_path( 'seo-test-layer-feed', OBJECT, 'product' );
update_post_meta( $product->ID, '_supermall_cost', '1111.37' );

/** Playwright cookies for a one-hour login (local store only). */
$cookies = static function ( int $uid ): array {
	$exp   = time() + HOUR_IN_SECONDS;
	$token = WP_Session_Tokens::get_instance( $uid )->create( $exp );
	$out   = array();
	foreach ( array( AUTH_COOKIE => 'auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $scheme ) {
		$out[] = array( 'name' => $name, 'value' => wp_generate_auth_cookie( $uid, $exp, $scheme, $token ), 'url' => home_url( '/' ) );
	}
	return $out;
};
$supplier = get_user_by( 'email', 'test-supplier-alpha@example.test' );
$customer = get_user_by( 'email', 'e2e-customer@example.test' );
$list = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}mailpoet_segments WHERE type = 'default' AND deleted_at IS NULL ORDER BY id LIMIT 1" );

echo wp_json_encode(
	array(
		'drift'              => $drift,
		'product'            => $product->ID,
		'url'                => get_permalink( $product ),
		'product_name'       => get_the_title( $product ),
		'url2'               => get_permalink( get_page_by_path( '20000mah-power-bank', OBJECT, 'product' ) ),
		'optin'              => $s->get( 'woocommerce.optin_on_checkout.message' ),
		'list_id'            => $list,
		'active_automations' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mailpoet_automations WHERE status = 'active'" ),
		'supplier_email'     => $supplier->user_email,
		'supplier_cookies'   => $cookies( $supplier->ID ),
		'customer_cookies'   => $cookies( $customer->ID ),
		'leaks'              => array( 'Alpha Test Supplier', 'Beta Test Supplier', 'test-supplier-alpha', 'test-supplier-beta', '1111.37', '1,111.37' ),
	)
) . "\n";
