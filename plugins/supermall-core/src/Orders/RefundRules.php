<?php
/**
 * Copying refunds from a customer's order to its supplier parts (Phase 7 step 4a, fix for step 0 finding F1), free of
 * WordPress calls so it can be unit tested.
 *
 * Refunds are made on the customer's (main) order, where the payment is. Dokan Lite 5.3.8 does not pass them to the
 * supplier parts (sub-orders), so supplier earnings (cost × (ordered − refunded quantity), read from the part) would not
 * drop. Each refunded product line is copied to the part line made from it (Dokan's `_dokan_parent_order_item_id`),
 * with the same quantity, amount and tax. Delivery-fee, fee and amount-only refunds stay on the main order: the
 * platform absorbs them (owner decision R4, 2026-12-14). Amounts are handled in whole centavos.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Pure refund-copy rules.
 */
final class RefundRules {

	/**
	 * Main-order refund meta: IDs of the copies made (also marks the refund as handled).
	 */
	public const COPIES_META = '_supermall_refund_copies';

	/**
	 * Copy meta: ID of the main-order refund it was copied from.
	 */
	public const COPY_OF_META = '_supermall_copy_of_refund';

	/**
	 * Amount in whole centavos (sign dropped).
	 *
	 * @param mixed $amount Amount (number or numeric string).
	 */
	public static function cents( $amount ): int {
		return (int) round( abs( (float) $amount ) * 100 );
	}

	/**
	 * Centavos as a decimal string ("1234.50").
	 *
	 * @param int $cents Centavos.
	 */
	public static function money( int $cents ): string {
		return sprintf( '%d.%02d', intdiv( $cents, 100 ), $cents % 100 );
	}

	/**
	 * What to refund on each supplier part.
	 *
	 * @param list<array{parent_item: int, qty: int, total: mixed, taxes: array<int|string, mixed>}> $lines Refunded
	 *        product lines of the main-order refund (quantities and amounts in either sign).
	 * @param array<int, array{part: int, item: int, qty_left: int}>                                 $map   Main-order
	 *         line ID => the part and part line made from it, with the quantity not yet refunded on the part.
	 * @return array{parts: array<int, array{amount: string, cents: int, line_items: array<int, array{qty: int, refund_total: string, refund_tax: array<int|string, string>}>}>, skipped: array<int, string>}
	 *         skipped: main-order line ID => no_part | too_many.
	 */
	public static function plan( array $lines, array $map ): array {
		$parts   = array();
		$skipped = array();
		foreach ( $lines as $line ) {
			$parent = (int) $line['parent_item'];
			$qty    = abs( (int) $line['qty'] );
			$total  = self::cents( $line['total'] );
			$taxes  = array();
			$tax    = 0;
			foreach ( (array) $line['taxes'] as $rate => $amount ) {
				$taxes[ $rate ] = self::cents( $amount );
				$tax           += $taxes[ $rate ];
			}
			if ( 0 === $qty && 0 === $total && 0 === $tax ) {
				continue;
			}
			if ( ! isset( $map[ $parent ] ) ) {
				$skipped[ $parent ] = 'no_part';
				continue;
			}
			$target = $map[ $parent ];
			if ( $qty > (int) $target['qty_left'] ) {
				$skipped[ $parent ] = 'too_many';
				continue;
			}
			$part = (int) $target['part'];
			if ( ! isset( $parts[ $part ] ) ) {
				$parts[ $part ] = array(
					'amount'     => '0.00',
					'cents'      => 0,
					'line_items' => array(),
				);
			}
			$parts[ $part ]['line_items'][ (int) $target['item'] ] = array(
				'qty'          => $qty,
				'refund_total' => self::money( $total ),
				'refund_tax'   => array_map( array( self::class, 'money' ), $taxes ),
			);
			$parts[ $part ]['cents']                              += $total + $tax;
			$parts[ $part ]['amount']                              = self::money( $parts[ $part ]['cents'] );
		}
		ksort( $parts );
		return array(
			'parts'   => $parts,
			'skipped' => $skipped,
		);
	}
}
