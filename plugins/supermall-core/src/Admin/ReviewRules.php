<?php
/**
 * Rules for the admin supplier tools (Phase 6 step 6), free of WordPress calls so they can be unit tested.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

/**
 * Change-log labels, list filters and import column values.
 */
final class ReviewRules {

	/**
	 * Change-log actions and their plain-English labels.
	 */
	public const ACTIONS = array(
		'cost_proposed'       => 'Cost sent for approval',
		'cost_withdrawn'      => 'Waiting cost withdrawn',
		'cost_approved'       => 'Cost approved',
		'cost_rejected'       => 'Cost rejected',
		'cost_set'            => 'Cost set by admin',
		'cost_blocked'        => 'Cost change refused',
		'price_blocked'       => 'Price change refused',
		'status_held'         => 'Sent for review',
		'type_blocked'        => 'Product type change refused',
		'supplier_set'        => 'Supplier changed',
		'parcel_added'        => 'Parcel sent',
		'parcel_changed'      => 'Tracking corrected',
		'parcel_problem'      => 'Delivery problem set',
		'status_synced'       => 'Order status followed its parts',
		'refund_copied'       => 'Refund copied to supplier part',
		'refund_copy_deleted' => 'Refund copy deleted',
		'request_made'        => 'Customer request (cancel or return)',
		'request_approved'    => 'Customer request approved',
		'request_refused'     => 'Customer request not approved',
		'request_refunded'    => 'Customer request refunded',
		'return_received'     => 'Returned item received back',
		'items_cancelled'     => 'Items cancelled on supplier part',
	);

	/**
	 * Margin list filters.
	 */
	public const MARGIN_FILTERS = array( 'all', 'missing', 'negative' );

	/**
	 * Tabs of the review page.
	 */
	public const TABS = array( 'waiting', 'margins', 'log' );

	/**
	 * Highest cost an import may set (same limit as the supplier form).
	 */
	public const MAX_IMPORT_COST = \Supermall\Suppliers\ProductRules::MAX_COST;

	/**
	 * Label for a change-log action (unknown actions are shown as stored).
	 *
	 * @param string $action Stored action.
	 */
	public static function action_label( string $action ): string {
		return self::ACTIONS[ $action ] ?? $action;
	}

	/**
	 * A known change-log action, or '' for "all".
	 *
	 * @param string $requested Requested filter.
	 */
	public static function log_action( string $requested ): string {
		return array_key_exists( $requested, self::ACTIONS ) ? $requested : '';
	}

	/**
	 * A known margin filter (default "all").
	 *
	 * @param string $requested Requested filter.
	 */
	public static function margin_filter( string $requested ): string {
		return in_array( $requested, self::MARGIN_FILTERS, true ) ? $requested : 'all';
	}

	/**
	 * A known tab (default "waiting").
	 *
	 * @param string $requested Requested tab.
	 */
	public static function tab( string $requested ): string {
		return in_array( $requested, self::TABS, true ) ? $requested : 'waiting';
	}

	/**
	 * The "Supplier" import value as a username, or null when it can't be one.
	 *
	 * WordPress usernames use letters, numbers, spaces and _ . - @ only.
	 *
	 * @param string $value Cell value.
	 * @return string|null '' when empty.
	 */
	public static function supplier_login( string $value ): ?string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		return ( strlen( $value ) <= 60 && 1 === preg_match( '/^[A-Za-z0-9 _.@-]+$/', $value ) ) ? $value : null;
	}

	/**
	 * Problem with the "Supplier" and "Supplier cost" cells of one import row.
	 *
	 * @param string $type     Row type: simple, variable or variation.
	 * @param string $supplier "Supplier" cell.
	 * @param string $cost     "Supplier cost" cell.
	 * @return array{column: string, message: string} Empty message when fine.
	 */
	public static function row_problem( string $type, string $supplier, string $cost ): array {
		$message = self::supplier_problem( $type, $supplier );
		if ( '' !== $message ) {
			return array(
				'column'  => 'Supplier',
				'message' => $message,
			);
		}
		return array(
			'column'  => 'Supplier cost',
			'message' => self::cost_problem( $type, $cost ),
		);
	}

	/**
	 * Problem with a "Supplier" cell, or ''.
	 *
	 * @param string $type     Row type.
	 * @param string $supplier Cell value.
	 */
	private static function supplier_problem( string $type, string $supplier ): string {
		$type = strtolower( trim( $type ) );
		if ( null === self::supplier_login( $supplier ) ) {
			return 'Supplier must be the supplier\'s username (letters, numbers, spaces and _ . - @ only).';
		}
		if ( 'variation' === $type && '' !== trim( $supplier ) ) {
			return 'Put the supplier on the main product row only; each size follows its main product.';
		}
		return '';
	}

	/**
	 * Problem with a "Supplier cost" cell, or ''.
	 *
	 * @param string $type Row type.
	 * @param string $cost Cell value.
	 */
	private static function cost_problem( string $type, string $cost ): string {
		$type = strtolower( trim( $type ) );
		$cost = trim( $cost );
		if ( '' === $cost ) {
			return '';
		}
		if ( 'variable' === $type ) {
			return 'A product with sizes has a supplier cost per size: put it on each variation row.';
		}
		if ( 1 !== preg_match( '/^\d+(\.\d{1,2})?$/', $cost ) ) {
			return sprintf( 'Supplier cost "%s" is not a plain amount. Write pesos as a number only, e.g. 700 or 700.50.', $cost );
		}
		if ( 0.0 === (float) $cost ) {
			return 'Supplier cost is 0. Leave it empty if the cost is not known yet.';
		}
		if ( (float) $cost > self::MAX_IMPORT_COST ) {
			return 'Supplier cost is too high. Check for extra zeros.';
		}
		return '';
	}
}
