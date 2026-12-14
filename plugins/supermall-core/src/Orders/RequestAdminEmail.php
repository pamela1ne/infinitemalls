<?php
/**
 * Admin email: a customer asked to cancel items (Phase 7 step 4a).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

use Supermall\Admin\Fulfilment;

/**
 * The email.
 */
class RequestAdminEmail extends RequestEmail {

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id          = 'supermall_request_admin';
		$this->title       = __( 'New cancellation or return request', 'supermall-core' );
		$this->description = __( 'Sent to you when a customer asks to cancel or return items, and when a returned item is back.', 'supermall-core' );
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( '[{site_title}] {request_kind} on order #{order_number}', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( '{request_kind}', 'supermall-core' );
	}

	/**
	 * Settings: recipient field like WooCommerce's admin emails.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'supermall-core' ),
					'type'        => 'text',
					/* translators: %s: admin email */
					'description' => sprintf( __( 'Enter recipients (comma separated). Defaults to %s.', 'supermall-core' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}

	/**
	 * Sends the email for a new request.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 * @param string               $event   Must be "new".
	 */
	public function trigger_request( \WC_Order $order, array $request, string $event ): void {
		if ( ! in_array( $event, array( 'new', 'received' ), true ) ) {
			return;
		}
		$return                               = 'return' === ( $request['type'] ?? '' );
		$items                                = CancelRequests::describe( $order, (array) $request['items'] );
		$this->object                         = $order;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		if ( 'received' === $event ) {
			$this->placeholders['{request_kind}'] = __( 'Returned item received: refund it', 'supermall-core' );
			$this->paragraphs                     = array(
				/* translators: 1: order number, 2: items */
				sprintf( __( 'The returned item of order #%1$s is back: %2$s.', 'supermall-core' ), $order->get_order_number(), $items ),
				'cod' === $order->get_payment_method()
					? __( 'Cash on delivery: pay the refund by GCash, Maya or bank, then record it on the order with Refund (amounts only) and the reference.', 'supermall-core' )
					: __( 'Refund the items on the order with the payment method\'s refund button.', 'supermall-core' ),
			);
		} else {
			$this->placeholders['{request_kind}'] = $return ? __( 'New return request', 'supermall-core' ) : __( 'New cancellation request', 'supermall-core' );
			$count                                = count( (array) ( $request['photos'] ?? array() ) );
			$this->paragraphs                     = array(
				$return
					/* translators: 1: order number, 2: items */
					? sprintf( __( 'The customer of order #%1$s asked to return: %2$s.', 'supermall-core' ), $order->get_order_number(), $items )
					/* translators: 1: order number, 2: items */
					: sprintf( __( 'The customer of order #%1$s asked to cancel: %2$s.', 'supermall-core' ), $order->get_order_number(), $items ),
				/* translators: %s: reason */
				sprintf( __( 'Reason: %s', 'supermall-core' ), CancelRequests::reason_label( $request ) ) . ( '' !== (string) $request['note'] ? "\n" . (string) $request['note'] : '' ),
				$return
					/* translators: %d: number of photos */
					? sprintf( _n( '%d photo attached (open the request to see it).', '%d photos attached (open the request to see them).', $count, 'supermall-core' ), $count )
					: __( 'Approve it before the supplier sends the items, or tell the customer why not.', 'supermall-core' ),
			);
		}
		$this->link = array( Fulfilment::url( array( 'tab' => 'requests' ) ), __( 'Open Fulfilment → Requests', 'supermall-core' ) );
		$this->deliver();
	}
}
