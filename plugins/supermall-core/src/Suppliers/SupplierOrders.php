<?php
/**
 * Supplier orders: what a supplier sees of an order and what they may do with it (Phase 6 step 4).
 *
 * Checked against Dokan Lite 5.3.8 on the local store, 2026-12-11, as a test supplier. Dokan's order pages showed:
 * order totals at retail prices and a commission-based "Earning"; the customer's email address, phone and full
 * billing address; order notes (including the store's private notes) and a form to email the customer; a customer
 * search, "Export All / Export Filtered" (CSV with customer details) and bulk status changes; unpaid orders
 * (pending payment, on hold); and a status menu that let a supplier set any status, including cancelled and
 * refunded. Dokan's REST order, customer and report routes return the same data. Dokan's supplier emails showed
 * retail prices, order totals and the customer's email.
 *
 * For suppliers (not admins) this class replaces the Orders page content with its own list and order view, closes
 * the other routes, and replaces the supplier emails:
 * - list: tabs "To prepare" (processing), "Shipped", "Delivered" (completed), "Cancelled or refunded" (only orders
 *   released before);
 *   columns order, date, ship to (name, city), items, your amount; paginated;
 * - order view: items with quantity and the supplier's cost (recorded when the order was placed, see
 *   Orders\CostSnapshot), ship-to name, mobile number and address, the customer's delivery note; shipping panel
 *   (SupplierShipping); "Mark as delivered (completed)" for shipped orders (Phase 7 step 1);
 * - refused for suppliers: Dokan's export and bulk status change, order AJAX actions (status, notes, tracking,
 *   customer search), REST routes for orders, customers, reports and the dashboard summaries.
 * Ownership is checked on the server for every order (Dokan's own seller check) on every request.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

use Supermall\Orders\CancelRequests;
use Supermall\Orders\RequestRules;

/**
 * Hooks and views for supplier orders.
 */
final class SupplierOrders {

	/**
	 * Orders per page.
	 */
	public const PER_PAGE = 20;

	/**
	 * Nonce action prefix for "mark as delivered".
	 */
	public const COMPLETE_NONCE = 'supermall_complete_order_';

	/**
	 * Dokan order AJAX actions suppliers may not use.
	 */
	public const BLOCKED_AJAX = array(
		'dokan-mark-order-complete',
		'dokan-mark-order-processing',
		'dokan_change_status',
		'dokan_add_order_note',
		'dokan_delete_order_note',
		'dokan_add_shipping_tracking_info',
		'dokan_json_search_vendor_customers',
		'woocommerce_remove_order_coupon',
		'woocommerce_remove_order_tax',
	);

