<?php
/**
 * Customer email "A delivery update on your order" (plain text). See templates/emails/customer-parcel-problem.php.
 *
 * @package Supermall
 */

defined( 'ABSPATH' ) || exit;

use Supermall\Admin\Fulfilment;
use Supermall\Orders\CustomerTracking;

/**
 * Variables provided by ParcelProblemEmail.
 *
 * @var WC_Order             $order
 * @var array<string, mixed> $parcel
 * @var string               $problem
 * @var string               $email_heading
 * @var string               $additional_content
 * @var WC_Email             $email
 */

$supermall_labels = Fulfilment::problem_labels();

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
/* translators: 1: parcel number, 2: order number, 3: problem */
echo esc_html( sprintf( __( 'Parcel %1$d of your order #%2$s: %3$s.', 'supermall-core' ), $parcel['number'], $order->get_order_number(), $supermall_labels[ $problem ] ?? '' ) ) . "\n\n";
echo esc_html( CustomerTracking::problem_text( $problem ) ) . "\n\n";
echo esc_html__( 'Courier', 'supermall-core' ) . ': ' . esc_html( $parcel['courier'] ) . "\n";
echo esc_html__( 'Tracking number', 'supermall-core' ) . ': ' . esc_html( $parcel['tracking'] ) . "\n\n";
if ( '' !== trim( (string) $additional_content ) ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
