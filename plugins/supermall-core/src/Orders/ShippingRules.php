<?php
/**
 * Business rules for shipping a supplier's part of an order (Phase 7 step 1), free of WordPress calls so they can be
 * unit tested.
 *
 * Approved plan and owner decisions (2026-12-12): a supplier ships their paid sub-order in one or more parcels, each
 * with a courier (J&T Express, LBC, Ninja Van, Flash Express or another named courier; no courier API) and a tracking
 * number. When the last parcel is sent the sub-order becomes "Shipped"; the supplier then marks it "Delivered"
 * (the admin can correct). Tracking details can be corrected until the order is delivered.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Pure shipping rules: couriers, tracking numbers, parcels and status steps.
 */
final class ShippingRules {

	/**
	 * Order meta on the supplier's sub-order: the parcels, as a list of arrays.
	 */
	public const PARCELS_META = '_supermall_parcels';

	/**
	 * The new order status (without "wc-").
	 */
	public const SHIPPED = 'shipped';

	/**
	 * Couriers a supplier can pick (key => name). "other" needs a courier name.
	 */
	public const COURIERS = array(
		'jnt'      => 'J&T Express',
		'lbc'      => 'LBC',
		'ninjavan' => 'Ninja Van',
		'flash'    => 'Flash Express',
		'other'    => 'Other',
	);

	/**
	 * Most parcels one supplier sub-order can have.
	 */
	public const MAX_PARCELS = 10;

