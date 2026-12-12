<?php
/**
 * Plugin Name:       Supermall Core
 * Description:       Business logic for the Supermall marketplace (settings-as-code, supplier rules, operations).
 * Version:           0.22.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce, dokan-lite
 * Author:            Supermall
 * License:           GPL-2.0-or-later
 * Text Domain:       supermall-core
 * WC requires at least: 11.0
 *
 * @package Supermall
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'SUPERMALL_CORE_VERSION', '0.22.0' );
define( 'SUPERMALL_CORE_FILE', __FILE__ );
define( 'SUPERMALL_CORE_DIR', __DIR__ );

// PSR-4 autoloader for the Supermall\ namespace (no runtime Composer dependency).
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Supermall\\';
		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = SUPERMALL_CORE_DIR . '/src/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// Declare compatibility with WooCommerce HPOS and the cart/checkout blocks.
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SUPERMALL_CORE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SUPERMALL_CORE_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( \Supermall\Plugin::class, 'activate' ) );

add_action( 'plugins_loaded', array( \Supermall\Plugin::class, 'boot' ), 20 );
