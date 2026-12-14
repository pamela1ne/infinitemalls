<?php
/**
 * Customer email for cancellation requests: received, approved, not approved (Phase 7 step 4a). Names the customer's
 * order and items only, never a supplier.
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
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'supermall_request_customer';
		$this->customer_email = true;
		$this->title          = __( 'Cancellation request updates', 'supermall-core' );
		$this->description    = __( 'Sent to the customer when they ask to cancel items, and when you approve or do not approve the request.', 'supermall-core' );
		parent::__construct();
	}

	/**
	 * Default subject (per event).
	 */
	public function get_default_subject() {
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
	 * @param string               $event   received, approved or refused.
	 */
	public function trigger_request( \WC_Order $order, array $request, string $event ): void {
		if ( ! in_array( $event, array( 'received', 'approved', 'refused' ), true ) ) {
			return;
		}
		$this->setup_locale();
		$this->event                          = $event;
		$this->object                         = $order;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$items                                = CancelRequests::describe( $order, (array) $request['items'] );
		$cod                                  = 'cod' === $order->get_payment_method();
		/* translators: %s: customer first name */
		$this->paragraphs = array( '' !== $order->get_billing_first_name() ? sprintf( __( 'Hi %s,', 'supermall-core' ), $order->get_billing_first_name() ) : __( 'Hi,', 'supermall-core' ) );
		if ( 'received' === $event ) {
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
}
