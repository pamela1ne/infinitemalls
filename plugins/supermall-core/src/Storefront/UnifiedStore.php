<?php
/**
 * Keeps supplier identity off customer-facing screens.
 *
 * Hooks verified against Dokan Lite 5.3.8 (includes/wc-template.php, includes/wc-functions.php,
 * includes/Shipping/Hooks.php, includes/Order/EmailHooks.php, includes/Frontend/MyAccount/BecomeAVendor.php,
 * includes/Registration.php).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Removes Dokan's supplier name/link output from product tabs, cart lines, order item lines, the customer's
 * order page ("Sub Orders"), checkout shipping lines ("Shipping: <shop name>") and customer-note emails
 * (Reply-To: supplier email), and stops customers turning their account into a supplier account.
 * Admin screens and supplier dashboards are not affected.
 */
final class UnifiedStore {

	/**
	 * Product tab keys Dokan adds that name or link to a supplier.
	 */
	public const SUPPLIER_TABS = array( 'seller', 'more_seller_product' );

	/**
	 * Dokan callbacks that print the supplier, as hook => [callback, priority].
	 *
	 * @var array<int, array{0: string, 1: string, 2: int}>
	 */
	public const SUPPLIER_CALLBACKS = array(
		array( 'woocommerce_get_item_data', 'dokan_product_seller_info', 10 ),
		array( 'woocommerce_order_item_meta_start', 'dokan_attach_vendor_name', 10 ),
		array( 'woocommerce_order_details_after_order_table', 'dokan_order_show_suborders', 10 ),
		// Hidden "shop name / shop URL / phone" supplier sign-up fields in the customer registration form (Dokan Lite
		// 5.3.8 template-tags.php). Supplier onboarding is private (Phase 6).
		array( 'woocommerce_register_form', 'dokan_seller_reg_form_fields', 10 ),
	);

	/**
	 * Dokan object methods to unhook, as [hook, class, method, priority]. Dokan creates these objects on 'init'.
	 *
	 * Shipping: without the per-supplier split the cart has one shipping package, so one fee per order (D3).
	 *
	 * @var array<int, array{0: string, 1: string, 2: string, 3: int}>
	 */
	public const SUPPLIER_METHODS = array(
		array( 'woocommerce_cart_shipping_packages', 'WeDevs\\Dokan\\Shipping\\Hooks', 'split_shipping_packages', 10 ),
		array( 'woocommerce_checkout_create_order_shipping_item', 'WeDevs\\Dokan\\Shipping\\Hooks', 'add_shipping_pack_meta', 10 ),
		array( 'woocommerce_shipping_package_name', 'WeDevs\\Dokan\\Shipping\\Hooks', 'change_shipping_pack_name', 10 ),
		array( 'woocommerce_email_headers', 'WeDevs\\Dokan\\Order\\EmailHooks', 'add_reply_to_vendor_email_on_wc_customer_note_mail', 10 ),
		array( 'template_redirect', 'WeDevs\\Dokan\\Frontend\\MyAccount\\BecomeAVendor', 'become_a_seller_form_handler', 10 ),
		array( 'woocommerce_after_my_account', 'WeDevs\\Dokan\\Frontend\\MyAccount\\BecomeAVendor', 'render_become_a_vendor_section', 10 ),
		array( 'woocommerce_account_account-migration_endpoint', 'WeDevs\\Dokan\\Frontend\\MyAccount\\BecomeAVendor', 'load_customer_to_vendor_update_template', 10 ),
	);

	/**
	 * Hooks registration. Dokan registers its callbacks when its files load, before 'init'.
	 */
	public function register(): void {
		add_filter( 'woocommerce_product_tabs', array( self::class, 'filter_tabs' ), 99 );
		add_action( 'init', array( self::class, 'remove_supplier_callbacks' ), 1 );
		add_action( 'wp_loaded', array( self::class, 'remove_supplier_methods' ), 1 );
		// Until supplier onboarding (Phase 6), nobody signs up as a supplier; the admin creates supplier accounts.
		add_filter( 'dokan_register_user_role', array( self::class, 'customer_role_only' ), 99 );
		add_action( 'woocommerce_register_form', array( self::class, 'customer_role_field' ) );
	}

	/**
	 * Dokan's sign-up check requires a posted `role` (Dokan Lite 5.3.8, Registration::validate_registration()), which
	 * its removed template used to print as a hidden "customer" field. Print only that field; any other value is
	 * still refused because customer_role_only() limits the allowed roles.
	 */
	public static function customer_role_field(): void {
		echo '<input type="hidden" name="role" value="customer" />';
	}

	/**
	 * Registration may only create customers.
	 *
	 * @param mixed $roles Roles Dokan would accept.
	 * @return string[]
	 */
	public static function customer_role_only( $roles ): array {
		unset( $roles );
		return array( 'customer' );
	}

	/**
	 * Unhooks Dokan object methods that show suppliers to customers.
	 */
	public static function remove_supplier_methods(): void {
		global $wp_filter;
		foreach ( self::SUPPLIER_METHODS as list( $hook, $class_name, $method, $priority ) ) {
			if ( ! isset( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks[ $priority ] ) ) {
				continue;
			}
			foreach ( self::matching( $wp_filter[ $hook ]->callbacks[ $priority ], $class_name, $method ) as $callback ) {
				remove_filter( $hook, $callback, $priority );
			}
		}
	}

	/**
	 * Callbacks in one priority level of a WP_Hook that are $method on an instance of $class_name.
	 *
	 * @param mixed  $level  WP_Hook::$callbacks[ $priority ]: id => [function, accepted_args].
	 * @param string $class_name Class name.
	 * @param string $method Method name.
	 * @return array<int, array{0: object, 1: string}>
	 */
	public static function matching( $level, string $class_name, string $method ): array {
		$out = array();
		foreach ( is_array( $level ) ? $level : array() as $entry ) {
			$function = is_array( $entry ) ? ( $entry['function'] ?? null ) : null;
			if ( is_array( $function ) && 2 === count( $function ) && is_object( $function[0] ) && $function[0] instanceof $class_name && $method === $function[1] ) {
				$out[] = array( $function[0], $method );
			}
		}
		return $out;
	}

	/**
	 * Removes supplier tabs whatever Dokan's settings say.
	 *
	 * @param mixed $tabs Product tabs.
	 * @return mixed
	 */
	public static function filter_tabs( $tabs ) {
		if ( ! is_array( $tabs ) ) {
			return $tabs;
		}
		foreach ( self::SUPPLIER_TABS as $key ) {
			unset( $tabs[ $key ] );
		}
		return $tabs;
	}

	/**
	 * Unhooks Dokan's cart "Vendor" line, order-item "Vendor:" link, the customer's "Sub Orders" table and the
	 * supplier fields in the registration form.
	 */
	public static function remove_supplier_callbacks(): void {
		foreach ( self::SUPPLIER_CALLBACKS as list( $hook, $callback, $priority ) ) {
			remove_filter( $hook, $callback, $priority );
		}
	}
}
