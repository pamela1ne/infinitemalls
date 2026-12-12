<?php
/**
 * Customer email "A delivery update on your order" (Phase 7 step 3): sent when the admin marks a parcel "failed
 * delivery attempt" or "returned to sender" on WooCommerce → Fulfilment. Plain words, what happens next, the parcel's
 * courier and tracking number; never a supplier. Listed in WooCommerce → Settings → Emails.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * The email.
 */
class ParcelProblemEmail extends ParcelShippedEmail {

	/**
	 * ID, title and templates.
	 */
	protected function setup(): void {
		$this->id             = 'supermall_parcel_problem';
		$this->title          = __( 'Delivery problem', 'supermall-core' );
		$this->description    = __( 'Sent to the customer when you mark a parcel "Failed delivery attempt" or "Returned to sender" on WooCommerce → Fulfilment.', 'supermall-core' );
		$this->template_html  = 'emails/customer-parcel-problem.php';
		$this->template_plain = 'emails/plain/customer-parcel-problem.php';
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( 'A delivery update on your {site_title} order #{order_number}', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'A delivery update on your order', 'supermall-core' );
	}

	/**
	 * Default closing text.
	 */
	public function get_default_additional_content() {
		return __( 'We are sorry for the trouble.', 'supermall-core' );
	}
}
