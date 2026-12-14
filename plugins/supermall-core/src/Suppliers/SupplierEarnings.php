<?php
/**
 * Supplier Earnings page (Phase 6 step 5): read-only amounts owed for the supplier's own orders.
 *
 * Amount = unit cost recorded at checkout × net quantity (D2), the same figures as the Orders page. Delivered
 * (completed) orders count as earned in the month they were delivered; orders being prepared are shown separately.
 * Since Phase 7 step 5 the page also shows the weekly statements (own statements only, with a CSV of each) and what
 * is waiting for the return window or ready for the next statement. Nothing here pays anyone or changes Dokan's own
 * balance ledger.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

use Supermall\Settlements\SettlementAdmin;
use Supermall\Settlements\SettlementRules;
use Supermall\Settlements\Settlements;
use Supermall\Settlements\StatementStore;

/**
 * Adds "Earnings" to the supplier dashboard and renders it.
 */
final class SupplierEarnings {

	/**
	 * Dashboard page (Dokan query var) and menu key.
	 */
	public const PAGE = 'earnings';

	/**
	 * Orders per page in a month's list.
	 */
	public const PER_PAGE = 20;

	/**
	 * Orders loaded per query when totals are worked out.
	 */
	public const BATCH = 100;

	/**
	 * Option holding the cache revision; changed whenever an order changes.
	 */
	public const REVISION_OPTION = 'supermall_earnings_rev';

	/**
	 * How long worked-out totals are kept (they are also dropped whenever an order changes).
	 */
	public const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Statements per page.
	 */
	public const STATEMENTS_PER_PAGE = 12;

	/**
	 * Nonce for a supplier's statement CSV.
	 */
	public const CSV_NONCE = 'supermall_statement_csv_';

