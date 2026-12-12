<?php
/**
 * Business rules for supplier orders (Phase 6 step 4), free of WordPress calls so they can be unit tested.
 *
 * Approved plan (2026-12-11): a supplier sees only their own orders, and only once they are paid or confirmed for
 * delivery (Cash on Delivery orders are confirmed at "Processing"); they see the customer's name, mobile number and
 * delivery address, the items, quantities and their own cost amounts (D2: supplier pay = cost × qty); never the
 * customer's email, retail prices or payment details. Only orders being prepared ("Processing") can be acted on.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

/**
 * Pure order rules: which orders a supplier sees, what they may do, and their amounts.
 */
final class OrderRules {

	/**
	 * Order item meta: the supplier's approved unit cost when the order was placed.
	 */
	public const UNIT_COST_META = '_supermall_unit_cost';

	/**
	 * Order meta: when the order was first paid or confirmed for delivery (released to the supplier).
	 */
	public const RELEASED_META = '_supermall_released_at';

	/**
	 * Statuses that release an order to its supplier.
	 */
	public const RELEASE_STATUSES = array( 'processing', 'shipped', 'completed' );

	/**
	 * Supplier order list tabs: key => statuses (without "wc-").
	 */
	public const TABS = array(
		'wc-processing'      => array( 'processing' ),
		'wc-shipped'         => array( 'shipped' ),
		'wc-completed'       => array( 'completed' ),
		'cancelled-refunded' => array( 'cancelled', 'refunded' ),
	);

	/**
	 * Default tab.
	 */
	public const DEFAULT_TAB = 'wc-processing';

	/**
	 * Whether a supplier may see an order with this status.
	 *
	 * Processing, shipped and completed orders are paid or confirmed. A cancelled or refunded order is shown only if it was
	 * released before (paid or confirmed, then cancelled or refunded); an order cancelled before payment never was
	 * the supplier's to prepare. Pending, on-hold (waiting for payment), failed and draft orders are not shown.
	 *
	 * @param string $status   Order status without "wc-".
	 * @param bool   $released Whether the order was released to the supplier.
	 */
	public static function visible( string $status, bool $released ): bool {
		if ( in_array( $status, self::RELEASE_STATUSES, true ) ) {
			return true;
		}
		return $released && in_array( $status, array( 'cancelled', 'refunded' ), true );
	}

	/**
	 * Tab key from a request value (unknown values fall back to the default tab).
	 *
	 * @param string $requested Requested tab.
	 */
	public static function tab( string $requested ): string {
		return array_key_exists( $requested, self::TABS ) ? $requested : self::DEFAULT_TAB;
	}

	/**
	 * Whether a tab needs the order to have been released (cancelled and refunded orders).
	 *
	 * @param string $tab Tab key.
	 */
	public static function tab_needs_release( string $tab ): bool {
		return 'cancelled-refunded' === $tab;
	}

	/**
	 * Whether a supplier may mark an order completed (delivered): only shipped orders (Phase 7 step 1: an order is
	 * shipped with its parcels first).
	 *
	 * @param string $status Order status without "wc-".
	 */
	public static function can_complete( string $status ): bool {
		return 'shipped' === $status;
	}

	/**
	 * Quantity the supplier is paid for: ordered minus refunded (WooCommerce stores refunds as negative numbers).
	 *
	 * @param int $ordered  Quantity ordered.
	 * @param int $refunded Refunded quantity (zero or negative).
	 */
	public static function net_quantity( int $ordered, int $refunded ): int {
		return max( 0, $ordered + min( 0, $refunded ) );
	}

	/**
	 * Supplier amount for one line: unit cost × quantity.
	 *
	 * @param string $unit_cost Unit cost recorded at order time ('' when none was recorded).
	 * @param int    $quantity  Net quantity.
	 * @return float|null Null when no cost was recorded.
	 */
	public static function line_amount( string $unit_cost, int $quantity ): ?float {
		if ( '' === trim( $unit_cost ) || ! is_numeric( $unit_cost ) ) {
			return null;
		}
		return round( (float) $unit_cost * $quantity, 2 );
	}

	/**
	 * Total of the line amounts; null amounts are counted as missing.
	 *
	 * @param array<int, float|null> $amounts Line amounts.
	 * @return array{total: float, missing: int}
	 */
	public static function total( array $amounts ): array {
		$total   = 0.0;
		$missing = 0;
		foreach ( $amounts as $amount ) {
			if ( null === $amount ) {
				++$missing;
				continue;
			}
			$total += $amount;
		}
		return array(
			'total'   => round( $total, 2 ),
			'missing' => $missing,
		);
	}

	/**
	 * Delivery contact for the supplier: the shipping details when the order has a shipping address, otherwise the
	 * billing details. Only name, phone and address: never email.
	 *
	 * @param array<string, string> $shipping Keys name, phone, address.
	 * @param array<string, string> $billing  Keys name, phone, address.
	 * @return array{name: string, phone: string, address: string}
	 */
	public static function delivery_contact( array $shipping, array $billing ): array {
		$use = '' !== trim( $shipping['address'] ?? '' ) ? $shipping : $billing;
		return array(
			'name'    => trim( (string) ( $use['name'] ?? '' ) ) !== '' ? trim( (string) $use['name'] ) : trim( (string) ( $billing['name'] ?? '' ) ),
			'phone'   => trim( (string) ( $use['phone'] ?? '' ) ) !== '' ? trim( (string) $use['phone'] ) : trim( (string) ( $billing['phone'] ?? '' ) ),
			'address' => trim( (string) ( $use['address'] ?? '' ) ),
		);
	}
}
