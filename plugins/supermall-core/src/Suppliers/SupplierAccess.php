<?php
/**
 * Supplier accounts: what a supplier may do, and how they sign in (Phase 6 step 1).
 *
 * Dokan Lite 5.3.8 gives its "seller" role WordPress and WooCommerce capabilities that a supplier of a unified
 * store must not have. Checked on the local store, 2026-12-11, signed in as a test supplier:
 * - publish_posts / edit_posts (and delete/edit published posts): could create blog posts on the store
 *   (REST POST /wp/v2/posts → 201);
 * - moderate_comments: could read every comment and product review with the reviewer's email address
 *   (REST GET /wp/v2/comments?context=edit → 200);
 * - manage_categories, manage_product_terms, delete_product_terms: could change the store's categories;
 * - edit_shop_orders: WooCommerce's capability for its admin order screens and order/customer AJAX tools.
 * None of these is checked by Dokan's supplier dashboard, which uses its own dokan_* and *_products capabilities.
 *
 * The capabilities are removed at check time (user_has_cap) instead of editing the role in the database, because
 * Dokan re-adds them when it reinstalls or upgrades its roles. Admins (manage_woocommerce) are never trimmed.
 *
 * Photo uploads: WooCommerce sends anyone without edit_posts away from wp-admin, which also caught the two upload
 * endpoints Dokan's product form uses (async-upload.php, media-upload.php). Those two stay open to suppliers, as Dokan
 * intends; WordPress still requires upload_files there, and Dokan still blocks every other wp-admin page.
 *
 * Sign-in: suppliers cannot reach wp-admin (Dokan blocks it for sellers while HPOS is on), so they cannot set up
 * an authenticator app on the Two Factor profile screen. The Two Factor plugin's email code method needs no set-up,
 * so it is always switched on for suppliers: every supplier sign-in needs the code sent to their email.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

/**
 * Trims the supplier role and requires two-step sign-in for suppliers.
 */
final class SupplierAccess {

	/** Dokan's supplier role. */
	public const ROLE = 'seller';

	/** Two Factor plugin's email code method (class name is the method key). */
	public const EMAIL_METHOD = 'Two_Factor_Email';

	/** The wp-admin endpoints the supplier dashboard uploads product photos through. */
	public const UPLOAD_SCRIPTS = array( 'async-upload.php', 'media-upload.php' );

	/**
	 * Capabilities a supplier never gets, whatever the role in the database says.
	 */
	public const DENIED_CAPS = array(
		'publish_posts',
		'edit_posts',
		'delete_posts',
		'edit_published_posts',
		'delete_published_posts',
		'edit_others_posts',
		'delete_others_posts',
		'edit_private_posts',
		'manage_categories',
		'moderate_comments',
		'manage_product_terms',
		'edit_product_terms',
		'delete_product_terms',
		'edit_shop_orders',
		'edit_others_shop_orders',
		'unfiltered_html',
		// Step 2: payouts and store/payment settings are run by the platform, not by suppliers.
		'dokan_view_withdraw_menu',
		'dokan_manage_withdraw',
		'dokan_view_store_settings_menu',
		'dokan_view_store_payment_menu',
		'dokan_view_store_shipping_menu',
		'dokan_view_store_social_menu',
		'dokan_view_store_seo_menu',
		// Step 3: only the store publishes products; bulk import/export/duplicate bypass the review flow.
		'publish_products',
		'dokan_import_product',
		'dokan_export_product',
		'dokan_duplicate_product',
	);

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'filter_caps' ), 10, 4 );
		add_filter( 'two_factor_enabled_providers_for_user', array( self::class, 'filter_two_factor' ), 10, 2 );
		add_filter( 'woocommerce_prevent_admin_access', array( self::class, 'filter_admin_access' ), 20 );
	}

	/**
	 * Whether WooCommerce should still turn this request away from wp-admin.
	 *
	 * @param bool   $prevent     WooCommerce's decision.
	 * @param bool   $is_supplier Whether the user is a supplier.
	 * @param string $script      File name of the wp-admin script requested.
	 */
	public static function prevent_admin_access( bool $prevent, bool $is_supplier, string $script ): bool {
		if ( $prevent && $is_supplier && in_array( $script, self::UPLOAD_SCRIPTS, true ) ) {
			return false;
		}
		return $prevent;
	}

	/**
	 * Filter callback for woocommerce_prevent_admin_access.
	 *
	 * @param mixed $prevent WooCommerce's decision.
	 * @return mixed
	 */
	public static function filter_admin_access( $prevent ) {
		if ( true !== $prevent || ! isset( $_SERVER['SCRIPT_FILENAME'] ) ) {
			return $prevent;
		}
		$user = wp_get_current_user();
		return self::prevent_admin_access(
			true,
			self::is_supplier( (array) $user->roles, (array) $user->allcaps ),
			basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) )
		);
	}

	/**
	 * Whether a user with these roles and capabilities is a supplier (and not an admin).
	 *
	 * @param string[]            $roles   The user's roles.
	 * @param array<string, bool> $allcaps The user's capabilities.
	 */
	public static function is_supplier( array $roles, array $allcaps ): bool {
		return in_array( self::ROLE, $roles, true ) && empty( $allcaps['manage_woocommerce'] );
	}

	/**
	 * Removes the denied capabilities from a supplier.
	 *
	 * @param array<string, bool> $allcaps The user's capabilities.
	 * @param string[]            $roles   The user's roles.
	 * @return array<string, bool>
	 */
	public static function trim_caps( array $allcaps, array $roles ): array {
		if ( ! self::is_supplier( $roles, $allcaps ) ) {
			return $allcaps;
		}
		foreach ( self::DENIED_CAPS as $cap ) {
			unset( $allcaps[ $cap ] );
		}
		return $allcaps;
	}

	/**
	 * Filter callback for user_has_cap.
	 *
	 * @param mixed $allcaps The user's capabilities.
	 * @param mixed $caps    Capabilities being checked.
	 * @param mixed $args    Arguments of the check.
	 * @param mixed $user    The WP_User.
	 * @return mixed
	 */
	public static function filter_caps( $allcaps, $caps, $args, $user ) {
		unset( $caps, $args );
		if ( ! is_array( $allcaps ) || ! is_object( $user ) || ! isset( $user->roles ) || ! is_array( $user->roles ) ) {
			return $allcaps;
		}
		return self::trim_caps( $allcaps, $user->roles );
	}

	/**
	 * Adds the email code method to a supplier's two-step sign-in methods.
	 *
	 * @param string[] $enabled     Methods the user has switched on.
	 * @param bool     $is_supplier Whether the user is a supplier.
	 * @return string[]
	 */
	public static function with_email_method( array $enabled, bool $is_supplier ): array {
		if ( $is_supplier && ! in_array( self::EMAIL_METHOD, $enabled, true ) ) {
			$enabled[] = self::EMAIL_METHOD;
		}
		return array_values( $enabled );
	}

	/**
	 * Filter callback for two_factor_enabled_providers_for_user.
	 *
	 * @param mixed $enabled Methods the user has switched on.
	 * @param mixed $user_id User ID.
	 * @return mixed
	 */
	public static function filter_two_factor( $enabled, $user_id ) {
		if ( ! is_array( $enabled ) || ! is_numeric( $user_id ) ) {
			return $enabled;
		}
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return $enabled;
		}
		return self::with_email_method( $enabled, self::is_supplier( (array) $user->roles, (array) $user->allcaps ) );
	}
}
