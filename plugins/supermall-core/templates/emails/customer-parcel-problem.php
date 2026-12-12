<?php
/**
 * Customer email "A delivery update on your order" (HTML), Phase 7 step 3. Never names a supplier or sub-order.
 *
 * Variables: $order (customer's main order), $parcel, $problem, $email_heading, $additional_content, $email.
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

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
if ( '' !== $order->get_billing_first_name() ) {
	/* translators: %s: customer first name */
	printf( esc_html__( 'Hi %s,', 'supermall-core' ), esc_html( $order->get_billing_first_name() ) );
} else {
	esc_html_e( 'Hi,', 'supermall-core' );
}
?>
</p>
<p>
<?php
/* translators: 1: parcel number, 2: order number, 3: problem */
echo esc_html( sprintf( __( 'Parcel %1$d of your order #%2$s: %3$s.', 'supermall-core' ), $parcel['number'], $order->get_order_number(), $supermall_labels[ $problem ] ?? '' ) );
?>
</p>
<p><?php echo esc_html( CustomerTracking::problem_text( $problem ) ); ?></p>
<table cellspacing="0" cellpadding="6" border="1" style="width:100%;border-collapse:collapse;margin-bottom:16px;">
	<tr><th scope="row" style="text-align:left;"><?php esc_html_e( 'Courier', 'supermall-core' ); ?></th><td><?php echo esc_html( $parcel['courier'] ); ?></td></tr>
	<tr><th scope="row" style="text-align:left;"><?php esc_html_e( 'Tracking number', 'supermall-core' ); ?></th><td><?php echo esc_html( $parcel['tracking'] ); ?></td></tr>
</table>
<?php
if ( '' !== trim( (string) $additional_content ) ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