	/**
	 * Whether an order changed in this request (the revision is changed once, at the end of the request).
	 *
	 * @var bool
	 */
	private static bool $dirty = false;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'dokan_query_var_filter', array( self::class, 'query_vars' ) );
		add_filter( 'dokan_get_dashboard_nav', array( self::class, 'filter_nav' ), 100 );
		add_action( 'dokan_load_custom_template', array( self::class, 'render_page' ) );
		add_action( 'template_redirect', array( self::class, 'statement_csv' ), 1 );
		foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_order_refunded', 'woocommerce_refund_deleted', 'woocommerce_update_order', 'woocommerce_delete_order', 'woocommerce_trash_order', 'woocommerce_untrash_order' ) as $hook ) {
			add_action( $hook, array( self::class, 'order_changed' ) );
		}
	}

	/**
	 * Registers the dashboard page with Dokan (it adds the /dashboard/earnings/ address).
	 *
	 * @param mixed $vars Dokan query vars.
	 * @return mixed
	 */
	public static function query_vars( $vars ) {
		if ( is_array( $vars ) && ! in_array( self::PAGE, $vars, true ) ) {
			$vars[] = self::PAGE;
		}
		return $vars;
	}

	/**
	 * The menu entry, placed after Orders.
	 *
	 * @param array<string, mixed> $menus Menu entries.
	 * @param string               $url   Earnings page URL.
	 * @return array<string, mixed>
	 */
	public static function with_menu( array $menus, string $url ): array {
		$pos                 = isset( $menus['orders']['pos'] ) ? (int) $menus['orders']['pos'] + 1 : 51;
		$menus[ self::PAGE ] = array(
			'title'      => __( 'Earnings', 'supermall-core' ),
			'icon'       => '<i class="fas fa-coins"></i>',
			'url'        => $url,
			'pos'        => $pos,
			'permission' => 'dokan_view_order_menu',
		);
		return $menus;
	}

	/**
	 * Filter callback for dokan_get_dashboard_nav: suppliers only.
	 *
	 * @param mixed $menus Menu entries.
	 * @return mixed
	 */
	public static function filter_nav( $menus ) {
		if ( ! is_array( $menus ) || ! SupplierDashboard::current_is_supplier() || ! function_exists( 'dokan_get_navigation_url' ) ) {
			return $menus;
		}
		return self::with_menu( $menus, (string) dokan_get_navigation_url( self::PAGE ) );
	}

	/**
	 * Marks the totals out of date when an order changes.
	 */
	public static function order_changed(): void {
		if ( self::$dirty ) {
			return;
		}
		self::$dirty = true;
		add_action( 'shutdown', array( self::class, 'bump_revision' ) );
	}

	/**
	 * Changes the cache revision so every supplier's totals are worked out again on their next visit.
	 */
	public static function bump_revision(): void {
		update_option( self::REVISION_OPTION, uniqid( '', true ), false );
		self::$dirty = false;
	}

	/**
	 * The supplier's summary, from the cache or worked out.
	 *
	 * @param int $supplier_id Supplier user ID.
	 * @return array<string, mixed>
	 */
	public static function summary( int $supplier_id ): array {
		$key    = 'supermall_earn_' . $supplier_id . '_' . md5( (string) get_option( self::REVISION_OPTION, '0' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['preparing'], $cached['delivered'], $cached['months'], $cached['waiting'], $cached['ready'] ) ) {
			return $cached;
		}
		$summary = self::build( $supplier_id );
		set_transient( $key, $summary, self::CACHE_TTL );
		return $summary;
	}

	/**
	 * Works out the summary from the supplier's paid and delivered orders.
	 *
	 * @param int $supplier_id Supplier user ID.
	 * @return array<string, mixed>
	 */
	private static function build( int $supplier_id ): array {
		$summary = EarningsRules::empty_summary() + array(
			'waiting' => EarningsRules::empty_total(),
			'ready'   => array(
				'cents' => 0,
				'items' => 0,
			),
		);
		if ( $supplier_id <= 0 || ! function_exists( 'dokan' ) ) {
			return $summary;
		}
		$zone = wp_timezone();
		$now  = time();
		$page = 1;
		do {
			$orders = dokan()->order->all(
				array(
					'seller_id' => $supplier_id,
					'status'    => array( 'wc-processing', 'wc-shipped', 'wc-completed' ),
					'paged'     => $page,
					'limit'     => self::BATCH,
					'order'     => 'ASC',
					'return'    => 'objects',
				)
			);
			$orders = is_array( $orders ) ? $orders : array();
			$found  = count( $orders );
			foreach ( $orders as $order ) {
				if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || $order->get_meta( 'has_sub_order' ) ) {
					continue;
				}
				// Same ownership rule as the Orders page.
				if ( (int) $order->get_meta( '_dokan_vendor_id' ) !== $supplier_id ) {
					continue;
				}
				$lines   = SupplierOrders::lines( $order );
				$date    = $order->get_date_completed() ?? $order->get_date_modified() ?? $order->get_date_created();
				$ts      = $date ? $date->getTimestamp() : 0;
				$numbers = array(
					'id'      => $order->get_id(),
					'status'  => $order->get_status(),
					'month'   => $ts > 0 ? EarningsRules::month_of( $ts, $zone ) : '',
					'ts'      => $ts,
					'items'   => (int) array_sum( array_column( $lines['lines'], 'qty' ) ),
					'total'   => $lines['total'],
					'missing' => $lines['missing'],
				);
				$summary = EarningsRules::add( $summary, $numbers );
				if ( 'completed' === $order->get_status() ) {
					$completed = $order->get_date_completed();
					if ( $completed && $completed->getTimestamp() + SettlementRules::WINDOW > $now ) {
						$summary['waiting'] = EarningsRules::plus( $summary['waiting'], $numbers );
					} else {
						$ready                      = Settlements::ready( $order, $now );
						$summary['ready']['cents'] += $ready['cents'];
						$summary['ready']['items'] += $ready['items'];
					}
				}
			}
			++$page;
			if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime(); // Orders already counted are not needed again: memory stays flat.
			}
		} while ( self::BATCH === $found );
		return $summary;
	}

	/**
	 * Amount with a "*" when some items have no recorded cost.
	 *
	 * @param array<string, mixed> $total Total.
	 */
	private static function amount( array $total ): string {
		return EarningsRules::amount_text( (float) $total['total'], (int) $total['missing'], SupplierOrders::peso( (float) $total['total'] ), __( 'Not recorded', 'supermall-core' ) );
	}

	/**
	 * Month name, e.g. "December 2026".
	 *
	 * @param string $month Month key.
	 */
	private static function month_label( string $month ): string {
		return date_i18n( 'F Y', (int) strtotime( $month . '-15 12:00:00' ) );
	}

	/**
	 * Renders the Earnings page inside Dokan's dashboard layout.
	 *
	 * @param mixed $query_vars Request query vars.
	 */
	public static function render_page( $query_vars ): void {
		if ( ! is_array( $query_vars ) || ! isset( $query_vars[ self::PAGE ] ) ) {
			return;
		}
		do_action( 'dokan_dashboard_wrap_start' );
		echo '<div class="dokan-dashboard-wrap">';
		do_action( 'dokan_dashboard_content_before' );
		echo '<div class="dokan-dashboard-content">';
		if ( SupplierDashboard::current_is_supplier() ) {
			self::render();
		} else {
			echo '<p>' . esc_html__( 'This page is for suppliers.', 'supermall-core' ) . '</p>';
		}
		echo '</div></div>';
		do_action( 'dokan_dashboard_wrap_end' );
	}

	/**
	 * The Earnings content for the current supplier.
	 */
	private static function render(): void {
		$supplier = get_current_user_id();
		$summary  = self::summary( $supplier );
		$base     = (string) dokan_get_navigation_url( self::PAGE );
		$orders   = (string) dokan_get_navigation_url( 'orders' );
		$current  = EarningsRules::month_of( time(), wp_timezone() );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view of the supplier's own data.
		$month     = EarningsRules::month( isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '' );
		$page      = isset( $_GET['pagenum'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_GET['pagenum'] ) ) ) : 1;
		$statement = isset( $_GET['statement'] ) ? absint( $_GET['statement'] ) : 0;
		$spage     = isset( $_GET['spage'] ) ? max( 1, absint( $_GET['spage'] ) ) : 1;
		// phpcs:enable
		$any_missing = (int) $summary['preparing']['missing'] + (int) $summary['delivered']['missing'] > 0;

		echo '<section class="supermall-orders supermall-earnings" aria-labelledby="supermall-earnings-title">';
		echo '<h2 id="supermall-earnings-title" class="supermall-orders__title">' . esc_html__( 'Earnings', 'supermall-core' ) . '</h2>';
		echo '<p class="supermall-earnings__intro">' . esc_html__( 'Your amount is your cost price × quantity, as recorded when each order was placed. Refunded items are not counted.', 'supermall-core' ) . '</p>';

		$month_start = $current . '-01';
		$month_end   = ( new \DateTimeImmutable( $month_start . ' 12:00:00', new \DateTimeZone( 'UTC' ) ) )->format( 'Y-m-t' );
		$paid        = StatementStore::paid_between( $supplier, $month_start, $month_end );
		$cards       = array(
			array(
				'label' => __( 'Being prepared', 'supermall-core' ),
				/* translators: %s: number of orders */
				'note'  => sprintf( _n( '%s paid order not yet delivered', '%s paid orders not yet delivered', (int) $summary['preparing']['orders'], 'supermall-core' ), number_format_i18n( (int) $summary['preparing']['orders'] ) ),
				'value' => self::amount( $summary['preparing'] ),
				'url'   => add_query_arg( 'order_status', 'wc-processing', $orders ),
			),
			array(
				'label' => __( 'Waiting for the return window', 'supermall-core' ),
				/* translators: %s: number of orders */
				'note'  => sprintf( _n( '%s order delivered in the last 7 days', '%s orders delivered in the last 7 days', (int) $summary['waiting']['orders'], 'supermall-core' ), number_format_i18n( (int) $summary['waiting']['orders'] ) ),
				'value' => self::amount( $summary['waiting'] ),
				'url'   => '',
			),
			array(
				'label' => __( 'Ready for the next statement', 'supermall-core' ),
				/* translators: %s: number of items */
				'note'  => sprintf( _n( '%s item; statements are made every Monday', '%s items; statements are made every Monday', (int) $summary['ready']['items'], 'supermall-core' ), number_format_i18n( (int) $summary['ready']['items'] ) ),
				'value' => SettlementAdmin::peso( (int) $summary['ready']['cents'] ),
				'url'   => '',
			),
			array(
				/* translators: %s: month name and year */
				'label' => sprintf( __( 'Paid in %s', 'supermall-core' ), self::month_label( $current ) ),
				'note'  => __( 'See your statements below', 'supermall-core' ),
				'value' => SettlementAdmin::peso( $paid ),
				'url'   => '',
			),
		);
		echo '<ul class="supermall-earnings__cards">';
		foreach ( $cards as $card ) {
			$inner = sprintf(
				'<span class="supermall-earnings__label">%1$s</span><span class="supermall-earnings__value">%2$s</span><span class="supermall-earnings__note">%3$s</span>',
				esc_html( $card['label'] ),
				esc_html( $card['value'] ),
				esc_html( $card['note'] )
			);
			$inner = '' !== $card['url']
				? '<a class="supermall-earnings__card" href="' . esc_url( $card['url'] ) . '">' . $inner . '</a>'
				: '<div class="supermall-earnings__card">' . $inner . '</div>';
			echo '<li>' . $inner . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parts escaped above.
		}
		echo '</ul>';
		echo '<p class="supermall-earnings__payout">' . esc_html__( 'How you are paid: an item goes on your weekly statement (Monday to Sunday) once it was delivered and its 7-day return window has ended. The store pays each statement by Wednesday of the following week, to the payout account the store has on file for you. Refunds made after an item was paid are taken off your next statement.', 'supermall-core' ) . '</p>';

		if ( $statement > 0 ) {
			self::render_statement( $statement, $supplier, $base, $orders );
		} elseif ( '' !== $month ) {
			self::render_month( $summary, $month, $page, $base, $orders );
		} else {
			self::render_statements( $supplier, $spage, $base );
			self::render_months( $summary, $current, $base );
		}
		if ( $any_missing ) {
			echo '<p class="supermall-orders__foot">' . esc_html__( '* Includes an item without a recorded cost; the store will confirm your amount.', 'supermall-core' ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * Status as the supplier sees it.
	 *
	 * @param array<string, mixed> $s Statement.
	 */
	public static function statement_status( array $s ): string {
		switch ( $s['status'] ) {
			case SettlementRules::OPEN:
				return __( 'Being prepared', 'supermall-core' );
			case SettlementRules::APPROVED:
				return __( 'Ready: to be paid', 'supermall-core' );
			case SettlementRules::PAID:
				/* translators: 1: date, 2: payout method, 3: reference */
				return sprintf( __( 'Paid on %1$s (%2$s, ref. %3$s)', 'supermall-core' ), SettlementAdmin::date_label( (string) $s['paid_on'] ), SettlementAdmin::method_label( (string) $s['paid_method'] ), (string) $s['paid_reference'] );
			default:
				return (int) $s['net_cents'] < 0 ? __( 'Nothing to pay: carried to your next statement', 'supermall-core' ) : __( 'Nothing to pay', 'supermall-core' );
		}
	}

	/**
	 * The supplier's statements.
	 *
	 * @param int    $supplier Supplier user ID.
	 * @param int    $page     Page number.
	 * @param string $base     Earnings page URL.
	 */
	private static function render_statements( int $supplier, int $page, string $base ): void {
		echo '<h3 class="supermall-earnings__heading">' . esc_html__( 'Statements', 'supermall-core' ) . '</h3>';
		$statements = StatementStore::of_supplier( $supplier, self::STATEMENTS_PER_PAGE, ( $page - 1 ) * self::STATEMENTS_PER_PAGE );
		if ( array() === $statements ) {
			echo '<p class="supermall-orders__empty">' . esc_html__( 'No statements yet. Your first one is made on the Monday after a delivered item\'s return window ends.', 'supermall-core' ) . '</p>';
			return;
		}
		echo '<table class="supermall-orders__table supermall-earnings__statements"><thead><tr>';
		foreach ( array( __( 'Week', 'supermall-core' ), __( 'Amount', 'supermall-core' ), __( 'Status', 'supermall-core' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $statements as $s ) {
			printf(
				'<tr><th scope="row" data-title="%1$s"><a href="%2$s">%3$s</a></th><td data-title="%4$s">%5$s</td><td data-title="%6$s">%7$s</td></tr>',
				esc_attr__( 'Week', 'supermall-core' ),
				esc_url( add_query_arg( 'statement', (int) $s['id'], $base ) ),
				esc_html( SettlementAdmin::week_label( (string) $s['week_start'] ) ),
				esc_attr__( 'Amount', 'supermall-core' ),
				esc_html( SettlementAdmin::peso( max( 0, (int) $s['net_cents'] ) ) ),
				esc_attr__( 'Status', 'supermall-core' ),
				esc_html( self::statement_status( $s ) )
			);
		}
		echo '</tbody></table>';
		$pages = (int) ceil( StatementStore::count_of_supplier( $supplier ) / self::STATEMENTS_PER_PAGE );
		if ( $pages > 1 ) {
			echo '<nav class="supermall-orders__pages" aria-label="' . esc_attr__( 'Statement pages', 'supermall-core' ) . '">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'spage', '%#%', $base ),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			);
			echo '</nav>';
		}
	}

	/**
	 * One of the supplier's own statements.
	 *
	 * @param int    $id       Statement ID.
	 * @param int    $supplier Supplier user ID.
	 * @param string $base     Earnings page URL.
	 * @param string $orders   Orders page URL.
	 */
	private static function render_statement( int $id, int $supplier, string $base, string $orders ): void {
		echo '<p class="supermall-earnings__back"><a href="' . esc_url( $base ) . '">' . esc_html__( '← Earnings', 'supermall-core' ) . '</a></p>';
		$s = StatementStore::find( $id );
		// Own statements only; another supplier's ID reads exactly like one that does not exist.
		if ( null === $s || (int) $s['supplier_id'] !== $supplier ) {
			echo '<p class="supermall-orders__empty">' . esc_html__( 'Statement not found.', 'supermall-core' ) . '</p>';
			return;
		}
		/* translators: %s: week */
		echo '<h3 class="supermall-earnings__heading">' . esc_html( sprintf( __( 'Statement for the week of %s', 'supermall-core' ), SettlementAdmin::week_label( (string) $s['week_start'] ) ) ) . '</h3>';
		echo '<p class="supermall-statement__status"><strong>' . esc_html( self::statement_status( $s ) ) . '</strong></p>';
		if ( SettlementRules::OPEN === $s['status'] ) {
			echo '<p>' . esc_html__( 'This statement is still being checked by the store; amounts can change until it is approved.', 'supermall-core' ) . '</p>';
		}
		$rows = array(
			__( 'Items delivered', 'supermall-core' ) => (int) $s['sales_cents'],
			__( 'Refunds after payment', 'supermall-core' ) => (int) $s['deductions_cents'],
			__( 'Adjustments', 'supermall-core' )     => (int) $s['adjustments_cents'],
			__( 'Carried from earlier weeks', 'supermall-core' ) => (int) $s['carried_cents'],
		);
		echo '<table class="supermall-orders__table supermall-statement__totals"><tbody>';
		foreach ( $rows as $label => $cents ) {
			if ( 0 !== $cents || __( 'Items delivered', 'supermall-core' ) === $label ) {
				printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( (string) $label ), esc_html( SettlementAdmin::peso( $cents ) ) );
			}
		}
		if ( (int) $s['withholding_cents'] > 0 ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html__( 'Total', 'supermall-core' ), esc_html( SettlementAdmin::peso( (int) $s['total_cents'] ) ) );
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html__( 'Withholding tax', 'supermall-core' ), esc_html( SettlementAdmin::peso( - (int) $s['withholding_cents'] ) ) );
		}
		printf( '<tr><th scope="row">%1$s</th><td><strong>%2$s</strong></td></tr>', esc_html__( 'Amount to you', 'supermall-core' ), esc_html( SettlementAdmin::peso( max( 0, (int) $s['net_cents'] ) ) ) );
		echo '</tbody></table>';
		SettlementAdmin::render_lines( StatementStore::lines( $id ), false, $orders );
		$csv = wp_nonce_url(
			add_query_arg(
				array(
					'supermall_statement_csv' => $id,
				),
				$base
			),
			self::CSV_NONCE . $id
		);
		echo '<p><a class="dokan-btn dokan-btn-default" href="' . esc_url( $csv ) . '">' . esc_html__( 'Download CSV', 'supermall-core' ) . '</a></p>';
	}

	/**
	 * CSV of one of the supplier's own statements.
	 */
	public static function statement_csv(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked below.
		if ( ! isset( $_GET['supermall_statement_csv'] ) ) {
			return;
		}
		$id = absint( $_GET['supermall_statement_csv'] );
		// phpcs:enable
		if ( ! is_user_logged_in() || ! SupplierDashboard::current_is_supplier() ) {
			wp_die( esc_html__( 'This page is for suppliers.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_NONCE . $id );
		$s = StatementStore::find( $id );
		if ( null === $s || get_current_user_id() !== (int) $s['supplier_id'] ) {
			wp_die( esc_html__( 'Statement not found.', 'supermall-core' ), '', array( 'response' => 404 ) );
		}
		SettlementAdmin::send_csv( 'statement-' . $s['week_start'] . '.csv', SettlementAdmin::statement_rows( $s, StatementStore::lines( $id ), false ) );
	}

	/**
	 * "By month" table.
	 *
	 * @param array<string, mixed> $summary Summary.
	 * @param string               $current Current month key.
	 * @param string               $base    Earnings page URL.
	 */
	private static function render_months( array $summary, string $current, string $base ): void {
		echo '<h3 class="supermall-earnings__heading">' . esc_html__( 'Delivered by month', 'supermall-core' ) . '</h3>';
		echo '<table class="supermall-orders__table supermall-earnings__months"><thead><tr>';
		foreach ( array( __( 'Month', 'supermall-core' ), __( 'Orders', 'supermall-core' ), __( 'Items', 'supermall-core' ), __( 'Your amount', 'supermall-core' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( EarningsRules::table_months( $current, $summary['months'] ) as $key ) {
			$row   = $summary['months'][ $key ] ?? EarningsRules::empty_total();
			$label = esc_html( self::month_label( $key ) );
			if ( (int) $row['orders'] > 0 ) {
				$label = '<a href="' . esc_url( add_query_arg( 'month', $key, $base ) ) . '">' . $label . '</a>';
			}
			printf(
				'<tr><th scope="row" data-title="%1$s">%2$s</th><td data-title="%3$s">%4$s</td><td data-title="%5$s">%6$s</td><td data-title="%7$s">%8$s</td></tr>',
				esc_attr__( 'Month', 'supermall-core' ),
				$label, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_attr__( 'Orders', 'supermall-core' ),
				esc_html( number_format_i18n( (int) $row['orders'] ) ),
				esc_attr__( 'Items', 'supermall-core' ),
				esc_html( number_format_i18n( (int) $row['items'] ) ),
				esc_attr__( 'Your amount', 'supermall-core' ),
				esc_html( self::amount( $row ) )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * One month's delivered orders.
	 *
	 * @param array<string, mixed> $summary Summary.
	 * @param string               $month   Month key.
	 * @param int                  $page    Page number.
	 * @param string               $base    Earnings page URL.
	 * @param string               $orders  Orders page URL.
	 */
	private static function render_month( array $summary, string $month, int $page, string $base, string $orders ): void {
		$row = $summary['months'][ $month ] ?? EarningsRules::empty_total() + array( 'ids' => array() );
		echo '<p class="supermall-earnings__back"><a href="' . esc_url( $base ) . '">' . esc_html__( '← All months', 'supermall-core' ) . '</a></p>';
		/* translators: 1: month name and year, 2: amount */
		echo '<h3 class="supermall-earnings__heading">' . esc_html( sprintf( __( 'Delivered in %1$s: %2$s', 'supermall-core' ), self::month_label( $month ), self::amount( $row ) ) ) . '</h3>';
		$ids = EarningsRules::page_ids( $row['ids'], $page, self::PER_PAGE );
		if ( array() === $ids ) {
			echo '<p class="supermall-orders__empty">' . esc_html__( 'No delivered orders in this month.', 'supermall-core' ) . '</p>';
			return;
		}
		echo '<table class="supermall-orders__table supermall-earnings__orders"><thead><tr>';
		foreach ( array( __( 'Order', 'supermall-core' ), __( 'Delivered', 'supermall-core' ), __( 'Items', 'supermall-core' ), __( 'Your amount', 'supermall-core' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$supplier = get_current_user_id();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			// The cache holds only this supplier's orders; check again in case the order changed hands since.
			if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || (int) $order->get_meta( '_dokan_vendor_id' ) !== $supplier ) {
				continue;
			}
			$lines = SupplierOrders::lines( $order );
			$date  = $order->get_date_completed();
			printf(
				'<tr><th scope="row" data-title="%1$s"><a href="%2$s">#%3$s</a></th><td data-title="%4$s">%5$s</td><td data-title="%6$s">%7$s</td><td data-title="%8$s">%9$s</td></tr>',
				esc_attr__( 'Order', 'supermall-core' ),
				esc_url( add_query_arg( 'order_id', $order->get_id(), $orders ) ),
				esc_html( (string) $order->get_order_number() ),
				esc_attr__( 'Delivered', 'supermall-core' ),
				esc_html( $date ? wc_format_datetime( $date ) : '' ),
				esc_attr__( 'Items', 'supermall-core' ),
				esc_html( number_format_i18n( (int) array_sum( array_column( $lines['lines'], 'qty' ) ) ) ),
				esc_attr__( 'Your amount', 'supermall-core' ),
				esc_html( SupplierOrders::amount_text( $lines['total'], $lines['missing'], count( $lines['lines'] ) ) )
			);
		}
		echo '</tbody></table>';
		$pages = (int) ceil( count( $row['ids'] ) / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<nav class="supermall-orders__pages" aria-label="' . esc_attr__( 'Pages', 'supermall-core' ) . '">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg(
							array(
								'month'   => $month,
								'pagenum' => '%#%',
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
	}
}
