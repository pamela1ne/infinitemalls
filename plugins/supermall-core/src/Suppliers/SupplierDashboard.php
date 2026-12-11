<?php
/**
 * The supplier dashboard: what suppliers see and may open (Phase 6 step 2).
 *
 * Dokan Lite 5.3.8's dashboard, checked on the local store 2026-12-11 as a test supplier:
 * - menu: Dashboard, Products, Orders, Withdraw, Settings (Store, Payment), plus a "Visit Store" link;
 * - the Dashboard page shows Dokan's figures: a "Balance", total and net sales, marketplace commission, discounts.
 *   They follow Dokan's commission model on retail prices, which is not how suppliers are paid here (cost × qty,
 *   decision D2) and shows retail amounts suppliers should not see;
 * - Withdraw lets a supplier request payouts; Settings lets them change their store name, address, banner and the
 *   bank details payouts go to. The platform pays suppliers on a schedule (Phase 7) and keeps supplier and payout
 *   details itself, so these are admin-only;
 * - Dokan points the Orders menu link at /dashboard/new/#orders (its newer React dashboard).
 *
 * Suppliers get Dokan's classic PHP pages only: the React dashboard is a second interface over the same data with
 * its own client-side pages (including withdraw and settings), and step 4 adapts the order pages through Dokan's
 * template files, which the classic pages use.
 *
 * For suppliers (not admins) this class: keeps only Overview, Products and Orders in the menu; replaces the Dashboard
 * figures with counts (orders to prepare, products on sale / waiting for review / out of stock), no money; sends
 * the other dashboard pages back to the Overview; refuses the matching AJAX actions and REST routes; and restyles
 * the dashboard in the store's colours. The matching Dokan capabilities are removed in SupplierAccess.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

/**
 * Shapes and locks down the Dokan supplier dashboard.
 */
final class SupplierDashboard {

	/** Dokan menu entries suppliers keep (classic pages, no React route). */
	public const MENUS = array( 'dashboard', 'products', 'orders' );

	/** Dokan dashboard pages (query vars) suppliers may not open. */
	public const BLOCKED_PAGES = array( 'withdraw', 'withdraw-requests', 'reverse-withdrawal', 'settings', 'account-migration', 'new' );

