<?php
/**
 * Customer cancellation (Phase 7 step 4a) and return (step 4b) requests, free of WordPress calls so they can be unit
 * tested.
 *
 * A signed-in customer asks to cancel items of their order that are not yet sent (the item's supplier part is still
 * "being prepared" and has no parcel). The admin approves or refuses. Approval stops the supplier at once: the part
 * records the cancelled quantity, and the supplier's view, packing slip and amounts use the quantity still to send.
 * Money is never moved here: the admin refunds the items with WooCommerce's Refund (copied to the supplier part by
 * RefundMirror); the request is then marked refunded. One request waiting for a decision per order at a time.
 *
 * Returns (4b): items of a supplier part that was delivered (completed) at most RETURN_DAYS days ago, for a fault reason
 * with details and up to PHOTOS_MAX photos. The admin approves (the item comes back, or not, e.g. a missing item) or
 * refuses; an item that comes back is marked received by its supplier or the admin; the admin then refunds it.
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
	 * Return reasons (keys; labels are in CancelRequests). No change-of-mind returns at launch (R1).
	 */
	public const RETURN_REASONS = array( 'damaged', 'defective', 'wrong_item', 'not_as_described', 'missing_item' );

	/**
	 * Request types.
	 */
	public const TYPES = array( 'cancel', 'return' );

	/**
	 * Days after a part was delivered during which its items can be returned.
	 */
	public const RETURN_DAYS = 7;

	/**
	 * Most photos per return request, and the largest photo accepted (bytes) and its largest side (pixels).
	 */
	public const PHOTOS_MAX  = 3;
	public const PHOTO_BYTES = 5242880;
	public const PHOTO_SIDE  = 8000;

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
	public const RECEIVED  = 'received';
	public const REFUNDED  = 'refunded';

	/**
	 * States that keep a request open (waiting for a decision, the item or the refund).
	 */
	private const OPEN = array( self::REQUESTED, self::APPROVED, self::RECEIVED );

	/**
	 * Clean request list read from meta.
	 *
	 * @param mixed $stored Stored value.
	 * @return list<array{id: int, type: string, items: array<int, int>, reason: string, note: string, status: string, created_at: int, by: int, decided_at: int, decided_by: int, answer: string, before: array<int, int>, photos: list<string>, back: bool, received_at: int, received_by: int}>
	 */
	public static function requests( $stored ): array {
		$out = array();
		foreach ( is_array( $stored ) ? $stored : array() as $request ) {
			if ( ! is_array( $request ) || ! in_array( $request['type'] ?? '', self::TYPES, true ) || ! in_array( $request['status'] ?? '', array( self::REQUESTED, self::APPROVED, self::REFUSED, self::RECEIVED, self::REFUNDED ), true ) ) {
				continue;
			}
			$type = (string) $request['type'];
			if ( 'cancel' === $type && self::RECEIVED === $request['status'] ) {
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
			$photos = array();
			foreach ( (array) ( $request['photos'] ?? array() ) as $photo ) {
				if ( is_string( $photo ) && self::is_photo_name( $photo ) && count( $photos ) < self::PHOTOS_MAX ) {
					$photos[] = $photo;
				}
			}
			$reasons = self::reasons_for( $type );
			$out[]   = array(
				'id'          => (int) ( $request['id'] ?? 0 ),
				'type'        => $type,
				'items'       => $items,
				'reason'      => in_array( $request['reason'] ?? '', $reasons, true ) ? (string) $request['reason'] : ( 'cancel' === $type ? 'other' : 'not_as_described' ),
				'note'        => (string) ( $request['note'] ?? '' ),
				'status'      => (string) $request['status'],
				'created_at'  => (int) ( $request['created_at'] ?? 0 ),
				'by'          => (int) ( $request['by'] ?? 0 ),
				'decided_at'  => (int) ( $request['decided_at'] ?? 0 ),
				'decided_by'  => (int) ( $request['decided_by'] ?? 0 ),
				'answer'      => (string) ( $request['answer'] ?? '' ),
				'before'      => $before,
				'photos'      => 'return' === $type ? $photos : array(),
				'back'        => 'return' === $type ? (bool) ( $request['back'] ?? true ) : false,
				'received_at' => (int) ( $request['received_at'] ?? 0 ),
				'received_by' => (int) ( $request['received_by'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Reason keys of a request type.
	 *
	 * @param string $type cancel or return.
	 * @return string[]
	 */
	public static function reasons_for( string $type ): array {
		return 'return' === $type ? self::RETURN_REASONS : self::REASONS;
	}

	/**
	 * Whether a stored photo name is one this plugin made (32 hex characters + .jpg): never a path.
	 *
	 * @param string $name File name.
	 */
	public static function is_photo_name( string $name ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}\.jpg\z/', $name );
	}

	/**
	 * Last moment a delivered part's items can be returned (0 when not delivered).
	 *
	 * @param int $delivered_at When the part was delivered (completed).
	 */
	public static function return_deadline( int $delivered_at ): int {
		return $delivered_at > 0 ? $delivered_at + self::RETURN_DAYS * 86400 : 0;
	}

	/**
	 * How many of each customer-order line can still be returned.
	 *
	 * @param array<int, array{qty: int, refunded: int, part_status: string, delivered_at: int}> $lines   Customer-order
	 *        line ID => ordered and refunded quantity, its supplier part's status and when it was delivered.
	 * @param array<int, int>                                                                    $pending Quantities in open requests.
	 * @param int                                                                                $now     Current time.
	 * @return array<int, int> Line ID => quantity (lines with none left are left out).
	 */
	public static function returnable( array $lines, array $pending, int $now ): array {
		$out = array();
		foreach ( $lines as $item => $line ) {
			if ( 'completed' !== $line['part_status'] || $line['delivered_at'] <= 0 || $now > self::return_deadline( (int) $line['delivered_at'] ) ) {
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
	 * Whether an approved return waits for its item to come back.
	 *
	 * @param array<string, mixed> $request Clean request.
	 */
	public static function awaits_item( array $request ): bool {
		return 'return' === $request['type'] && self::APPROVED === $request['status'] && $request['back'];
	}

	/**
	 * Whether the admin should now refund the request's items.
	 *
	 * @param array<string, mixed> $request Clean request.
	 */
	public static function ready_to_refund( array $request ): bool {
		if ( 'cancel' === $request['type'] ) {
			return self::APPROVED === $request['status'];
		}
		return self::RECEIVED === $request['status'] || ( self::APPROVED === $request['status'] && ! $request['back'] );
	}

	/**
	 * Whether any request is open (waiting for the admin or for the refund).
	 *
	 * @param list<array<string, mixed>> $requests Clean requests.
	 */
	public static function has_open( array $requests ): bool {
		foreach ( $requests as $request ) {
			if ( in_array( $request['status'], self::OPEN, true ) ) {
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
	 * Quantity of each customer-order line in open requests (waiting, approved or received; not yet refunded).
	 *
	 * @param list<array<string, mixed>> $requests Clean requests.
	 * @return array<int, int>
	 */
	public static function pending_quantities( array $requests ): array {
		$out = array();
		foreach ( $requests as $request ) {
			if ( in_array( $request['status'], self::OPEN, true ) ) {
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
	 * @param bool                     $open        A request already waits for a decision.
	 * @param string                   $type        cancel or return (returns always need details).
	 * @return array{ok: bool, problem: string, items: array<int, int>}
	 */
	public static function check( array $chosen, array $cancellable, string $reason, string $note, bool $open, string $type = 'cancel' ): array {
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
		if ( ! in_array( $reason, self::reasons_for( $type ), true ) ) {
			return $fail( 'reason' );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $note ) : strlen( $note );
		if ( $len > self::NOTE_MAX ) {
			return $fail( 'note' );
		}
		if ( ( 'other' === $reason || 'return' === $type ) && 0 === $len ) {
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
