<?php
/**
 * Business rules for supplier settlements (Phase 7 step 5), free of WordPress calls so they can be unit tested.
 *
 * Approved plan (2026-12-14): one statement per supplier per week (Monday–Sunday, Manila time). A delivered item is
 * ready to pay once its 7-day return window has ended, no cancellation or return request on it is open, nothing on
 * it is waiting for a cancellation refund and its cost was recorded at checkout. Amount = unit cost × (quantity −
 * refunded), in whole centavos. A refund after an item was put on a statement becomes a deduction on the next
 * statement still open (paid statements are never changed). A statement below zero pays nothing and the difference
 * carries to the supplier's next statement. Withholding (RR 16-2023) is a rate in basis points, 0 until the
 * accountant confirms it.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Settlements;

/**
 * Pure settlement rules: weeks, eligibility, amounts, totals, statuses and payouts.
 */
final class SettlementRules {

	/**
	 * Statement statuses: being prepared (lines can be added), approved (ready to pay), paid (locked), closed
	 * (nothing to pay: zero or carried to the next statement; locked).
	 */
	public const OPEN     = 'open';
	public const APPROVED = 'approved';
	public const PAID     = 'paid';
	public const CLOSED   = 'closed';

	/**
	 * Line kinds.
	 */
	public const SALE       = 'sale';
	public const DEDUCTION  = 'deduction';
	public const ADJUSTMENT = 'adjustment';
	public const CARRY      = 'carry';

	/**
	 * Payout methods (money is sent by the owner outside the site; the site records it).
	 */
	public const METHODS = array( 'bank', 'gcash', 'maya' );

	/**
	 * Why a delivered item is not ready to pay.
	 */
	public const HOLD_WINDOW   = 'window';
	public const HOLD_REQUEST  = 'request';
	public const HOLD_CANCEL   = 'cancel';
	public const HOLD_COST     = 'cost';
	public const HOLD_SUPPLIER = 'supplier';

	/**
	 * Return window after delivery, in seconds (same 7 days as RequestRules::RETURN_DAYS).
	 */
	public const WINDOW = 7 * 86400;

	/**
	 * Highest withholding rate accepted, in basis points (15%).
	 */
	public const MAX_WITHHOLDING_BP = 1500;

	/**
	 * Longest adjustment reason and payout reference.
	 */
	public const REASON_MAX    = 200;
	public const REFERENCE_MAX = 100;

	/**
	 * Largest single adjustment, in centavos (₱1,000,000).
	 */
	public const ADJUSTMENT_MAX = 100000000;

