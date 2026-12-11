<?php
/**
 * Supplier order email (plain text). See templates/emails/supplier-order.php.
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

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
echo esc_html(
	$supermall_completed
		/* translators: %s: order number */
		? sprintf( __( 'Order #%s is marked delivered (completed).', 'supermall-core' ), $order->get_order_number() )
		/* translators: %s: order number */
		: sprintf( __( 'You have a new order to prepare: #%s.', 'supermall-core' ), $order->get_order_number() )
) . "\n\n";
echo esc_html( SupplierOrders::plain_summary( $order ) ) . "\n";
echo esc_url_raw( add_query_arg( 'order_id', $order->get_id(), dokan_get_navigation_url( 'orders' ) ) ) . "\n";
