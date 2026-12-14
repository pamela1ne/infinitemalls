<?php
/**
 * Customer cancellation (Phase 7 step 4a) and return (step 4b) requests; rules in RequestRules, photos in ReturnPhotos.
 *
 * Returns: a signed-in customer asks to return delivered items within RequestRules::RETURN_DAYS days (fault reasons
 * only, details, up to 3 photos). The admin approves (the item comes back, collected at the store's cost; or it does
 * not, e.g. a missing item) or refuses. The supplier is told what is coming back and marks it received (or the admin
 * does); the admin then refunds it with WooCommerce's Refund, which closes the request.
 *
 * - Customer (signed in, own order, My Account → order): "Cancel items" for items not yet sent; sees each request's
 *   state and the store's answer. Guests contact customer service (no order-number + email form: it invites guessing).
 * - Admin (WooCommerce → Fulfilment → Requests): approve or refuse. Approval re-checks that the items are still unsent,
 *   records the cancelled quantities on each supplier part (their view, slip and amounts drop at once) and tells the
 *   supplier not to send them. The admin then refunds the items with WooCommerce's Refund; when the refund covers them
 *   the request is marked refunded. No money is moved here.
 * - Emails: customer (received, approved, not approved), admin (new request), supplier (items cancelled).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

use Supermall\Admin\Fulfilment;
use Supermall\Audit\AuditLog;
use Supermall\Suppliers\SupplierOrders;
use Supermall\Suppliers\SupplierProducts;

/**
 * Hooks, handlers and views for cancellation requests.
 */
final class CancelRequests {

	/**
	 * Customer form nonce prefix (+ order ID).
	 */
	public const NONCE = 'supermall_request_';

	/**
	 * Admin decision nonce prefix (+ order ID).
	 */
	public const DECIDE_NONCE = 'supermall_request_decide_';

	/**
	 * Email keys in WooCommerce's email list.
	 */
	public const EMAIL_CUSTOMER = 'Supermall_Request_Customer';
	public const EMAIL_ADMIN    = 'Supermall_Request_Admin';
	public const EMAIL_SUPPLIER = 'Supermall_Request_Supplier';

