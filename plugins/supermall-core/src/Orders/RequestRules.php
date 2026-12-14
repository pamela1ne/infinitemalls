<?php
/**
 * Customer cancellation requests (Phase 7 step 4a), free of WordPress calls so they can be unit tested.
 *
 * A signed-in customer asks to cancel items of their order that are not yet sent (the item's supplier part is still
 * "being prepared" and has no parcel). The admin approves or refuses. Approval stops the supplier at once: the part
 * records the cancelled quantity, and the supplier's view, packing slip and amounts use the quantity still to send.
 * Money is never moved here: the admin refunds the items with WooCommerce's Refund (copied to the supplier part by
 * RefundMirror); the request is then marked refunded. One open cancellation request per order at a time.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Pure request rules.
 */
final class RequestRules {

	/**
	 * Customer (main) order meta: list of requests.
	 */
	public const META = '_supermall_requests';

	/**
	 * Customer order meta: '1' while a request waits for the admin (requested) or for the refund (approved).
	 */
	public const OPEN_META = '_supermall_open_request';

	/**
	 * Supplier part meta: approved cancellations still waiting for their refund, part line ID => quantity. Cleared
	 * when the request is refunded (the refund itself then lowers the quantity).
	 */
	public const CANCELLED_META = '_supermall_cancelled_items';

	/**
	 * Cancellation reasons (keys; labels are in CancelRequests).
	 */
	public const REASONS = array( 'ordered_by_mistake', 'changed_mind', 'delivery_too_long', 'found_better_price', 'other' );

	/**
	 * Longest customer note and admin answer.
	 */
	public const NOTE_MAX = 500;

	/**
	 * Request states.
	 */
	public const REQUESTED = 'requested';
	public const APPROVED  = 'approved';
	public const REFUSED   = 'refused';
	public const REFUNDED  = 'refunded';

	/**
	 * Clean request list read from meta.
	 *
	 * @param mixed $stored Stored value.
	 * @return list<array{id: int, type: string, items: array<int, int>, reason: string, note: string, status: string, created_at: int, by: int, decided_at: int, decided_by: int, answer: string, before: array<int, int>}>
	 */
	public static function requests( $stored ): array {
		$out = array();
		foreach ( is_array( $stored ) ? $stored : array() as $request ) {
			if ( ! is_array( $request ) || 'cancel' !== ( $request['type'] ?? '' ) || ! in_array( $request['status'] ?? '', array( self::REQUESTED, self::APPROVED, self::REFUSED, self::REFUNDED ), true ) ) {
				continue;
			}
			$items = array();
			foreach ( (array) ( $request['items'] ?? array() ) as $item => $qty ) {
				if ( (int) $item > 0 && (int) $qty > 0 ) {
					$items[ (int) $item ] = (int) $qty;
				}
			}
			if ( array() === $items ) {
				continue;
			}
			$before = array();
			foreach ( (array) ( $request['before'] ?? array() ) as $item => $qty ) {
				$before[ (int) $item ] = abs( (int) $qty );
			}
			$out[] = array(
				'id'         => (int) ( $request['id'] ?? 0 ),
				'type'       => 'cancel',
				'items'      => $items,
				'reason'     => in_array( $request['reason'] ?? '', self::REASONS, true ) ? (string) $request['reason'] : 'other',
				'note'       => (string) ( $request['note'] ?? '' ),
				'status'     => (string) $request['status'],
				'created_at' => (int) ( $request['created_at'] ?? 0 ),
				'by'         => (int) ( $request['by'] ?? 0 ),
				'decided_at' => (int) ( $request['decided_at'] ?? 0 ),
				'decided_by' => (int) ( $request['decided_by'] ?? 0 ),
				'answer'     => (string) ( $request['answer'] ?? '' ),
				'before'     => $before,
			);
		}
		return $out;
	}

