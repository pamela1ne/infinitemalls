<?php
/**
 * Customer emails: one order, one set of emails.
 *
 * Dokan Lite 5.3.8 splits a multi-supplier order into one sub-order per supplier. WooCommerce sends its
 * customer emails for every order, so when a supplier's sub-order changes status the customer gets an
 * email about an order number they never saw, listing one supplier's items and a partial total.
 * Dokan then skips the main order's "completed" email, because it assumes the customer already had the
 * sub-order emails (Order\Hooks::maybe_mark_parent_order_completed() flags it;
 * Order\EmailHooks::skip_synced_status_email() drops it at priority 10).
 *
 * This store shows customers one order only, so the customer emails go the other way round: never for a
 * sub-order, always (if the email is switched on) for the main order. Supplier and admin emails are not
 * touched.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Email;

/**
 * Turns off customer emails for Dokan sub-orders and restores the main order's completed email.
 */
final class CustomerEmails {

	/**
	 * The customer email Dokan Lite 5.3.8 skips on a main order (only "completed" is flagged there).
	 */
	private const MAIN_ORDER_EMAILS = array( 'customer_completed_order' );

	/**
	 * Main orders whose completed email WooCommerce sent (or was allowed to send) in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $completed_sent = array();

	/**
	 * Hooks into WooCommerce once its emails are loaded.
	 */
	public function register(): void {
		add_action( 'woocommerce_email', array( self::class, 'add_filters' ) );
		// After WooCommerce's own sender (priority 10).
		add_action( 'woocommerce_order_status_completed', array( self::class, 'ensure_completed_email' ), 50, 2 );
	}

	/**
	 * Sends the main order's completed email when Dokan's duplicate guard unhooked WooCommerce's sender.
	 *
	 * Dokan Lite 5.3.8 (Order\EmailHooks::prevent_sending_multiple_email()) removes the completed-email
	 * trigger after the first "completed" notification in a request. When the last sub-order completes,
	 * Dokan completes the main order in the same request, so the main order's email never runs. Not used
	 * when WooCommerce defers emails to the background: the trigger is not removed in that mode.
	 *
	 * @param mixed $order_id Order ID.
	 * @param mixed $order    Order object (WooCommerce passes it since 3.x).
	 */
	public static function ensure_completed_email( $order_id, $order = null ): void {
		$order_id = (int) $order_id;
		if ( isset( self::$completed_sent[ $order_id ] ) || ! function_exists( 'WC' ) ) {
			return;
		}
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order || 0 !== $order->get_parent_id() || ! $order->get_meta( 'has_sub_order' ) ) {
			return;
		}
		if ( false !== has_action( 'woocommerce_order_status_completed', array( 'WC_Emails', 'queue_transactional_email' ) ) ) {
			return;
		}
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['WC_Email_Customer_Completed_Order'] ) ) {
			self::$completed_sent[ $order_id ] = true;
			$emails['WC_Email_Customer_Completed_Order']->trigger( $order_id, $order );
		}
	}

	/**
	 * Adds the enabled filter to every customer email WooCommerce (or a plugin) registers.
	 *
	 * @param mixed $mailer WC_Emails instance.
	 */
	public static function add_filters( $mailer ): void {
		if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'get_emails' ) ) {
			return;
		}
		foreach ( (array) $mailer->get_emails() as $email ) {
			if ( is_object( $email ) && ! empty( $email->id ) && method_exists( $email, 'is_customer_email' ) && $email->is_customer_email() ) {
				// Priority 20: after Dokan's skip_synced_status_email() (10), which still uses up its flag.
				add_filter( 'woocommerce_email_enabled_' . $email->id, array( self::class, 'filter_enabled' ), 20, 3 );
			}
		}
	}

	/**
	 * Filters whether a customer email is sent for an order.
	 *
	 * @param mixed $enabled Current value.
	 * @param mixed $order   Email object (usually WC_Order; can be null or another object).
	 * @param mixed $email   WC_Email instance.
	 * @return mixed
	 */
	public static function filter_enabled( $enabled, $order = null, $email = null ) {
		if ( ! $order instanceof \WC_Order || ! is_object( $email ) || empty( $email->id ) ) {
			return $enabled;
		}
		$split  = 0 === $order->get_parent_id() && (bool) $order->get_meta( 'has_sub_order' );
		$result = self::decide(
			(bool) $enabled,
			(string) $email->id,
			isset( $email->enabled ) && 'yes' === $email->enabled,
			$order->get_parent_id() > 0 && 'shop_order' === $order->get_type(),
			$split
		);
		if ( $split && 'customer_completed_order' === $email->id ) {
			self::$completed_sent[ $order->get_id() ] = true;
		}
		return $result;
	}

	/**
	 * The rule, without WordPress: sub-order → never; split main order → its own on/off setting.
	 *
	 * @param bool   $enabled        Value from earlier filters.
	 * @param string $email_id       WooCommerce email ID.
	 * @param bool   $switched_on    Email is switched on in WooCommerce → Settings → Emails.
	 * @param bool   $is_sub_order   Order is a Dokan sub-order.
	 * @param bool   $is_split_order Order is a main order that Dokan split into sub-orders.
	 */
	public static function decide( bool $enabled, string $email_id, bool $switched_on, bool $is_sub_order, bool $is_split_order ): bool {
		if ( $is_sub_order ) {
			return false;
		}
		if ( $is_split_order && in_array( $email_id, self::MAIN_ORDER_EMAILS, true ) ) {
			return $switched_on;
		}
		return $enabled;
	}
}
