<?php
/**
 * What the customer sees of their order's delivery (Phase 7 step 2), free of WordPress calls so it can be unit tested.
 *
 * A customer's order may be split between suppliers (Dokan sub-orders, hidden from the customer). The customer sees
 * one list of parcels for the whole order, numbered in the order they were sent ("Parcel 1 of 2"), each with courier,
 * tracking number and status, and one overall progress. Never a supplier, a sub-order number or which supplier sent
 * which parcel.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Pure customer tracking rules.
 */
final class TrackingRules {

	/**
	 * Public tracking page per courier, with {tracking} for the number. Only addresses the owner has confirmed are
	 * listed (none yet, 2026-12-12); others show the courier name and number only.
	 */
	public const TRACKING_URLS = array();

	/**
	 * Statuses of a supplier part that are part of the delivery (cancelled or refunded parts are left out).
	 */
	private const ACTIVE = array( 'processing', ShippingRules::SHIPPED, 'completed' );

	/**
	 * Parcels of the whole order as the customer sees them, oldest first.
	 *
	 * @param list<array{status: string, parcels: list<array<string, mixed>>}> $parts Supplier parts of the order.
	 * @return list<array{number: int, courier: string, tracking: string, url: string, shipped_at: int, delivered: bool, problem: string}>
	 */
	public static function parcels( array $parts ): array {
		$all = array();
		foreach ( $parts as $part ) {
			$status = (string) ( $part['status'] ?? '' );
			if ( ! in_array( $status, self::ACTIVE, true ) ) {
				continue;
			}
			foreach ( ShippingRules::parcels( $part['parcels'] ?? array() ) as $parcel ) {
				$all[] = array(
					'courier'    => ShippingRules::courier_label( $parcel ),
					'tracking'   => $parcel['tracking'],
					'url'        => self::tracking_url( $parcel['courier'], $parcel['tracking'] ),
					'shipped_at' => $parcel['shipped_at'],
					'delivered'  => 'completed' === $status && 'returned' !== $parcel['problem'],
					'problem'    => 'completed' === $status && 'failed_attempt' === $parcel['problem'] ? '' : $parcel['problem'],
				);
			}
		}
		usort( $all, static fn( array $a, array $b ): int => $a['shipped_at'] <=> $b['shipped_at'] );
		$out = array();
		foreach ( $all as $i => $parcel ) {
			$out[] = array( 'number' => $i + 1 ) + $parcel;
		}
		return $out;
	}

	/**
	 * Overall progress of the order: preparing, partly_shipped, shipped, delivered; '' when nothing is active.
	 *
	 * @param list<array{status: string, parcels: list<array<string, mixed>>}> $parts Supplier parts of the order.
	 */
	public static function progress( array $parts ): string {
		$active  = 0;
		$sent    = 0;
		$done    = 0;
		$parcels = 0;
		foreach ( $parts as $part ) {
			$status = (string) ( $part['status'] ?? '' );
			if ( ! in_array( $status, self::ACTIVE, true ) ) {
				continue;
			}
			++$active;
			$parcels += count( ShippingRules::parcels( $part['parcels'] ?? array() ) );
			if ( 'processing' !== $status ) {
				++$sent;
			}
			if ( 'completed' === $status ) {
				++$done;
			}
		}
		if ( 0 === $active ) {
			return '';
		}
		if ( $done === $active ) {
			return 'delivered';
		}
		if ( $sent === $active ) {
			return 'shipped';
		}
		return $parcels > 0 ? 'partly_shipped' : 'preparing';
	}

	/**
	 * Whether more parcels may follow (some part of the order is not fully sent yet).
	 *
	 * @param list<array{status: string, parcels: list<array<string, mixed>>}> $parts Supplier parts of the order.
	 */
	public static function more_to_follow( array $parts ): bool {
		foreach ( $parts as $part ) {
			if ( 'processing' === (string) ( $part['status'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Public tracking link for a parcel, or '' when the courier's address is not confirmed.
	 *
	 * @param string                     $courier  Courier key.
	 * @param string                     $tracking Tracking number (already checked: letters, digits, hyphens).
	 * @param array<string, string>|null $urls     Addresses to use (tests); default TRACKING_URLS.
	 */
	public static function tracking_url( string $courier, string $tracking, ?array $urls = null ): string {
		$urls     = $urls ?? self::TRACKING_URLS;
		$template = (string) ( $urls[ $courier ] ?? '' );
		if ( '' === $template || '' === ShippingRules::tracking( $tracking ) ) {
			return '';
		}
		return str_replace( '{tracking}', rawurlencode( $tracking ), $template );
	}
}