	/**
	 * Whether any request is open (waiting for the admin or for the refund).
	 *
	 * @param list<array<string, mixed>> $requests Clean requests.
	 */
	public static function has_open( array $requests ): bool {
		foreach ( $requests as $request ) {
			if ( in_array( $request['status'], array( self::REQUESTED, self::APPROVED ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a request waits for the admin's decision.
	 *
	 * @param list<array<string, mixed>> $requests Clean requests.
	 */
	public static function has_waiting( array $requests ): bool {
		foreach ( $requests as $request ) {
			if ( self::REQUESTED === $request['status'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Quantity of each customer-order line in approved (not yet refunded) or waiting requests.
	 *
	 * @param list<array<string, mixed>> $requests Clean requests.
	 * @return array<int, int>
	 */
	public static function pending_quantities( array $requests ): array {
		$out = array();
		foreach ( $requests as $request ) {
			if ( in_array( $request['status'], array( self::REQUESTED, self::APPROVED ), true ) ) {
				foreach ( $request['items'] as $item => $qty ) {
					$out[ $item ] = ( $out[ $item ] ?? 0 ) + $qty;
				}
			}
		}
		return $out;
	}

	/**
	 * How many of each customer-order line can still be cancelled.
	 *
	 * @param array<int, array{qty: int, refunded: int, part_status: string, part_parcels: int}> $lines   Customer-order
	 *        line ID => ordered quantity, refunded quantity (either sign), its supplier part's status and parcel count.
	 * @param array<int, int>                                                                    $pending Quantities in open requests.
	 * @return array<int, int> Line ID => quantity (lines with none left are left out).
	 */
	public static function cancellable( array $lines, array $pending ): array {
		$out = array();
		foreach ( $lines as $item => $line ) {
			if ( 'processing' !== $line['part_status'] || $line['part_parcels'] > 0 ) {
				continue;
			}
			$left = (int) $line['qty'] - abs( (int) $line['refunded'] ) - (int) ( $pending[ $item ] ?? 0 );
			if ( $left > 0 ) {
				$out[ (int) $item ] = $left;
			}
		}
		return $out;
	}

	/**
	 * Checks a customer's cancellation request.
	 *
	 * @param array<int|string, mixed> $chosen      Submitted line ID => quantity.
	 * @param array<int, int>          $cancellable Line ID => quantity that can be cancelled.
	 * @param string                   $reason      Submitted reason key.
	 * @param string                   $note        Submitted note (already trimmed).
	 * @param bool                     $open        A cancellation request is already open.
	 * @return array{ok: bool, problem: string, items: array<int, int>}
	 */
	public static function check( array $chosen, array $cancellable, string $reason, string $note, bool $open ): array {
		$fail = static fn( string $problem ): array => array(
			'ok'      => false,
			'problem' => $problem,
			'items'   => array(),
		);
		if ( $open ) {
			return $fail( 'open' );
		}
		$items = array();
		foreach ( $chosen as $item => $qty ) {
			if ( ! is_numeric( $qty ) || (int) $qty < 0 || trim( (string) $qty ) !== (string) (int) $qty ) {
				return $fail( 'quantity' );
			}
			if ( 0 === (int) $qty ) {
				continue;
			}
			if ( ! isset( $cancellable[ (int) $item ] ) || (int) $qty > $cancellable[ (int) $item ] ) {
				return $fail( 'quantity' );
			}
			$items[ (int) $item ] = (int) $qty;
		}
		if ( array() === $items ) {
			return $fail( 'none' );
		}
		if ( ! in_array( $reason, self::REASONS, true ) ) {
			return $fail( 'reason' );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $note ) : strlen( $note );
		if ( $len > self::NOTE_MAX ) {
			return $fail( 'note' );
		}
		if ( 'other' === $reason && 0 === $len ) {
			return $fail( 'note_needed' );
		}
		ksort( $items );
		return array(
			'ok'      => true,
			'problem' => '',
			'items'   => $items,
		);
	}

	/**
	 * Next request ID for an order.
	 *
	 * @param list<array<string, mixed>> $requests Clean requests.
	 */
	public static function next_id( array $requests ): int {
		$max = 0;
		foreach ( $requests as $request ) {
			$max = max( $max, (int) $request['id'] );
		}
		return $max + 1;
	}

	/**
	 * Whether an approved request is fully refunded.
	 *
	 * @param array<int, int> $items    Request line ID => quantity.
	 * @param array<int, int> $refunded Line ID => refunded quantity now (either sign).
	 * @param array<int, int> $before   Line ID => refunded quantity when the request was approved.
	 */
	public static function is_refunded( array $items, array $refunded, array $before ): bool {
		foreach ( $items as $item => $qty ) {
			if ( abs( (int) ( $refunded[ $item ] ?? 0 ) ) - abs( (int) ( $before[ $item ] ?? 0 ) ) < $qty ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Quantity a supplier still has to send for one line.
	 *
	 * @param int $ordered   Ordered quantity.
	 * @param int $refunded  Refunded quantity (either sign).
	 * @param int $cancelled Approved cancellations still waiting for their refund.
	 */
	public static function to_send( int $ordered, int $refunded, int $cancelled ): int {
		return max( 0, $ordered - abs( $refunded ) - max( 0, $cancelled ) );
	}

	/**
	 * Part cancellation meta after adding (+) or removing (−) quantities; lines at zero are dropped.
	 *
	 * @param mixed           $stored Stored part meta.
	 * @param array<int, int> $change Part line ID => quantity to add (negative to remove).
	 * @return array<int, int>
	 */
	public static function part_cancelled( $stored, array $change ): array {
		$out = array();
		foreach ( is_array( $stored ) ? $stored : array() as $item => $qty ) {
			if ( (int) $item > 0 && (int) $qty > 0 ) {
				$out[ (int) $item ] = (int) $qty;
			}
		}
		foreach ( $change as $item => $qty ) {
			$out[ (int) $item ] = max( 0, ( $out[ (int) $item ] ?? 0 ) + (int) $qty );
			if ( 0 === $out[ (int) $item ] ) {
				unset( $out[ (int) $item ] );
			}
		}
		ksort( $out );
		return $out;
	}
}
