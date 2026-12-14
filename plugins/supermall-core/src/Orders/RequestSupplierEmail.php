<?php
/**
 * Supplier email: items of their order were cancelled, do not send them (Phase 7 step 4a); a return is coming back to
 * them (step 4b). Names the supplier's order (part) number and items only; never the customer's email or photos.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * The email.
 */
class RequestSupplierEmail extends RequestEmail {

	/**
	 * Event being sent: cancel or return.
	 *
	 * @var string
	 */
	public string $event = 'cancel';

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id          = 'supermall_request_supplier';
		$this->title       = __( 'Items cancelled or returned (supplier)', 'supermall-core' );
		$this->description = __( 'Sent to the supplier when you approve a cancellation of their items (do not send them) or a return that comes back to them.', 'supermall-core' );
		parent::__construct();
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return 'return' === $this->event
			? __( 'Order #{order_number}: a return is coming back to you', 'supermall-core' )
			: __( 'Order #{order_number}: items cancelled, do not send them', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return 'return' === $this->event ? __( 'A return is coming back', 'supermall-core' ) : __( 'Items cancelled: do not send', 'supermall-core' );
	}

	/**
	 * Recipient: the part's supplier (never an admin acting as supplier). Returns false when there is none.
	 *
	 * @param \WC_Order $part Supplier part.
	 */
	private function prepare( \WC_Order $part ): bool {
		$seller = function_exists( 'dokan_get_seller_id_by_order' ) ? (int) dokan_get_seller_id_by_order( $part->get_id() ) : 0;
		$user   = $seller > 0 ? get_userdata( $seller ) : false;
		if ( ! $user instanceof \WP_User || user_can( $user, 'manage_woocommerce' ) ) {
			return false;
		}
		$this->object                         = $part;
		$this->recipient                      = $user->user_email;
		$this->placeholders['{order_number}'] = $part->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $part->get_date_created() );
		$this->link                           = function_exists( 'dokan_get_navigation_url' ) ? array( add_query_arg( 'order_id', $part->get_id(), dokan_get_navigation_url( 'orders' ) ), __( 'Open the order in your dashboard', 'supermall-core' ) ) : null;
		return true;
	}

	/**
	 * Sends the email for a return coming back.
	 *
	 * @param \WC_Order            $part    Supplier part.
	 * @param array<int, int>      $items   Part line ID => quantity.
	 * @param array<string, mixed> $request Request.
	 */
	public function trigger_return( \WC_Order $part, array $items, array $request ): void {
		$this->event = 'return';
		if ( ! $this->prepare( $part ) ) {
			return;
		}
		$this->paragraphs = array(
			/* translators: 1: order number, 2: items */
			sprintf( __( 'A return of order #%1$s is coming back to you: %2$s.', 'supermall-core' ), $part->get_order_number(), CancelRequests::describe( $part, $items ) ),
			/* translators: %s: reason */
			sprintf( __( 'Reason given by the customer: %s.', 'supermall-core' ), CancelRequests::reason_label( $request ) ),
			__( 'The store arranges the collection. When the item reaches you, open the order in your dashboard and press "Mark return received". The store then refunds the customer and your amount is updated.', 'supermall-core' ),
		);
		$this->deliver();
	}

	/**
	 * Sends the email for cancelled items.
	 *
	 * @param \WC_Order       $part  Supplier part.
	 * @param array<int, int> $items Part line ID => quantity.
	 */
	public function trigger_cancel( \WC_Order $part, array $items ): void {
		$this->event = 'cancel';
		if ( ! $this->prepare( $part ) ) {
			return;
		}
		$this->paragraphs = array(
			/* translators: 1: order number, 2: items */
			sprintf( __( 'The customer cancelled these items of order #%1$s: %2$s.', 'supermall-core' ), $part->get_order_number(), CancelRequests::describe( $part, $items ) ),
			__( 'Do not send them. Your order page and packing slip now show only what is left to send, and your amount is updated.', 'supermall-core' ),
		);
		$this->deliver();
	}
}
