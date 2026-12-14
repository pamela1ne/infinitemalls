<?php
/**
 * Admin page WooCommerce → Fulfilment (Phase 7 step 3).
 *
 * One line per supplier part (Dokan sub-order, or an order that was not split):
 * - Waiting to ship: paid parts not fully sent, oldest first, days waiting, late after
 *   FulfilmentRules::LATE_TO_SHIP_DAYS;
 * - On the way: sent parts not yet delivered, days since the last parcel, late after
 *   FulfilmentRules::LATE_DELIVERY_DAYS;
 * - Delivery problems: parts with a parcel marked "failed delivery attempt" or "returned to sender".
 * On the last two tabs the admin sets or clears a parcel's delivery problem; the customer is emailed in plain words and
 * sees it on their order page, the supplier sees it on their order view.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

use Supermall\Audit\AuditLog;
use Supermall\Orders\FulfilmentRules;
use Supermall\Orders\RequestRules;
use Supermall\Orders\ShippingRules;

/**
 * The page and its one action.
 */
final class Fulfilment {

	/**
	 * Page slug.
	 */
	public const SLUG = 'supermall-fulfilment';

	/**
	 * Nonce action prefix (+ part ID).
	 */
	public const NONCE = 'supermall_parcel_problem_';

	/**
	 * Order meta on a part: '1' while any of its parcels has a delivery problem (for the Problems tab query).
	 */
	public const PROBLEM_META = '_supermall_delivery_problem';

	/**
	 * Rows per page.
	 */
	private const PER_PAGE = 30;

