<?php
/**
 * Supplier email: items of their order were cancelled, do not send them (Phase 7 step 4a). Names the supplier's
 * order (part) number and items only.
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
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id          = 'supermall_request_supplier';
		$this->title       = __( 'Items cancelled (supplier)', 'supermall-core' );
		$this->description = __( 'Sent to the supplier when you approve a cancellation of their items: they must not send them.', 'supermall-core' );
		parent::__construct();
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( 'Order #{order_number}: items cancelled, do not send them', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'Items cancelled: do not send', 'supermall-core' );
	}

	/**
	 * Sends the email for cancelled items.
	 *
	 * @param \WC_Order       $part  Supplier part.
	 * @param array<int, int> $items Part line ID => quantity.
	 */
	public function trigger_cancel( \WC_Order $part, array $items ): void {
		$seller = function_exists( 'dokan_get_seller_id_by_order' ) ? (int) dokan_get_seller_id_by_order( $part->get_id() ) : 0;
		$user   = $seller > 0 ? get_userdata( $seller ) : false;
		if ( ! $user instanceof \WP_User || user_can( $user, 'manage_woocommerce' ) ) {
			return;
		}
		$this->object                         = $part;
		$this->recipient                      = $user->user_email;
		$this->placeholders['{order_number}'] = $part->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $part->get_date_created() );
		$this->paragraphs                     = array(
			/* translators: 1: order number, 2: items */
			sprintf( __( 'The customer cancelled these items of order #%1$s: %2$s.', 'supermall-core' ), $part->get_order_number(), CancelRequests::describe( $part, $items ) ),
			__( 'Do not send them. Your order page and packing slip now show only what is left to send, and your amount is updated.', 'supermall-core' ),
		);
		$this->link                           = function_exists( 'dokan_get_navigation_url' ) ? array( add_query_arg( 'order_id', $part->get_id(), dokan_get_navigation_url( 'orders' ) ), __( 'Open the order in your dashboard', 'supermall-core' ) ) : null;
		$this->deliver();
	}
}
