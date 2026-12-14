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
		$this->title       = __( 'New cancellation request', 'supermall-core' );
		$this->description = __( 'Sent to you when a customer asks to cancel items.', 'supermall-core' );
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Cancellation request on order #{order_number}', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'New cancellation request', 'supermall-core' );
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
		if ( 'new' !== $event ) {
			return;
		}
		$this->object                         = $order;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$reasons                              = CancelRequests::reasons();
		$this->paragraphs                     = array(
			/* translators: 1: order number, 2: items */
			sprintf( __( 'The customer of order #%1$s asked to cancel: %2$s.', 'supermall-core' ), $order->get_order_number(), CancelRequests::describe( $order, (array) $request['items'] ) ),
			/* translators: %s: reason */
			sprintf( __( 'Reason: %s', 'supermall-core' ), $reasons[ $request['reason'] ] ?? '' ) . ( '' !== (string) $request['note'] ? "\n" . (string) $request['note'] : '' ),
			__( 'Approve it before the supplier sends the items, or tell the customer why not.', 'supermall-core' ),
		);
		$this->link                           = array( Fulfilment::url( array( 'tab' => 'requests' ) ), __( 'Open Fulfilment → Requests', 'supermall-core' ) );
		$this->deliver();
	}
}