	/**
	 * Monday 00:00 of the week holding a time, in the store's time zone.
	 *
	 * @param int           $timestamp Unix time.
	 * @param \DateTimeZone $zone      Store time zone.
	 */
	public static function week_start( int $timestamp, \DateTimeZone $zone ): \DateTimeImmutable {
		$local = ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone );
		$days  = (int) $local->format( 'N' ) - 1;
		return $local->setTime( 0, 0 )->modify( '-' . $days . ' days' );
	}

	/**
	 * The last week that has fully ended at a time: its Monday ('Y-m-d') and its last second (Unix time).
	 *
	 * @param int           $now  Unix time.
	 * @param \DateTimeZone $zone Store time zone.
	 * @return array{week: string, end: int}
	 */
	public static function last_closed_week( int $now, \DateTimeZone $zone ): array {
		$this_monday = self::week_start( $now, $zone );
		$monday      = $this_monday->modify( '-7 days' );
		return array(
			'week' => $monday->format( 'Y-m-d' ),
			'end'  => $this_monday->getTimestamp() - 1,
		);
	}

	/**
	 * A valid week key (a Monday, 'Y-m-d'), or '' for anything else.
	 *
	 * @param string $value Requested week.
	 */
	public static function week( string $value ): string {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 2000 ) {
			return '';
		}
		return '1' === ( new \DateTimeImmutable( $value . ' 12:00:00', new \DateTimeZone( 'UTC' ) ) )->format( 'N' ) ? $value : '';
	}

	/**
	 * Last day of a week ('Y-m-d', the Sunday).
	 *
	 * @param string $week Week key.
	 */
	public static function week_last_day( string $week ): string {
		return ( new \DateTimeImmutable( $week . ' 12:00:00', new \DateTimeZone( 'UTC' ) ) )->modify( '+6 days' )->format( 'Y-m-d' );
	}

	/**
	 * Amount in whole centavos from a decimal string; null when it is not a usable amount.
	 *
	 * @param mixed $value  Amount ("199", "199.5", "1,234.50", "-20").
	 * @param bool  $signed Whether a minus sign is allowed.
	 */
	public static function to_cents( $value, bool $signed = false ): ?int {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$text = str_replace( array( ',', ' ', '₱' ), '', trim( (string) $value ) );
		if ( 1 !== preg_match( '/^([+-]?)(\d{1,9})(?:\.(\d{1,2}))?\z/', $text, $m ) ) {
			return null;
		}
		if ( '-' === $m[1] && ! $signed ) {
			return null;
		}
		$cents = (int) $m[2] * 100 + (int) str_pad( $m[3] ?? '', 2, '0' );
		return '-' === $m[1] ? -$cents : $cents;
	}

	/**
	 * Unit cost recorded on an order line, in centavos; null when no usable cost is recorded.
	 *
	 * @param mixed $unit Stored unit cost.
	 */
	public static function unit_cents( $unit ): ?int {
		if ( ! is_scalar( $unit ) || '' === trim( (string) $unit ) || ! is_numeric( $unit ) || (float) $unit < 0 ) {
			return null;
		}
		return (int) round( (float) $unit * 100 );
	}

	/**
	 * Centavos as a signed decimal string ("-1234.50").
	 *
	 * @param int $cents Centavos.
	 */
	public static function money( int $cents ): string {
		$abs = abs( $cents );
		return ( $cents < 0 ? '-' : '' ) . sprintf( '%d.%02d', intdiv( $abs, 100 ), $abs % 100 );
	}

	/**
	 * Whether a delivered order line can go on a statement whose week ends at $cutoff, or why not.
	 *
	 * @param array{delivered_at: int, unit: mixed, open_request: bool, held: int, supplier: int} $line Line facts:
	 *        when its part was delivered, the recorded unit cost, whether an open request includes it, quantity
	 *        cancelled but not yet refunded, and the supplier's user ID.
	 * @param int                                                                                 $cutoff Last second of the statement week.
	 * @param int                                                                                 $now    Current time.
	 * @return string '' when ready, otherwise a HOLD_* reason.
	 */
	public static function hold( array $line, int $cutoff, int $now ): string {
		$ready_at = (int) $line['delivered_at'] + self::WINDOW;
		if ( (int) $line['delivered_at'] <= 0 || $ready_at > min( $cutoff, $now ) ) {
			return self::HOLD_WINDOW;
		}
		if ( (int) $line['supplier'] <= 0 ) {
			return self::HOLD_SUPPLIER;
		}
		if ( $line['open_request'] ) {
			return self::HOLD_REQUEST;
		}
		if ( (int) $line['held'] > 0 ) {
			return self::HOLD_CANCEL;
		}
		if ( null === self::unit_cents( $line['unit'] ) ) {
			return self::HOLD_COST;
		}
		return '';
	}

	/**
	 * Quantity to pay for: ordered less refunded (never below zero).
	 *
	 * @param int $ordered  Ordered quantity.
	 * @param int $refunded Refunded quantity (either sign).
	 */
	public static function payable_qty( int $ordered, int $refunded ): int {
		return max( 0, $ordered - abs( $refunded ) );
	}

	/**
	 * The deduction due on a line already on a statement, after more of it was refunded.
	 *
	 * @param int $sale_qty  Quantity on the sale line.
	 * @param int $deducted  Quantity already deducted on earlier statements.
	 * @param int $ordered   Ordered quantity.
	 * @param int $refunded  Refunded quantity now (either sign).
	 * @param int $unit      Unit cost on the sale line, in centavos.
	 * @return array{qty: int, cents: int, level: int}|null Quantity and (negative) amount to deduct, and the total
	 *         quantity deducted afterwards (part of the line key, so each step is recorded once); null when none.
	 */
	public static function deduction( int $sale_qty, int $deducted, int $ordered, int $refunded, int $unit ): ?array {
		$owed      = self::payable_qty( $ordered, $refunded );
		$accounted = $sale_qty - $deducted;
		$qty       = min( $accounted, $accounted - $owed );
		if ( $qty <= 0 ) {
			return null;
		}
		return array(
			'qty'   => $qty,
			'cents' => -$qty * $unit,
			'level' => $deducted + $qty,
		);
	}

	/**
	 * Line keys: each fact is recorded once, whatever statement it lands on (unique in the lines table).
	 *
	 * @param int $item Supplier-part order line ID.
	 */
	public static function sale_key( int $item ): string {
		return 'sale:' . $item;
	}

	/**
	 * Deduction key.
	 *
	 * @param int $item  Order line ID.
	 * @param int $level Total quantity deducted on the line after this deduction.
	 */
	public static function deduction_key( int $item, int $level ): string {
		return 'ded:' . $item . ':' . $level;
	}

	/**
	 * Carry key.
	 *
	 * @param int $statement Statement whose negative total is carried.
	 */
	public static function carry_key( int $statement ): string {
		return 'carry:' . $statement;
	}

	/**
	 * Totals of a statement.
	 *
	 * @param list<array{kind: string, amount_cents: int}> $lines Statement lines.
	 * @param int                                          $bp    Withholding rate in basis points.
	 * @return array{sales: int, deductions: int, adjustments: int, carried: int, total: int, withholding: int, net: int}
	 */
	public static function totals( array $lines, int $bp ): array {
		$sum = array(
			self::SALE       => 0,
			self::DEDUCTION  => 0,
			self::ADJUSTMENT => 0,
			self::CARRY      => 0,
		);
		foreach ( $lines as $line ) {
			if ( isset( $sum[ $line['kind'] ] ) ) {
				$sum[ $line['kind'] ] += (int) $line['amount_cents'];
			}
		}
		$total       = array_sum( $sum );
		$withholding = self::withholding( $total, $bp );
		return array(
			'sales'       => $sum[ self::SALE ],
			'deductions'  => $sum[ self::DEDUCTION ],
			'adjustments' => $sum[ self::ADJUSTMENT ],
			'carried'     => $sum[ self::CARRY ],
			'total'       => $total,
			'withholding' => $withholding,
			'net'         => $total - $withholding,
		);
	}

	/**
	 * Tax withheld on a positive total, rounded half up to the centavo.
	 *
	 * @param int $total Statement total in centavos.
	 * @param int $bp    Rate in basis points (100 = 1%).
	 */
	public static function withholding( int $total, int $bp ): int {
		if ( $total <= 0 || $bp <= 0 ) {
			return 0;
		}
		return intdiv( $total * min( $bp, self::MAX_WITHHOLDING_BP ) * 2 + 10000, 20000 );
	}

	/**
	 * A valid withholding rate in basis points from a percentage ("1", "0.5"), or null.
	 *
	 * @param mixed $percent Requested percentage.
	 */
	public static function rate_bp( $percent ): ?int {
		if ( ! is_scalar( $percent ) || 1 !== preg_match( '/^(\d{1,2})(?:\.(\d{1,2}))?\z/', trim( (string) $percent ), $m ) ) {
			return null;
		}
		$bp = (int) $m[1] * 100 + (int) str_pad( $m[2] ?? '', 2, '0' );
		return $bp <= self::MAX_WITHHOLDING_BP ? $bp : null;
	}

	/**
	 * Status after approval: approved when there is money to pay, closed otherwise (a negative net is carried).
	 *
	 * @param int $net Net in centavos.
	 */
	public static function status_after_approval( int $net ): string {
		return $net > 0 ? self::APPROVED : self::CLOSED;
	}

	/**
	 * Whether lines can still be added to a statement.
	 *
	 * @param string $status Statement status.
	 */
	public static function is_open( string $status ): bool {
		return self::OPEN === $status;
	}

	/**
	 * Whether a statement can no longer change.
	 *
	 * @param string $status Statement status.
	 */
	public static function is_locked( string $status ): bool {
		return in_array( $status, array( self::PAID, self::CLOSED ), true );
	}

	/**
	 * Problems with an adjustment.
	 *
	 * @param int|null $cents  Amount in centavos (null when not a valid amount).
	 * @param string   $reason Reason.
	 * @param string   $status Statement status.
	 * @return list<string> Problem codes: not_open, amount, reason.
	 */
	public static function check_adjustment( ?int $cents, string $reason, string $status ): array {
		$problems = array();
		if ( ! self::is_open( $status ) ) {
			$problems[] = 'not_open';
		}
		if ( null === $cents || 0 === $cents || abs( $cents ) > self::ADJUSTMENT_MAX ) {
			$problems[] = 'amount';
		}
		$reason = trim( $reason );
		if ( '' === $reason || self::length( $reason ) > self::REASON_MAX ) {
			$problems[] = 'reason';
		}
		return $problems;
	}

	/**
	 * Problems with a payout record.
	 *
	 * @param array{date: string, method: string, reference: string, cents: int|null} $payout Payout entered.
	 * @param string                                                                  $status Statement status.
	 * @param int                                                                     $net    Statement net in centavos.
	 * @param string                                                                  $earliest First allowed date ('Y-m-d', the statement week's Monday).
	 * @param string                                                                  $today  Today ('Y-m-d', store time).
	 * @return list<string> Problem codes: not_approved, date, method, reference, amount.
	 */
	public static function check_payout( array $payout, string $status, int $net, string $earliest, string $today ): array {
		$problems = array();
		if ( self::APPROVED !== $status ) {
			$problems[] = 'not_approved';
		}
		$date = $payout['date'];
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || $date < $earliest || $date > $today ) {
			$problems[] = 'date';
		}
		if ( ! in_array( $payout['method'], self::METHODS, true ) ) {
			$problems[] = 'method';
		}
		$reference = trim( $payout['reference'] );
		if ( '' === $reference || self::length( $reference ) > self::REFERENCE_MAX ) {
			$problems[] = 'reference';
		}
		if ( null === $payout['cents'] || $payout['cents'] !== $net || $net <= 0 ) {
			$problems[] = 'amount';
		}
		return $problems;
	}

	/**
	 * Amount the courier collects for each supplier part of a Cash on Delivery order, or null where it cannot be
	 * worked out safely (the slip then says to ask the store).
	 *
	 * Every part gets an amount only when the parts add up to what the customer owes on the whole order; a part with
	 * items cancelled but not yet refunded gets none.
	 *
	 * @param int                                      $order_cents What the customer owes on the order (total less refunds).
	 * @param array<int, array{cents: int, held: int}> $parts       Part ID => total less refunds, quantity cancelled but not refunded.
	 * @return array<int, int|null>
	 */
	public static function cod_amounts( int $order_cents, array $parts ): array {
		$sum = 0;
		foreach ( $parts as $part ) {
			$sum += (int) $part['cents'];
		}
		$out = array();
		foreach ( $parts as $id => $part ) {
			$out[ $id ] = ( $sum === $order_cents && (int) $part['held'] <= 0 && (int) $part['cents'] >= 0 ) ? (int) $part['cents'] : null;
		}
		return $out;
	}

	/**
	 * Text length in characters.
	 *
	 * @param string $text Text.
	 */
	private static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
