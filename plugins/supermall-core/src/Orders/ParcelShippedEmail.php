<?php
/**
 * Customer email "A parcel from your order is on its way" (Phase 7 step 2). Listed in WooCommerce → Settings →
 * Emails, where it can be switched off or reworded. Sent to the customer's (main) order email when a supplier sends a
 * parcel; shows the customer's order number, the parcel's courier and tracking number, and whether more parcels
 * follow. Never a supplier or sub-order.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

// phpcs:disable WordPress.NamingConventions.ValidVariableName -- WC_Email property names.

/**
 * The email.
 */
class ParcelShippedEmail extends \WC_Email {

	/**
	 * The parcel being announced (customer numbering), or null.
	 *
	 * @var array<string, mixed>|null
	 */
	public ?array $parcel = null;

	/**
	 * Whether more parcels may follow.
	 *
	 * @var bool
	 */
	public bool $more = false;

	/**
	 * Number of parcels sent so far.
	 *
	 * @var int
	 */
	public int $total = 0;

	/**
	 * Delivery problem being announced (ParcelProblemEmail), '' for a sent parcel.
	 *
	 * @var string
	 */
	public string $problem = '';

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->customer_email = true;
		$this->template_base  = dirname( SUPERMALL_CORE_FILE ) . '/templates/';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
		);
		$this->setup();
		parent::__construct();
	}

	/**
	 * ID, title and templates (before WooCommerce loads the settings).
	 */
	protected function setup(): void {
		$this->id             = 'supermall_parcel_shipped';
		$this->title          = __( 'Parcel on its way', 'supermall-core' );
		$this->description    = __( 'Sent to the customer each time a parcel of their order is sent, with the courier and tracking number.', 'supermall-core' );
		$this->template_html  = 'emails/customer-parcel-shipped.php';
		$this->template_plain = 'emails/plain/customer-parcel-shipped.php';
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( 'A parcel from your {site_title} order #{order_number} is on its way', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'Your parcel is on its way', 'supermall-core' );
	}

	/**
	 * Sends the email for a new parcel on a supplier part.
	 *
	 * @param int    $part_id  Supplier part (sub-order) or unsplit order ID.
	 * @param string $tracking Tracking number of the parcel.
	 * @param string $problem  Delivery problem (ParcelProblemEmail only).
	 */
	public function trigger( int $part_id, string $tracking, string $problem = '' ): void {
		$this->problem = $problem;
		$this->setup_locale();
		$part  = wc_get_order( $part_id );
		$order = $part instanceof \WC_Order && $part->get_parent_id() > 0 ? wc_get_order( $part->get_parent_id() ) : $part;
		if ( $order instanceof \WC_Order && ! $order instanceof \WC_Order_Refund ) {
			$parts        = CustomerTracking::parts( $order );
			$parcels      = TrackingRules::parcels( $parts );
			$this->parcel = null;
			foreach ( $parcels as $parcel ) {
				if ( $parcel['tracking'] === $tracking ) {
					$this->parcel = $parcel;
				}
			}
			$this->more                           = TrackingRules::more_to_follow( $parts );
			$this->total                          = count( $parcels );
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
			$this->placeholders['{order_number}'] = $order->get_order_number();
			if ( null !== $this->parcel && $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		}
		$this->restore_locale();
	}

	/**
	 * HTML content.
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain-text content.
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain Plain text.
	 * @return array<string, mixed>
	 */
	private function template_args( bool $plain ): array {
		return array(
			'order'              => $this->object,
			'parcel'             => $this->parcel,
			'problem'            => $this->problem,
			'more'               => $this->more,
			'total'              => $this->total,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * Default closing text.
	 */
	public function get_default_additional_content() {
		return __( 'Thank you for shopping with us.', 'supermall-core' );
	}
}
