<?php
/**
 * Customer email for cancellation (step 4a) and return (step 4b) requests: received, approved, not approved, and for
 * returns item received back. Names the customer's order and items only, never a supplier.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * The email.
 */
class RequestCustomerEmail extends RequestEmail {

	/**
	 * Event being sent: received, approved or refused.
	 *
	 * @var string
	 */
	public string $event = 'received';

	/**
	 * Request type being sent: cancel or return.
	 *
	 * @var string
	 */
	public string $type = 'cancel';

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'supermall_request_customer';
		$this->customer_email = true;
		$this->title          = __( 'Cancellation and return updates', 'supermall-core' );
		$this->description    = __( 'Sent to the customer when they ask to cancel or return items, when you approve or do not approve the request, and when a returned item is back.', 'supermall-core' );
		parent::__construct();
	}

	/**
	 * Default subject (per event).
	 */
	public function get_default_subject() {
		if ( 'return' === $this->type ) {
			$subjects = array(
				'received'      => __( 'We received your return request for order #{order_number}', 'supermall-core' ),
				'approved'      => __( 'Your return for order #{order_number} is approved', 'supermall-core' ),
				'refused'       => __( 'About your return request for order #{order_number}', 'supermall-core' ),
				'item_received' => __( 'We received your returned item for order #{order_number}', 'supermall-core' ),
			);
			return $subjects[ $this->event ] ?? $subjects['received'];
		}
		$subjects = array(
			'received' => __( 'We received your cancellation request for order #{order_number}', 'supermall-core' ),
			'approved' => __( 'Your cancellation for order #{order_number} is approved', 'supermall-core' ),
			'refused'  => __( 'About your cancellation request for order #{order_number}', 'supermall-core' ),
		);
		return $subjects[ $this->event ] ?? $subjects['received'];
	}

	/**
	 * Default heading (per event).
	 */
	public function get_default_heading() {
		if ( 'return' === $this->type ) {
			$headings = array(
				'received'      => __( 'We received your request', 'supermall-core' ),
				'approved'      => __( 'Your return is approved', 'supermall-core' ),
				'refused'       => __( 'About your return request', 'supermall-core' ),
				'item_received' => __( 'Your returned item is back with us', 'supermall-core' ),
			);
			return $headings[ $this->event ] ?? $headings['received'];
		}
		$headings = array(
			'received' => __( 'We received your request', 'supermall-core' ),
			'approved' => __( 'Your cancellation is approved', 'supermall-core' ),
			'refused'  => __( 'About your cancellation request', 'supermall-core' ),
		);
		return $headings[ $this->event ] ?? $headings['received'];
	}

	/**
	 * Sends the email for a request event.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 * @param string               $event   received (request), approved, refused, or for returns received_item.
	 */
	public function trigger_request( \WC_Order $order, array $request, string $event ): void {
		$type = 'return' === ( $request['type'] ?? '' ) ? 'return' : 'cancel';
		// The request's own "received" state (item back) is sent with the CancelRequests event "received" from
		// receive(); tell it apart from "we received your request" by the request's status.
		if ( 'received' === $event && 'return' === $type && RequestRules::RECEIVED === ( $request['status'] ?? '' ) ) {
			$event = 'item_received';
		}
		if ( ! in_array( $event, array( 'received', 'approved', 'refused', 'item_received' ), true ) ) {
			return;
		}
		$this->setup_locale();
		$this->type                           = $type;
		$this->event                          = $event;
		$this->object                         = $order;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$items                                = CancelRequests::describe( $order, (array) $request['items'] );
		$cod                                  = 'cod' === $order->get_payment_method();
		/* translators: %s: customer first name */
		$this->paragraphs = array( '' !== $order->get_billing_first_name() ? sprintf( __( 'Hi %s,', 'supermall-core' ), $order->get_billing_first_name() ) : __( 'Hi,', 'supermall-core' ) );
		if ( 'return' === $type ) {
			$this->return_paragraphs( $order, $request, $event, $items, $cod );
		} elseif ( 'received' === $event ) {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'We received your request to cancel these items from order #%1$s: %2$s.', 'supermall-core' ), $order->get_order_number(), $items );
			$this->paragraphs[] = __( 'We will check that they have not been sent yet and email you our answer, usually within one working day.', 'supermall-core' );
		} elseif ( 'approved' === $event ) {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'Your cancellation for order #%1$s is approved: %2$s. These items will not be sent.', 'supermall-core' ), $order->get_order_number(), $items );
			$this->paragraphs[] = $cod ? __( 'You will not pay for these items on delivery.', 'supermall-core' ) : __( 'We will refund these items to your payment method and email you when the refund is done.', 'supermall-core' );
		} else {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'We could not approve your request to cancel these items from order #%1$s: %2$s.', 'supermall-core' ), $order->get_order_number(), $items );
			/* translators: %s: store's answer */
			$this->paragraphs[] = sprintf( __( 'Our answer: %s', 'supermall-core' ), (string) $request['answer'] );
		}
		$this->link = array( $order->get_view_order_url(), __( 'View your order', 'supermall-core' ) );
		$this->deliver();
		$this->restore_locale();
	}

	/**
	 * Body of a return email.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 * @param string               $event   Event.
	 * @param string               $items   Items text.
	 * @param bool                 $cod     Paid cash on delivery.
	 */
	private function return_paragraphs( \WC_Order $order, array $request, string $event, string $items, bool $cod ): void {
		$refund = $cod
			? __( 'As you paid cash on delivery, we will contact you for the GCash, Maya or bank account to send the refund to.', 'supermall-core' )
			: __( 'We will refund it to your payment method and email you when the refund is done.', 'supermall-core' );
		if ( 'received' === $event ) {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'We received your request to return these items from order #%1$s: %2$s.', 'supermall-core' ), $order->get_order_number(), $items );
			$this->paragraphs[] = __( 'Please keep the item and its packaging. We will check your request and email you our answer, usually within one working day.', 'supermall-core' );
		} elseif ( 'approved' === $event ) {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'Your return for order #%1$s is approved: %2$s.', 'supermall-core' ), $order->get_order_number(), $items );
			$this->paragraphs[] = ! empty( $request['back'] )
				? __( 'We will contact you within one working day to arrange the collection or drop-off, at no cost to you. Please pack the item with everything that came with it. We refund it once it is back with us.', 'supermall-core' )
				: __( 'You do not need to send anything back.', 'supermall-core' ) . ' ' . $refund;
			if ( ! empty( $request['back'] ) && $cod ) {
				$this->paragraphs[] = $refund;
			}
		} elseif ( 'item_received' === $event ) {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'Your returned item from order #%1$s is back with us: %2$s.', 'supermall-core' ), $order->get_order_number(), $items );
			$this->paragraphs[] = $refund;
		} else {
			/* translators: 1: order number, 2: items */
			$this->paragraphs[] = sprintf( __( 'We could not approve your request to return these items from order #%1$s: %2$s.', 'supermall-core' ), $order->get_order_number(), $items );
			/* translators: %s: store's answer */
			$this->paragraphs[] = sprintf( __( 'Our answer: %s', 'supermall-core' ), (string) $request['answer'] );
		}
		if ( 'approved' === $event && '' !== (string) $request['answer'] ) {
			/* translators: %s: store's note */
			$this->paragraphs[] = sprintf( __( 'Note from us: %s', 'supermall-core' ), (string) $request['answer'] );
		}
	}
}
