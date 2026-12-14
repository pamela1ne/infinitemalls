<?php
/**
 * Supplier settlements (Phase 7 step 5): builds the weekly statements and carries out the admin's actions.
 *
 * Building is safe to repeat: every sale, deduction step and carried balance has a unique line key, and lines are
 * only added to open statements. A statement covers the last week that has fully ended (Monday–Sunday, Manila);
 * items whose return window ended by that Sunday go on it. An Action Scheduler job builds every Monday morning and
 * emails the admin; the Settlements page has a "Build now" button.
 *
 * Money is never moved by the site: the owner pays by bank, GCash or Maya and records the payout here.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Settlements;

use Supermall\Audit\AuditLog;
use Supermall\Orders\RequestRules;
use Supermall\Suppliers\OrderRules;
use Supermall\Suppliers\SupplierEarnings;

/**
 * Statement building and actions.
 */
final class Settlements {

	/**
	 * Action Scheduler hook and group.
	 */
	public const HOOK  = 'supermall_settlements_build';
	public const GROUP = 'supermall';

	/**
	 * Action Scheduler hook that continues a weekly build that stopped at its time limit.
	 */
	public const HOOK_MORE = 'supermall_settlements_build_more';

	/**
	 * Option used as a lock while a build runs (holds the start time).
	 */
	public const LOCK = 'supermall_settlement_lock';

	/**
	 * Option with the last build's result and the items on hold (not autoloaded).
	 */
	public const LAST_BUILD = 'supermall_settlement_last_build';

	/**
	 * Order meta: every line of this supplier part is on a statement or has nothing to pay ('1'); a split customer
	 * order, whose lines are settled on its parts ('main'); an order of the store's own products, nothing to pay to
	 * a supplier ('store').
	 */
	public const SETTLED_META = '_supermall_settled';

	/**
	 * Order meta: a refund was made after some lines went on a statement; the next build looks for deductions.
	 */
	public const RECHECK_META = '_supermall_settle_recheck';

	/**
	 * Most refunded orders looked at for deductions in one build (the next build continues).
	 */
	public const MAX_ORDERS = 2000;

	/**
	 * Delivered orders are read in pages of this size; the in-memory cache is cleared between pages.
	 */
	public const BATCH = 200;

	/**
	 * Seconds a build may spend reading delivered orders before it stops; the rest is added by the next build (the
	 * weekly job queues one at once). Keeps "Build now" inside the host's 30-second page limit.
	 */
	public const TIME_LIMIT = 20;

	/**
	 * Most delivered orders read in one build, whatever the time.
	 */
	public const MAX_SCAN = 20000;

	/**
	 * Most items on hold kept for the admin page.
	 */
	public const MAX_HOLDS = 200;