	/** Dokan AJAX actions behind the blocked pages. */
	public const BLOCKED_AJAX = array(
		'dokan_settings',
		'dokan_handle_withdraw_request',
		'dokan_withdraw_handle_make_default_method',
		'withdraw_ajax_submission',
		'custom-header-crop',
		'dokan_reverse_withdrawal_payment_to_cart',
	);

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'dokan_get_dashboard_nav', array( self::class, 'filter_nav' ), 99 );
		add_filter( 'dokan_dashboard_nav_common_link', array( self::class, 'filter_common_links' ), 99 );
		add_action( 'template_redirect', array( self::class, 'guard_pages' ), 0 );
		add_action( 'admin_init', array( self::class, 'guard_ajax' ), 0 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_rest' ), 11, 3 );
		add_action( 'dokan_dashboard_content_before', array( self::class, 'replace_overview' ), 1 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
	}

	/**
	 * Whether the current user is a supplier (and not an admin).
	 */
	public static function current_is_supplier(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user = wp_get_current_user();
		return SupplierAccess::is_supplier( (array) $user->roles, (array) $user->allcaps );
	}

	/**
	 * The supplier menu: Overview, Products, Orders.
	 *
	 * @param array<string, mixed> $menus Dokan menu entries by key.
	 * @return array<string, mixed>
	 */
	public static function supplier_nav( array $menus ): array {
		$menus = array_intersect_key( $menus, array_flip( self::MENUS ) );
		foreach ( $menus as $key => $menu ) {
			// Keep Dokan's classic PHP pages: without a React route Dokan does not send the link to /dashboard/new/.
			if ( is_array( $menu ) ) {
				unset( $menus[ $key ]['react_route'] );
			}
		}
		if ( isset( $menus['dashboard'] ) && is_array( $menus['dashboard'] ) ) {
			$menus['dashboard']['title'] = __( 'Overview', 'supermall-core' );
		}
		return $menus;
	}

	/**
	 * Filter callback for dokan_get_dashboard_nav.
	 *
	 * @param mixed $menus Dokan menu entries.
	 * @return mixed
	 */
	public static function filter_nav( $menus ) {
		return ( is_array( $menus ) && self::current_is_supplier() ) ? self::supplier_nav( $menus ) : $menus;
	}

	/**
	 * Menu footer links for suppliers: account details and sign out (no "Visit Store": store pages are closed).
	 *
	 * @param string $account_url Edit-account URL.
	 * @param string $logout_url  Sign-out URL.
	 */
	public static function common_links( string $account_url, string $logout_url ): string {
		return '<li class="dokan-common-links dokan-clearfix">'
			. '<a title="' . esc_attr__( 'Account details', 'supermall-core' ) . '" class="tips" data-placement="top" href="' . esc_url( $account_url ) . '"><i class="fas fa-user"></i></a>'
			. '<a title="' . esc_attr__( 'Sign out', 'supermall-core' ) . '" class="tips" data-placement="top" href="' . esc_url( $logout_url ) . '"><i class="fas fa-power-off"></i></a>'
			. '</li>';
	}

	/**
	 * Filter callback for dokan_dashboard_nav_common_link.
	 *
	 * @param mixed $links Dokan's links HTML.
	 * @return mixed
	 */
	public static function filter_common_links( $links ) {
		if ( ! self::current_is_supplier() || ! function_exists( 'dokan_get_navigation_url' ) ) {
			return $links;
		}
		return self::common_links( (string) dokan_get_navigation_url( 'edit-account' ), wp_logout_url( home_url() ) );
	}

	/**
	 * Whether a dashboard request opens a page suppliers may not use.
	 *
	 * @param array<string, mixed> $query_vars The request's query variables.
	 */
	public static function page_blocked( array $query_vars ): bool {
		return array() !== array_intersect( array_keys( $query_vars ), self::BLOCKED_PAGES );
	}

	/**
	 * Sends suppliers from blocked dashboard pages back to the Overview.
	 */
	public static function guard_pages(): void {
		global $wp;
		if ( ! self::current_is_supplier() || ! function_exists( 'dokan_is_seller_dashboard' ) || ! dokan_is_seller_dashboard() ) {
			return;
		}
		$vars = ( is_object( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars ) ) ? $wp->query_vars : array();
		if ( self::page_blocked( $vars ) ) {
			wp_safe_redirect( (string) dokan_get_navigation_url() );
			exit;
		}
	}

	/**
	 * Refuses the blocked AJAX actions for suppliers.
	 */
	public static function guard_ajax(): void {
		if ( ! wp_doing_ajax() || ! self::current_is_supplier() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads the action name to refuse it.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( in_array( $action, self::BLOCKED_AJAX, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Not available.', 'supermall-core' ) ), 403 );
		}
	}

	/**
	 * Rule for Dokan REST routes a supplier may use: no payouts, store or payment settings, and no changes to store
	 * records (reading their own store record stays allowed by SupplierPrivacy).
	 *
	 * @param string $route  REST route.
	 * @param string $method HTTP method.
	 */
	public static function supplier_route_allowed( string $route, string $method ): bool {
		$route = rtrim( $route, '/' );
		if ( preg_match( '#^/dokan/v\d+/(withdraw|reverse-withdrawal|settings|vendor-settings)(/|$)#', $route ) ) {
			return false;
		}
		if ( preg_match( '#^/dokan/v\d+/reports/withdraws(/|$)#', $route ) ) {
			return false;
		}
		if ( preg_match( '#^/dokan/v\d+/stores(/|$)#', $route ) && 'GET' !== strtoupper( $method ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Refuses blocked Dokan REST routes for suppliers.
	 *
	 * @param mixed $result  Earlier result (null to continue).
	 * @param mixed $server  WP_REST_Server.
	 * @param mixed $request WP_REST_Request.
	 * @return mixed
	 */
	public static function guard_rest( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || ! method_exists( $request, 'get_method' ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		if ( ! str_starts_with( $route, '/dokan/' ) || ! self::current_is_supplier() ) {
			return $result;
		}
		if ( ! self::supplier_route_allowed( $route, (string) $request->get_method() ) ) {
			return new \WP_Error( 'supermall_forbidden', __( 'Sorry, you are not allowed to do that.', 'supermall-core' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * The Overview cards: label, count and link for each.
	 *
	 * @param array<string, int>    $counts Keys: to_prepare, on_sale, in_review, out_of_stock.
	 * @param array<string, string> $urls   Keys: orders, products.
	 * @return list<array{label: string, count: int, url: string}>
	 */
	public static function overview_cards( array $counts, array $urls ): array {
		$orders   = $urls['orders'] ?? '';
		$products = $urls['products'] ?? '';
		return array(
			array(
				'label' => __( 'Orders to prepare', 'supermall-core' ),
				'count' => (int) ( $counts['to_prepare'] ?? 0 ),
				'url'   => add_query_arg( 'order_status', 'wc-processing', $orders ),
			),
			array(
				'label' => __( 'Products on sale', 'supermall-core' ),
				'count' => (int) ( $counts['on_sale'] ?? 0 ),
				'url'   => add_query_arg( 'post_status', 'publish', $products ),
			),
			array(
				'label' => __( 'Waiting for review', 'supermall-core' ),
				'count' => (int) ( $counts['in_review'] ?? 0 ),
				'url'   => add_query_arg( 'post_status', 'pending', $products ),
			),
			array(
				'label' => __( 'Out of stock', 'supermall-core' ),
				'count' => (int) ( $counts['out_of_stock'] ?? 0 ),
				'url'   => add_query_arg( 'post_status', 'outofstock', $products ),
			),
		);
	}

	/**
	 * On the supplier dashboard, swaps Dokan's widgets and figures for the Overview.
	 */
	public static function replace_overview(): void {
		if ( ! self::current_is_supplier() ) {
			return;
		}
		remove_all_actions( 'dokan_dashboard_before_widgets' );
		remove_all_actions( 'dokan_dashboard_left_widgets' );
		remove_all_actions( 'dokan_dashboard_right_widgets' );
		add_action( 'dokan_dashboard_before_widgets', array( self::class, 'render_overview' ) );
	}

	/**
	 * Counts for the current supplier.
	 *
	 * @param int $supplier_id Supplier user ID.
	 * @return array<string, int>
	 */
	private static function counts( int $supplier_id ): array {
		$orders   = function_exists( 'dokan_count_orders' ) ? (array) dokan_count_orders( $supplier_id ) : array();
		$products = function_exists( 'dokan_count_posts' ) ? (array) dokan_count_posts( 'product', $supplier_id ) : array();
		$stock    = new \WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => array( 'publish', 'pending', 'draft', 'private' ),
				'author'                 => $supplier_id,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One bounded count per page view, one supplier.
				'meta_query'             => array(
					array(
						'key'   => '_stock_status',
						'value' => 'outofstock',
					),
				),
			)
		);
		return array(
			'to_prepare'   => (int) ( $orders['wc-processing'] ?? 0 ),
			'on_sale'      => (int) ( $products['publish'] ?? 0 ),
			'in_review'    => (int) ( $products['pending'] ?? 0 ),
			'out_of_stock' => (int) $stock->found_posts,
		);
	}

	/**
	 * Prints the supplier Overview.
	 */
	public static function render_overview(): void {
		$user  = wp_get_current_user();
		$cards = self::overview_cards(
			self::counts( (int) $user->ID ),
			array(
				'orders'   => (string) dokan_get_navigation_url( 'orders' ),
				'products' => (string) dokan_get_navigation_url( 'products' ),
			)
		);
		echo '<section class="sm-supplier-overview" aria-labelledby="sm-overview-title">';
		echo '<h2 id="sm-overview-title">' . esc_html__( 'Overview', 'supermall-core' ) . '</h2>';
		/* translators: %s: the supplier's display name */
		echo '<p class="sm-supplier-overview__hello">' . esc_html( sprintf( __( 'Hello, %s.', 'supermall-core' ), $user->display_name ) ) . '</p>';
		echo '<ul class="sm-supplier-overview__cards">';
		foreach ( $cards as $card ) {
			printf(
				'<li><a href="%1$s"><span class="sm-supplier-overview__count">%2$s</span><span class="sm-supplier-overview__label">%3$s</span></a></li>',
				esc_url( $card['url'] ),
				esc_html( number_format_i18n( $card['count'] ) ),
				esc_html( $card['label'] )
			);
		}
		echo '</ul></section>';
	}

	/**
	 * Loads the dashboard styles on the supplier dashboard.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'dokan_is_seller_dashboard' ) || ! dokan_is_seller_dashboard() ) {
			return;
		}
		wp_enqueue_style(
			'supermall-supplier-dashboard',
			plugins_url( 'assets/css/supplier-dashboard.css', SUPERMALL_CORE_FILE ),
			array(),
			SUPERMALL_CORE_VERSION
		);
	}
}
