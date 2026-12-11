<?php
/**
 * Business rules for supplier products (Phase 6 step 3), kept free of WordPress calls so they can be unit tested.
 *
 * Owner decisions (2026-12-11): the store sets retail prices; suppliers enter a cost price (D2: supplier pay =
 * cost × qty); a supplier's cost change needs admin approval and the old cost applies until then (D6); suppliers
 * propose new products and the admin prices and publishes them.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

/**
 * Pure rules: price protection, product status, cost parsing and cost-change decisions, margins.
 */
final class ProductRules {

	/**
	 * WooCommerce product properties a supplier may not change, with their post meta keys.
	 */
	public const PRICE_PROPS = array(
		'regular_price'     => '_regular_price',
		'sale_price'        => '_sale_price',
		'date_on_sale_from' => '_sale_price_dates_from',
		'date_on_sale_to'   => '_sale_price_dates_to',
	);

	/**
	 * Approved cost (what the supplier is paid per unit).
	 */
	public const COST_META = '_supermall_cost';

	/**
	 * Cost the supplier asked for, waiting for admin approval.
	 */
	public const PENDING_META = '_supermall_cost_pending';

	/**
	 * When the pending cost was sent (Unix time).
	 */
	public const PENDING_AT_META = '_supermall_cost_pending_at';

	/**
	 * Highest cost accepted, in pesos (guards against typos such as an extra zero run).
	 */
	public const MAX_COST = 10000000;

	/**
	 * Statuses that make a product visible to customers.
	 */
	private const LIVE_STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * Meta keys suppliers may never write directly (only through this plugin's own cost form).
	 *
	 * @return list<string>
	 */
	public static function protected_meta(): array {
		return array_merge(
			array_values( self::PRICE_PROPS ),
			array( '_price', self::COST_META, self::PENDING_META, self::PENDING_AT_META )
		);
	}

	/**
	 * Whether two stored price values mean the same thing ("1200" and "1200.00" do; "" and "0" do not).
	 *
	 * @param mixed $a First value.
	 * @param mixed $b Second value.
	 */
	public static function same_value( $a, $b ): bool {
		$a = is_scalar( $a ) ? trim( (string) $a ) : '';
		$b = is_scalar( $b ) ? trim( (string) $b ) : '';
		if ( '' === $a || '' === $b ) {
			return $a === $b;
		}
		if ( is_numeric( $a ) && is_numeric( $b ) ) {
			return abs( (float) $a - (float) $b ) < 0.0001;
		}
		return $a === $b;
	}

	/**
	 * The status a supplier's save may set. Only the store publishes: a product that is not already on sale goes to
	 * review instead ("pending"); one that is on sale may stay on sale, be hidden (draft) or be removed (trash).
	 *
	 * @param bool   $is_new    Whether the product is being created.
	 * @param string $old       Stored status ('' when new).
	 * @param string $requested Status the save asks for.
	 */
	public static function supplier_status( bool $is_new, string $old, string $requested ): string {
		if ( ! in_array( $requested, self::LIVE_STATUSES, true ) ) {
			return $requested;
		}
		if ( ! $is_new && 'publish' === $old && 'publish' === $requested ) {
			return 'publish';
		}
		return 'pending';
	}

	/**
	 * Whether a supplier write of the "_price" meta (the price customers pay) is allowed: only to a value the store
	 * already set (current price, regular or sale price) or to empty (not for sale).
	 *
	 * @param mixed   $value  Value being written.
	 * @param mixed[] $prices Stored _price, _regular_price and _sale_price.
	 */
	public static function active_price_allowed( $value, array $prices ): bool {
		if ( is_scalar( $value ) && '' === trim( (string) $value ) ) {
			return true;
		}
		foreach ( $prices as $price ) {
			if ( is_scalar( $price ) && '' !== trim( (string) $price ) && self::same_value( $value, $price ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parses a cost typed by a person ("1,200", "₱ 1200.5") into a stored value with two decimals.
	 *
	 * @param string $raw Typed value.
	 * @return string|null '' when empty, the normalised value, or null when invalid.
	 */
	public static function parse_cost( string $raw ): ?string {
		$clean = str_replace( array( ',', '₱', 'PHP', 'php', ' ', "\u{00A0}" ), '', trim( $raw ) );
		if ( '' === $clean ) {
			return '';
		}
		if ( ! preg_match( '/^\d+(\.\d{1,2})?$/', $clean ) ) {
			return null;
		}
		$value = (float) $clean;
		if ( $value <= 0 || $value > self::MAX_COST ) {
			return null;
		}
		return number_format( $value, 2, '.', '' );
	}

	/**
	 * What to do with a cost a supplier submitted.
	 *
	 * - 'none': nothing to do (empty field, or the same value is already waiting);
	 * - 'withdraw': the supplier put back the approved cost, so the waiting change is dropped;
	 * - 'propose': a new value waits for approval (the approved cost keeps applying until then).
	 *
	 * @param string $approved  Approved cost ('' if none).
	 * @param string $pending   Cost waiting for approval ('' if none).
	 * @param string $submitted Parsed submitted cost ('' if the field was empty).
	 */
	public static function cost_decision( string $approved, string $pending, string $submitted ): string {
		if ( '' === $submitted ) {
			return 'none';
		}
		if ( '' !== $approved && self::same_value( $submitted, $approved ) ) {
			return '' === $pending ? 'none' : 'withdraw';
		}
		if ( '' !== $pending && self::same_value( $submitted, $pending ) ) {
			return 'none';
		}
		return 'propose';
	}

	/**
	 * Store margin on one unit: retail price minus supplier cost, and as a share of retail.
	 *
	 * @param string $retail Price customers pay ('' if not priced).
	 * @param string $cost   Approved cost ('' if none).
	 * @return array{amount: float, percent: float}|null Null when either is missing.
	 */
	public static function margin( string $retail, string $cost ): ?array {
		if ( '' === trim( $retail ) || '' === trim( $cost ) || ! is_numeric( $retail ) || ! is_numeric( $cost ) ) {
			return null;
		}
		$retail = (float) $retail;
		$amount = $retail - (float) $cost;
		return array(
			'amount'  => round( $amount, 2 ),
			'percent' => $retail > 0 ? round( $amount / $retail * 100, 1 ) : 0.0,
		);
	}
}
