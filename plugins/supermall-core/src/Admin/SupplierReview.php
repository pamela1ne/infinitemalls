<?php
/**
 * WooCommerce → Supplier review (Phase 6 step 6): one admin page for what suppliers send and what it costs.
 *
 * Approved plan (2026-12-11): "Admin tools: product approval queue, cost vs retail margin per product, cost-change
 * approvals, audit log." Tabs:
 * - Waiting: new products from suppliers (pending review; pricing and publishing stay on WooCommerce's own product
 *   screen) and cost changes waiting for approval, with Approve / Reject;
 * - Margins: every sellable product and size with retail price, approved cost and margin, lowest margin first;
 * - Change log: the audit log (who, when, what, before, after).
 * Store managers only (manage_woocommerce); every change is a POST with a nonce per item.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

use Supermall\Audit\AuditLog;
use Supermall\Suppliers\ProductRules;

/**
 * The Supplier review admin page.
 */
final class SupplierReview {

	/**
	 * Page slug.
	 */
	public const SLUG = 'supermall-supplier-review';

	/**
	 * Rows per page.
	 */
	public const PER_PAGE = 50;

	/**
	 * Nonce action prefix for Approve / Reject.
	 */
	public const NONCE = 'supermall_cost_review_';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_post_supermall_cost_review', array( self::class, 'handle_decision' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'style' ) );
	}

	/**
	 * Whether the current user may use the page.
	 */
	private static function allowed(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Page URL.
	 *
	 * @param array<string, string|int> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Adds the page under WooCommerce, with the number of items waiting.
	 */
	public static function menu(): void {
		if ( ! self::allowed() ) {
			return;
		}
		$waiting = self::count_pending_products() + self::count_pending_costs();
		$label   = __( 'Supplier review', 'supermall-core' );
		if ( $waiting > 0 ) {
			$label .= ' <span class="awaiting-mod"><span class="pending-count">' . esc_html( number_format_i18n( $waiting ) ) . '</span></span>';
		}
		add_submenu_page( 'woocommerce', __( 'Supplier review', 'supermall-core' ), $label, 'manage_woocommerce', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Page styles (only on this page).
	 *
	 * @param mixed $hook Admin page hook.
	 */
	public static function style( $hook ): void {
		if ( ! is_string( $hook ) || ! str_ends_with( $hook, self::SLUG ) ) {
			return;
		}
		wp_register_style( 'supermall-supplier-review', false, array(), SUPERMALL_CORE_VERSION );
		wp_enqueue_style( 'supermall-supplier-review' );
		wp_add_inline_style(
			'supermall-supplier-review',
			'.sm-review .sm-review__actions form{display:inline-block;margin:0 .25rem .25rem 0}'
			. '.sm-review .sm-neg{color:#b32d2e;font-weight:600}'
			. '.sm-review .sm-missing{color:#996800;font-weight:600}'
			. '.sm-review td.num,.sm-review th.num{text-align:right;white-space:nowrap}'
			. '.sm-review .tablenav{height:auto;margin:.5rem 0}'
			. '.sm-review h2{margin-top:1.5rem}'
		);
	}

	/**
	 * Number of products waiting for review.
	 */
	public static function count_pending_products(): int {
		$counts = wp_count_posts( 'product' );
		return (int) ( $counts->pending ?? 0 );
	}

	/**
	 * Number of products and sizes with a cost waiting for approval.
	 */
	public static function count_pending_costs(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- indexed meta_key count for the admin menu.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_status NOT IN ('trash', 'auto-draft')",
				$wpdb->postmeta,
				$wpdb->posts,
				ProductRules::PENDING_META
			)
		);
	}

	/**
	 * Approve / Reject a waiting cost (admin-post.php).
	 */
	public static function handle_decision(): void {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$id       = isset( $_POST['object_id'] ) ? absint( $_POST['object_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		check_admin_referer( self::NONCE . $id );
		$done = 'none';
		if ( $id > 0 && in_array( $decision, array( 'approve', 'reject' ), true ) && in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) && '' !== (string) get_post_meta( $id, ProductRules::PENDING_META, true ) ) {
			ProductCost::apply( $id, $decision, '' );
			$done = 'approve' === $decision ? 'approved' : 'rejected';
		}
		wp_safe_redirect(
			self::url(
				array(
					'tab'  => 'waiting',
					'done' => $done,
				)
			)
		);
		exit;
	}

	/**
	 * Supplier name for a user ID ("—" when the product has no supplier).
	 *
	 * @param int $user_id Post author.
	 */
	private static function supplier_name( int $user_id ): string {
		static $names = array();
		if ( ! isset( $names[ $user_id ] ) ) {
			$user = $user_id > 0 ? get_userdata( $user_id ) : false;
			if ( $user instanceof \WP_User && user_can( $user, 'manage_woocommerce' ) ) {
				$names[ $user_id ] = __( 'Store (no supplier)', 'supermall-core' );
			} elseif ( $user instanceof \WP_User && function_exists( 'dokan_is_user_seller' ) && dokan_is_user_seller( $user_id ) ) {
				$store             = function_exists( 'dokan_get_store_info' ) ? (array) dokan_get_store_info( $user_id ) : array();
				$names[ $user_id ] = '' !== (string) ( $store['store_name'] ?? '' ) ? (string) $store['store_name'] : $user->display_name;
			} else {
				$names[ $user_id ] = '—';
			}
		}
		return $names[ $user_id ];
	}

	/**
	 * Suppliers for the filter: user ID => name.
	 *
	 * @return array<int, string>
	 */
	private static function suppliers(): array {
		$users = get_users(
			array(
				'role__in' => array( 'seller' ),
				'number'   => 500,
				'orderby'  => 'display_name',
				'fields'   => array( 'ID' ),
			)
		);
		$list  = array();
		foreach ( $users as $user ) {
			$list[ (int) $user->ID ] = self::supplier_name( (int) $user->ID );
		}
		asort( $list );
		return $list;
	}

	/**
	 * Peso amount, or "—".
	 *
	 * @param string $value Stored amount.
	 */
	private static function peso( string $value ): string {
		return '' === $value || ! is_numeric( $value ) ? '—' : '₱' . number_format( (float) $value, 2 );
	}

	/**
	 * Date in the store's time zone from a UTC "Y-m-d H:i:s" or a Unix time.
	 *
	 * @param string $value Stored date.
	 */
	private static function when( string $value ): string {
		if ( '' === $value ) {
			return '—';
		}
		$ts = ctype_digit( $value ) ? (int) $value : (int) strtotime( $value . ' UTC' );
		return $ts > 0 ? wp_date( 'M j, Y g:i a', $ts ) : '—';
	}

	/**
	 * Edit link for a product or size (sizes open their product).
	 *
	 * @param int $id Post ID.
	 */
	private static function edit_link( int $id ): string {
		$product = wc_get_product( $id );
		if ( ! $product instanceof \WC_Product ) {
			/* translators: %d: post ID */
			return esc_html( sprintf( __( 'Item #%d (deleted)', 'supermall-core' ), $id ) );
		}
		$target = $product->is_type( 'variation' ) ? $product->get_parent_id() : $id;
		return '<a href="' . esc_url( (string) get_edit_post_link( $target ) ) . '">' . esc_html( wp_strip_all_tags( $product->get_name() ) ) . '</a>';
	}

	/**
	 * Pagination links.
	 *
	 * @param int                       $total   Rows.
	 * @param int                       $current Current page.
	 * @param array<string, string|int> $args    Page query arguments.
	 * @param string                    $param   Page parameter.
	 */
	private static function pages( int $total, int $current, array $args, string $param = 'paged' ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			(string) paginate_links(
				array(
					'base'    => self::url( $args + array( $param => '%#%' ) ),
					'format'  => '',
					'current' => $current,
					'total'   => $pages,
				)
			)
		);
		echo '</div></div>';
	}

	/**
	 * The page.
	 */
	public static function render(): void {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters; values are whitelisted.
		$tab  = ReviewRules::tab( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '' );
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable
		$tabs = array(
			'waiting' => __( 'Waiting for approval', 'supermall-core' ),
			'margins' => __( 'Margins', 'supermall-core' ),
			'log'     => __( 'Change log', 'supermall-core' ),
		);
		echo '<div class="wrap sm-review"><h1>' . esc_html__( 'Supplier review', 'supermall-core' ) . '</h1>';
		$notices = array(
			'approved' => __( 'Cost approved. It applies to new orders from now on.', 'supermall-core' ),
			'rejected' => __( 'Cost rejected. The approved cost stays.', 'supermall-core' ),
			'none'     => __( 'Nothing changed: that cost was no longer waiting.', 'supermall-core' ),
		);
		if ( isset( $notices[ $done ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'none' === $done ? 'warning' : 'success', esc_html( $notices[ $done ] ) );
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf( '<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>', esc_url( self::url( array( 'tab' => $key ) ) ), $key === $tab ? ' nav-tab-active' : '', $key === $tab ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
		if ( 'margins' === $tab ) {
			self::render_margins();
		} elseif ( 'log' === $tab ) {
			self::render_log();
		} else {
			self::render_waiting();
		}
		echo '</div>';
	}

	/**
	 * Waiting tab: new products and cost changes.
	 */
	private static function render_waiting(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- page numbers only.
		$ppage = isset( $_GET['ppage'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_GET['ppage'] ) ) ) : 1;
		$cpage = isset( $_GET['cpage'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_GET['cpage'] ) ) ) : 1;
		// phpcs:enable

		echo '<h2>' . esc_html__( 'New products from suppliers', 'supermall-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Open a product to check it, set its retail price and publish it. Customers cannot see or buy it until then.', 'supermall-core' ) . '</p>';
		$query = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'pending',
				'posts_per_page' => self::PER_PAGE,
				'paged'          => $ppage,
				'orderby'        => 'modified',
				'order'          => 'ASC',
			)
		);
		if ( ! $query->have_posts() ) {
			echo '<p><em>' . esc_html__( 'No products waiting.', 'supermall-core' ) . '</em></p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Product', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Supplier', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Sent', 'supermall-core' ) . '</th><th scope="col" class="num">' . esc_html__( 'Proposed cost', 'supermall-core' ) . '</th><th scope="col" class="num">' . esc_html__( 'Retail price', 'supermall-core' ) . '</th></tr></thead><tbody>';
			foreach ( $query->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}
				$pending = (string) get_post_meta( $post->ID, ProductRules::PENDING_META, true );
				$cost    = '' !== $pending ? $pending : (string) get_post_meta( $post->ID, ProductRules::COST_META, true );
				printf(
					'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td class="num">%4$s</td><td class="num">%5$s</td></tr>',
					self::edit_link( $post->ID ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
					esc_html( self::supplier_name( (int) $post->post_author ) ),
					esc_html( self::when( (string) $post->post_modified_gmt ) ),
					esc_html( self::peso( $cost ) ),
					esc_html( self::peso( (string) get_post_meta( $post->ID, '_regular_price', true ) ) )
				);
			}
			echo '</tbody></table>';
			self::pages( (int) $query->found_posts, $ppage, array( 'tab' => 'waiting' ), 'ppage' );
		}

		echo '<h2>' . esc_html__( 'Cost changes waiting for approval', 'supermall-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Until you approve, the approved cost keeps applying to new orders. Orders already placed keep the cost they were placed with.', 'supermall-core' ) . '</p>';
		global $wpdb;
		$total = self::count_pending_costs();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- paginated admin list on an indexed meta key.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_status NOT IN ('trash', 'auto-draft') ORDER BY pm.meta_id ASC LIMIT %d OFFSET %d",
				$wpdb->postmeta,
				$wpdb->posts,
				ProductRules::PENDING_META,
				self::PER_PAGE,
				( $cpage - 1 ) * self::PER_PAGE
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || array() === $rows ) {
			echo '<p><em>' . esc_html__( 'No cost changes waiting.', 'supermall-core' ) . '</em></p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Product or size', 'supermall-core' ), __( 'Supplier', 'supermall-core' ), __( 'Waiting since', 'supermall-core' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		foreach ( array( __( 'Approved cost', 'supermall-core' ), __( 'New cost', 'supermall-core' ), __( 'Retail price', 'supermall-core' ) ) as $h ) {
			echo '<th scope="col" class="num">' . esc_html( $h ) . '</th>';
		}
		echo '<th scope="col">' . esc_html__( 'Margin at new cost', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Decision', 'supermall-core' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$id      = (int) $row['post_id'];
			$product = wc_get_product( $id );
			$owner   = $product instanceof \WC_Product && $product->is_type( 'variation' ) ? (int) get_post_field( 'post_author', $product->get_parent_id() ) : (int) get_post_field( 'post_author', $id );
			$retail  = (string) get_post_meta( $id, '_price', true );
			$margin  = ProductRules::margin( $retail, (string) $row['meta_value'] );
			$buttons = '';
			foreach ( array(
				'approve' => array( __( 'Approve', 'supermall-core' ), 'button button-primary' ),
				'reject'  => array( __( 'Reject', 'supermall-core' ), 'button' ),
			) as $decision => $button ) {
				$buttons .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
					. '<input type="hidden" name="action" value="supermall_cost_review">'
					. '<input type="hidden" name="object_id" value="' . esc_attr( (string) $id ) . '">'
					. '<input type="hidden" name="decision" value="' . esc_attr( $decision ) . '">'
					. wp_nonce_field( self::NONCE . $id, '_wpnonce', true, false )
					. '<button type="submit" class="' . esc_attr( $button[1] ) . '">' . esc_html( $button[0] ) . '</button></form>';
			}
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td class="num">%4$s</td><td class="num"><strong>%5$s</strong></td><td class="num">%6$s</td><td%7$s>%8$s</td><td class="sm-review__actions">%9$s</td></tr>',
				self::edit_link( $id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				esc_html( self::supplier_name( $owner ) ),
				esc_html( self::when( (string) get_post_meta( $id, ProductRules::PENDING_AT_META, true ) ) ),
				esc_html( self::peso( (string) get_post_meta( $id, ProductRules::COST_META, true ) ) ),
				esc_html( self::peso( (string) $row['meta_value'] ) ),
				esc_html( self::peso( $retail ) ),
				null !== $margin && $margin['amount'] < 0 ? ' class="sm-neg"' : '',
				esc_html( ProductCost::margin_text( $retail, (string) $row['meta_value'] ) ),
				$buttons // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			);
		}
		echo '</tbody></table>';
		self::pages( $total, $cpage, array( 'tab' => 'waiting' ), 'cpage' );
	}

	/**
	 * Margins tab.
	 */
	private static function render_margins(): void {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters; values are whitelisted or cast.
		$filter   = ReviewRules::margin_filter( isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : '' );
		$supplier = isset( $_GET['supplier'] ) ? absint( $_GET['supplier'] ) : 0;
		$page     = isset( $_GET['paged'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$suppliers = self::suppliers();
		if ( ! isset( $suppliers[ $supplier ] ) ) {
			$supplier = 0;
		}

		echo '<p>' . esc_html__( 'Every product and size customers can buy or that is being prepared: retail price (sale price when one applies), approved supplier cost and your margin. Missing costs first, then the lowest margin.', 'supermall-core' ) . '</p>';
		echo '<form method="get" class="tablenav"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="margins">';
		echo '<label for="sm-show" class="screen-reader-text">' . esc_html__( 'Show', 'supermall-core' ) . '</label><select id="sm-show" name="show">';
		foreach ( array(
			'all'      => __( 'All products and sizes', 'supermall-core' ),
			'missing'  => __( 'Cost missing', 'supermall-core' ),
			'negative' => __( 'Selling below cost', 'supermall-core' ),
		) as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $filter, $key, false ), esc_html( $label ) );
		}
		echo '</select> <label for="sm-supplier" class="screen-reader-text">' . esc_html__( 'Supplier', 'supermall-core' ) . '</label><select id="sm-supplier" name="supplier"><option value="0">' . esc_html__( 'All suppliers', 'supermall-core' ) . '</option>';
		foreach ( $suppliers as $id => $name ) {
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $id, selected( $supplier, $id, false ), esc_html( $name ) );
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Filter', 'supermall-core' ) . '</button></form>';

		// Sellable rows: simple products (no sizes) and sizes; a product with sizes is listed by its sizes.
		$where = "p.post_status NOT IN ('trash', 'auto-draft') AND ( ( p.post_type = 'product' AND NOT EXISTS ( SELECT 1 FROM %i v WHERE v.post_parent = p.ID AND v.post_type = 'product_variation' AND v.post_status NOT IN ('trash', 'auto-draft') ) ) OR ( p.post_type = 'product_variation' AND par.post_status NOT IN ('trash', 'auto-draft') ) )";
		$args  = array( $wpdb->posts );
		if ( 'missing' === $filter ) {
			$where .= " AND ( cost.meta_value IS NULL OR cost.meta_value = '' )";
		} elseif ( 'negative' === $filter ) {
			$where .= " AND cost.meta_value <> '' AND price.meta_value <> '' AND CAST( cost.meta_value AS DECIMAL(14,2) ) > CAST( price.meta_value AS DECIMAL(14,2) )";
		}
		if ( $supplier > 0 ) {
			$where .= ' AND COALESCE( par.post_author, p.post_author ) = %d';
			$args[] = $supplier;
		}
		$from = "FROM %i p LEFT JOIN %i par ON par.ID = p.post_parent AND p.post_type = 'product_variation' LEFT JOIN %i price ON price.post_id = p.ID AND price.meta_key = '_price' LEFT JOIN %i cost ON cost.post_id = p.ID AND cost.meta_key = %s WHERE {$where}";
		$base = array_merge( array( $wpdb->posts, $wpdb->posts, $wpdb->postmeta, $wpdb->postmeta, ProductRules::COST_META ), $args );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- admin report, paginated; placeholders are counted at run time; $from/$where hold placeholders only, values are prepared.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", $base ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_status, COALESCE( par.post_status, p.post_status ) AS shown_status, COALESCE( par.post_author, p.post_author ) AS owner, price.meta_value AS price, cost.meta_value AS cost {$from}
				ORDER BY ( cost.meta_value IS NULL OR cost.meta_value = '' ) DESC,
					( CAST( price.meta_value AS DECIMAL(14,2) ) - CAST( cost.meta_value AS DECIMAL(14,2) ) ) / NULLIF( CAST( price.meta_value AS DECIMAL(14,2) ), 0 ) ASC,
					p.ID ASC
				LIMIT %d OFFSET %d",
				array_merge( $base, array( self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		if ( ! is_array( $rows ) || array() === $rows ) {
			echo '<p><em>' . esc_html__( 'Nothing to show.', 'supermall-core' ) . '</em></p>';
			return;
		}
		/* translators: %s: number of rows */
		echo '<p>' . esc_html( sprintf( _n( '%s item', '%s items', $total, 'supermall-core' ), number_format_i18n( $total ) ) ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Product or size', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Supplier', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Status', 'supermall-core' ) . '</th><th scope="col" class="num">' . esc_html__( 'Retail price', 'supermall-core' ) . '</th><th scope="col" class="num">' . esc_html__( 'Supplier cost', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Margin', 'supermall-core' ) . '</th></tr></thead><tbody>';
		$statuses = get_post_statuses();
		foreach ( $rows as $row ) {
			$price  = (string) $row['price'];
			$cost   = (string) $row['cost'];
			$margin = ProductRules::margin( $price, $cost );
			$class  = '' === $cost ? ' class="sm-missing"' : ( null !== $margin && $margin['amount'] < 0 ? ' class="sm-neg"' : '' );
			$status = (string) $row['shown_status'];
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td class="num">%4$s</td><td class="num">%5$s</td><td%6$s>%7$s</td></tr>',
				self::edit_link( (int) $row['ID'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				esc_html( self::supplier_name( (int) $row['owner'] ) ),
				esc_html( $statuses[ $status ] ?? $status ),
				esc_html( self::peso( $price ) ),
				esc_html( self::peso( $cost ) ),
				$class, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed strings.
				esc_html( ProductCost::margin_text( $price, $cost ) )
			);
		}
		echo '</tbody></table>';
		self::pages(
			$total,
			$page,
			array(
				'tab'      => 'margins',
				'show'     => $filter,
				'supplier' => $supplier,
			)
		);
	}

	/**
	 * Change log tab.
	 */
	private static function render_log(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters; values are whitelisted or cast.
		$action = ReviewRules::log_action( isset( $_GET['log_action'] ) ? sanitize_key( wp_unslash( $_GET['log_action'] ) ) : '' );
		$object = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		$page   = isset( $_GET['paged'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		echo '<p>' . esc_html__( 'Every price, cost, status and supplier change on supplier products, and every refused attempt. Newest first. Entries cannot be edited or deleted here.', 'supermall-core' ) . '</p>';
		echo '<form method="get" class="tablenav"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="log">';
		echo '<label for="sm-log-action" class="screen-reader-text">' . esc_html__( 'What', 'supermall-core' ) . '</label><select id="sm-log-action" name="log_action"><option value="">' . esc_html__( 'All changes', 'supermall-core' ) . '</option>';
		foreach ( ReviewRules::ACTIONS as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $action, $key, false ), esc_html( $label ) );
		}
		echo '</select> <label for="sm-log-item">' . esc_html__( 'Product or size ID', 'supermall-core' ) . '</label> <input id="sm-log-item" type="number" min="0" name="item" value="' . esc_attr( $object > 0 ? (string) $object : '' ) . '" class="small-text"> <button type="submit" class="button">' . esc_html__( 'Filter', 'supermall-core' ) . '</button></form>';

		$log = AuditLog::page( self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE, $action, $object );
		if ( array() === $log['rows'] ) {
			echo '<p><em>' . esc_html__( 'No entries.', 'supermall-core' ) . '</em></p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'When', 'supermall-core' ), __( 'Who', 'supermall-core' ), __( 'Product or size', 'supermall-core' ), __( 'What', 'supermall-core' ), __( 'Before', 'supermall-core' ), __( 'After / asked for', 'supermall-core' ), __( 'Note', 'supermall-core' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $log['rows'] as $row ) {
			$user  = (int) $row['user_id'];
			$who   = $user > 0 && get_userdata( $user ) ? get_userdata( $user )->display_name : __( 'System', 'supermall-core' );
			$value = static fn( string $v ): string => 'supplier_set' === $row['action'] && ctype_digit( $v ) ? self::supplier_name( (int) $v ) : $v;
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td></tr>',
				esc_html( self::when( (string) $row['created_at'] ) ),
				esc_html( $who ),
				self::edit_link( (int) $row['object_id'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				esc_html( ReviewRules::action_label( (string) $row['action'] ) ),
				esc_html( $value( (string) $row['old_value'] ) ),
				esc_html( $value( (string) $row['new_value'] ) ),
				esc_html( (string) $row['note'] )
			);
		}
		echo '</tbody></table>';
		self::pages(
			$log['total'],
			$page,
			array(
				'tab'        => 'log',
				'log_action' => $action,
				'item'       => $object,
			)
		);
	}
}
