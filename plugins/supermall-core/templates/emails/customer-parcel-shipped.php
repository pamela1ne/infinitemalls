<?php
/**
 * Customer email "Your parcel is on its way" (HTML), Phase 7 step 2. Names the customer's order, the parcel's
 * courier and tracking number, and whether more parcels follow. Never a supplier or sub-order.
 *
 * Variables: $order (customer's main order), $parcel, $more, $total, $email_heading, $additional_content, $email.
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
/* translators: %s: order number */
echo esc_html( sprintf( __( 'A parcel from your order #%s has been sent.', 'supermall-core' ), $order->get_order_number() ) );
?>
</p>
<table cellspacing="0" cellpadding="6" border="1" style="width:100%;border-collapse:collapse;margin-bottom:16px;">
	<tr><th scope="row" style="text-align:left;"><?php esc_html_e( 'Parcel', 'supermall-core' ); ?></th>
		<td>
		<?php
		echo esc_html(
			$more
				/* translators: %d: parcel number */
				? sprintf( __( 'Parcel %d', 'supermall-core' ), $parcel['number'] )
				/* translators: 1: parcel number, 2: number of parcels */
				: sprintf( __( 'Parcel %1$d of %2$d', 'supermall-core' ), $parcel['number'], $total )
		);
		?>
		</td></tr>
	<tr><th scope="row" style="text-align:left;"><?php esc_html_e( 'Courier', 'supermall-core' ); ?></th><td><?php echo esc_html( $parcel['courier'] ); ?></td></tr>
	<tr><th scope="row" style="text-align:left;"><?php esc_html_e( 'Tracking number', 'supermall-core' ); ?></th>
		<td>
		<?php if ( '' !== $parcel['url'] ) : ?>
			<a href="<?php echo esc_url( $parcel['url'] ); ?>"><?php echo esc_html( $parcel['tracking'] ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $parcel['tracking'] ); ?>
		<?php endif; ?>
		</td></tr>
</table>
<p>
<?php
echo esc_html(
	$more
		? __( 'Your order comes in more than one parcel. We will email you as each one is sent.', 'supermall-core' )
		: __( 'This is the last parcel of your order.', 'supermall-core' )
);
?>
</p>
<p><?php esc_html_e( 'Use the tracking number on the courier\'s website or app to follow your parcel. You can also see all parcels on your order page.', 'supermall-core' ); ?></p>
<?php
if ( '' !== trim( (string) $additional_content ) ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
