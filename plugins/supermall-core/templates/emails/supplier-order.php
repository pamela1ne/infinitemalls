<?php
/**
 * Supplier order email (HTML): replaces Dokan's "Vendor New Order" and "Vendor Completed Order" templates
 * (Phase 6 step 4). Shows items, quantities, the supplier's cost amounts and the delivery contact (name, mobile,
 * address); never retail prices, totals, payment details or the customer's email.
 *
 * Variables from WooCommerce: $order, $email_heading, $email.
 *
 * @package Supermall
 */

defined( 'ABSPATH' ) || exit;

use Supermall\Suppliers\SupplierOrders;

/**
 * Variables provided by WooCommerce.
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var WC_Email $email
 */

$supermall_completed = isset( $email->id ) && 'dokan_vendor_completed_order' === $email->id;
$supermall_url       = add_query_arg( 'order_id', $order->get_id(), dokan_get_navigation_url( 'orders' ) );
$supermall_contact   = SupplierOrders::contact( $order );

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
echo esc_html(
	$supermall_completed
		/* translators: %s: order number */
		? sprintf( __( 'Order #%s is marked delivered (completed).', 'supermall-core' ), $order->get_order_number() )
		/* translators: %s: order number */
		: sprintf( __( 'You have a new order to prepare: #%s.', 'supermall-core' ), $order->get_order_number() )
);
?>
</p>
<?php echo SupplierOrders::items_table( $order, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside items_table. ?>
<h3><?php esc_html_e( 'Deliver to', 'supermall-core' ); ?></h3>
<p>
	<strong><?php echo esc_html( $supermall_contact['name'] ); ?></strong><br>
	<?php echo esc_html( $supermall_contact['phone'] ); ?><br>
	<?php echo nl2br( esc_html( $supermall_contact['address'] ) ); ?>
</p>
<?php if ( '' !== trim( $order->get_customer_note() ) ) : ?>
	<h3><?php esc_html_e( 'Delivery note from the customer', 'supermall-core' ); ?></h3>
	<p><?php echo nl2br( esc_html( $order->get_customer_note() ) ); ?></p>
<?php endif; ?>
<p><a href="<?php echo esc_url( $supermall_url ); ?>"><?php esc_html_e( 'Open the order in your dashboard', 'supermall-core' ); ?></a></p>
<?php
do_action( 'woocommerce_email_footer', $email );
