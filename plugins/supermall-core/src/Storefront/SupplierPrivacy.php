<?php
/**
 * Closes the public routes that reveal suppliers (Phase 6 step 0).
 *
 * Found by an anonymous probe of the local store, 2026-12-11 (WordPress 7.2, Dokan Lite 5.3.8):
 * - Dokan REST: /dokan/v1/stores (every store name), /stores/{id}, /stores/{id}/products, and product lists
 *   that include each product's owner ID (post_author); 216 GET routes in dokan/v1–v3 and wp/v2 were checked;
 * - WordPress: /wp/v2/users (user logins, also the admin's), author archives (/author/<login>/, ?author=N),
 *   the users sitemap and oEmbed previews (author_name = the supplier's login);
 * - Dokan pages: store pages (/store/<login>/) and the "Store List" page;
 * - Dokan public AJAX actions (nonce-protected, blocked here as a second layer).
 *
 * Admins (manage_woocommerce) keep access; suppliers keep the Dokan routes their dashboard needs, but not other
 * suppliers' stores.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Hides supplier identity from the public, customers and other suppliers.
 */
final class SupplierPrivacy {

	/**
	 * Dokan AJAX actions that serve the public store directory, store search, store URL checks and supplier
	 * contact forms. None is used by this store.
	 */
	public const BLOCKED_AJAX = array(
		'dokan_seller_listing_search',
		'dokan_store_product_search_action',
		'dokan_contact_seller',
		'shop_url',
		'dokan_pageview',
	);

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_rest' ), 10, 3 );
		add_filter( 'request', array( self::class, 'guard_request' ), 1 );
		add_action( 'template_redirect', array( self::class, 'guard_store_list_page' ), 0 );
		add_filter( 'oembed_response_data', array( self::class, 'oembed_author' ), 10 );
		add_filter( 'the_author', array( self::class, 'feed_author' ), 99 );
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'no_users_sitemap' ), 10, 2 );
		add_action( 'admin_init', array( self::class, 'guard_ajax' ), 0 );
	}

	/**
	 * Refuses Dokan and user REST routes the current user may not see.
	 *
	 * @param mixed $result  Earlier result (null to continue).
	 * @param mixed $server  WP_REST_Server.
	 * @param mixed $request WP_REST_Request.
	 * @return mixed
	 */
	public static function guard_rest( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		$user  = get_current_user_id();
		$staff = current_user_can( 'manage_woocommerce' );
		if ( str_starts_with( $route, '/dokan/' ) ) {
			$vendor = ( $user && current_user_can( 'dokandar' ) ) ? $user : 0;
			if ( ! self::dokan_route_allowed( $route, $staff, $vendor ) ) {
				return self::forbidden();
			}
		} elseif ( str_starts_with( $route, '/wp/v2/users' ) ) {
			if ( ! self::users_route_allowed( $route, current_user_can( 'list_users' ), $user ) ) {
				return self::forbidden();
			}
		}
		return $result;
	}

	/**
	 * Rule for Dokan REST routes: admins all; suppliers all except the store directory, other suppliers' stores
	 * and the storefront product lists (they carry other suppliers' IDs); everyone else none.
	 *
	 * @param string $route     REST route, e.g. "/dokan/v1/stores/2".
	 * @param bool   $staff     Current user can manage WooCommerce.
	 * @param int    $vendor_id Current user's ID if they are a supplier, else 0.
	 */
	public static function dokan_route_allowed( string $route, bool $staff, int $vendor_id ): bool {
		if ( $staff ) {
			return true;
		}
		if ( $vendor_id <= 0 ) {
			return false;
		}
		$route = rtrim( $route, '/' );
		if ( preg_match( '#^/dokan/v\d+/stores$#', $route ) ) {
			return false;
		}
		if ( preg_match( '#^/dokan/v\d+/stores/(\d+)(/|$)#', $route, $m ) && (int) $m[1] !== $vendor_id ) {
			return false;
		}
		if ( preg_match( '#^/dokan/v\d+/products/(best_selling|featured|latest|top_rated|\d+/related)$#', $route ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Rule for /wp/v2/users: only users who may list users; a signed-in user may read their own record, as "me" or
	 * by their own ID (Dokan's dashboard reads /users/<own id>; fixed 2026-12-11, step 0 had allowed only "me").
	 *
	 * @param string $route      REST route.
	 * @param bool   $list_users Current user can list users.
	 * @param int    $user_id    Current user's ID (0 when signed out).
	 */
	public static function users_route_allowed( string $route, bool $list_users, int $user_id ): bool {
		if ( $list_users ) {
			return true;
		}
		if ( $user_id <= 0 || 1 !== preg_match( '#^/wp/v2/users/(me|\d+)/?$#', $route, $m ) ) {
			return false;
		}
		return 'me' === $m[1] || (int) $m[1] === $user_id;
	}

	/**
	 * Author archives (everyone) and Dokan store pages (all but admins) become "not found".
	 *
	 * @param mixed $vars Parsed query variables.
	 * @return mixed
	 */
	public static function guard_request( $vars ) {
		if ( ! is_array( $vars ) ) {
			return $vars;
		}
		$store_var = function_exists( 'dokan_get_option' ) ? (string) dokan_get_option( 'custom_store_url', 'dokan_general', 'store' ) : 'store';
		return self::hide_query( $vars, $store_var, current_user_can( 'manage_woocommerce' ) );
	}

	/**
	 * The rule for guard_request(), without WordPress.
	 *
	 * @param array<string, mixed> $vars      Query variables.
	 * @param string               $store_var Dokan store query variable.
	 * @param bool                 $staff     Current user can manage WooCommerce.
	 * @return array<string, mixed>
	 */
	public static function hide_query( array $vars, string $store_var, bool $staff ): array {
		if ( isset( $vars['author'] ) || isset( $vars['author_name'] ) ) {
			return array( 'error' => '404' );
		}
		if ( ! $staff && '' !== $store_var && isset( $vars[ $store_var ] ) ) {
			return array( 'error' => '404' );
		}
		return $vars;
	}

	/**
	 * Dokan's "Store List" page answers "not found" for everyone but admins (migration 0014 also unpublishes it).
	 */
	public static function guard_store_list_page(): void {
		if ( ! function_exists( 'dokan_get_option' ) || current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$page_id = (int) dokan_get_option( 'store_listing', 'dokan_pages', 0 );
		if ( $page_id && is_page( $page_id ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * The oEmbed preview names the store, not the user who owns the post (a supplier for their products).
	 *
	 * @param mixed $data oEmbed response data.
	 * @return mixed
	 */
	public static function oembed_author( $data ) {
		if ( is_array( $data ) && isset( $data['author_name'] ) ) {
			$data['author_name'] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			$data['author_url']  = home_url( '/' );
		}
		return $data;
	}

	/**
	 * Author name shown for a post: in feeds, products carry the store name (the post author is their supplier).
	 * Found in Phase 6 step 3 testing: /feed/?post_type=product listed a supplier's login as dc:creator.
	 *
	 * @param bool   $is_feed   Whether a feed is being built.
	 * @param string $post_type Current post type.
	 * @param string $author    Author name WordPress would show.
	 * @param string $store     Store name.
	 */
	public static function feed_author_name( bool $is_feed, string $post_type, string $author, string $store ): string {
		return $is_feed && in_array( $post_type, array( 'product', 'product_variation' ), true ) ? $store : $author;
	}

	/**
	 * Applies feed_author_name to the_author.
	 *
	 * @param mixed $author Author display name.
	 * @return mixed
	 */
	public static function feed_author( $author ) {
		if ( ! is_feed() ) {
			return $author;
		}
		return self::feed_author_name( true, (string) get_post_type(), is_string( $author ) ? $author : '', wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	}

	/**
	 * No users sitemap (it lists every author, suppliers included).
	 *
	 * @param mixed  $provider Sitemap provider.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public static function no_users_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Refuses Dokan's public store-directory and contact AJAX actions for everyone but admins.
	 */
	public static function guard_ajax(): void {
		if ( ! wp_doing_ajax() || current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads the action name to refuse it.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( in_array( $action, self::BLOCKED_AJAX, true ) ) {
			wp_send_json_error( null, 403 );
		}
	}

	/**
	 * REST error used for refused routes.
	 */
	private static function forbidden(): \WP_Error {
		return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'supermall-core' ), array( 'status' => rest_authorization_required_code() ) );
	}
}