	/**
	 * "Return received" nonce prefix (+ order ID; the supplier's form uses + part ID).
	 */
	public const RECEIVED_NONCE = 'supermall_return_received_';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle_customer' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render_customer' ), 6 );
		add_action( 'admin_post_supermall_request_decision', array( self::class, 'handle_decision' ) );
		add_action( 'admin_post_supermall_return_received', array( self::class, 'handle_admin_received' ) );
		add_action( 'template_redirect', array( self::class, 'handle_supplier_received' ), 5 );
		add_action( 'woocommerce_order_refunded', array( self::class, 'on_refund' ), 30, 2 );
		add_filter( 'woocommerce_email_classes', array( self::class, 'email_classes' ) );
	}

	/**
	 * Reason labels.
	 *
	 * @return array<string, string>
	 */
	public static function reasons(): array {
		return array(
			'ordered_by_mistake' => __( 'I ordered by mistake', 'supermall-core' ),
			'changed_mind'       => __( 'I changed my mind', 'supermall-core' ),
			'delivery_too_long'  => __( 'Delivery takes too long', 'supermall-core' ),
			'found_better_price' => __( 'I found a better price', 'supermall-core' ),
			'other'              => __( 'Other reason', 'supermall-core' ),
		);
	}

	/**
	 * Return reason labels.
	 *
	 * @return array<string, string>
	 */
	public static function return_reasons(): array {
		return array(
			'damaged'          => __( 'Arrived damaged', 'supermall-core' ),
			'defective'        => __( 'Does not work', 'supermall-core' ),
			'wrong_item'       => __( 'Wrong item sent', 'supermall-core' ),
			'not_as_described' => __( 'Not as described', 'supermall-core' ),
			'missing_item'     => __( 'Item missing from the parcel', 'supermall-core' ),
		);
	}

	/**
	 * Reason label of a request.
	 *
	 * @param array<string, mixed> $request Request.
	 */
	public static function reason_label( array $request ): string {
		$labels = 'return' === $request['type'] ? self::return_reasons() : self::reasons();
		return $labels[ $request['reason'] ] ?? '';
	}

	/**
	 * State labels for the customer (cancellations).
	 *
	 * @return array<string, string>
	 */
	public static function states(): array {
		return array(
			RequestRules::REQUESTED => __( 'Waiting for review', 'supermall-core' ),
			RequestRules::APPROVED  => __( 'Approved: these items will not be sent', 'supermall-core' ),
			RequestRules::REFUSED   => __( 'Not approved', 'supermall-core' ),
			RequestRules::REFUNDED  => __( 'Cancelled and refunded', 'supermall-core' ),
		);
	}

	/**
	 * State label of a request for the customer.
	 *
	 * @param array<string, mixed> $request Request.
	 */
	public static function state_label( array $request ): string {
		if ( 'cancel' === $request['type'] ) {
			return self::states()[ $request['status'] ] ?? '';
		}
		$labels = array(
			RequestRules::REQUESTED => __( 'Waiting for review', 'supermall-core' ),
			RequestRules::APPROVED  => $request['back'] ? __( 'Approved: we will contact you to collect the item', 'supermall-core' ) : __( 'Approved: refund on its way', 'supermall-core' ),
			RequestRules::RECEIVED  => __( 'Item received back: refund on its way', 'supermall-core' ),
			RequestRules::REFUSED   => __( 'Not approved', 'supermall-core' ),
			RequestRules::REFUNDED  => __( 'Returned and refunded', 'supermall-core' ),
		);
		return $labels[ $request['status'] ] ?? '';
	}

	/**
	 * Problem messages for the customer form.
	 *
	 * @return array<string, string>
	 */
	public static function problems(): array {
		return array(
			'open'         => __( 'You already have a cancellation request waiting for this order.', 'supermall-core' ),
			'quantity'     => __( 'Please choose how many of each item to cancel (only items not yet sent can be cancelled).', 'supermall-core' ),
			'none'         => __( 'Please choose at least one item to cancel.', 'supermall-core' ),
			'reason'       => __( 'Please choose a reason.', 'supermall-core' ),
			/* translators: %d: maximum characters */
			'note'         => sprintf( __( 'Please keep your note under %d characters.', 'supermall-core' ), RequestRules::NOTE_MAX ),
			'note_needed'  => __( 'Please tell us the reason in the note.', 'supermall-core' ),
			'details'      => __( 'Please describe the problem with the item.', 'supermall-core' ),
			/* translators: %d: most photos */
			'photo_count'  => sprintf( __( 'Please send at most %d photos.', 'supermall-core' ), RequestRules::PHOTOS_MAX ),
			/* translators: %d: megabytes */
			'photo_size'   => sprintf( __( 'Each photo must be %d MB or smaller.', 'supermall-core' ), (int) ( RequestRules::PHOTO_BYTES / 1048576 ) ),
			'photo_type'   => __( 'Photos must be JPEG, PNG or WebP pictures.', 'supermall-core' ),
			'photo_failed' => __( 'A photo could not be saved. Please try again, or send the request without photos and email them to us.', 'supermall-core' ),
			'return_qty'   => __( 'Please choose how many of each item to return (only items delivered in the last 7 days can be returned here).', 'supermall-core' ),
		);
	}

	/**
	 * Requests of an order.
	 *
	 * @param \WC_Order $order Customer order.
	 * @return list<array<string, mixed>>
	 */
	public static function requests( \WC_Order $order ): array {
		return RequestRules::requests( $order->get_meta( RequestRules::META ) );
	}

	/**
	 * Customer-order lines with their supplier part (the order itself when it was not split).
	 *
	 * @param \WC_Order $order Customer order.
	 * @return array<int, array{name: string, qty: int, refunded: int, part: \WC_Order, part_item: int, part_status: string, part_parcels: int, delivered_at: int}>
	 */
	public static function lines( \WC_Order $order ): array {
		$parts = array();
		if ( $order->get_meta( 'has_sub_order' ) && function_exists( 'dokan' ) ) {
			$children = dokan()->order->get_child_orders( $order->get_id() );
			foreach ( is_array( $children ) ? $children : array() as $child ) {
				$child = $child instanceof \WC_Order ? wc_get_order( $child->get_id() ) : null;
				if ( ! $child instanceof \WC_Order ) {
					continue;
				}
				foreach ( $child->get_items( 'line_item' ) as $part_item => $item ) {
					$parent = (int) $item->get_meta( '_dokan_parent_order_item_id' );
					if ( $parent > 0 ) {
						$parts[ $parent ] = array( $child, (int) $part_item );
					}
				}
			}
		}
		$out = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			list( $part, $part_item ) = $parts[ $item_id ] ?? ( $order->get_meta( 'has_sub_order' ) ? array( null, 0 ) : array( $order, (int) $item_id ) );
			if ( ! $part instanceof \WC_Order ) {
				continue;
			}
			$out[ (int) $item_id ] = array(
				'name'         => $item->get_name(),
				'qty'          => (int) $item->get_quantity(),
				'refunded'     => (int) $order->get_qty_refunded_for_item( $item_id ),
				'part'         => $part,
				'part_item'    => $part_item,
				'part_status'  => $part->get_status(),
				'part_parcels' => count( ShippingRules::parcels( $part->get_meta( ShippingRules::PARCELS_META ) ) ),
				'delivered_at' => $part->get_date_completed() ? $part->get_date_completed()->getTimestamp() : 0,
			);
		}
		return $out;
	}

	/**
	 * Items a customer can still cancel.
	 *
	 * @param \WC_Order                  $order    Customer order.
	 * @param list<array<string, mixed>> $requests Requests to count as pending.
	 * @return array<int, int>
	 */
	public static function cancellable( \WC_Order $order, array $requests ): array {
		$lines = array();
		foreach ( self::lines( $order ) as $item => $line ) {
			$lines[ $item ] = array(
				'qty'          => $line['qty'],
				'refunded'     => $line['refunded'],
				'part_status'  => $line['part_status'],
				'part_parcels' => $line['part_parcels'],
			);
		}
		return RequestRules::cancellable( $lines, RequestRules::pending_quantities( $requests ) );
	}

	/**
	 * Items a customer can still return.
	 *
	 * @param \WC_Order                  $order    Customer order.
	 * @param list<array<string, mixed>> $requests Requests to count as pending.
	 * @return array<int, int>
	 */
	public static function returnable( \WC_Order $order, array $requests ): array {
		$lines = array();
		foreach ( self::lines( $order ) as $item => $line ) {
			$lines[ $item ] = array(
				'qty'          => $line['qty'],
				'refunded'     => $line['refunded'],
				'part_status'  => $line['part_status'],
				'delivered_at' => $line['delivered_at'],
			);
		}
		return RequestRules::returnable( $lines, RequestRules::pending_quantities( $requests ), time() );
	}

	/**
	 * Last moment to ask for a return on this order (latest delivered part), 0 when nothing can be returned.
	 *
	 * @param \WC_Order       $order      Customer order.
	 * @param array<int, int> $returnable Returnable lines.
	 */
	private static function return_deadline( \WC_Order $order, array $returnable ): int {
		$lines = self::lines( $order );
		$last  = 0;
		foreach ( array_keys( $returnable ) as $item ) {
			$last = max( $last, RequestRules::return_deadline( $lines[ $item ]['delivered_at'] ?? 0 ) );
		}
		return $last;
	}

	/**
	 * Saves requests and the queue flag.
	 *
	 * @param \WC_Order                  $order    Customer order.
	 * @param list<array<string, mixed>> $requests Requests.
	 */
	public static function save( \WC_Order $order, array $requests ): void {
		$order->update_meta_data( RequestRules::META, $requests );
		if ( RequestRules::has_open( $requests ) ) {
			$order->update_meta_data( RequestRules::OPEN_META, '1' );
		} else {
			$order->delete_meta_data( RequestRules::OPEN_META );
		}
		$order->save();
	}

	/**
	 * "Item × qty, …" text.
	 *
	 * @param \WC_Order       $order Customer order.
	 * @param array<int, int> $items Line ID => quantity.
	 */
	public static function describe( \WC_Order $order, array $items ): string {
		$parts = array();
		foreach ( $items as $item_id => $qty ) {
			$item    = $order->get_item( $item_id );
			$parts[] = sprintf( '%d × %s', $qty, $item ? $item->get_name() : '#' . $item_id );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Customer's request form (POST to the order page).
	 */
	public static function handle_customer(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below before anything is used.
		if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || ! isset( $_POST['supermall_request_order'] ) ) {
			return;
		}
		$order_id = absint( $_POST['supermall_request_order'] );
		$nonce    = isset( $_POST['_supermall_request_nonce'] ) ? sanitize_key( wp_unslash( $_POST['_supermall_request_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE . $order_id ) || ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Sorry, you cannot change this order.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || $order->get_parent_id() > 0 || (int) $order->get_customer_id() !== get_current_user_id() ) {
			wp_die( esc_html__( 'Sorry, you cannot change this order.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$chosen = array();
		foreach ( isset( $_POST['cancel_qty'] ) && is_array( $_POST['cancel_qty'] ) ? wp_unslash( $_POST['cancel_qty'] ) : array() as $item => $qty ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked as a whole number in RequestRules::check().
			$chosen[ absint( $item ) ] = is_scalar( $qty ) ? (string) $qty : 'x';
		}
		$reason = isset( $_POST['cancel_reason'] ) ? sanitize_key( wp_unslash( $_POST['cancel_reason'] ) ) : '';
		$note   = isset( $_POST['cancel_note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['cancel_note'] ) ) ) : '';
		$type   = isset( $_POST['supermall_request_type'] ) && 'return' === sanitize_key( wp_unslash( $_POST['supermall_request_type'] ) ) ? 'return' : 'cancel';
		$files  = 'return' === $type ? ReturnPhotos::uploaded( $_FILES['return_photos'] ?? null ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- temporary upload paths; each file is checked and re-saved by ReturnPhotos::store().
		// phpcs:enable
		$requests = self::requests( $order );
		$allowed  = 'return' === $type ? self::returnable( $order, $requests ) : self::cancellable( $order, $requests );
		$result   = RequestRules::check( $chosen, $allowed, $reason, $note, RequestRules::has_waiting( $requests ), $type );
		if ( ! $result['ok'] ) {
			$map = array(
				'quantity'    => 'return_qty',
				'note_needed' => 'details',
			);
			self::back( $order, array( 'supermall_request_error' => 'return' === $type ? ( $map[ $result['problem'] ] ?? $result['problem'] ) : $result['problem'] ) );
		}
		$photos = array();
		if ( array() !== $files ) {
			$stored = ReturnPhotos::store( $files );
			if ( ! $stored['ok'] ) {
				self::back( $order, array( 'supermall_request_error' => $stored['problem'] ) );
			}
			$photos = $stored['names'];
		}
		$request    = array(
			'id'         => RequestRules::next_id( $requests ),
			'type'       => $type,
			'items'      => $result['items'],
			'reason'     => $reason,
			'note'       => $note,
			'status'     => RequestRules::REQUESTED,
			'created_at' => time(),
			'by'         => get_current_user_id(),
			'photos'     => $photos,
			'back'       => true,
		);
		$requests[] = $request;
		self::save( $order, $requests );
		$order->add_order_note(
			'return' === $type
				/* translators: 1: request number, 2: items */
				? sprintf( __( 'Customer asked to return (request %1$d): %2$s.', 'supermall-core' ), $request['id'], self::describe( $order, $request['items'] ) )
				/* translators: 1: request number, 2: items */
				: sprintf( __( 'Customer asked to cancel (request %1$d): %2$s.', 'supermall-core' ), $request['id'], self::describe( $order, $request['items'] ) )
		);
		AuditLog::record( 'order', $order_id, 'request_made', '', $type, 'request ' . $request['id'] );
		self::send( self::EMAIL_CUSTOMER, $order, $request, 'received' );
		self::send( self::EMAIL_ADMIN, $order, $request, 'new' );
		self::back( $order, array( 'supermall_request' => 'sent' ) );
	}

	/**
	 * Back to the customer's order page with flags, then stop.
	 *
	 * @param \WC_Order             $order Order.
	 * @param array<string, string> $args  Flags.
	 */
	private static function back( \WC_Order $order, array $args ): void {
		wp_safe_redirect( add_query_arg( $args, $order->get_view_order_url() ) . '#supermall-requests' );
		exit;
	}

	/**
	 * Customer's requests section and forms (My Account → order only).
	 *
	 * @param mixed $order Order shown.
	 */
	public static function render_customer( $order ): void {
		if ( ! $order instanceof \WC_Order || $order->get_parent_id() > 0 || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'view-order' ) || ! is_user_logged_in() || (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		$requests    = self::requests( $order );
		$cancellable = self::cancellable( $order, $requests );
		$returnable  = self::returnable( $order, $requests );
		$waiting     = RequestRules::has_waiting( $requests );
		if ( array() === $requests && array() === $cancellable && array() === $returnable ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display flags only; keys are whitelisted.
		$error = isset( $_GET['supermall_request_error'] ) ? sanitize_key( wp_unslash( $_GET['supermall_request_error'] ) ) : '';
		$sent  = isset( $_GET['supermall_request'] ) && 'sent' === sanitize_key( wp_unslash( $_GET['supermall_request'] ) );
		// phpcs:enable
		$problems = self::problems();
		echo '<section class="supermall-requests" id="supermall-requests" aria-labelledby="supermall-requests-title">';
		echo '<h2 id="supermall-requests-title" class="woocommerce-column__title">' . esc_html__( 'Cancel or return items', 'supermall-core' ) . '</h2>';
		if ( $sent ) {
			echo '<p class="woocommerce-message" role="status">' . esc_html__( 'Thank you. We received your request and will email you our answer.', 'supermall-core' ) . '</p>';
		}
		if ( isset( $problems[ $error ] ) ) {
			echo '<p class="woocommerce-error" role="alert">' . esc_html( $problems[ $error ] ) . '</p>';
		}
		foreach ( $requests as $request ) {
			echo '<div class="supermall-requests__item">';
			$title = 'return' === $request['type']
				/* translators: %d: request number */
				? sprintf( __( 'Return request %d', 'supermall-core' ), $request['id'] )
				/* translators: %d: request number */
				: sprintf( __( 'Cancellation request %d', 'supermall-core' ), $request['id'] );
			echo '<p><strong>' . esc_html( $title ) . ':</strong> ' . esc_html( self::describe( $order, $request['items'] ) ) . '<br>';
			echo '<span class="supermall-requests__state supermall-requests__state--' . esc_attr( $request['status'] ) . '">' . esc_html( self::state_label( $request ) ) . '</span>';
			if ( array() !== $request['photos'] ) {
				/* translators: %d: number of photos */
				echo '<br><small>' . esc_html( sprintf( _n( '%d photo sent', '%d photos sent', count( $request['photos'] ), 'supermall-core' ), count( $request['photos'] ) ) ) . '</small>';
			}
			if ( '' !== $request['answer'] ) {
				echo '<br>' . esc_html__( 'Our answer:', 'supermall-core' ) . ' ' . esc_html( $request['answer'] );
			}
			echo '</p></div>';
		}
		if ( $waiting ) {
			echo '</section>';
			return;
		}
		if ( array() !== $cancellable ) {
			self::form( $order, $cancellable );
		}
		if ( array() !== $returnable ) {
			self::return_form( $order, $returnable );
		}
		if ( array() === $cancellable && array() === $returnable && array() === $requests ) {
			echo '<p>' . esc_html__( 'Items already sent cannot be cancelled.', 'supermall-core' ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * Quantity pickers for a form.
	 *
	 * @param \WC_Order       $order  Customer order.
	 * @param array<int, int> $max    Line ID => most that can be chosen.
	 * @param string          $prefix Field ID prefix.
	 */
	private static function quantity_fields( \WC_Order $order, array $max, string $prefix ): void {
		foreach ( $max as $item_id => $most ) {
			$item = $order->get_item( $item_id );
			$id   = $prefix . $item_id;
			printf( '<p><label for="%1$s">%2$s</label> <select id="%1$s" name="cancel_qty[%3$d]">', esc_attr( $id ), esc_html( $item ? $item->get_name() : '' ), (int) $item_id );
			for ( $n = 0; $n <= $most; $n++ ) {
				printf( '<option value="%1$d">%1$d</option>', (int) $n );
			}
			echo '</select></p>';
		}
	}

	/**
	 * The cancellation form.
	 *
	 * @param \WC_Order       $order       Customer order.
	 * @param array<int, int> $cancellable Line ID => quantity that can be cancelled.
	 */
	private static function form( \WC_Order $order, array $cancellable ): void {
		echo '<details class="supermall-requests__form"><summary>' . esc_html__( 'Cancel items not yet sent', 'supermall-core' ) . '</summary>';
		echo '<form method="post">';
		wp_nonce_field( self::NONCE . $order->get_id(), '_supermall_request_nonce', false );
		printf( '<input type="hidden" name="supermall_request_order" value="%d"><input type="hidden" name="supermall_request_type" value="cancel">', (int) $order->get_id() );
		echo '<p>' . esc_html__( 'Choose how many of each item to cancel. Items that are already on their way cannot be cancelled here.', 'supermall-core' ) . '</p>';
		self::quantity_fields( $order, $cancellable, 'supermall-cancel-' );
		echo '<p><label for="supermall-cancel-reason">' . esc_html__( 'Reason', 'supermall-core' ) . '</label><select id="supermall-cancel-reason" name="cancel_reason" required><option value="">' . esc_html__( 'Choose…', 'supermall-core' ) . '</option>';
		foreach ( self::reasons() as $key => $label ) {
			printf( '<option value="%1$s">%2$s</option>', esc_attr( $key ), esc_html( $label ) );
		}
		echo '</select></p>';
		printf(
			'<p><label for="supermall-cancel-note">%1$s</label><textarea id="supermall-cancel-note" name="cancel_note" rows="3" maxlength="%2$d"></textarea></p>',
			esc_html__( 'Note (optional; needed for "Other reason")', 'supermall-core' ),
			(int) RequestRules::NOTE_MAX
		);
		echo '<p>' . esc_html( 'cod' === $order->get_payment_method() ? __( 'If we approve, these items will not be sent and you will not pay for them.', 'supermall-core' ) : __( 'If we approve, these items will not be sent and we will refund them to your payment method.', 'supermall-core' ) ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Send cancellation request', 'supermall-core' ) . '</button></p></form></details>';
	}

	/**
	 * The return form.
	 *
	 * @param \WC_Order       $order      Customer order.
	 * @param array<int, int> $returnable Line ID => quantity that can be returned.
	 */
	private static function return_form( \WC_Order $order, array $returnable ): void {
		$deadline = self::return_deadline( $order, $returnable );
		echo '<details class="supermall-requests__form"><summary>' . esc_html__( 'Return items with a problem', 'supermall-core' ) . '</summary>';
		echo '<form method="post" enctype="multipart/form-data">';
		wp_nonce_field( self::NONCE . $order->get_id(), '_supermall_request_nonce', false );
		printf( '<input type="hidden" name="supermall_request_order" value="%d"><input type="hidden" name="supermall_request_type" value="return">', (int) $order->get_id() );
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: date */
				__( 'You can ask for a return until %s for items that arrived damaged, do not work, are wrong, not as described or missing. We arrange the collection at no cost to you and refund the item once it is back.', 'supermall-core' ),
				wp_date( 'j M Y, g:i a', $deadline )
			)
		) . '</p>';
		self::quantity_fields( $order, $returnable, 'supermall-return-' );
		echo '<p><label for="supermall-return-reason">' . esc_html__( 'What is wrong?', 'supermall-core' ) . '</label><select id="supermall-return-reason" name="cancel_reason" required><option value="">' . esc_html__( 'Choose…', 'supermall-core' ) . '</option>';
		foreach ( self::return_reasons() as $key => $label ) {
			printf( '<option value="%1$s">%2$s</option>', esc_attr( $key ), esc_html( $label ) );
		}
		echo '</select></p>';
		printf(
			'<p><label for="supermall-return-note">%1$s</label><textarea id="supermall-return-note" name="cancel_note" rows="3" maxlength="%2$d" required></textarea></p>',
			esc_html__( 'Please describe the problem', 'supermall-core' ),
			(int) RequestRules::NOTE_MAX
		);
		printf(
			'<p><label for="supermall-return-photos">%1$s</label><input type="file" id="supermall-return-photos" name="return_photos[]" accept="image/jpeg,image/png,image/webp" multiple><br><small>%2$s</small></p>',
			esc_html__( 'Photos (optional, they help us decide faster)', 'supermall-core' ),
			esc_html(
				sprintf(
					/* translators: 1: most photos, 2: megabytes */
					__( 'Up to %1$d photos, JPEG, PNG or WebP, %2$d MB each. Location and camera details are removed. Only our team and the people handling your order see them.', 'supermall-core' ),
					RequestRules::PHOTOS_MAX,
					(int) ( RequestRules::PHOTO_BYTES / 1048576 )
				)
			)
		);
		echo '<p><button type="submit" class="button">' . esc_html__( 'Send return request', 'supermall-core' ) . '</button></p></form></details>';
	}

	/**
	 * Admin approve / refuse (admin-post.php).
	 */
	public static function handle_decision(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer below.
		$order_id   = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$request_id = isset( $_POST['request'] ) ? absint( $_POST['request'] ) : 0;
		$decision   = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$answer     = isset( $_POST['answer'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['answer'] ) ) ) : '';
		$back       = ! empty( $_POST['back'] );
		// phpcs:enable
		check_admin_referer( self::DECIDE_NONCE . $order_id );
		$done = self::decide( $order_id, $request_id, $decision, $answer, $back );
		wp_safe_redirect(
			Fulfilment::url(
				array(
					'tab'  => 'requests',
					'done' => 'request_' . $done,
				)
			)
		);
		exit;
	}

	/**
	 * Applies a decision. Returns approved, refused, too_late, answer_needed or refused_action.
	 *
	 * @param int    $order_id   Customer order ID.
	 * @param int    $request_id Request ID.
	 * @param string $decision   approve or refuse.
	 * @param string $answer     Answer to the customer (needed to refuse).
	 * @param bool   $back       Returns: the item comes back (false: refund without collecting it).
	 */
	public static function decide( int $order_id, int $request_id, string $decision, string $answer, bool $back = true ): string {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || $order->get_parent_id() > 0 || ! in_array( $decision, array( 'approve', 'refuse' ), true ) ) {
			return 'invalid';
		}
		$requests = self::requests( $order );
		$index    = null;
		foreach ( $requests as $i => $request ) {
			if ( $request['id'] === $request_id && RequestRules::REQUESTED === $request['status'] ) {
				$index = $i;
			}
		}
		if ( null === $index ) {
			return 'invalid';
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $answer ) : strlen( $answer );
		if ( $len > RequestRules::NOTE_MAX || ( 'refuse' === $decision && 0 === $len ) ) {
			return 'answer_needed';
		}
		$request = $requests[ $index ];
		if ( 'refuse' === $decision ) {
			$requests[ $index ] = array_merge(
				$request,
				array(
					'status'     => RequestRules::REFUSED,
					'decided_at' => time(),
					'decided_by' => get_current_user_id(),
					'answer'     => $answer,
				)
			);
			self::save( $order, $requests );
			/* translators: 1: request number, 2: answer */
			$order->add_order_note( sprintf( __( 'Request %1$d not approved: %2$s', 'supermall-core' ), $request_id, $answer ) );
			AuditLog::record( 'order', $order_id, 'request_refused', RequestRules::REQUESTED, RequestRules::REFUSED, 'request ' . $request_id );
			self::send( self::EMAIL_CUSTOMER, $order, $requests[ $index ], 'refused' );
			return 'refused';
		}
		if ( 'return' === $request['type'] ) {
			return self::approve_return( $order, $requests, $index, $answer, $back );
		}
		// Approve: the items must still be unsent (this request's own quantities are not counted as pending).
		$others = $requests;
		unset( $others[ $index ] );
		$cancellable = self::cancellable( $order, array_values( $others ) );
		foreach ( $request['items'] as $item => $qty ) {
			if ( ( $cancellable[ $item ] ?? 0 ) < $qty ) {
				return 'too_late';
			}
		}
		$lines   = self::lines( $order );
		$before  = array();
		$by_part = array();
		foreach ( $request['items'] as $item => $qty ) {
			$before[ $item ]                    = abs( $lines[ $item ]['refunded'] );
			$part                               = $lines[ $item ]['part'];
			$by_part[ $part->get_id() ]['part'] = $part;
			$by_part[ $part->get_id() ]['items'][ $lines[ $item ]['part_item'] ] = $qty;
		}
		$requests[ $index ] = array_merge(
			$request,
			array(
				'status'     => RequestRules::APPROVED,
				'decided_at' => time(),
				'decided_by' => get_current_user_id(),
				'answer'     => $answer,
				'before'     => $before,
			)
		);
		self::save( $order, $requests );
		foreach ( $by_part as $part_id => $group ) {
			$part = wc_get_order( $part_id );
			if ( ! $part instanceof \WC_Order ) {
				continue;
			}
			$part->update_meta_data( RequestRules::CANCELLED_META, RequestRules::part_cancelled( $part->get_meta( RequestRules::CANCELLED_META ), $group['items'] ) );
			/* translators: %s: items */
			$part->add_order_note( sprintf( __( 'Cancelled by the customer, do not send: %s.', 'supermall-core' ), self::describe( $part, $group['items'] ) ) );
			$part->save();
			AuditLog::record( 'order', $part_id, 'items_cancelled', '', self::describe( $part, $group['items'] ), 'request ' . $request_id );
			self::send_supplier( $part, $group['items'] );
		}
		/* translators: 1: request number, 2: items */
		$order->add_order_note( sprintf( __( 'Cancellation request %1$d approved: %2$s. Refund these items to close it.', 'supermall-core' ), $request_id, self::describe( $order, $request['items'] ) ) );
		AuditLog::record( 'order', $order_id, 'request_approved', RequestRules::REQUESTED, RequestRules::APPROVED, 'request ' . $request_id );
		self::send( self::EMAIL_CUSTOMER, $order, $requests[ $index ], 'approved' );
		return 'approved';
	}

	/**
	 * Approves a return: the items must still be delivered and not refunded (this request's own quantities are not
	 * counted as pending). Returns approved or too_late.
	 *
	 * @param \WC_Order                  $order    Customer order.
	 * @param list<array<string, mixed>> $requests Requests.
	 * @param int                        $index    Index of the request.
	 * @param string                     $answer   Answer to the customer.
	 * @param bool                       $back     The item comes back.
	 */
	private static function approve_return( \WC_Order $order, array $requests, int $index, string $answer, bool $back ): string {
		$request = $requests[ $index ];
		$others  = $requests;
		unset( $others[ $index ] );
		$pending = RequestRules::pending_quantities( array_values( $others ) );
		$lines   = self::lines( $order );
		$before  = array();
		$by_part = array();
		foreach ( $request['items'] as $item => $qty ) {
			$line = $lines[ $item ] ?? null;
			if ( null === $line || 'completed' !== $line['part_status'] || $line['qty'] - abs( $line['refunded'] ) - ( $pending[ $item ] ?? 0 ) < $qty ) {
				return 'too_late';
			}
			$before[ $item ]                            = abs( $line['refunded'] );
			$by_part[ $line['part']->get_id() ]['part'] = $line['part'];
			$by_part[ $line['part']->get_id() ]['items'][ $line['part_item'] ] = $qty;
		}
		$requests[ $index ] = array_merge(
			$request,
			array(
				'status'     => RequestRules::APPROVED,
				'decided_at' => time(),
				'decided_by' => get_current_user_id(),
				'answer'     => $answer,
				'before'     => $before,
				'back'       => $back,
			)
		);
		self::save( $order, $requests );
		foreach ( $by_part as $part_id => $group ) {
			if ( ! $back ) {
				continue;
			}
			if ( $part_id !== $order->get_id() ) { // An unsplit order gets the note below instead.
				/* translators: %s: items */
				$group['part']->add_order_note( sprintf( __( 'Return approved, coming back to the supplier: %s.', 'supermall-core' ), self::describe( $group['part'], $group['items'] ) ) );
			}
			self::send_supplier_return( $group['part'], $group['items'], $requests[ $index ] );
		}
		$order->add_order_note(
			$back
				/* translators: 1: request number, 2: items */
				? sprintf( __( 'Return request %1$d approved: %2$s. Arrange the collection; mark the item received when it is back, then refund it.', 'supermall-core' ), $request['id'], self::describe( $order, $request['items'] ) )
				/* translators: 1: request number, 2: items */
				: sprintf( __( 'Return request %1$d approved without collecting the item: %2$s. Refund these items to close it.', 'supermall-core' ), $request['id'], self::describe( $order, $request['items'] ) )
		);
		AuditLog::record( 'order', $order->get_id(), 'request_approved', RequestRules::REQUESTED, RequestRules::APPROVED, 'return ' . $request['id'] . ( $back ? '' : ', not collected' ) );
		self::send( self::EMAIL_CUSTOMER, $order, $requests[ $index ], 'approved' );
		return 'approved';
	}

	/**
	 * Marks a returned item as received back. Returns received or invalid.
	 *
	 * @param \WC_Order $order      Customer order.
	 * @param int       $request_id Request ID.
	 * @param int       $part_id    Supplier part the user acts for (0: admin, any part).
	 */
	public static function receive( \WC_Order $order, int $request_id, int $part_id = 0 ): string {
		$requests = self::requests( $order );
		foreach ( $requests as $i => $request ) {
			if ( $request['id'] !== $request_id || ! RequestRules::awaits_item( $request ) ) {
				continue;
			}
			if ( $part_id > 0 && ! in_array( $part_id, self::parts_of_request( $order, $request ), true ) ) {
				return 'invalid';
			}
			$requests[ $i ] = array_merge(
				$request,
				array(
					'status'      => RequestRules::RECEIVED,
					'received_at' => time(),
					'received_by' => get_current_user_id(),
				)
			);
			self::save( $order, $requests );
			$who = $part_id > 0 ? __( 'the supplier', 'supermall-core' ) : __( 'the store', 'supermall-core' );
			/* translators: 1: request number, 2: items, 3: who */
			$order->add_order_note( sprintf( __( 'Return request %1$d: item received back (%2$s), marked by %3$s. Refund these items to close it.', 'supermall-core' ), $request_id, self::describe( $order, $request['items'] ), $who ) );
			AuditLog::record( 'order', $order->get_id(), 'return_received', RequestRules::APPROVED, RequestRules::RECEIVED, 'return ' . $request_id . ( $part_id > 0 ? ', part ' . $part_id : '' ) );
			self::send( self::EMAIL_CUSTOMER, $order, $requests[ $i ], 'received' );
			self::send( self::EMAIL_ADMIN, $order, $requests[ $i ], 'received' );
			return 'received';
		}
		return 'invalid';
	}

	/**
	 * Supplier parts holding a request's items.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 * @return int[]
	 */
	public static function parts_of_request( \WC_Order $order, array $request ): array {
		$lines = self::lines( $order );
		$parts = array();
		foreach ( array_keys( $request['items'] ) as $item ) {
			if ( isset( $lines[ $item ] ) ) {
				$parts[] = $lines[ $item ]['part']->get_id();
			}
		}
		return array_values( array_unique( $parts ) );
	}

	/**
	 * Admin marks a returned item received (admin-post.php).
	 */
	public static function handle_admin_received(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer below.
		$order_id   = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$request_id = isset( $_POST['request'] ) ? absint( $_POST['request'] ) : 0;
		// phpcs:enable
		check_admin_referer( self::RECEIVED_NONCE . $order_id );
		$order = wc_get_order( $order_id );
		$done  = $order instanceof \WC_Order && 'shop_order' === $order->get_type() && 0 === $order->get_parent_id() ? self::receive( $order, $request_id ) : 'invalid';
		wp_safe_redirect(
			Fulfilment::url(
				array(
					'tab'  => 'requests',
					'done' => 'request_' . $done,
				)
			)
		);
		exit;
	}

	/**
	 * Supplier marks a returned item received (their order view, POST).
	 */
	public static function handle_supplier_received(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below before anything is used.
		if ( ! isset( $_POST['supermall_return_received'], $_POST['supermall_return_part'] ) || ! class_exists( SupplierProducts::class ) || ! SupplierProducts::supplier() ) {
			return;
		}
		$part_id    = absint( $_POST['supermall_return_part'] );
		$request_id = absint( $_POST['supermall_return_received'] );
		$nonce      = isset( $_POST['_supermall_return_nonce'] ) ? sanitize_key( wp_unslash( $_POST['_supermall_return_nonce'] ) ) : '';
		// phpcs:enable
		if ( ! wp_verify_nonce( $nonce, self::RECEIVED_NONCE . $part_id ) ) {
			wp_die( esc_html__( 'This page has expired. Please go back and try again.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$part = SupplierOrders::supplier_order( $part_id );
		$main = $part ? self::main_of( $part ) : null;
		if ( ! $part || ! $main instanceof \WC_Order ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		$done = self::receive( $main, $request_id, $part_id );
		wp_safe_redirect(
			add_query_arg(
				array(
					'order_id'       => $part_id,
					'supermall_done' => 'return_' . $done,
				),
				dokan_get_navigation_url( 'orders' )
			) . '#supermall-returns'
		);
		exit;
	}

	/**
	 * The customer order a supplier part belongs to: its parent, or the part itself when Dokan did not split the
	 * order (a single-supplier order is not split, so it is both the customer order and the supplier's part).
	 *
	 * @param \WC_Order $part Supplier part.
	 */
	public static function main_of( \WC_Order $part ): ?\WC_Order {
		if ( $part->get_parent_id() > 0 ) {
			$main = wc_get_order( $part->get_parent_id() );
			return $main instanceof \WC_Order ? $main : null;
		}
		return $part->get_meta( 'has_sub_order' ) ? null : $part;
	}

	/**
	 * Returns of a supplier part, on the supplier's order view.
	 *
	 * @param \WC_Order $part Supplier part (already checked to be theirs).
	 */
	public static function render_supplier( \WC_Order $part ): void {
		$main = self::main_of( $part );
		if ( ! $main instanceof \WC_Order ) {
			return;
		}
		$lines = self::lines( $main );
		$shown = array();
		foreach ( self::requests( $main ) as $request ) {
			if ( 'return' !== $request['type'] || ! $request['back'] || ! in_array( $request['status'], array( RequestRules::APPROVED, RequestRules::RECEIVED, RequestRules::REFUNDED ), true ) ) {
				continue;
			}
			$items = array();
			foreach ( $request['items'] as $item => $qty ) {
				if ( isset( $lines[ $item ] ) && $lines[ $item ]['part']->get_id() === $part->get_id() ) {
					$items[ $lines[ $item ]['part_item'] ] = $qty;
				}
			}
			if ( array() !== $items ) {
				$shown[] = array( $request, $items );
			}
		}
		if ( array() === $shown ) {
			return;
		}
		$labels = array(
			RequestRules::APPROVED => __( 'Coming back to you', 'supermall-core' ),
			RequestRules::RECEIVED => __( 'Received back', 'supermall-core' ),
			RequestRules::REFUNDED => __( 'Refunded to the customer', 'supermall-core' ),
		);
		echo '<div class="supermall-returns" id="supermall-returns"><h3>' . esc_html__( 'Returns', 'supermall-core' ) . '</h3>';
		foreach ( $shown as list( $request, $items ) ) {
			echo '<div class="supermall-returns__item"><p><strong>' . esc_html( self::describe( $part, $items ) ) . '</strong> · ' . esc_html( $labels[ $request['status'] ] ?? '' ) . '<br>';
			echo esc_html( self::reason_label( $request ) ) . ( '' !== $request['note'] ? ': ' . esc_html( $request['note'] ) : '' ) . '</p>';
			if ( array() !== $request['photos'] ) {
				echo '<p class="supermall-returns__photos">';
				foreach ( $request['photos'] as $n => $photo ) {
					printf(
						'<a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="%2$s" width="96" height="96" loading="lazy" style="object-fit:cover"></a> ',
						esc_url( ReturnPhotos::url( $main->get_id(), $photo ) ),
						/* translators: %d: photo number */
						esc_attr( sprintf( __( 'Customer photo %d', 'supermall-core' ), $n + 1 ) )
					);
				}
				echo '</p>';
			}
			if ( RequestRules::awaits_item( $request ) ) {
				echo '<form method="post">';
				wp_nonce_field( self::RECEIVED_NONCE . $part->get_id(), '_supermall_return_nonce', false );
				printf( '<input type="hidden" name="supermall_return_part" value="%1$d"><input type="hidden" name="supermall_return_received" value="%2$d">', (int) $part->get_id(), (int) $request['id'] );
				echo '<button type="submit" class="dokan-btn dokan-btn-default">' . esc_html__( 'Mark return received', 'supermall-core' ) . '</button>';
				echo '<span class="supermall-order__help"> ' . esc_html__( 'When the item reaches you. The store then refunds the customer and your amount is updated.', 'supermall-core' ) . '</span></form>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * After a refund on a customer order: close approved requests the refunds now cover.
	 *
	 * @param mixed $order_id  Order refunded.
	 * @param mixed $refund_id Refund.
	 */
	public static function on_refund( $order_id, $refund_id ): void {
		unset( $refund_id );
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order || $order->get_parent_id() > 0 ) {
			return;
		}
		$requests = self::requests( $order );
		if ( array() === $requests ) {
			return;
		}
		$lines    = self::lines( $order );
		$refunded = array();
		foreach ( $lines as $item => $line ) {
			$refunded[ $item ] = $line['refunded'];
		}
		$changed = false;
		foreach ( $requests as $i => $request ) {
			if ( ! in_array( $request['status'], array( RequestRules::APPROVED, RequestRules::RECEIVED ), true ) || ! RequestRules::is_refunded( $request['items'], $refunded, $request['before'] ) ) {
				continue;
			}
			$requests[ $i ]['status'] = RequestRules::REFUNDED;
			$changed                  = true;
			AuditLog::record( 'order', $order->get_id(), 'request_refunded', $request['status'], RequestRules::REFUNDED, $request['type'] . ' ' . $request['id'] );
			if ( 'cancel' !== $request['type'] ) {
				continue;
			}
			$by_part = array();
			foreach ( $request['items'] as $item => $qty ) {
				if ( isset( $lines[ $item ] ) ) {
					$by_part[ $lines[ $item ]['part']->get_id() ][ $lines[ $item ]['part_item'] ] = -$qty;
				}
			}
			foreach ( $by_part as $part_id => $change ) {
				$part = wc_get_order( $part_id );
				if ( $part instanceof \WC_Order ) {
					$part->update_meta_data( RequestRules::CANCELLED_META, RequestRules::part_cancelled( $part->get_meta( RequestRules::CANCELLED_META ), $change ) );
					$part->save();
				}
			}
		}
		if ( $changed ) {
			self::save( $order, $requests );
		}
	}

	/**
	 * Adds the request emails to WooCommerce's emails.
	 *
	 * @param mixed $emails Email key => object.
	 * @return mixed
	 */
	public static function email_classes( $emails ) {
		if ( is_array( $emails ) && class_exists( '\WC_Email' ) ) {
			$emails[ self::EMAIL_CUSTOMER ] = new RequestCustomerEmail();
			$emails[ self::EMAIL_ADMIN ]    = new RequestAdminEmail();
			$emails[ self::EMAIL_SUPPLIER ] = new RequestSupplierEmail();
		}
		return $emails;
	}

	/**
	 * Sends a customer or admin request email.
	 *
	 * @param string               $key     Email key.
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 * @param string               $event   received, approved, refused or new.
	 */
	private static function send( string $key, \WC_Order $order, array $request, string $event ): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$email = WC()->mailer()->get_emails()[ $key ] ?? null;
		if ( is_object( $email ) && method_exists( $email, 'trigger_request' ) ) {
			$email->trigger_request( $order, $request, $event );
		}
	}

	/**
	 * Sends the supplier email for a return coming back.
	 *
	 * @param \WC_Order            $part    Supplier part.
	 * @param array<int, int>      $items   Part line ID => quantity.
	 * @param array<string, mixed> $request Request.
	 */
	private static function send_supplier_return( \WC_Order $part, array $items, array $request ): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$email = WC()->mailer()->get_emails()[ self::EMAIL_SUPPLIER ] ?? null;
		if ( is_object( $email ) && method_exists( $email, 'trigger_return' ) ) {
			$email->trigger_return( $part, $items, $request );
		}
	}

	/**
	 * Sends the supplier email for cancelled items.
	 *
	 * @param \WC_Order       $part  Supplier part.
	 * @param array<int, int> $items Part line ID => quantity.
	 */
	private static function send_supplier( \WC_Order $part, array $items ): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$email = WC()->mailer()->get_emails()[ self::EMAIL_SUPPLIER ] ?? null;
		if ( is_object( $email ) && method_exists( $email, 'trigger_cancel' ) ) {
			$email->trigger_cancel( $part, $items );
		}
	}
}
