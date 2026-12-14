<?php
/**
 * Customer cancellation requests (Phase 7 step 4a; rules in RequestRules).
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
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle_customer' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render_customer' ), 6 );
		add_action( 'admin_post_supermall_request_decision', array( self::class, 'handle_decision' ) );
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
	 * State labels for the customer.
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
	 * Problem messages for the customer form.
	 *
	 * @return array<string, string>
	 */
	public static function problems(): array {
		return array(
			'open'        => __( 'You already have a cancellation request waiting for this order.', 'supermall-core' ),
			'quantity'    => __( 'Please choose how many of each item to cancel (only items not yet sent can be cancelled).', 'supermall-core' ),
			'none'        => __( 'Please choose at least one item to cancel.', 'supermall-core' ),
			'reason'      => __( 'Please choose a reason.', 'supermall-core' ),
			/* translators: %d: maximum characters */
			'note'        => sprintf( __( 'Please keep your note under %d characters.', 'supermall-core' ), RequestRules::NOTE_MAX ),
			'note_needed' => __( 'Please tell us the reason in the note.', 'supermall-core' ),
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
	 * @return array<int, array{name: string, qty: int, refunded: int, part: \WC_Order, part_item: int, part_status: string, part_parcels: int}>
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
	 * Saves requests and the queue flag.
	 *
	 * @param \WC_Order                  $order    Customer order.
	 * @param list<array<string, mixed>> $requests Requests.
	 */
	private static function save( \WC_Order $order, array $requests ): void {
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
		// phpcs:enable
		$requests = self::requests( $order );
		$open     = false;
		foreach ( $requests as $request ) {
			$open = $open || RequestRules::REQUESTED === $request['status'];
		}
		$result = RequestRules::check( $chosen, self::cancellable( $order, $requests ), $reason, $note, $open );
		if ( ! $result['ok'] ) {
			self::back( $order, array( 'supermall_request_error' => $result['problem'] ) );
		}
		$request    = array(
			'id'         => RequestRules::next_id( $requests ),
			'type'       => 'cancel',
			'items'      => $result['items'],
			'reason'     => $reason,
			'note'       => $note,
			'status'     => RequestRules::REQUESTED,
			'created_at' => time(),
			'by'         => get_current_user_id(),
		);
		$requests[] = $request;
		self::save( $order, $requests );
		/* translators: 1: request number, 2: items */
		$order->add_order_note( sprintf( __( 'Customer asked to cancel (request %1$d): %2$s.', 'supermall-core' ), $request['id'], self::describe( $order, $request['items'] ) ) );
		AuditLog::record( 'order', $order_id, 'request_made', '', 'cancel', 'request ' . $request['id'] );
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
	 * Customer's requests section and form (My Account → order only).
	 *
	 * @param mixed $order Order shown.
	 */
	public static function render_customer( $order ): void {
		if ( ! $order instanceof \WC_Order || $order->get_parent_id() > 0 || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'view-order' ) || ! is_user_logged_in() || (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		$requests    = self::requests( $order );
		$cancellable = self::cancellable( $order, $requests );
		$waiting     = RequestRules::has_waiting( $requests );
		if ( array() === $requests && array() === $cancellable ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display flags only; keys are whitelisted.
		$error = isset( $_GET['supermall_request_error'] ) ? sanitize_key( wp_unslash( $_GET['supermall_request_error'] ) ) : '';
		$sent  = isset( $_GET['supermall_request'] ) && 'sent' === sanitize_key( wp_unslash( $_GET['supermall_request'] ) );
		// phpcs:enable
		$problems = self::problems();
		$states   = self::states();
		echo '<section class="supermall-requests" id="supermall-requests" aria-labelledby="supermall-requests-title">';
		echo '<h2 id="supermall-requests-title" class="woocommerce-column__title">' . esc_html__( 'Cancel items', 'supermall-core' ) . '</h2>';
		if ( $sent ) {
			echo '<p class="woocommerce-message" role="status">' . esc_html__( 'Thank you. We received your request and will email you our answer.', 'supermall-core' ) . '</p>';
		}
		if ( isset( $problems[ $error ] ) ) {
			echo '<p class="woocommerce-error" role="alert">' . esc_html( $problems[ $error ] ) . '</p>';
		}
		foreach ( $requests as $request ) {
			echo '<div class="supermall-requests__item">';
			/* translators: %d: request number */
			echo '<p><strong>' . esc_html( sprintf( __( 'Request %d', 'supermall-core' ), $request['id'] ) ) . ':</strong> ' . esc_html( self::describe( $order, $request['items'] ) ) . '<br>';
			echo '<span class="supermall-requests__state supermall-requests__state--' . esc_attr( $request['status'] ) . '">' . esc_html( $states[ $request['status'] ] ?? '' ) . '</span>';
			if ( '' !== $request['answer'] ) {
				echo '<br>' . esc_html__( 'Our answer:', 'supermall-core' ) . ' ' . esc_html( $request['answer'] );
			}
			echo '</p></div>';
		}
		if ( array() !== $cancellable && ! $waiting ) {
			self::form( $order, $cancellable );
		} elseif ( array() === $cancellable && array() === $requests ) {
			echo '<p>' . esc_html__( 'Items already sent cannot be cancelled.', 'supermall-core' ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * The request form.
	 *
	 * @param \WC_Order       $order       Customer order.
	 * @param array<int, int> $cancellable Line ID => quantity that can be cancelled.
	 */
	private static function form( \WC_Order $order, array $cancellable ): void {
		echo '<details class="supermall-requests__form"><summary>' . esc_html__( 'Cancel items not yet sent', 'supermall-core' ) . '</summary>';
		echo '<form method="post">';
		wp_nonce_field( self::NONCE . $order->get_id(), '_supermall_request_nonce', false );
		printf( '<input type="hidden" name="supermall_request_order" value="%d">', (int) $order->get_id() );
		echo '<p>' . esc_html__( 'Choose how many of each item to cancel. Items that are already on their way cannot be cancelled here.', 'supermall-core' ) . '</p>';
		foreach ( $cancellable as $item_id => $max ) {
			$item = $order->get_item( $item_id );
			$id   = 'supermall-cancel-' . $item_id;
			printf( '<p><label for="%1$s">%2$s</label> <select id="%1$s" name="cancel_qty[%3$d]">', esc_attr( $id ), esc_html( $item ? $item->get_name() : '' ), (int) $item_id );
			for ( $n = 0; $n <= $max; $n++ ) {
				printf( '<option value="%1$d">%1$d</option>', (int) $n );
			}
			echo '</select></p>';
		}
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
		// phpcs:enable
		check_admin_referer( self::DECIDE_NONCE . $order_id );
		$done = self::decide( $order_id, $request_id, $decision, $answer );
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
	 */
	public static function decide( int $order_id, int $request_id, string $decision, string $answer ): string {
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
			$order->add_order_note( sprintf( __( 'Cancellation request %1$d not approved: %2$s', 'supermall-core' ), $request_id, $answer ) );
			AuditLog::record( 'order', $order_id, 'request_refused', RequestRules::REQUESTED, RequestRules::REFUSED, 'request ' . $request_id );
			self::send( self::EMAIL_CUSTOMER, $order, $requests[ $index ], 'refused' );
			return 'refused';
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
			if ( RequestRules::APPROVED !== $request['status'] || ! RequestRules::is_refunded( $request['items'], $refunded, $request['before'] ) ) {
				continue;
			}
			$requests[ $i ]['status'] = RequestRules::REFUNDED;
			$changed                  = true;
			$by_part                  = array();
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
			AuditLog::record( 'order', $order->get_id(), 'request_refunded', RequestRules::APPROVED, RequestRules::REFUNDED, 'request ' . $request['id'] );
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