	/**
	 * Supplier emails replaced by this plugin's templates (template name => kind).
	 */
	public const EMAIL_TEMPLATES = array(
		'emails/vendor-new-order.php'             => 'new',
		'emails/plain/vendor-new-order.php'       => 'new',
		'emails/vendor-completed-order.php'       => 'completed',
		'emails/plain/vendor-completed-order.php' => 'completed',
	);

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'mark_released' ), 10, 4 );
		add_action( 'template_redirect', array( self::class, 'guard_posts' ), 0 );
		add_action( 'template_redirect', array( self::class, 'handle_complete' ), 5 );
		add_action( 'admin_init', array( self::class, 'guard_ajax' ), 0 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_rest' ), 12, 3 );
		add_action( 'dokan_order_content_before', array( self::class, 'replace_content' ), 1 );
		add_filter( 'wc_get_template', array( self::class, 'email_template' ), 20, 2 );
		add_action( 'woocommerce_email', array( self::class, 'adjust_email_triggers' ), 20 );
	}

	/**
	 * Whether the current user is a supplier.
	 */
	private static function supplier(): bool {
		return SupplierProducts::supplier();
	}

	/**
	 * Records when an order is first paid or confirmed for delivery.
	 *
	 * @param mixed $order_id Order ID.
	 * @param mixed $from     Old status.
	 * @param mixed $to       New status.
	 * @param mixed $order    Order.
	 */
	public static function mark_released( $order_id, $from, $to, $order ): void {
		unset( $order_id, $from );
		if ( ! $order instanceof \WC_Order || ! in_array( (string) $to, OrderRules::RELEASE_STATUSES, true ) || '' !== (string) $order->get_meta( OrderRules::RELEASED_META ) ) {
			return;
		}
		$order->update_meta_data( OrderRules::RELEASED_META, (string) time() );
		$order->save_meta_data();
	}

	/**
	 * The order if the current supplier may see it, else null.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function supplier_order( int $order_id ): ?\WC_Order {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return null;
		}
		if ( ! function_exists( 'dokan_is_seller_has_order' ) || ! dokan_is_seller_has_order( get_current_user_id(), $order->get_id() ) ) {
			return null;
		}
		if ( $order->get_meta( 'has_sub_order' ) ) {
			return null; // A parent order split between suppliers: each supplier sees their own sub-order.
		}
		$released = '' !== (string) $order->get_meta( OrderRules::RELEASED_META );
		return OrderRules::visible( $order->get_status(), $released ) ? $order : null;
	}

	/**
	 * Refuses Dokan's order export and bulk status change for suppliers (both run on template_redirect).
	 */
	public static function guard_posts(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- refusal only; nothing is processed.
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) || ! self::supplier() ) {
			return;
		}
		$export = isset( $_POST['dokan_vendor_order_export_nonce'] );
		$bulk   = isset( $_POST['bulk_orders'] ) || ( isset( $_POST['security'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['security'] ) ), 'bulk_order_status_change' ) );
		// phpcs:enable
		if ( $export || $bulk ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Refuses Dokan's order AJAX actions for suppliers.
	 */
	public static function guard_ajax(): void {
		if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'] ) || ! self::supplier() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check only.
			return;
		}
		if ( in_array( sanitize_key( wp_unslash( $_REQUEST['action'] ) ), self::BLOCKED_AJAX, true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check only.
			wp_send_json_error( __( 'Sorry, you are not allowed to do that.', 'supermall-core' ), 403 );
		}
	}

	/**
	 * Rule for REST routes about orders, customers and sales that suppliers may use: none (the classic pages need
	 * none of them).
	 *
	 * @param string $route REST route.
	 */
	public static function order_route_allowed( string $route ): bool {
		return ! preg_match( '#^/dokan/v\d+/(orders|customers|reports|vendor-dashboard)(/|$)#', $route );
	}

	/**
	 * Refuses order, customer and sales REST routes for suppliers.
	 *
	 * @param mixed $result  Earlier result (null to continue).
	 * @param mixed $server  WP_REST_Server.
	 * @param mixed $request WP_REST_Request.
	 * @return mixed
	 */
	public static function guard_rest( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! $request instanceof \WP_REST_Request || ! self::supplier() ) {
			return $result;
		}
		if ( ! self::order_route_allowed( $request->get_route() ) ) {
			return new \WP_Error( 'supermall_forbidden', __( 'Sorry, you are not allowed to do that.', 'supermall-core' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Marks an order delivered (completed) from the supplier's order view.
	 */
	public static function handle_complete(): void {
		if ( ! isset( $_POST['supermall_complete_order'], $_POST['_supermall_nonce'] ) || ! self::supplier() ) {
			return;
		}
		$order_id = absint( $_POST['supermall_complete_order'] );
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_supermall_nonce'] ) ), self::COMPLETE_NONCE . $order_id ) ) {
			wp_die( esc_html__( 'This page has expired. Please go back and try again.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$order = self::supplier_order( $order_id );
		if ( ! $order || ! OrderRules::can_complete( $order->get_status() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$order->update_status( 'completed', __( 'Marked as delivered by the supplier.', 'supermall-core' ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'order_id'       => $order_id,
					'supermall_done' => '1',
				),
				dokan_get_navigation_url( 'orders' )
			)
		);
		exit;
	}

	/**
	 * Replaces Dokan's order list and order view with the supplier versions.
	 */
	public static function replace_content(): void {
		if ( ! self::supplier() ) {
			return;
		}
		remove_all_actions( 'dokan_order_inside_content' );
		add_action( 'dokan_order_inside_content', array( self::class, 'render' ) );
	}

	/**
	 * Formats an amount in pesos.
	 *
	 * @param float $amount Amount.
	 */
	public static function peso( float $amount ): string {
		return '₱' . number_format( $amount, 2 );
	}

	/**
	 * List amount: "Not recorded" when no line has a cost, the total with "*" when some lines have none.
	 *
	 * @param float $total   Total of recorded lines.
	 * @param int   $missing Lines without a cost.
	 * @param int   $lines   Number of lines.
	 */
	public static function amount_text( float $total, int $missing, int $lines ): string {
		if ( $lines > 0 && $missing >= $lines ) {
			return __( 'Not recorded', 'supermall-core' ) . ' *';
		}
		return self::peso( $total ) . ( $missing > 0 ? ' *' : '' );
	}

	/**
	 * Lines of an order as the supplier sees them. Quantity is what is still to send: ordered, less refunded, less
	 * approved customer cancellations waiting for their refund (RequestRules::CANCELLED_META).
	 *
	 * @param \WC_Order $order Order.
	 * @return array{lines: list<array{name: string, sku: string, qty: int, refunded: int, cancelled: int, unit: string, amount: float|null}>, total: float, missing: int}
	 */
	public static function lines( \WC_Order $order ): array {
		$lines     = array();
		$amounts   = array();
		$cancelled = RequestRules::part_cancelled( $order->get_meta( RequestRules::CANCELLED_META ), array() );
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$product   = $item->get_product();
			$refunded  = (int) $order->get_qty_refunded_for_item( $item_id );
			$held      = $cancelled[ (int) $item_id ] ?? 0;
			$qty       = RequestRules::to_send( (int) $item->get_quantity(), $refunded, $held );
			$unit      = (string) $item->get_meta( OrderRules::UNIT_COST_META );
			$amount    = OrderRules::line_amount( $unit, $qty );
			$name      = $item->get_name();
			$lines[]   = array(
				'name'      => $name,
				'sku'       => $product instanceof \WC_Product ? (string) $product->get_sku() : '',
				'qty'       => $qty,
				'refunded'  => abs( $refunded ),
				'cancelled' => $held,
				'unit'      => $unit,
				'amount'    => $amount,
			);
			$amounts[] = $amount;
		}
		$sum = OrderRules::total( $amounts );
		return array(
			'lines'   => $lines,
			'total'   => $sum['total'],
			'missing' => $sum['missing'],
		);
	}

	/**
	 * Delivery contact (name, mobile, address) for an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array{name: string, phone: string, address: string}
	 */
	public static function contact( \WC_Order $order ): array {
		$address  = static function ( string $formatted ): string {
			return trim( wp_strip_all_tags( str_replace( array( '<br/>', '<br />', '<br>' ), "\n", $formatted ) ) );
		};
		$shipping = array(
			'name'    => trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),
			'phone'   => (string) $order->get_shipping_phone(),
			'address' => $order->has_shipping_address() ? $address( (string) WC()->countries->get_formatted_address( self::address_parts( $order, 'shipping' ) ) ) : '',
		);
		$billing  = array(
			'name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'phone'   => (string) $order->get_billing_phone(),
			'address' => $address( (string) WC()->countries->get_formatted_address( self::address_parts( $order, 'billing' ) ) ),
		);
		return OrderRules::delivery_contact( $shipping, $billing );
	}

	/**
	 * Address parts without name or company (the name is shown separately; no email or phone in the address).
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $type  'shipping' or 'billing'.
	 * @return array<string, string>
	 */
	private static function address_parts( \WC_Order $order, string $type ): array {
		$parts = array();
		foreach ( array( 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $field ) {
			$getter          = 'get_' . $type . '_' . $field;
			$parts[ $field ] = (string) $order->{$getter}();
		}
		return $parts;
	}

	/**
	 * Supplier-facing status label.
	 *
	 * @param string $status Status without "wc-".
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'processing' => __( 'To prepare', 'supermall-core' ),
			'shipped'    => __( 'Shipped', 'supermall-core' ),
			'completed'  => __( 'Delivered', 'supermall-core' ),
			'cancelled'  => __( 'Cancelled', 'supermall-core' ),
			'refunded'   => __( 'Refunded', 'supermall-core' ),
		);
		return $labels[ $status ] ?? wc_get_order_status_name( $status );
	}

	/**
	 * Renders the list or one order.
	 */
	public static function render(): void {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view; ownership checked.
		if ( $order_id > 0 ) {
			self::render_order( $order_id );
			return;
		}
		self::render_list();
	}

	/**
	 * Order list with tabs and pagination.
	 */
	private static function render_list(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$tab  = OrderRules::tab( isset( $_GET['order_status'] ) ? sanitize_key( wp_unslash( $_GET['order_status'] ) ) : '' );
		$page = isset( $_GET['pagenum'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_GET['pagenum'] ) ) ) : 1;
		// phpcs:enable
		$base = dokan_get_navigation_url( 'orders' );
		$args = array(
			'seller_id' => get_current_user_id(),
			'status'    => array_map( static fn( string $s ): string => 'wc-' . $s, OrderRules::TABS[ $tab ] ),
			'paged'     => $page,
			'limit'     => self::PER_PAGE,
		);
		if ( OrderRules::tab_needs_release( $tab ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- indexed order meta, paginated.
				array(
					'key'     => OrderRules::RELEASED_META,
					'compare' => 'EXISTS',
				),
			);
		}
		$orders = dokan()->order->all( $args + array( 'return' => 'objects' ) );
		$count  = (int) dokan()->order->all( $args + array( 'return' => 'count' ) );

		$tabs = array(
			'wc-processing'      => __( 'To prepare', 'supermall-core' ),
			'wc-shipped'         => __( 'Shipped', 'supermall-core' ),
			'wc-completed'       => __( 'Delivered', 'supermall-core' ),
			'cancelled-refunded' => __( 'Cancelled or refunded', 'supermall-core' ),
		);
		echo '<section class="supermall-orders" aria-labelledby="supermall-orders-title">';
		echo '<h2 id="supermall-orders-title" class="supermall-orders__title">' . esc_html__( 'Orders', 'supermall-core' ) . '</h2>';
		echo '<nav class="supermall-orders__tabs" aria-label="' . esc_attr__( 'Order status', 'supermall-core' ) . '"><ul>';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url( add_query_arg( 'order_status', $key, $base ) ),
				$key === $tab ? ' aria-current="page" class="is-current"' : '',
				esc_html( $label )
			);
		}
		echo '</ul></nav>';

		if ( ! is_array( $orders ) || array() === $orders ) {
			echo '<p class="supermall-orders__empty">' . esc_html( 'wc-processing' === $tab ? __( 'No orders to prepare right now.', 'supermall-core' ) : __( 'No orders here yet.', 'supermall-core' ) ) . '</p></section>';
			return;
		}

		echo '<table class="supermall-orders__table"><thead><tr>';
		foreach ( array( __( 'Order', 'supermall-core' ), __( 'Date', 'supermall-core' ), __( 'Ship to', 'supermall-core' ), __( 'Items', 'supermall-core' ), __( 'Your amount', 'supermall-core' ), __( 'Status', 'supermall-core' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
				continue;
			}
			$lines   = self::lines( $order );
			$contact = self::contact( $order );
			$items   = array_sum( array_column( $lines['lines'], 'qty' ) );
			$created = $order->get_date_created();
			$city    = '' !== $order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city();
			printf(
				'<tr><th scope="row" data-title="%1$s"><a href="%2$s">#%3$s</a></th><td data-title="%4$s">%5$s</td><td data-title="%6$s">%7$s</td><td data-title="%8$s">%9$s</td><td data-title="%10$s">%11$s</td><td data-title="%12$s"><span class="supermall-orders__status supermall-orders__status--%13$s">%14$s</span></td></tr>',
				esc_attr__( 'Order', 'supermall-core' ),
				esc_url( add_query_arg( 'order_id', $order->get_id(), $base ) ),
				esc_html( (string) $order->get_order_number() ),
				esc_attr__( 'Date', 'supermall-core' ),
				esc_html( $created ? wc_format_datetime( $created ) : '' ),
				esc_attr__( 'Ship to', 'supermall-core' ),
				esc_html( trim( $contact['name'] . ', ' . $city, ', ' ) ),
				esc_attr__( 'Items', 'supermall-core' ),
				esc_html( (string) $items ),
				esc_attr__( 'Your amount', 'supermall-core' ),
				esc_html( self::amount_text( $lines['total'], $lines['missing'], count( $lines['lines'] ) ) ),
				esc_attr__( 'Status', 'supermall-core' ),
				esc_attr( $order->get_status() ),
				esc_html( self::status_label( $order->get_status() ) )
			);
		}
		echo '</tbody></table>';
		echo '<p class="supermall-orders__foot">' . esc_html__( '* Includes an item without a recorded cost; the store will confirm your amount.', 'supermall-core' ) . '</p>';

		$pages = (int) ceil( $count / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<nav class="supermall-orders__pages" aria-label="' . esc_attr__( 'Pages', 'supermall-core' ) . '">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg(
							array(
								'order_status' => $tab,
								'pagenum'      => '%#%',
							),
							$base
						),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			);
			echo '</nav>';
		}
		echo '</section>';
	}

	/**
	 * One order.
	 *
	 * @param int $order_id Order ID.
	 */
	private static function render_order( int $order_id ): void {
		$base  = dokan_get_navigation_url( 'orders' );
		$order = self::supplier_order( $order_id );
		echo '<section class="supermall-order">';
		echo '<p><a href="' . esc_url( $base ) . '">&larr; ' . esc_html__( 'All orders', 'supermall-core' ) . '</a></p>';
		if ( ! $order ) {
			echo '<p class="supermall-order__error" role="alert">' . esc_html__( 'This order is not available.', 'supermall-core' ) . '</p></section>';
			return;
		}
		$done = isset( $_GET['supermall_done'] ) ? sanitize_key( wp_unslash( $_GET['supermall_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only; whitelisted below.
		$text = '1' === $done ? __( 'Marked as delivered. Thank you.', 'supermall-core' ) : SupplierShipping::done_message( $done );
		if ( '' !== $text ) {
			echo '<p class="supermall-order__notice" role="status">' . esc_html( $text ) . '</p>';
		}
		$created = $order->get_date_created();
		printf(
			'<h2 class="supermall-order__title">%1$s <span class="supermall-orders__status supermall-orders__status--%2$s">%3$s</span></h2><p class="supermall-order__date">%4$s</p>',
			/* translators: %s: order number */
			esc_html( sprintf( __( 'Order #%s', 'supermall-core' ), $order->get_order_number() ) ),
			esc_attr( $order->get_status() ),
			esc_html( self::status_label( $order->get_status() ) ),
			/* translators: %s: date */
			esc_html( sprintf( __( 'Placed %s', 'supermall-core' ), $created ? wc_format_datetime( $created, 'j M Y, g:i a' ) : '' ) )
		);

		echo self::items_table( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_* in items_table.

		$contact = self::contact( $order );
		echo '<div class="supermall-order__ship"><h3>' . esc_html__( 'Deliver to', 'supermall-core' ) . '</h3>';
		echo '<p><strong>' . esc_html( $contact['name'] ) . '</strong><br>';
		if ( '' !== $contact['phone'] ) {
			echo '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $contact['phone'] ) ) . '">' . esc_html( $contact['phone'] ) . '</a><br>';
		}
		echo nl2br( esc_html( $contact['address'] ) ) . '</p>';
		if ( '' !== trim( $order->get_customer_note() ) ) {
			echo '<h4>' . esc_html__( 'Delivery note from the customer', 'supermall-core' ) . '</h4><p>' . nl2br( esc_html( $order->get_customer_note() ) ) . '</p>';
		}
		echo '</div>';

		SupplierShipping::render_panel( $order );
		CancelRequests::render_supplier( $order );

		if ( OrderRules::can_complete( $order->get_status() ) ) {
			echo '<form method="post" class="supermall-order__action">';
			wp_nonce_field( self::COMPLETE_NONCE . $order->get_id(), '_supermall_nonce' );
			printf( '<input type="hidden" name="supermall_complete_order" value="%d">', (int) $order->get_id() );
			echo '<button type="submit" class="dokan-btn dokan-btn-theme">' . esc_html__( 'Mark as delivered (completed)', 'supermall-core' ) . '</button>';
			echo '<p class="supermall-order__help">' . esc_html__( 'Use this when the customer has received every parcel.', 'supermall-core' ) . '</p>';
			echo '</form>';
		}
		echo '</section>';
	}

	/**
	 * Items table (HTML), shared by the order view and the emails.
	 *
	 * @param \WC_Order $order Order.
	 * @param bool      $email Inline styles for email.
	 */
	public static function items_table( \WC_Order $order, bool $email = false ): string {
		$lines = self::lines( $order );
		$cell  = $email ? ' style="text-align:left;padding:8px;border:1px solid #e5e7eb;"' : '';
		$html  = '<table class="supermall-order__items"' . ( $email ? ' cellspacing="0" cellpadding="6" style="width:100%;border-collapse:collapse;"' : '' ) . '><thead><tr>';
		foreach ( array( __( 'Item', 'supermall-core' ), __( 'Qty', 'supermall-core' ), __( 'Your cost', 'supermall-core' ), __( 'Amount', 'supermall-core' ) ) as $heading ) {
			$html .= '<th scope="col"' . $cell . '>' . esc_html( $heading ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $lines['lines'] as $line ) {
			$name = esc_html( $line['name'] );
			if ( '' !== $line['sku'] ) {
				$name .= '<br><small>' . esc_html( sprintf( /* translators: %s: SKU */ __( 'SKU %s', 'supermall-core' ), $line['sku'] ) ) . '</small>';
			}
			$qty = (string) $line['qty'];
			if ( $line['refunded'] > 0 ) {
				/* translators: %d: refunded quantity */
				$qty .= ' <small>' . esc_html( sprintf( __( '(%d refunded)', 'supermall-core' ), $line['refunded'] ) ) . '</small>';
			}
			if ( $line['cancelled'] > 0 ) {
				/* translators: %d: cancelled quantity */
				$qty .= ' <small class="supermall-cancelled">' . esc_html( sprintf( __( '(%d cancelled: do not send)', 'supermall-core' ), $line['cancelled'] ) ) . '</small>';
			}
			$html .= sprintf(
				'<tr><td%1$s>%2$s</td><td%1$s>%3$s</td><td%1$s>%4$s</td><td%1$s>%5$s</td></tr>',
				$cell,
				$name,
				$qty,
				esc_html( '' === $line['unit'] ? __( 'Not recorded', 'supermall-core' ) : self::peso( (float) $line['unit'] ) ),
				esc_html( null === $line['amount'] ? '—' : self::peso( $line['amount'] ) )
			);
		}
		$html .= '</tbody><tfoot><tr><th scope="row" colspan="3"' . $cell . '>' . esc_html__( 'Your amount', 'supermall-core' ) . '</th><td' . $cell . '><strong>' . esc_html( self::peso( $lines['total'] ) ) . '</strong></td></tr></tfoot></table>';
		if ( $lines['missing'] > 0 ) {
			$html .= '<p class="supermall-order__help">' . esc_html__( 'An item has no recorded cost; the store will confirm your amount.', 'supermall-core' ) . '</p>';
		}
		return $html;
	}

	/**
	 * Plain-text version of the order for emails.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function plain_summary( \WC_Order $order ): string {
		$lines = self::lines( $order );
		$out   = '';
		foreach ( $lines['lines'] as $line ) {
			$out .= sprintf(
				"%s × %d  %s\n",
				$line['name'],
				$line['qty'],
				null === $line['amount'] ? __( 'cost not recorded', 'supermall-core' ) : self::peso( $line['amount'] )
			);
		}
		/* translators: %s: amount in pesos */
		$out    .= "\n" . sprintf( __( 'Your amount: %s', 'supermall-core' ), self::peso( $lines['total'] ) ) . "\n\n";
		$contact = self::contact( $order );
		$out    .= __( 'Deliver to', 'supermall-core' ) . ":\n" . $contact['name'] . "\n" . $contact['phone'] . "\n" . $contact['address'] . "\n";
		if ( '' !== trim( $order->get_customer_note() ) ) {
			$out .= "\n" . __( 'Delivery note from the customer', 'supermall-core' ) . ":\n" . $order->get_customer_note() . "\n";
		}
		return $out;
	}

	/**
	 * Uses this plugin's templates for Dokan's supplier order emails.
	 *
	 * @param mixed $template      Located template path.
	 * @param mixed $template_name Template name.
	 * @return mixed
	 */
	public static function email_template( $template, $template_name ) {
		if ( ! is_string( $template_name ) || ! isset( self::EMAIL_TEMPLATES[ $template_name ] ) ) {
			return $template;
		}
		$plain = str_starts_with( $template_name, 'emails/plain/' );
		return dirname( SUPERMALL_CORE_FILE ) . '/templates/emails/' . ( $plain ? 'plain/' : '' ) . 'supplier-order.php';
	}

	/**
	 * Supplier "new order" email: not for orders waiting for payment (on hold), and sent when such an order is paid.
	 *
	 * @param mixed $mailer WC_Emails.
	 */
	public static function adjust_email_triggers( $mailer ): void {
		if ( ! is_object( $mailer ) || ! isset( $mailer->emails ) || ! is_array( $mailer->emails ) ) {
			return;
		}
		foreach ( $mailer->emails as $email ) {
			if ( ! is_object( $email ) || 'dokan_vendor_new_order' !== ( $email->id ?? '' ) || ! method_exists( $email, 'trigger' ) ) {
				continue;
			}
			foreach ( array( 'pending', 'failed', 'cancelled' ) as $from ) {
				remove_action( 'woocommerce_order_status_' . $from . '_to_on-hold_notification', array( $email, 'trigger' ), 10 );
			}
			add_action( 'woocommerce_order_status_on-hold_to_processing_notification', array( $email, 'trigger' ), 10, 2 );
		}
	}
}
