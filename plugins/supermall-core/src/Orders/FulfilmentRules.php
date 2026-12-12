<?php
/**
 * Order status sync and fulfilment follow-up rules (Phase 7 step 3), free of WordPress calls so they can be unit
 * tested.
 *
 * - The customer's (main) order follows its supplier parts: "Shipped" once every active part is sent, "Completed"
 *   (delivered) once every active part is delivered. Cancelled and refunded parts do not count. Dokan Lite only
 *   completes the main order when every part is completed, so one cancelled part would leave it open for ever.
 * - Late: a part still not fully sent LATE_TO_SHIP_DAYS after payment; a part sent LATE_DELIVERY_DAYS ago and still
 *   not delivered. Defaults chosen 2026-12-12 (owner can change).
 * - Delivery problems on a parcel, set by the admin only: failed delivery attempt, returned to sender.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Pure fulfilment rules.
 */
final class FulfilmentRules {

	/**
	 * Days after payment before a part not yet fully sent is late.
	 */
	public const LATE_TO_SHIP_DAYS = 2;

	/**
	 * Days after the last parcel was sent before a part not yet delivered is late.
	 */
	public const LATE_DELIVERY_DAYS = 7;

	/**
	 * Delivery problems the admin can set on a parcel.
	 */
	public const PROBLEMS = array( 'failed_attempt', 'returned' );

	/**
	 * Main-order statuses the sync may change. Others (pending, on hold, cancelled, refunded, failed, completed) are
	 * left to the admin.
	 */
	private const SYNCED_MAIN = array( 'processing', ShippingRules::SHIPPED );

	/**
	 * Part statuses that count towards delivery.
	 */
	private const ACTIVE = array( 'processing', ShippingRules::SHIPPED, 'completed' );

	/**
	 * New status for the customer's order, or '' when it should not change.
	 *
	 * @param string   $main  Main order status (without "wc-").
	 * @param string[] $parts Supplier part statuses (without "wc-").
	 */
	public static function main_status( string $main, array $parts ): string {
		if ( ! in_array( $main, self::SYNCED_MAIN, true ) ) {
			return '';
		}
		$active = array_values( array_filter( $parts, static fn( $s ): bool => in_array( $s, self::ACTIVE, true ) ) );
		if ( array() === $active ) {
			return '';
		}
		$target = 'processing';
		if ( array() === array_diff( $active, array( 'completed' ) ) ) {
			$target = 'completed';
		} elseif ( ! in_array( 'processing', $active, true ) ) {
			$target = ShippingRules::SHIPPED;
		}
		return $target === $main ? '' : $target;
	}

	/**
	 * Whole days between two times (never negative).
	 *
	 * @param int $from Earlier Unix time.
	 * @param int $now  Current Unix time.
	 */
	public static function days( int $from, int $now ): int {
		return $from > 0 && $now > $from ? intdiv( $now - $from, 86400 ) : 0;
	}

	/**
	 * Whether a part still being prepared is late.
	 *
	 * @param int $paid_at Payment time (0 = unknown).
	 * @param int $now     Current time.
	 */
	public static function late_to_ship( int $paid_at, int $now ): bool {
		return $paid_at > 0 && self::days( $paid_at, $now ) >= self::LATE_TO_SHIP_DAYS;
	}

	/**
	 * Whether a sent part is late to arrive.
	 *
	 * @param int $sent_at Time the last parcel was sent (0 = unknown).
	 * @param int $now     Current time.
	 */
	public static function late_delivery( int $sent_at, int $now ): bool {
		return $sent_at > 0 && self::days( $sent_at, $now ) >= self::LATE_DELIVERY_DAYS;
	}

	/**
	 * Problem key if known; '' clears the problem; null when not valid.
	 *
	 * @param string $raw Submitted value.
	 */
	public static function problem( string $raw ): ?string {
		if ( '' === $raw || in_array( $raw, self::PROBLEMS, true ) ) {
			return $raw;
		}
		return null;
	}

	/**
	 * Whether the admin can set a delivery problem on a part's parcel: only while it is on its way.
	 *
	 * @param string $status Part status (without "wc-").
	 */
	public static function can_set_problem( string $status ): bool {
		return in_array( $status, array( 'processing', ShippingRules::SHIPPED ), true );
	}

	/**
	 * Time the last parcel was sent (0 when none).
	 *
	 * @param list<array<string, mixed>> $parcels Clean parcels (ShippingRules::parcels()).
	 */
	public static function last_sent( array $parcels ): int {
		$last = 0;
		foreach ( $parcels as $parcel ) {
			$last = max( $last, (int) ( $parcel['shipped_at'] ?? 0 ) );
		}
		return $last;
	}

	/**
	 * Whether any parcel has a delivery problem.
	 *
	 * @param list<array<string, mixed>> $parcels Clean parcels.
	 */
	public static function has_problem( array $parcels ): bool {
		foreach ( $parcels as $parcel ) {
			if ( '' !== (string) ( $parcel['problem'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}
}