	/**
	 * Email keys.
	 */
	public const EMAIL_PAID  = 'Supermall_Statement_Paid';
	public const EMAIL_READY = 'Supermall_Statements_Ready';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( self::HOOK, array( self::class, 'scheduled_build' ) );
		add_action( self::HOOK_MORE, array( self::class, 'scheduled_build' ) );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
		add_action( 'woocommerce_order_refunded', array( self::class, 'on_refund' ), 30, 2 );
		add_filter( 'woocommerce_email_classes', array( self::class, 'email_classes' ) );
	}

	/**
	 * Schedules the weekly build (Monday 01:00 Manila) when it is not scheduled yet. Checked at most once a day.
	 */
	public static function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) || get_transient( 'supermall_settlement_scheduled' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			$next = SettlementRules::week_start( time(), wp_timezone() )->modify( '+7 days' )->setTime( 1, 0 );
			as_schedule_recurring_action( $next->getTimestamp(), WEEK_IN_SECONDS, self::HOOK, array(), self::GROUP );
		}
		set_transient( 'supermall_settlement_scheduled', '1', DAY_IN_SECONDS );
	}

	/**
	 * Weekly job: builds, then tells the admin what is ready. A build that stopped at its time limit queues the rest
	 * first; the admin is told once it is all done.
	 */
	public static function scheduled_build(): void {
		$result = self::build( time() );
		if ( null === $result ) {
			return;
		}
		if ( ! empty( $result['more'] ) && function_exists( 'as_enqueue_async_action' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK_MORE, array(), self::GROUP ) ) {
				as_enqueue_async_action( self::HOOK_MORE, array(), self::GROUP );
			}
			return;
		}
		self::send_ready( $result['week'] );
	}

	/**
	 * Flags a settled order line for a deduction check when it is refunded.
	 *
	 * @param mixed $order_id  Order refunded (customer order, supplier part or unsplit order).
	 * @param mixed $refund_id Refund.
	 */
	public static function on_refund( $order_id, $refund_id ): void {
		unset( $refund_id );
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order || $order->get_meta( 'has_sub_order' ) ) {
			return;
		}
		$items = array_map( 'intval', array_keys( $order->get_items( 'line_item' ) ) );
		if ( array() === StatementStore::sales_of_items( $items ) ) {
			return;
		}
		$order->update_meta_data( self::RECHECK_META, '1' );
		$order->save_meta_data();
	}

	/**
	 * Builds (or adds to) the statements of the last week that has fully ended.
	 *
	 * @param int $now Current time.
	 * @return array{week: string, sales: int, deductions: int, carried: int, statements: int[], holds: list<array<string, mixed>>, waiting: int, orders: int, store: int, more: bool, built_at: int}|null
	 *         Null when another build is running. "more": stopped at the time limit; build again to add the rest.
	 */
	public static function build( int $now ): ?array {
		if ( ! self::lock() ) {
			return null;
		}
		try {
			$week   = SettlementRules::last_closed_week( $now, wp_timezone() );
			$result = array(
				'week'       => $week['week'],
				'sales'      => 0,
				'deductions' => 0,
				'carried'    => 0,
				'statements' => array(),
				'holds'      => array(),
				'waiting'    => 0,
				'orders'     => 0,
				'store'      => 0,
				'more'       => false,
				'built_at'   => $now,
			);
			$cache  = array();
			$result = self::add_sales( $week, $now, $result, $cache, microtime( true ) + self::TIME_LIMIT );
			$result = self::add_deductions( $week, $result, $cache );
			$result = self::add_carried( $week, $result, $cache );
			foreach ( array_keys( $result['statements'] ) as $id ) {
				$statement = StatementStore::refresh( (int) $id );
				AuditLog::record( 'statement', (int) $id, 'statement_built', '', null !== $statement ? SettlementRules::money( (int) $statement['net_cents'] ) : '', 'week ' . $week['week'] );
			}
			$result['statements'] = array_map( 'intval', array_keys( $result['statements'] ) );
			update_option( self::LAST_BUILD, $result, false );
			SupplierEarnings::bump_revision();
			return $result;
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Takes the build lock (a lock older than 15 minutes is treated as left over from a failed run).
	 */
	private static function lock(): bool {
		if ( add_option( self::LOCK, (string) time(), '', false ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK, 0 );
		if ( $since > 0 && $since < time() - 15 * MINUTE_IN_SECONDS ) {
			delete_option( self::LOCK );
			return add_option( self::LOCK, (string) time(), '', false );
		}
		return false;
	}

	/**
	 * The open statement a supplier's new lines go on for the week, or null when it is already approved or paid.
	 *
	 * @param int                              $supplier Supplier user ID.
	 * @param string                           $week     Week key.
	 * @param array<int, array<string, mixed>> $cache    Statements already looked up in this build.
	 * @return array<string, mixed>|null
	 */
	private static function target( int $supplier, string $week, array &$cache ): ?array {
		if ( ! array_key_exists( $supplier, $cache ) ) {
			$cache[ $supplier ] = StatementStore::for_week( $supplier, $week );
		}
		$statement = $cache[ $supplier ];
		return null !== $statement && SettlementRules::is_open( (string) $statement['status'] ) ? $statement : null;
	}

	/**
	 * Adds the delivered items whose return window has ended.
	 *
	 * Reads the delivered orders not yet settled, oldest first, a page at a time. Orders that stay unsettled (items
	 * on hold) stay in the query's results, so the next page starts after them: held orders can never stop newer
	 * ones from being reached. Stops at the time limit, with "more" set.
	 *
	 * @param array{week: string, end: int}    $week   Statement week.
	 * @param int                              $now    Current time.
	 * @param array<string, mixed>             $result Build result so far.
	 * @param array<int, array<string, mixed>> $cache  Statement cache.
	 * @param float                            $until  Clock time (microtime) to stop reading at.
	 * @return array<string, mixed>
	 */
	private static function add_sales( array $week, int $now, array $result, array &$cache, float $until ): array {
		$skip = 0;
		$read = 0;
		do {
			$ids = wc_get_orders(
				array(
					'type'           => 'shop_order',
					'status'         => array( 'wc-completed' ),
					'date_completed' => '<=' . ( min( $week['end'], $now ) - SettlementRules::WINDOW ),
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- indexed HPOS meta; paged.
						array(
							'key'     => self::SETTLED_META,
							'compare' => 'NOT EXISTS',
						),
					),
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'limit'          => self::BATCH,
					'offset'         => $skip,
					'return'         => 'ids',
				)
			);
			$ids = is_array( $ids ) ? $ids : array();
			foreach ( $ids as $id ) {
				++$read;
				$part = wc_get_order( (int) $id );
				if ( ! $part instanceof \WC_Order || $part instanceof \WC_Order_Refund ) {
					++$skip;
					continue;
				}
				++$result['orders'];
				if ( $part->get_meta( 'has_sub_order' ) ) {
					// A split customer order: its lines are settled on its supplier parts.
					$part->update_meta_data( self::SETTLED_META, 'main' );
					$part->save_meta_data();
					continue;
				}
				if ( self::store_own( $part ) ) {
					// The store's own products: no supplier to pay, nothing to hold.
					$part->update_meta_data( self::SETTLED_META, 'store' );
					$part->save_meta_data();
					++$result['store'];
					continue;
				}
				$result = self::add_part( $part, $week, $now, $result, $cache );
				if ( '' === (string) $part->get_meta( self::SETTLED_META ) ) {
					++$skip; // Still on hold: it stays in the results.
				}
			}
			if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime(); // Order objects read so far are not needed again.
			}
			$full = self::BATCH === count( $ids );
			if ( $full && ( microtime( true ) >= $until || $read >= self::MAX_SCAN ) ) {
				$result['more'] = true;
				break;
			}
		} while ( $full );
		return $result;
	}

	/**
	 * Whether an order is for the store's own products: its seller is a store manager, not a supplier.
	 *
	 * @param \WC_Order $order Supplier part or unsplit order.
	 */
	public static function store_own( \WC_Order $order ): bool {
		$seller = (int) $order->get_meta( '_dokan_vendor_id' );
		return $seller > 0 && user_can( $seller, 'manage_woocommerce' );
	}

	/**
	 * Adds one supplier part's ready items and marks the part settled when nothing is left.
	 *
	 * @param \WC_Order                        $part   Supplier part (or unsplit order).
	 * @param array{week: string, end: int}    $week   Statement week.
	 * @param int                              $now    Current time.
	 * @param array<string, mixed>             $result Build result so far.
	 * @param array<int, array<string, mixed>> $cache  Statement cache.
	 * @return array<string, mixed>
	 */
	private static function add_part( \WC_Order $part, array $week, int $now, array $result, array &$cache ): array {
		$supplier  = (int) $part->get_meta( '_dokan_vendor_id' );
		$parent    = $part->get_parent_id() > 0 ? wc_get_order( $part->get_parent_id() ) : $part;
		$parent    = $parent instanceof \WC_Order ? $parent : $part;
		$pending   = RequestRules::pending_quantities( RequestRules::requests( $parent->get_meta( RequestRules::META ) ) );
		$held      = RequestRules::part_cancelled( $part->get_meta( RequestRules::CANCELLED_META ), array() );
		$completed = $part->get_date_completed();
		$delivered = $completed ? $completed->getTimestamp() : 0;
		$items     = $part->get_items( 'line_item' );
		$recorded  = StatementStore::sales_of_items( array_map( 'intval', array_keys( $items ) ) );
		$done      = true;
		foreach ( $items as $item_id => $item ) {
			$item_id = (int) $item_id;
			if ( ! $item instanceof \WC_Order_Item_Product || isset( $recorded[ $item_id ] ) ) {
				continue;
			}
			$parent_item = $parent === $part ? $item_id : (int) $item->get_meta( '_dokan_parent_order_item_id' );
			$unit        = $item->get_meta( OrderRules::UNIT_COST_META );
			$hold        = SettlementRules::hold(
				array(
					'delivered_at' => $delivered,
					'unit'         => $unit,
					'open_request' => ( $pending[ $parent_item ] ?? 0 ) > 0,
					'held'         => (int) ( $held[ $item_id ] ?? 0 ),
					'supplier'     => $supplier,
				),
				$week['end'],
				$now
			);
			$qty         = SettlementRules::payable_qty( (int) $item->get_quantity(), (int) $part->get_qty_refunded_for_item( $item_id ) );
			if ( 0 === $qty ) {
				continue; // Fully refunded: nothing to pay, nothing to hold.
			}
			if ( '' !== $hold ) {
				$done = false;
				if ( SettlementRules::HOLD_WINDOW !== $hold && count( $result['holds'] ) < self::MAX_HOLDS ) {
					$result['holds'][] = array(
						'order'    => $part->get_id(),
						'number'   => (string) $parent->get_order_number(),
						'item'     => $item->get_name(),
						'supplier' => $supplier,
						'reason'   => $hold,
					);
				}
				continue;
			}
			$statement = self::target( $supplier, $week['week'], $cache );
			if ( null === $statement ) {
				$done = false;
				++$result['waiting'];
				continue;
			}
			$unit_cents = (int) SettlementRules::unit_cents( $unit );
			$added      = StatementStore::add_line(
				$statement,
				array(
					'kind'         => SettlementRules::SALE,
					'line_key'     => SettlementRules::sale_key( $item_id ),
					'order_id'     => $part->get_id(),
					'item_id'      => $item_id,
					'qty'          => $qty,
					'unit_cents'   => $unit_cents,
					'amount_cents' => $qty * $unit_cents,
					'note'         => $item->get_name(),
				)
			);
			if ( $added ) {
				++$result['sales'];
				$result['statements'][ (int) $statement['id'] ] = true;
			} elseif ( array() === StatementStore::sales_of_items( array( $item_id ) ) ) {
				$done = false; // Not added and not recorded elsewhere (the statement was approved meanwhile).
			}
		}
		if ( $done ) {
			$part->update_meta_data( self::SETTLED_META, '1' );
			$part->save_meta_data();
		}
		return $result;
	}

	/**
	 * What a delivered supplier part has ready for the next statement: items past their return window, not on a
	 * statement yet and not on hold (for the supplier's Earnings page).
	 *
	 * @param \WC_Order $part Supplier part (or unsplit order), completed.
	 * @param int       $now  Current time.
	 * @return array{cents: int, items: int}
	 */
	public static function ready( \WC_Order $part, int $now ): array {
		$out = array(
			'cents' => 0,
			'items' => 0,
		);
		if ( 'completed' !== $part->get_status() || '' !== (string) $part->get_meta( self::SETTLED_META ) ) {
			return $out;
		}
		$parent    = $part->get_parent_id() > 0 ? wc_get_order( $part->get_parent_id() ) : $part;
		$parent    = $parent instanceof \WC_Order ? $parent : $part;
		$pending   = RequestRules::pending_quantities( RequestRules::requests( $parent->get_meta( RequestRules::META ) ) );
		$held      = RequestRules::part_cancelled( $part->get_meta( RequestRules::CANCELLED_META ), array() );
		$completed = $part->get_date_completed();
		$items     = $part->get_items( 'line_item' );
		$recorded  = StatementStore::sales_of_items( array_map( 'intval', array_keys( $items ) ) );
		foreach ( $items as $item_id => $item ) {
			$item_id = (int) $item_id;
			if ( ! $item instanceof \WC_Order_Item_Product || isset( $recorded[ $item_id ] ) ) {
				continue;
			}
			$parent_item = $parent === $part ? $item_id : (int) $item->get_meta( '_dokan_parent_order_item_id' );
			$unit        = $item->get_meta( OrderRules::UNIT_COST_META );
			$hold        = SettlementRules::hold(
				array(
					'delivered_at' => $completed ? $completed->getTimestamp() : 0,
					'unit'         => $unit,
					'open_request' => ( $pending[ $parent_item ] ?? 0 ) > 0,
					'held'         => (int) ( $held[ $item_id ] ?? 0 ),
					'supplier'     => (int) $part->get_meta( '_dokan_vendor_id' ),
				),
				$now,
				$now
			);
			$qty         = SettlementRules::payable_qty( (int) $item->get_quantity(), (int) $part->get_qty_refunded_for_item( $item_id ) );
			if ( '' === $hold && $qty > 0 ) {
				$out['cents'] += $qty * (int) SettlementRules::unit_cents( $unit );
				$out['items'] += $qty;
			}
		}
		return $out;
	}

	/**
	 * Adds deductions for items refunded after they went on a statement.
	 *
	 * @param array{week: string, end: int}    $week   Statement week.
	 * @param array<string, mixed>             $result Build result so far.
	 * @param array<int, array<string, mixed>> $cache  Statement cache.
	 * @return array<string, mixed>
	 */
	private static function add_deductions( array $week, array $result, array &$cache ): array {
		$ids = wc_get_orders(
			array(
				'type'       => 'shop_order',
				'status'     => array_keys( wc_get_order_statuses() ),
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- few flagged orders; bounded by limit.
					array(
						'key'     => self::RECHECK_META,
						'compare' => 'EXISTS',
					),
				),
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'limit'      => self::MAX_ORDERS,
				'return'     => 'ids',
			)
		);
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$order = wc_get_order( (int) $id );
			if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
				continue;
			}
			$items = $order->get_items( 'line_item' );
			$sales = StatementStore::sales_of_items( array_map( 'intval', array_keys( $items ) ) );
			$done  = true;
			foreach ( $sales as $item_id => $sale ) {
				$item = $items[ $item_id ] ?? null;
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				$due = SettlementRules::deduction( $sale['qty'], $sale['deducted'], (int) $item->get_quantity(), (int) $order->get_qty_refunded_for_item( $item_id ), $sale['unit_cents'] );
				if ( null === $due ) {
					continue;
				}
				$statement = self::target( $sale['supplier_id'], $week['week'], $cache );
				if ( null === $statement ) {
					$done = false;
					++$result['waiting'];
					continue;
				}
				$added = StatementStore::add_line(
					$statement,
					array(
						'kind'         => SettlementRules::DEDUCTION,
						'line_key'     => SettlementRules::deduction_key( $item_id, $due['level'] ),
						'order_id'     => $order->get_id(),
						'item_id'      => $item_id,
						'qty'          => $due['qty'],
						'unit_cents'   => $sale['unit_cents'],
						'amount_cents' => $due['cents'],
						/* translators: %s: item name */
						'note'         => sprintf( __( 'Refunded after statement: %s', 'supermall-core' ), $item->get_name() ),
					)
				);
				if ( $added ) {
					++$result['deductions'];
					$result['statements'][ (int) $statement['id'] ] = true;
				} else {
					$done = false;
				}
			}
			if ( $done ) {
				$order->delete_meta_data( self::RECHECK_META );
				$order->save_meta_data();
			}
		}
		return $result;
	}

	/**
	 * Carries negative closed statements to the supplier's next statement.
	 *
	 * @param array{week: string, end: int}    $week   Statement week.
	 * @param array<string, mixed>             $result Build result so far.
	 * @param array<int, array<string, mixed>> $cache  Statement cache.
	 * @return array<string, mixed>
	 */
	private static function add_carried( array $week, array $result, array &$cache ): array {
		foreach ( StatementStore::to_carry() as $closed ) {
			if ( (string) $closed['week_start'] >= $week['week'] ) {
				continue; // Never carried onto the same or an earlier week.
			}
			$statement = self::target( (int) $closed['supplier_id'], $week['week'], $cache );
			if ( null === $statement ) {
				++$result['waiting'];
				continue;
			}
			$added = StatementStore::add_line(
				$statement,
				array(
					'kind'         => SettlementRules::CARRY,
					'line_key'     => SettlementRules::carry_key( (int) $closed['id'] ),
					'amount_cents' => (int) $closed['net_cents'],
					/* translators: %s: first day of the week */
					'note'         => sprintf( __( 'Carried from the week of %s', 'supermall-core' ), (string) $closed['week_start'] ),
				)
			);
			if ( $added ) {
				++$result['carried'];
				$result['statements'][ (int) $statement['id'] ] = true;
			}
		}
		return $result;
	}

	/**
	 * Approves an open statement: totals are frozen; with nothing to pay it is closed (a negative net carries).
	 *
	 * @param int $id Statement ID.
	 * @return string '' on success, otherwise a problem code (not_found, not_open).
	 */
	public static function approve( int $id ): string {
		$statement = StatementStore::find( $id );
		if ( null === $statement ) {
			return 'not_found';
		}
		if ( ! StatementStore::transition(
			$id,
			SettlementRules::OPEN,
			SettlementRules::APPROVED,
			array(
				'approved_at' => array( gmdate( 'Y-m-d H:i:s' ), '%s' ),
				'approved_by' => array( get_current_user_id(), '%d' ),
			)
		) ) {
			return 'not_open';
		}
		// No line can be added now; work the totals out once more and keep them.
		$statement = StatementStore::refresh( $id, SettlementRules::APPROVED );
		$net       = null !== $statement ? (int) $statement['net_cents'] : 0;
		$status    = SettlementRules::status_after_approval( $net );
		if ( SettlementRules::CLOSED === $status ) {
			StatementStore::transition( $id, SettlementRules::APPROVED, SettlementRules::CLOSED );
		}
		AuditLog::record( 'statement', $id, 'statement_approved', '', SettlementRules::money( $net ), $status );
		SupplierEarnings::bump_revision();
		return '';
	}

	/**
	 * Reopens an approved (unpaid) statement for corrections.
	 *
	 * @param int $id Statement ID.
	 * @return string '' on success, otherwise not_approved.
	 */
	public static function reopen( int $id ): string {
		if ( ! StatementStore::transition(
			$id,
			SettlementRules::APPROVED,
			SettlementRules::OPEN,
			array(
				'approved_at' => array( null, '%s' ),
				'approved_by' => array( 0, '%d' ),
			)
		) ) {
			return 'not_approved';
		}
		StatementStore::refresh( $id );
		AuditLog::record( 'statement', $id, 'statement_reopened' );
		SupplierEarnings::bump_revision();
		return '';
	}

	/**
	 * Adds an adjustment to an open statement.
	 *
	 * @param int      $id     Statement ID.
	 * @param int|null $cents  Amount (negative = charge to the supplier).
	 * @param string   $reason Reason (shown to the supplier).
	 * @return list<string> Problems (empty on success).
	 */
	public static function adjust( int $id, ?int $cents, string $reason ): array {
		$statement = StatementStore::find( $id );
		if ( null === $statement ) {
			return array( 'not_found' );
		}
		$reason   = trim( $reason );
		$problems = SettlementRules::check_adjustment( $cents, $reason, (string) $statement['status'] );
		if ( array() !== $problems ) {
			return $problems;
		}
		$added = StatementStore::add_line(
			$statement,
			array(
				'kind'         => SettlementRules::ADJUSTMENT,
				'line_key'     => 'adj:' . $id . ':' . str_replace( '-', '', wp_generate_uuid4() ),
				'amount_cents' => (int) $cents,
				'note'         => $reason,
			)
		);
		if ( ! $added ) {
			return array( 'not_open' );
		}
		StatementStore::refresh( $id );
		AuditLog::record( 'statement', $id, 'statement_adjusted', '', SettlementRules::money( (int) $cents ), $reason );
		SupplierEarnings::bump_revision();
		return array();
	}

	/**
	 * Records the payout of an approved statement; the statement is then locked and the supplier is emailed.
	 *
	 * @param int                                                                     $id     Statement ID.
	 * @param array{date: string, method: string, reference: string, cents: int|null} $payout Payout.
	 * @return list<string> Problems (empty on success).
	 */
	public static function pay( int $id, array $payout ): array {
		$statement = StatementStore::find( $id );
		if ( null === $statement ) {
			return array( 'not_found' );
		}
		$today    = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$payout   = array(
			'date'      => trim( $payout['date'] ),
			'method'    => $payout['method'],
			'reference' => trim( $payout['reference'] ),
			'cents'     => $payout['cents'],
		);
		$problems = SettlementRules::check_payout( $payout, (string) $statement['status'], (int) $statement['net_cents'], (string) $statement['week_start'], $today );
		if ( array() !== $problems ) {
			return $problems;
		}
		$done = StatementStore::transition(
			$id,
			SettlementRules::APPROVED,
			SettlementRules::PAID,
			array(
				'paid_on'          => array( $payout['date'], '%s' ),
				'paid_method'      => array( $payout['method'], '%s' ),
				'paid_reference'   => array( $payout['reference'], '%s' ),
				'paid_cents'       => array( (int) $payout['cents'], '%d' ),
				'paid_by'          => array( get_current_user_id(), '%d' ),
				'paid_recorded_at' => array( gmdate( 'Y-m-d H:i:s' ), '%s' ),
			)
		);
		if ( ! $done ) {
			return array( 'not_approved' );
		}
		AuditLog::record( 'statement', $id, 'statement_paid', '', SettlementRules::money( (int) $payout['cents'] ), $payout['method'] . ' ' . $payout['reference'] );
		SupplierEarnings::bump_revision();
		$paid = StatementStore::find( $id );
		if ( null !== $paid ) {
			self::send_paid( $paid );
		}
		return array();
	}

	/**
	 * Sets the withholding rate (applies to statements still open; approved ones keep theirs).
	 *
	 * @param int $bp Rate in basis points.
	 */
	public static function set_rate( int $bp ): void {
		$old = StatementStore::rate();
		if ( $old === $bp ) {
			return;
		}
		update_option( StatementStore::RATE_OPTION, $bp, false );
		AuditLog::record( 'settings', 0, 'withholding_rate', (string) $old, (string) $bp, 'basis points' );
		foreach ( StatementStore::with_status( SettlementRules::OPEN ) as $statement ) {
			StatementStore::refresh( (int) $statement['id'] );
		}
		SupplierEarnings::bump_revision();
	}

	/**
	 * Adds the settlement emails to WooCommerce's emails.
	 *
	 * @param mixed $emails Email key => object.
	 * @return mixed
	 */
	public static function email_classes( $emails ) {
		if ( is_array( $emails ) && class_exists( '\WC_Email' ) ) {
			$emails[ self::EMAIL_PAID ]  = new StatementPaidEmail();
			$emails[ self::EMAIL_READY ] = new StatementsReadyEmail();
		}
		return $emails;
	}

	/**
	 * Emails the supplier that a statement is paid.
	 *
	 * @param array<string, mixed> $statement Paid statement.
	 */
	private static function send_paid( array $statement ): void {
		$email = function_exists( 'WC' ) ? ( WC()->mailer()->get_emails()[ self::EMAIL_PAID ] ?? null ) : null;
		if ( is_object( $email ) && method_exists( $email, 'trigger_paid' ) ) {
			$email->trigger_paid( $statement );
		}
	}

	/**
	 * Emails the admin the statements of a week waiting for approval or payout.
	 *
	 * @param string $week Week key.
	 */
	public static function send_ready( string $week ): void {
		$ready = array_values( array_filter( StatementStore::of_week( $week ), static fn( array $s ): bool => in_array( $s['status'], array( SettlementRules::OPEN, SettlementRules::APPROVED ), true ) ) );
		if ( array() === $ready ) {
			return;
		}
		$email = function_exists( 'WC' ) ? ( WC()->mailer()->get_emails()[ self::EMAIL_READY ] ?? null ) : null;
		if ( is_object( $email ) && method_exists( $email, 'trigger_ready' ) ) {
			$email->trigger_ready( $week, $ready );
		}
	}
}
