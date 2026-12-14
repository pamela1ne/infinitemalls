<?php
/**
 * Shipping a supplier's part of an order (Phase 7 step 1): parcels with courier and tracking number, "Shipped"
 * status, corrections until delivery, and a printable packing slip without prices.
 *
 * Every action checks the nonce for that order, that the current user is a supplier, and that the order is theirs
 * (SupplierOrders::supplier_order, Dokan's own seller check). Parcels are kept on the supplier's sub-order (Dokan Lite
 * has no shipment records; step 0 finding F5). Each parcel added or corrected is written to the change log and as a
 * private order note. The admin order screen shows the parcels (read only).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

use Supermall\Admin\Fulfilment;
use Supermall\Audit\AuditLog;
use Supermall\Orders\RequestRules;
use Supermall\Orders\ShippingRules;
use Supermall\Settlements\SettlementAdmin;
use Supermall\Settlements\SettlementRules;

/**
 * Hooks and views for shipping.
 */
final class SupplierShipping {

	/**
	 * Nonce action prefix for parcel forms.
	 */
	public const NONCE = 'supermall_parcel_';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( self::class, 'packing_slip' ), 1 );
		add_action( 'template_redirect', array( self::class, 'handle_parcel' ), 4 );
		add_action( 'add_meta_boxes', array( self::class, 'admin_box' ), 30 );
	}

	/**
	 * Messages for problems with a submitted parcel (key => text).
	 *
	 * @return array<string, string>
	 */
	public static function problems(): array {
		return array(
			'courier'      => __( 'Please choose the courier.', 'supermall-core' ),
			'courier_name' => __( 'Please type the courier\'s name (2 to 40 letters or numbers).', 'supermall-core' ),
			'tracking'     => __( 'Please check the tracking number: 6 to 30 letters, numbers or hyphens, with at least one number.', 'supermall-core' ),
			'duplicate'    => __( 'This tracking number is already on this order.', 'supermall-core' ),
			'too_many'     => __( 'This order already has the most parcels allowed. Please contact the store.', 'supermall-core' ),
			'no_parcel'    => __( 'That parcel was not found. Please reload the page.', 'supermall-core' ),
			'status'       => __( 'This order can no longer be changed here. Please contact the store.', 'supermall-core' ),
			'nothing'      => __( 'Everything on this order was cancelled by the customer: there is nothing to send.', 'supermall-core' ),
		);
	}

	/**
	 * Whether the supplier still has anything to send on this order (customer cancellations and refunds removed).
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function has_items_to_send( \WC_Order $order ): bool {
		foreach ( SupplierOrders::lines( $order )['lines'] as $line ) {
			if ( $line['qty'] > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parcels of an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<array{courier: string, courier_name: string, tracking: string, shipped_at: int, by: int}>
	 */
	public static function parcels( \WC_Order $order ): array {
		return ShippingRules::parcels( $order->get_meta( ShippingRules::PARCELS_META ) );
	}

	/**
	 * Saves a new or corrected parcel from the supplier's order view.
	 */
	public static function handle_parcel(): void {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- values are checked by ShippingRules after unslashing.
		if ( ! isset( $_POST['supermall_parcel_order'], $_POST['_supermall_parcel_nonce'] ) || ! SupplierProducts::supplier() ) {
			return;
		}
		$order_id = absint( $_POST['supermall_parcel_order'] );
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_supermall_parcel_nonce'] ) ), self::NONCE . $order_id ) ) {
			wp_die( esc_html__( 'This page has expired. Please go back and try again.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$order = SupplierOrders::supplier_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$editing = isset( $_POST['supermall_parcel_index'] ) && '' !== $_POST['supermall_parcel_index'] ? absint( $_POST['supermall_parcel_index'] ) : null;
		$status  = $order->get_status();
		$allowed = null === $editing ? ShippingRules::can_add_parcel( $status ) : ShippingRules::can_edit_parcels( $status );
		if ( ! $allowed ) {
			self::back( $order_id, array( 'supermall_parcel_error' => 'status' ) );
		}
		if ( null === $editing && ! self::has_items_to_send( $order ) ) {
			self::back( $order_id, array( 'supermall_parcel_error' => 'nothing' ) );
		}
		$parcels = self::parcels( $order );
		$result  = ShippingRules::check(
			isset( $_POST['courier'] ) ? sanitize_key( wp_unslash( $_POST['courier'] ) ) : '',
			// Checked as typed (not stripped first), so "<b>12345678" is refused rather than saved as "12345678";
			// ShippingRules only accepts letters, digits, hyphens (and, for names, spaces & . ').
			isset( $_POST['courier_other'] ) ? (string) wp_unslash( $_POST['courier_other'] ) : '',
			isset( $_POST['tracking'] ) ? (string) wp_unslash( $_POST['tracking'] ) : '',
			$parcels,
			$editing
		);
		$last = ! empty( $_POST['last_parcel'] );
		// phpcs:enable
		if ( ! $result['ok'] ) {
			self::back( $order_id, array( 'supermall_parcel_error' => $result['problem'] ) );
		}
		$new = $result['parcel'];
		if ( null === $editing ) {
			$parcels[] = $new + array(
				'shipped_at' => time(),
				'by'         => get_current_user_id(),
			);
			$number    = count( $parcels );
			$text      = self::describe( $new );
			AuditLog::record( 'order', $order_id, 'parcel_added', '', $text, 'parcel ' . $number );
			/* translators: 1: parcel number, 2: courier and tracking number */
			$order->add_order_note( sprintf( __( 'Parcel %1$d sent by the supplier: %2$s.', 'supermall-core' ), $number, $text ) );
			$done = 'parcel';
		} else {
			$old                 = $parcels[ $editing ];
			$parcels[ $editing ] = array_merge( $old, $new );
			AuditLog::record( 'order', $order_id, 'parcel_changed', self::describe( $old ), self::describe( $new ), 'parcel ' . ( $editing + 1 ) );
			/* translators: 1: parcel number, 2: old courier and tracking, 3: new courier and tracking */
			$order->add_order_note( sprintf( __( 'Parcel %1$d corrected by the supplier: %2$s → %3$s.', 'supermall-core' ), $editing + 1, self::describe( $old ), self::describe( $new ) ) );
			$done = 'fixed';
		}
		$order->update_meta_data( ShippingRules::PARCELS_META, $parcels );
		$order->save();
		if ( null === $editing ) {
			$next = ShippingRules::status_after_parcel( $status, $last );
			if ( $next !== $status ) {
				$order->update_status( $next, __( 'Everything sent by the supplier.', 'supermall-core' ) );
				$done = 'shipped';
			}
			/**
			 * A supplier sent a new parcel (after the status change, so "more to follow" is current).
			 *
			 * @param int    $order_id Supplier part (sub-order) or unsplit order ID.
			 * @param string $tracking Tracking number of the new parcel.
			 */
			do_action( 'supermall_parcel_added', $order_id, (string) $new['tracking'] );
		}
		self::back( $order_id, array( 'supermall_done' => $done ) );
	}

	/**
	 * "Courier, tracking number" text for notes and the log.
	 *
	 * @param array<string, mixed> $parcel Parcel.
	 */
	public static function describe( array $parcel ): string {
		return ShippingRules::courier_label( $parcel ) . ', ' . (string) ( $parcel['tracking'] ?? '' );
	}

	/**
	 * Redirects to the order view with flags, then stops.
	 *
	 * @param int                   $order_id Order ID.
	 * @param array<string, string> $args     Query flags.
	 */
	private static function back( int $order_id, array $args ): void {
		wp_safe_redirect( add_query_arg( array( 'order_id' => $order_id ) + $args, dokan_get_navigation_url( 'orders' ) ) );
		exit;
	}

	/**
	 * Message for a finished action, or ''.
	 *
	 * @param string $done Flag from the address.
	 */
	public static function done_message( string $done ): string {
		$messages = array(
			'parcel'          => __( 'Parcel saved. Add the next parcel when you send it.', 'supermall-core' ),
			'shipped'         => __( 'Marked as shipped. Thank you.', 'supermall-core' ),
			'fixed'           => __( 'Tracking details corrected.', 'supermall-core' ),
			'return_received' => __( 'Return marked as received. The store will refund the customer.', 'supermall-core' ),
			'return_invalid'  => __( 'That return can no longer be changed.', 'supermall-core' ),
		);
		return $messages[ $done ] ?? '';
	}

	/**
	 * Shipping panel on the supplier's order view: progress, parcels, forms and the packing slip link.
	 *
	 * @param \WC_Order $order Order the current supplier may see.
	 */
	public static function render_panel( \WC_Order $order ): void {
		$status  = $order->get_status();
		$parcels = self::parcels( $order );
		$id      = $order->get_id();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display flags only; keys are whitelisted.
		$error = isset( $_GET['supermall_parcel_error'] ) ? sanitize_key( wp_unslash( $_GET['supermall_parcel_error'] ) ) : '';
		// phpcs:enable
		$problems = self::problems();

		echo '<div class="supermall-ship" id="supermall-shipping"><h3>' . esc_html__( 'Shipping', 'supermall-core' ) . '</h3>';
		if ( isset( $problems[ $error ] ) ) {
			echo '<p class="supermall-order__error" role="alert">' . esc_html( $problems[ $error ] ) . '</p>';
		}
		if ( in_array( $status, array( 'processing', ShippingRules::SHIPPED, 'completed' ), true ) ) {
			printf(
				'<p><a class="dokan-btn dokan-btn-default" href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
				esc_url(
					add_query_arg(
						array(
							'order_id'       => $id,
							'supermall_slip' => '1',
						),
						dokan_get_navigation_url( 'orders' )
					)
				),
				esc_html__( 'Print packing slip', 'supermall-core' )
			);
		}

		if ( array() === $parcels ) {
			echo '<p>' . esc_html__( 'No parcels sent yet.', 'supermall-core' ) . '</p>';
		} else {
			$can_edit = ShippingRules::can_edit_parcels( $status );
			echo '<table class="supermall-ship__parcels"><thead><tr><th scope="col">' . esc_html__( 'Parcel', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Courier', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Tracking number', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Sent', 'supermall-core' ) . '</th></tr></thead><tbody>';
			foreach ( $parcels as $index => $parcel ) {
				printf(
					'<tr><th scope="row" data-title="%1$s">%2$d</th><td data-title="%3$s">%4$s</td><td data-title="%5$s"><code>%6$s</code>%9$s</td><td data-title="%7$s">%8$s</td></tr>',
					esc_attr__( 'Parcel', 'supermall-core' ),
					(int) $index + 1,
					esc_attr__( 'Courier', 'supermall-core' ),
					esc_html( ShippingRules::courier_label( $parcel ) ),
					esc_attr__( 'Tracking number', 'supermall-core' ),
					esc_html( $parcel['tracking'] ),
					esc_attr__( 'Sent', 'supermall-core' ),
					esc_html( $parcel['shipped_at'] > 0 ? wp_date( 'j M Y, g:i a', $parcel['shipped_at'] ) : '' ),
					'' !== $parcel['problem'] ? ' <strong class="supermall-ship__problem">' . esc_html( Fulfilment::problem_labels()[ $parcel['problem'] ] ?? '' ) . '</strong>' : ''
				);
			}
			echo '</tbody></table>';
			if ( $can_edit ) {
				foreach ( $parcels as $index => $parcel ) {
					echo '<details class="supermall-ship__fix"><summary>' . esc_html( sprintf( /* translators: %d: parcel number */ __( 'Correct parcel %d', 'supermall-core' ), (int) $index + 1 ) ) . '</summary>';
					self::form( $order, $parcel, (int) $index );
					echo '</details>';
				}
			}
		}

		$to_send = self::has_items_to_send( $order );
		if ( ! $to_send && 'processing' === $status ) {
			echo '<p class="supermall-order__error" role="status"><strong>' . esc_html__( 'Everything on this order was cancelled by the customer: do not send it.', 'supermall-core' ) . '</strong></p>';
		}
		if ( $to_send && ShippingRules::can_add_parcel( $status ) ) {
			echo '<h4>' . esc_html( array() === $parcels ? __( 'Send the order', 'supermall-core' ) : __( 'Send another parcel', 'supermall-core' ) ) . '</h4>';
			self::form( $order, null, null );
		}
		echo '</div>';
	}

	/**
	 * Parcel form (new parcel when $index is null).
	 *
	 * @param \WC_Order                 $order  Order.
	 * @param array<string, mixed>|null $parcel Parcel being corrected.
	 * @param int|null                  $index  Its index.
	 */
	private static function form( \WC_Order $order, ?array $parcel, ?int $index ): void {
		$uid = 'p' . ( null === $index ? 'new' : (string) $index );
		echo '<form method="post" class="supermall-ship__form">';
		wp_nonce_field( self::NONCE . $order->get_id(), '_supermall_parcel_nonce', false );
		printf( '<input type="hidden" name="supermall_parcel_order" value="%d">', (int) $order->get_id() );
		printf( '<input type="hidden" name="supermall_parcel_index" value="%s">', esc_attr( null === $index ? '' : (string) $index ) );
		printf( '<p><label for="%1$s-courier">%2$s</label><select id="%1$s-courier" name="courier" required>', esc_attr( $uid ), esc_html__( 'Courier', 'supermall-core' ) );
		echo '<option value="">' . esc_html__( 'Choose…', 'supermall-core' ) . '</option>';
		foreach ( ShippingRules::COURIERS as $key => $name ) {
			$label = 'other' === $key ? __( 'Other courier', 'supermall-core' ) : $name;
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( (string) ( $parcel['courier'] ?? '' ), $key, false ), esc_html( $label ) );
		}
		echo '</select></p>';
		printf(
			'<p><label for="%1$s-other">%2$s</label><input id="%1$s-other" type="text" name="courier_other" maxlength="40" value="%3$s" autocomplete="off"></p>',
			esc_attr( $uid ),
			esc_html__( 'Courier name (only for "Other courier")', 'supermall-core' ),
			esc_attr( (string) ( $parcel['courier_name'] ?? '' ) )
		);
		printf(
			'<p><label for="%1$s-tracking">%2$s</label><input id="%1$s-tracking" type="text" name="tracking" required maxlength="40" pattern="[A-Za-z0-9\- ]{6,40}" value="%3$s" autocomplete="off" autocapitalize="characters" spellcheck="false"></p>',
			esc_attr( $uid ),
			esc_html__( 'Tracking number', 'supermall-core' ),
			esc_attr( (string) ( $parcel['tracking'] ?? '' ) )
		);
		if ( null === $index ) {
			printf(
				'<p><label class="supermall-ship__check"><input type="checkbox" name="last_parcel" value="1" checked> %s</label></p>',
				esc_html__( 'Everything in this order is now sent (untick if more parcels will follow)', 'supermall-core' )
			);
		}
		printf( '<button type="submit" class="dokan-btn dokan-btn-theme">%s</button>', esc_html( null === $index ? __( 'Save parcel', 'supermall-core' ) : __( 'Save correction', 'supermall-core' ) ) );
		echo '</form>';
	}

	/**
	 * Printable packing slip: store name, the customer's order number, delivery contact, items and quantities. No
	 * prices, costs, email or supplier name.
	 */
	public static function packing_slip(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page; ownership checked.
		if ( ! isset( $_GET['supermall_slip'], $_GET['order_id'] ) || ! function_exists( 'dokan_is_seller_dashboard' ) || ! dokan_is_seller_dashboard() ) {
			return;
		}
		$order_id = absint( $_GET['order_id'] );
		// phpcs:enable
		$order = SupplierProducts::supplier() ? SupplierOrders::supplier_order( $order_id ) : null;
		if ( ! $order || ! in_array( $order->get_status(), array( 'processing', ShippingRules::SHIPPED, 'completed' ), true ) ) {
			wp_die( esc_html__( 'This order is not available.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$parent  = $order->get_parent_id() > 0 ? wc_get_order( $order->get_parent_id() ) : null;
		$number  = $parent instanceof \WC_Order ? $parent->get_order_number() : $order->get_order_number();
		$contact = SupplierOrders::contact( $order );
		$lines   = SupplierOrders::lines( $order );
		$created = $order->get_date_created();
		$store   = get_bloginfo( 'name' );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
		/* translators: %s: order number */
		echo '<title>' . esc_html( sprintf( __( 'Packing slip, order #%s', 'supermall-core' ), $number ) ) . '</title>';
		echo '<style>body{font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111;margin:24px auto;max-width:720px;padding:0 16px}h1{font-size:22px;margin:0}header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #111;padding-bottom:10px;margin-bottom:16px}table{width:100%;border-collapse:collapse;margin:12px 0}th,td{text-align:left;border-bottom:1px solid #ccc;padding:8px 6px;vertical-align:top}td.qty,th.qty{text-align:right;width:70px}.box{border:1px solid #111;padding:10px 12px;margin:12px 0}.muted{color:#555;font-size:13px}button{font:inherit;padding:8px 16px;margin-bottom:16px}@media print{button{display:none}body{margin:0}}</style></head><body>';
		echo '<button type="button" onclick="window.print()">' . esc_html__( 'Print', 'supermall-core' ) . '</button>';
		echo '<header><div><h1>' . esc_html( $store ) . '</h1><p class="muted">' . esc_html__( 'Packing slip', 'supermall-core' ) . '</p></div><div style="text-align:right">';
		/* translators: %s: order number */
		echo '<strong>' . esc_html( sprintf( __( 'Order #%s', 'supermall-core' ), $number ) ) . '</strong><br>';
		echo '<span class="muted">' . esc_html( $created ? wc_format_datetime( $created, 'j M Y' ) : '' ) . '</span><br>';
		/* translators: %s: supplier's order reference */
		echo '<span class="muted">' . esc_html( sprintf( __( 'Ref. %s', 'supermall-core' ), $order->get_order_number() ) ) . '</span></div></header>';
		echo '<div class="box"><strong>' . esc_html__( 'Deliver to', 'supermall-core' ) . '</strong><br>' . esc_html( $contact['name'] ) . '<br>';
		if ( '' !== $contact['phone'] ) {
			echo esc_html( $contact['phone'] ) . '<br>';
		}
		echo nl2br( esc_html( $contact['address'] ) ) . '</div>';
		echo '<table><thead><tr><th scope="col">' . esc_html__( 'Item', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'SKU', 'supermall-core' ) . '</th><th scope="col" class="qty">' . esc_html__( 'Qty', 'supermall-core' ) . '</th></tr></thead><tbody>';
		foreach ( $lines['lines'] as $line ) {
			if ( $line['qty'] <= 0 ) {
				continue;
			}
			printf( '<tr><td>%1$s</td><td>%2$s</td><td class="qty">%3$d</td></tr>', esc_html( $line['name'] ), esc_html( $line['sku'] ), (int) $line['qty'] );
		}
		echo '</tbody></table>';
		$cod = self::cod_amount( $order, $parent instanceof \WC_Order ? $parent : null );
		if ( false !== $cod ) {
			echo '<div class="box cod"><strong>' . esc_html__( 'Cash on delivery', 'supermall-core' ) . '</strong><br>';
			if ( null === $cod ) {
				echo esc_html__( 'Ask the store for the amount to collect before you book this parcel.', 'supermall-core' );
			} else {
				/* translators: %s: amount */
				echo '<span class="cod-amount">' . esc_html( sprintf( __( 'Amount to collect: %s', 'supermall-core' ), SettlementAdmin::peso( $cod ) ) ) . '</span><br>';
				echo '<span class="muted">' . esc_html__( 'Book it on the store\'s courier account. If you send more than one parcel, put the whole amount on the first parcel only.', 'supermall-core' ) . '</span>';
			}
			echo '</div>';
		}
		if ( '' !== trim( $order->get_customer_note() ) ) {
			echo '<div class="box"><strong>' . esc_html__( 'Delivery note', 'supermall-core' ) . '</strong><br>' . nl2br( esc_html( $order->get_customer_note() ) ) . '</div>';
		}
		/* translators: %s: store name */
		echo '<p class="muted">' . esc_html( sprintf( __( 'Thank you for shopping at %s.', 'supermall-core' ), $store ) ) . '</p>';
		echo '</body></html>';
		exit;
	}

	/**
	 * Cash the courier collects for a supplier part of a Cash on Delivery order (decision S1, 2026-12-14): false
	 * when the order is not COD, null when it cannot be worked out safely (the slip then says to ask the store).
	 *
	 * @param \WC_Order      $part     Supplier part (or unsplit order).
	 * @param \WC_Order|null $customer Customer order when the order was split.
	 * @return int|null|false Centavos.
	 */
	public static function cod_amount( \WC_Order $part, ?\WC_Order $customer ) {
		$split    = null !== $customer;
		$customer = $customer ?? $part;
		if ( 'cod' !== $customer->get_payment_method() ) {
			return false;
		}
		$owed  = static fn( \WC_Order $o ): int => (int) round( ( (float) $o->get_total() - (float) $o->get_total_refunded() ) * 100 );
		$parts = array( $part );
		if ( $split && function_exists( 'dokan' ) ) {
			$children = dokan()->order->get_child_orders( $customer->get_id() );
			$parts    = is_array( $children ) && array() !== $children ? $children : $parts;
		}
		$facts = array();
		foreach ( $parts as $one ) {
			$one = $one instanceof \WC_Order ? wc_get_order( $one->get_id() ) : null;
			if ( ! $one instanceof \WC_Order ) {
				continue;
			}
			$facts[ $one->get_id() ] = array(
				'cents' => $owed( $one ),
				'held'  => (int) array_sum( RequestRules::part_cancelled( $one->get_meta( RequestRules::CANCELLED_META ), array() ) ),
			);
		}
		return SettlementRules::cod_amounts( $owed( $customer ), $facts )[ $part->get_id() ] ?? null;
	}

	/**
	 * Read-only "Parcels" box on the admin order screen (main order: every supplier part; sub-order: its own).
	 */
	public static function admin_box(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'wc_get_page_screen_id' ) ) {
			return;
		}
		foreach ( array_unique( array( wc_get_page_screen_id( 'shop-order' ), 'shop_order' ) ) as $screen ) {
			add_meta_box( 'supermall-parcels', __( 'Parcels', 'supermall-core' ), array( self::class, 'render_admin_box' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * Box content.
	 *
	 * @param mixed $post_or_order WP_Post (classic screen) or WC_Order (HPOS screen).
	 */
	public static function render_admin_box( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : 0 );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$parts = array( $order );
		if ( $order->get_meta( 'has_sub_order' ) && function_exists( 'dokan' ) ) {
			$children = dokan()->order->get_child_orders( $order->get_id() );
			$parts    = is_array( $children ) && array() !== $children ? $children : $parts;
		}
		foreach ( $parts as $part ) {
			if ( ! $part instanceof \WC_Order ) {
				continue;
			}
			$seller = function_exists( 'dokan_get_seller_id_by_order' ) ? (int) dokan_get_seller_id_by_order( $part->get_id() ) : 0;
			$store  = $seller > 0 && function_exists( 'dokan_get_store_info' ) ? (string) ( dokan_get_store_info( $seller )['store_name'] ?? '' ) : '';
			printf(
				'<p><strong>#%1$s</strong> %2$s<br><em>%3$s</em></p>',
				esc_html( (string) $part->get_order_number() ),
				esc_html( $store ),
				esc_html( wc_get_order_status_name( $part->get_status() ) )
			);
			$parcels = self::parcels( $part );
			if ( array() === $parcels ) {
				echo '<p>' . esc_html__( 'No parcels yet.', 'supermall-core' ) . '</p>';
				continue;
			}
			echo '<ol>';
			foreach ( $parcels as $parcel ) {
				printf(
					'<li>%1$s<br><code>%2$s</code>%3$s</li>',
					esc_html( ShippingRules::courier_label( $parcel ) ),
					esc_html( $parcel['tracking'] ),
					'' !== $parcel['problem'] ? '<br><strong>' . esc_html( Fulfilment::problem_labels()[ $parcel['problem'] ] ?? '' ) . '</strong>' : ''
				);
			}
			echo '</ol>';
		}
		if ( current_user_can( 'manage_woocommerce' ) ) {
			printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( Fulfilment::url( array( 'tab' => 'shipped' ) ) ), esc_html__( 'Set a delivery problem on Fulfilment', 'supermall-core' ) );
		}
	}
}
