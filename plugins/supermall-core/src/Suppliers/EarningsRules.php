<?php
/**
 * Business rules for supplier earnings (Phase 6 step 5), free of WordPress calls so they can be unit tested.
 *
 * Approved plan (2026-12-11): "Earnings (read-only): cost × quantity per sub-order and running totals (D2).
 * Payouts/settlements = Phase 7." An order's supplier amount is the sum of unit cost recorded at checkout × net
 * quantity (ordered minus refunded), as on the Orders page. Delivered (completed) orders are earned, in the month
 * they were delivered; orders being prepared (processing) are shown as "on the way"; cancelled, refunded and unpaid
 * orders earn nothing.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

/**
 * Pure earnings rules: grouping orders into totals and months.
 */
final class EarningsRules {

	/**
	 * An empty total.
	 *
	 * @return array{orders: int, items: int, total: float, missing: int}
	 */
	public static function empty_total(): array {
		return array(
			'orders'  => 0,
			'items'   => 0,
			'total'   => 0.0,
			'missing' => 0,
		);
	}

	/**
	 * An empty summary.
	 *
	 * @return array{preparing: array{orders: int, items: int, total: float, missing: int}, delivered: array{orders: int, items: int, total: float, missing: int}, months: array<string, array{orders: int, items: int, total: float, missing: int, ids: array<int, int>}>}
	 */
	public static function empty_summary(): array {
		return array(
			'preparing' => self::empty_total(),
			'delivered' => self::empty_total(),
			'months'    => array(),
		);
	}

	/**
	 * Adds one order to a summary.
	 *
	 * @param array<string, mixed> $summary Summary from empty_summary() or earlier add() calls.
	 * @param array<string, mixed> $order   Keys: id (int), status (without "wc-"), month ('YYYY-MM' delivery month,
	 *                                      completed orders only), ts (delivery time), items (net quantity), total
	 *                                      (recorded amount), missing (lines without a recorded cost).
	 * @return array<string, mixed>
	 */
	public static function add( array $summary, array $order ): array {
		$status = (string) ( $order['status'] ?? '' );
		if ( 'processing' === $status || 'shipped' === $status ) {
			$summary['preparing'] = self::plus( $summary['preparing'], $order );
			return $summary;
		}
		if ( 'completed' !== $status ) {
			return $summary;
		}
		$month = self::month( (string) ( $order['month'] ?? '' ) );
		if ( '' === $month ) {
			return $summary;
		}
		$summary['delivered'] = self::plus( $summary['delivered'], $order );
		$current              = $summary['months'][ $month ] ?? self::empty_total() + array( 'ids' => array() );
		$ids                  = $current['ids'];
		unset( $current['ids'] );
		$current = self::plus( $current, $order );
		// Order ID => delivery time, so a month's orders can be listed newest first.
		$ids[ (int) ( $order['id'] ?? 0 ) ] = (int) ( $order['ts'] ?? 0 );
		$summary['months'][ $month ]        = $current + array( 'ids' => $ids );
		krsort( $summary['months'] );
		return $summary;
	}

	/**
	 * Adds an order's numbers to a total.
	 *
	 * @param array<string, mixed> $total Total.
	 * @param array<string, mixed> $order Order numbers.
	 * @return array{orders: int, items: int, total: float, missing: int}
	 */
	private static function plus( array $total, array $order ): array {
		return array(
			'orders'  => (int) $total['orders'] + 1,
			'items'   => (int) $total['items'] + max( 0, (int) ( $order['items'] ?? 0 ) ),
			'total'   => round( (float) $total['total'] + (float) ( $order['total'] ?? 0 ), 2 ),
			'missing' => (int) $total['missing'] + max( 0, (int) ( $order['missing'] ?? 0 ) ),
		);
	}

	/**
	 * A valid month key ('YYYY-MM'), or '' for anything else.
	 *
	 * @param string $value Requested month.
	 */
	public static function month( string $value ): string {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})$/', $value, $m ) ) {
			return '';
		}
		$month = (int) $m[2];
		return ( (int) $m[1] >= 2000 && $month >= 1 && $month <= 12 ) ? $value : '';
	}

	/**
	 * Month key of a time in the store's time zone.
	 *
	 * @param int           $timestamp Unix time.
	 * @param \DateTimeZone $zone      Store time zone (Asia/Manila).
	 */
	public static function month_of( int $timestamp, \DateTimeZone $zone ): string {
		return ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone )->format( 'Y-m' );
	}

	/**
	 * Months for the "By month" table: the current month plus every month with deliveries, newest first.
	 *
	 * @param string               $current Current month key.
	 * @param array<string, mixed> $months  Summary months.
	 * @return list<string>
	 */
	public static function table_months( string $current, array $months ): array {
		$list = array_map( 'strval', array_keys( $months ) );
		if ( '' !== self::month( $current ) ) {
			$list[] = $current;
		}
		$list = array_values( array_unique( array_filter( $list, static fn( string $m ): bool => '' !== self::month( $m ) ) ) );
		rsort( $list );
		return $list;
	}

	/**
	 * Amount text: "Not recorded" when nothing has a recorded cost, the total with "*" when some items have none.
	 *
	 * @param float  $total        Recorded total.
	 * @param int    $missing      Lines without a recorded cost.
	 * @param string $formatted    The total formatted as money.
	 * @param string $not_recorded Text for "not recorded".
	 */
	public static function amount_text( float $total, int $missing, string $formatted, string $not_recorded ): string {
		if ( $missing > 0 && 0.0 === round( $total, 2 ) ) {
			return $not_recorded . ' *';
		}
		return $formatted . ( $missing > 0 ? ' *' : '' );
	}

	/**
	 * One page of a month's order IDs, newest delivery first.
	 *
	 * @param array<int, int> $ids      Order ID => delivery time.
	 * @param int             $page     Page number (from 1).
	 * @param int             $per_page Orders per page.
	 * @return list<int>
	 */
	public static function page_ids( array $ids, int $page, int $per_page ): array {
		arsort( $ids );
		$keys = array_map( 'intval', array_keys( $ids ) );
		return array_slice( $keys, ( max( 1, $page ) - 1 ) * max( 1, $per_page ), max( 1, $per_page ) );
	}
}
