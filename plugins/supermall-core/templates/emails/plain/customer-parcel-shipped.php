<?php
/**
 * Customer email "Your parcel is on its way" (plain text). See templates/emails/customer-parcel-shipped.php.
 *
 * @package Supermall
 */

defined( 'ABSPATH' ) || exit;

/**
 * Variables provided by ParcelShippedEmail.
 *
 * @var WC_Order             $order
 * @var array<string, mixed> $parcel
 * @var bool                 $more
 * @var int                  $total
 * @var string               $email_heading
 * @var string               $additional_content
 * @var WC_Email             $email
 */

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
/* translators: %s: order number */
echo esc_html( sprintf( __( 'A parcel from your order #%s has been sent.', 'supermall-core' ), $order->get_order_number() ) ) . "\n\n";
echo esc_html(
	$more
		/* translators: %d: parcel number */
		? sprintf( __( 'Parcel %d', 'supermall-core' ), $parcel['number'] )
		/* translators: 1: parcel number, 2: number of parcels */
		: sprintf( __( 'Parcel %1$d of %2$d', 'supermall-core' ), $parcel['number'], $total )
) . "\n";
echo esc_html__( 'Courier', 'supermall-core' ) . ': ' . esc_html( $parcel['courier'] ) . "\n";
echo esc_html__( 'Tracking number', 'supermall-core' ) . ': ' . esc_html( $parcel['tracking'] ) . "\n";
if ( '' !== $parcel['url'] ) {
	echo esc_url_raw( $parcel['url'] ) . "\n";
}
echo "\n" . esc_html(
	$more
		? __( 'Your order comes in more than one parcel. We will email you as each one is sent.', 'supermall-core' )
		: __( 'This is the last parcel of your order.', 'supermall-core' )
) . "\n\n";
if ( '' !== trim( (string) $additional_content ) ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