	/**
	 * Tracking number as stored: spaces removed, upper case; '' when it is not a plausible tracking number
	 * (6 to 30 letters, digits or hyphens, with at least one digit).
	 *
	 * @param string $raw Typed tracking number.
	 */
	public static function tracking( string $raw ): string {
		$value = strtoupper( (string) preg_replace( '/\s+/', '', $raw ) );
		if ( ! preg_match( '/^[A-Z0-9-]{6,30}$/', $value ) || ! preg_match( '/\d/', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Courier key if known, else ''.
	 *
	 * @param string $key Submitted courier key.
	 */
	public static function courier_key( string $key ): string {
		return array_key_exists( $key, self::COURIERS ) ? $key : '';
	}

	/**
	 * Name of an "other" courier: trimmed, 2 to 40 letters, digits, spaces and & . ' - ; '' when not valid.
	 *
	 * @param string $raw Typed courier name.
	 */
	public static function other_name( string $raw ): string {
		$value = trim( (string) preg_replace( '/\s+/u', ' ', $raw ) );
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
		if ( $len < 2 || $len > 40 || ! preg_match( "/^[\\p{L}0-9 &.'-]+$/u", $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Courier name shown to people.
	 *
	 * @param array<string, mixed> $parcel Parcel.
	 */
	public static function courier_label( array $parcel ): string {
		$key = (string) ( $parcel['courier'] ?? '' );
		if ( 'other' === $key ) {
			return (string) ( $parcel['courier_name'] ?? '' );
		}
		return self::COURIERS[ $key ] ?? '';
	}

	/**
	 * Parcels read from stored meta: only well-formed entries, in order, at most MAX_PARCELS.
	 *
	 * @param mixed $stored Stored meta value.
	 * @return list<array{courier: string, courier_name: string, tracking: string, shipped_at: int, by: int, problem: string, problem_at: int}>
	 */
	public static function parcels( $stored ): array {
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$out = array();
		foreach ( $stored as $parcel ) {
			if ( ! is_array( $parcel ) ) {
				continue;
			}
			$courier  = self::courier_key( (string) ( $parcel['courier'] ?? '' ) );
			$tracking = self::tracking( (string) ( $parcel['tracking'] ?? '' ) );
			$name     = 'other' === $courier ? self::other_name( (string) ( $parcel['courier_name'] ?? '' ) ) : '';
			if ( '' === $courier || '' === $tracking || ( 'other' === $courier && '' === $name ) ) {
				continue;
			}
			$out[] = array(
				'courier'      => $courier,
				'courier_name' => $name,
				'tracking'     => $tracking,
				'shipped_at'   => (int) ( $parcel['shipped_at'] ?? 0 ),
				'by'           => (int) ( $parcel['by'] ?? 0 ),
				// Delivery problem set by the admin (step 3): '', failed_attempt or returned.
				'problem'      => in_array( $parcel['problem'] ?? '', FulfilmentRules::PROBLEMS, true ) ? (string) $parcel['problem'] : '',
				'problem_at'   => (int) ( $parcel['problem_at'] ?? 0 ),
			);
			if ( count( $out ) >= self::MAX_PARCELS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Checks a submitted parcel. Returns the parcel fields, or a problem message key.
	 *
	 * @param string                    $courier  Submitted courier key.
	 * @param string                    $other    Submitted "other" courier name.
	 * @param string                    $tracking Submitted tracking number.
	 * @param list<array<string,mixed>> $parcels  Current parcels.
	 * @param int|null                  $editing  Index of the parcel being corrected, or null for a new parcel.
	 * @return array{ok: bool, problem: string, parcel: array{courier: string, courier_name: string, tracking: string}}
	 */
	public static function check( string $courier, string $other, string $tracking, array $parcels, ?int $editing ): array {
		$key   = self::courier_key( $courier );
		$name  = 'other' === $key ? self::other_name( $other ) : '';
		$track = self::tracking( $tracking );
		$fail  = static fn( string $problem ): array => array(
			'ok'      => false,
			'problem' => $problem,
			'parcel'  => array(
				'courier'      => '',
				'courier_name' => '',
				'tracking'     => '',
			),
		);
		if ( null !== $editing && ! isset( $parcels[ $editing ] ) ) {
			return $fail( 'no_parcel' );
		}
		if ( null === $editing && count( $parcels ) >= self::MAX_PARCELS ) {
			return $fail( 'too_many' );
		}
		if ( '' === $key ) {
			return $fail( 'courier' );
		}
		if ( 'other' === $key && '' === $name ) {
			return $fail( 'courier_name' );
		}
		if ( '' === $track ) {
			return $fail( 'tracking' );
		}
		foreach ( $parcels as $index => $parcel ) {
			if ( $index !== $editing && ( $parcel['tracking'] ?? '' ) === $track ) {
				return $fail( 'duplicate' );
			}
		}
		return array(
			'ok'      => true,
			'problem' => '',
			'parcel'  => array(
				'courier'      => $key,
				'courier_name' => $name,
				'tracking'     => $track,
			),
		);
	}

	/**
	 * Whether a new parcel can be added: only while the order is being prepared.
	 *
	 * @param string $status Order status without "wc-".
	 */
	public static function can_add_parcel( string $status ): bool {
		return 'processing' === $status;
	}

	/**
	 * Whether tracking details can be corrected: until the order is delivered.
	 *
	 * @param string $status Order status without "wc-".
	 */
	public static function can_edit_parcels( string $status ): bool {
		return in_array( $status, array( 'processing', self::SHIPPED ), true );
	}

	/**
	 * Status after adding a parcel: "shipped" when it was the last one, otherwise unchanged.
	 *
	 * @param string $status Order status without "wc-".
	 * @param bool   $last   The supplier said everything is now sent.
	 */
	public static function status_after_parcel( string $status, bool $last ): string {
		return ( $last && 'processing' === $status ) ? self::SHIPPED : $status;
	}

	/**
	 * Supplier-facing progress label key: to_prepare, partly_shipped, shipped, delivered, or the status itself.
	 *
	 * @param string $status  Order status without "wc-".
	 * @param int    $parcels Number of parcels.
	 */
	public static function progress( string $status, int $parcels ): string {
		if ( 'processing' === $status ) {
			return $parcels > 0 ? 'partly_shipped' : 'to_prepare';
		}
		if ( self::SHIPPED === $status ) {
			return 'shipped';
		}
		if ( 'completed' === $status ) {
			return 'delivered';
		}
		return $status;
	}

	/**
	 * Dokan copies a main-order status to every sub-order when it does not know the status. With "shipped" in its
	 * list, a main order moving to "shipped" or back to "processing" never overwrites a supplier's progress; an admin
	 * can still complete, cancel or refund the whole order.
	 *
	 * @param array<string, list<string>> $whitelist Dokan's list: current sub-order status => allowed new statuses.
	 * @return array<string, list<string>>
	 */
	public static function dokan_whitelist( array $whitelist ): array {
		$whitelist['wc-shipped'] = array( 'wc-completed', 'wc-cancelled', 'wc-refunded' );
		return $whitelist;
	}

	/**
	 * Adds "shipped" after "processing" in a status list (key => label).
	 *
	 * @param array<string, string> $statuses WooCommerce statuses.
	 * @param string                $label    Label for the new status.
	 * @return array<string, string>
	 */
	public static function with_shipped( array $statuses, string $label ): array {
		if ( isset( $statuses['wc-shipped'] ) ) {
			return $statuses;
		}
		$out = array();
		foreach ( $statuses as $key => $value ) {
			$out[ $key ] = $value;
			if ( 'wc-processing' === $key ) {
				$out['wc-shipped'] = $label;
			}
		}
		if ( ! isset( $out['wc-shipped'] ) ) {
			$out['wc-shipped'] = $label;
		}
		return $out;
	}
}