	/**
	 * Tabs (key => part statuses).
	 */
	private const TABS = array(
		'waiting'  => array( 'wc-processing' ),
		'shipped'  => array( 'wc-shipped' ),
		'problems' => array( 'wc-processing', 'wc-shipped' ),
	);

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 61 );
		add_action( 'admin_post_supermall_parcel_problem', array( self::class, 'handle_problem' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'style' ) );
	}

	/**
	 * Problem labels for people.
	 *
	 * @return array<string, string>
	 */
	public static function problem_labels(): array {
		return array(
			'failed_attempt' => __( 'Failed delivery attempt', 'supermall-core' ),
			'returned'       => __( 'Returned to sender', 'supermall-core' ),
		);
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
	 * Adds the page under WooCommerce.
	 */
	public static function menu(): void {
		add_submenu_page( 'woocommerce', __( 'Fulfilment', 'supermall-core' ), __( 'Fulfilment', 'supermall-core' ), 'manage_woocommerce', self::SLUG, array( self::class, 'render' ) );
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
		wp_register_style( 'supermall-fulfilment', false, array(), SUPERMALL_CORE_VERSION );
		wp_enqueue_style( 'supermall-fulfilment' );
		wp_add_inline_style(
			'supermall-fulfilment',
			'.sm-ful .sm-late{color:#b32d2e;font-weight:600}'
			. '.sm-ful .sm-problem{color:#996800;font-weight:600}'
			. '.sm-ful td.num,.sm-ful th.num{text-align:right;white-space:nowrap}'
			. '.sm-ful ol{margin:0 0 0 1.2em}.sm-ful li{margin-bottom:.5em}'
			. '.sm-ful form{display:flex;gap:.25rem;align-items:center;flex-wrap:wrap;margin-top:.25rem}'
			. '.sm-ful .tablenav{height:auto;margin:.5rem 0}'
		);
	}

	/**
	 * Supplier parts in a tab, oldest first.
	 *
	 * @param string $tab   Tab key.
	 * @param int    $page  Page number.
	 * @param int    $find  Only the parts of this customer order (0 = all).
	 * @return array{orders: list<\WC_Order>, total: int, pages: int}
	 */
	public static function parts( string $tab, int $page, int $find = 0 ): array {
		if ( $find > 0 ) {
			return self::parts_of( $tab, $find );
		}
		$args = array(
			'type'     => 'shop_order',
			'status'   => self::TABS[ $tab ] ?? self::TABS['waiting'],
			'limit'    => self::PER_PAGE,
			'paged'    => max( 1, $page ),
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'ASC',
		);
		// Main orders that Dokan split are not parts: their sub-orders are.
		$meta = array(
			array(
				'key'     => 'has_sub_order',
				'compare' => 'NOT EXISTS',
			),
		);
		if ( 'problems' === $tab ) {
			$meta[] = array(
				'key'   => self::PROBLEM_META,
				'value' => '1',
			);
		}
		$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- paginated admin list.
		$result             = wc_get_orders( $args );
		$orders             = array();
		foreach ( is_object( $result ) && isset( $result->orders ) ? $result->orders : array() as $order ) {
			if ( $order instanceof \WC_Order ) {
				$orders[] = $order;
			}
		}
		return array(
			'orders' => $orders,
			'total'  => (int) ( $result->total ?? 0 ),
			'pages'  => (int) ( $result->max_num_pages ?? 0 ),
		);
	}

	/**
	 * Parts of one customer order that belong in a tab.
	 *
	 * @param string $tab      Tab key.
	 * @param int    $order_id Customer order ID (a sub-order ID finds its customer order).
	 * @return array{orders: list<\WC_Order>, total: int, pages: int}
	 */
	private static function parts_of( string $tab, int $order_id ): array {
		$main = wc_get_order( $order_id );
		$out  = array();
		if ( $main instanceof \WC_Order && 'shop_order' === $main->get_type() ) {
			$main  = self::main_of( $main );
			$parts = array( $main );
			if ( $main->get_meta( 'has_sub_order' ) && function_exists( 'dokan' ) ) {
				$children = dokan()->order->get_child_orders( $main->get_id() );
				$parts    = is_array( $children ) ? $children : array();
			}
			$statuses = self::TABS[ $tab ] ?? self::TABS['waiting'];
			foreach ( $parts as $part ) {
				if ( ! $part instanceof \WC_Order || ! in_array( 'wc-' . $part->get_status(), $statuses, true ) ) {
					continue;
				}
				if ( 'problems' === $tab && '1' !== (string) $part->get_meta( self::PROBLEM_META ) ) {
					continue;
				}
				$out[] = $part;
			}
		}
		return array(
			'orders' => $out,
			'total'  => count( $out ),
			'pages'  => 1,
		);
	}

	/**
	 * The customer's order a part belongs to.
	 *
	 * @param \WC_Order $part Part.
	 */
	private static function main_of( \WC_Order $part ): \WC_Order {
		if ( $part->get_parent_id() > 0 ) {
			$main = wc_get_order( $part->get_parent_id() );
			if ( $main instanceof \WC_Order ) {
				return $main;
			}
		}
		return $part;
	}

	/**
	 * Payment time of a part (its own, else its main order's, else when it was placed).
	 *
	 * @param \WC_Order $part Part.
	 */
	public static function paid_at( \WC_Order $part ): int {
		foreach ( array( $part, self::main_of( $part ) ) as $order ) {
			$date = $order->get_date_paid();
			if ( $date ) {
				return $date->getTimestamp();
			}
		}
		$created = $part->get_date_created();
		return $created ? $created->getTimestamp() : 0;
	}

	/**
	 * Supplier store name of a part.
	 *
	 * @param \WC_Order $part Part.
	 */
	public static function store( \WC_Order $part ): string {
		$seller = function_exists( 'dokan_get_seller_id_by_order' ) ? (int) dokan_get_seller_id_by_order( $part->get_id() ) : 0;
		$name   = $seller > 0 && function_exists( 'dokan_get_store_info' ) ? (string) ( dokan_get_store_info( $seller )['store_name'] ?? '' ) : '';
		return '' !== $name ? $name : __( 'Store (no supplier)', 'supermall-core' );
	}

	/**
	 * Sets or clears a parcel's delivery problem (admin-post.php).
	 */
	public static function handle_problem(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer below.
		$part_id = isset( $_POST['part'] ) ? absint( $_POST['part'] ) : 0;
		$index   = isset( $_POST['parcel'] ) ? absint( $_POST['parcel'] ) : -1;
		$problem = FulfilmentRules::problem( isset( $_POST['problem'] ) ? sanitize_key( wp_unslash( $_POST['problem'] ) ) : 'x' );
		$tab     = isset( $_POST['tab'] ) && array_key_exists( sanitize_key( wp_unslash( $_POST['tab'] ) ), self::TABS ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'shipped';
		// phpcs:enable
		check_admin_referer( self::NONCE . $part_id );
		$done = self::set_problem( $part_id, $index, $problem );
		wp_safe_redirect(
			self::url(
				array(
					'tab'  => $tab,
					'done' => $done,
				)
			)
		);
		exit;
	}

	/**
	 * Applies a delivery problem. Returns a result key: set, cleared, same or refused.
	 *
	 * @param int         $part_id Part ID.
	 * @param int         $index   Parcel index.
	 * @param string|null $problem Problem key, '' to clear, null when not valid.
	 */
	public static function set_problem( int $part_id, int $index, ?string $problem ): string {
		$part = $part_id > 0 ? wc_get_order( $part_id ) : false;
		if ( null === $problem || ! $part instanceof \WC_Order || 'shop_order' !== $part->get_type() || $part->get_meta( 'has_sub_order' ) || ! FulfilmentRules::can_set_problem( $part->get_status() ) ) {
			return 'refused';
		}
		$stored  = $part->get_meta( ShippingRules::PARCELS_META );
		$parcels = ShippingRules::parcels( $stored );
		if ( ! isset( $parcels[ $index ] ) ) {
			return 'refused';
		}
		$old = $parcels[ $index ]['problem'];
		if ( $old === $problem ) {
			return 'same';
		}
		$parcels[ $index ]['problem']    = $problem;
		$parcels[ $index ]['problem_at'] = '' === $problem ? 0 : time();
		$part->update_meta_data( ShippingRules::PARCELS_META, $parcels );
		if ( FulfilmentRules::has_problem( $parcels ) ) {
			$part->update_meta_data( self::PROBLEM_META, '1' );
		} else {
			$part->delete_meta_data( self::PROBLEM_META );
		}
		$labels = self::problem_labels();
		$text   = '' === $problem ? __( 'cleared', 'supermall-core' ) : $labels[ $problem ];
		/* translators: 1: parcel number, 2: tracking number, 3: problem or "cleared" */
		$part->add_order_note( sprintf( __( 'Delivery problem on parcel %1$d (%2$s): %3$s.', 'supermall-core' ), $index + 1, $parcels[ $index ]['tracking'], $text ) );
		$part->save();
		AuditLog::record( 'order', $part_id, 'parcel_problem', $old, $problem, 'parcel ' . ( $index + 1 ) );
		if ( '' !== $problem ) {
			/**
			 * The admin set a delivery problem on a parcel.
			 *
			 * @param int    $part_id  Supplier part (sub-order) or unsplit order ID.
			 * @param string $tracking Tracking number of the parcel.
			 * @param string $problem  failed_attempt or returned.
			 */
			do_action( 'supermall_parcel_problem', $part_id, $parcels[ $index ]['tracking'], $problem );
		}
		return '' === $problem ? 'cleared' : 'set';
	}

	/**
	 * The page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view flags; values are whitelisted.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'waiting';
		$tab  = array_key_exists( $tab, self::TABS ) || 'requests' === $tab ? $tab : 'waiting';
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$find = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		// phpcs:enable
		$labels  = array(
			'waiting'  => __( 'Waiting to ship', 'supermall-core' ),
			'shipped'  => __( 'On the way', 'supermall-core' ),
			'problems' => __( 'Delivery problems', 'supermall-core' ),
			'requests' => __( 'Cancellation requests', 'supermall-core' ),
		);
		$notices = array(
			'set'     => __( 'Delivery problem saved. The customer has been emailed.', 'supermall-core' ),
			'cleared' => __( 'Delivery problem cleared.', 'supermall-core' ),
			'same'    => __( 'Nothing changed.', 'supermall-core' ),
			'refused' => __( 'That parcel can no longer be changed (delivered, cancelled or not found).', 'supermall-core' ),
		);
		$now     = time();

		echo '<div class="wrap sm-ful"><h1>' . esc_html__( 'Fulfilment', 'supermall-core' ) . '</h1>';
		$request_notices = RequestQueue::notices();
		if ( isset( $notices[ $done ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', 'refused' === $done ? 'error' : 'success', esc_html( $notices[ $done ] ) );
		} elseif ( isset( $request_notices[ $done ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $request_notices[ $done ][0] ), esc_html( $request_notices[ $done ][1] ) );
		}
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: days to ship, 2: days to deliver */
				__( 'One line per supplier part of a customer order, oldest first. Late: not sent %1$d days after payment, or not delivered %2$d days after the last parcel was sent.', 'supermall-core' ),
				FulfilmentRules::LATE_TO_SHIP_DAYS,
				FulfilmentRules::LATE_DELIVERY_DAYS
			)
		) . '</p>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $labels as $key => $label ) {
			printf( '<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>', esc_url( self::url( array( 'tab' => $key ) + ( $find > 0 ? array( 'order' => $find ) : array() ) ) ), $key === $tab ? ' nav-tab-active' : '', $key === $tab ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
		printf(
			'<form method="get" class="tablenav"><input type="hidden" name="page" value="%1$s"><input type="hidden" name="tab" value="%2$s"><label for="sm-find">%3$s</label> <input type="number" min="1" id="sm-find" name="order" value="%4$s"> <button type="submit" class="button">%5$s</button>%6$s</form>',
			esc_attr( self::SLUG ),
			esc_attr( $tab ),
			esc_html__( 'Customer order #', 'supermall-core' ),
			esc_attr( $find > 0 ? (string) $find : '' ),
			esc_html__( 'Find', 'supermall-core' ),
			$find > 0 ? ' <a href="' . esc_url( self::url( array( 'tab' => $tab ) ) ) . '">' . esc_html__( 'Show all', 'supermall-core' ) . '</a>' : ''
		);
		if ( 'requests' === $tab ) {
			RequestQueue::render( $page, $find );
			echo '</div>';
			return;
		}
		$result = self::parts( $tab, $page, $find );
		/* translators: %d: number of supplier parts */
		echo '<p>' . esc_html( sprintf( _n( '%d supplier part', '%d supplier parts', $result['total'], 'supermall-core' ), $result['total'] ) ) . '</p>';

		if ( array() === $result['orders'] ) {
			echo '<p>' . esc_html__( 'Nothing here.', 'supermall-core' ) . '</p></div>';
			return;
		}
		$waiting = 'waiting' === $tab;
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Customer order', 'supermall-core' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Supplier', 'supermall-core' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Items to send', 'supermall-core' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Paid', 'supermall-core' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html( $waiting ? __( 'Days waiting', 'supermall-core' ) : __( 'Days on the way', 'supermall-core' ) ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Parcels', 'supermall-core' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $result['orders'] as $part ) {
			self::row( $part, $tab, $now );
		}
		echo '</tbody></table>';
		if ( $result['pages'] > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => self::url(
							array(
								'tab'   => $tab,
								'paged' => 999999999,
							)
						),
						'format'  => '',
						'current' => $page,
						'total'   => $result['pages'],
					)
				)
			);
			echo '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * One table row.
	 *
	 * @param \WC_Order $part Part.
	 * @param string    $tab  Tab key.
	 * @param int       $now  Current time.
	 */
	private static function row( \WC_Order $part, string $tab, int $now ): void {
		$main    = self::main_of( $part );
		$parcels = ShippingRules::parcels( $part->get_meta( ShippingRules::PARCELS_META ) );
		$paid    = self::paid_at( $part );
		if ( 'waiting' === $tab ) {
			$days = FulfilmentRules::days( $paid, $now );
			$late = FulfilmentRules::late_to_ship( $paid, $now );
		} else {
			$sent = FulfilmentRules::last_sent( $parcels );
			$days = FulfilmentRules::days( $sent, $now );
			$late = ShippingRules::SHIPPED === $part->get_status() && FulfilmentRules::late_delivery( $sent, $now );
		}
		$items     = 0;
		$cancelled = RequestRules::part_cancelled( $part->get_meta( RequestRules::CANCELLED_META ), array() );
		foreach ( $part->get_items() as $item_id => $item ) {
			$items += RequestRules::to_send( (int) $item->get_quantity(), (int) $part->get_qty_refunded_for_item( $item_id ), $cancelled[ (int) $item_id ] ?? 0 );
		}
		echo '<tr>';
		printf(
			'<td><a href="%1$s"><strong>#%2$s</strong></a><br><small>%3$s</small></td>',
			esc_url( $main->get_edit_order_url() ),
			esc_html( (string) $main->get_order_number() ),
			esc_html( wc_get_order_status_name( $part->get_status() ) . ( $part->get_id() !== $main->get_id() ? ' · ' . sprintf( /* translators: %s: sub-order number */ __( 'part #%s', 'supermall-core' ), $part->get_order_number() ) : '' ) )
		);
		echo '<td>' . esc_html( self::store( $part ) ) . '</td>';
		echo '<td class="num">' . esc_html( number_format_i18n( $items ) ) . '</td>';
		echo '<td>' . esc_html( $paid > 0 ? wp_date( 'j M Y, g:i a', $paid ) : '—' ) . '</td>';
		printf(
			'<td class="num">%1$s%2$s</td>',
			esc_html( number_format_i18n( $days ) ),
			$late ? ' <span class="sm-late">' . esc_html__( 'Late', 'supermall-core' ) . '</span>' : ''
		);
		echo '<td>';
		if ( array() === $parcels && 0 === $items ) {
			echo '<span class="sm-problem">' . esc_html__( 'Cancelled — waiting for refund', 'supermall-core' ) . '</span>';
		} elseif ( array() === $parcels ) {
			echo esc_html__( 'None sent yet', 'supermall-core' );
		} else {
			echo '<ol>';
			foreach ( $parcels as $index => $parcel ) {
				self::parcel( $part, (int) $index, $parcel, $tab );
			}
			echo '</ol>';
		}
		echo '</td></tr>';
	}

	/**
	 * One parcel with its problem form.
	 *
	 * @param \WC_Order            $part   Part.
	 * @param int                  $index  Parcel index.
	 * @param array<string, mixed> $parcel Parcel.
	 * @param string               $tab    Tab key.
	 */
	private static function parcel( \WC_Order $part, int $index, array $parcel, string $tab ): void {
		$labels = self::problem_labels();
		echo '<li>' . esc_html( ShippingRules::courier_label( $parcel ) ) . ' <code>' . esc_html( (string) $parcel['tracking'] ) . '</code>';
		if ( '' !== $parcel['problem'] ) {
			echo ' <span class="sm-problem">' . esc_html( $labels[ $parcel['problem'] ] ?? '' ) . '</span>';
		}
		if ( FulfilmentRules::can_set_problem( $part->get_status() ) ) {
			$id = 'sm-problem-' . $part->get_id() . '-' . $index;
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::NONCE . $part->get_id(), '_wpnonce', false );
			echo '<input type="hidden" name="action" value="supermall_parcel_problem">';
			printf( '<input type="hidden" name="part" value="%d"><input type="hidden" name="parcel" value="%d"><input type="hidden" name="tab" value="%s">', (int) $part->get_id(), (int) $index, esc_attr( $tab ) );
			printf( '<label class="screen-reader-text" for="%1$s">%2$s</label><select id="%1$s" name="problem">', esc_attr( $id ), esc_html__( 'Delivery problem', 'supermall-core' ) );
			printf( '<option value=""%1$s>%2$s</option>', selected( $parcel['problem'], '', false ), esc_html__( 'No problem', 'supermall-core' ) );
			foreach ( $labels as $key => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $parcel['problem'], $key, false ), esc_html( $label ) );
			}
			echo '</select><button type="submit" class="button button-small">' . esc_html__( 'Save', 'supermall-core' ) . '</button></form>';
		}
		echo '</li>';
	}
}
