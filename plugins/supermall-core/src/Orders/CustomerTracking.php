<?php
/**
 * Customer delivery tracking (Phase 7 step 2).
 *
 * - Order page (My Account → order, order-received page, guest order tracking): a "Delivery" section with the order's
 *   progress and every parcel as "Parcel 1 of 2", courier, tracking number and status. Built from the supplier parts
 *   (Dokan sub-orders) without naming them.
 * - Email "A parcel from your order is on its way" each time a supplier sends a parcel (Orders\ParcelShippedEmail).
 * - WooCommerce's completed email (sent when every part is delivered) says "delivered" instead of "on its way"
 *   (step 0 finding F4), unless the owner has set their own subject or heading in WooCommerce → Settings → Emails.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Hooks and views for customer tracking.
 */
final class CustomerTracking {

	/**
	 * Key of the email in WooCommerce's email list.
	 */
	public const EMAIL_KEY = 'Supermall_Parcel_Shipped';

	/**
	 * Key of the delivery-problem email (step 3).
	 */
	public const PROBLEM_EMAIL_KEY = 'Supermall_Parcel_Problem';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ) );
		add_filter( 'woocommerce_email_classes', array( self::class, 'email_classes' ) );
		add_action( 'supermall_parcel_added', array( self::class, 'send_email' ), 10, 2 );
		add_action( 'supermall_parcel_problem', array( self::class, 'send_problem_email' ), 10, 3 );
		add_filter( 'woocommerce_email_subject_customer_completed_order', array( self::class, 'completed_subject' ), 10, 3 );
		add_filter( 'woocommerce_email_heading_customer_completed_order', array( self::class, 'completed_heading' ), 10, 3 );
		add_filter( 'gettext_woocommerce', array( self::class, 'completed_text' ), 10, 2 );
	}

	/**
	 * Supplier parts of a customer's order: its sub-orders, or the order itself when it was not split.
	 *
	 * @param \WC_Order $order Customer's (main) order.
	 * @return list<array{status: string, parcels: mixed}>
	 */
	public static function parts( \WC_Order $order ): array {
		$orders = array( $order );
		if ( $order->get_meta( 'has_sub_order' ) && function_exists( 'dokan' ) ) {
			$children = dokan()->order->get_child_orders( $order->get_id() );
			if ( is_array( $children ) && array() !== $children ) {
				$orders = $children;
			}
		}
		$parts = array();
		foreach ( $orders as $part ) {
			if ( $part instanceof \WC_Order ) {
				$parts[] = array(
					'status'  => $part->get_status(),
					'parcels' => $part->get_meta( ShippingRules::PARCELS_META ),
				);
			}
		}
		return $parts;
	}

	/**
	 * Progress labels and explanations (key => [label, text]).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function progress_texts(): array {
		return array(
			'preparing'      => array( __( 'Being prepared', 'supermall-core' ), __( 'We will email you when your order is on its way.', 'supermall-core' ) ),
			'partly_shipped' => array( __( 'Partly shipped', 'supermall-core' ), __( 'Your order comes in more than one parcel. More parcels will follow.', 'supermall-core' ) ),
			'shipped'        => array( __( 'Shipped', 'supermall-core' ), __( 'Everything is on its way.', 'supermall-core' ) ),
			'delivered'      => array( __( 'Delivered', 'supermall-core' ), __( 'Everything has been delivered. Thank you for shopping with us.', 'supermall-core' ) ),
		);
	}

	/**
	 * Styles on the pages that show an order to the customer.
	 */
	public static function styles(): void {
		if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'view-order' ) || is_wc_endpoint_url( 'order-received' ) ) ) {
			wp_enqueue_style( 'supermall-tracking', plugins_url( 'assets/css/customer-tracking.css', SUPERMALL_CORE_FILE ), array(), SUPERMALL_CORE_VERSION );
		}
	}

	/**
	 * Plain-words explanation and next step for a delivery problem (order page and email). Kept out of the email
	 * classes: those need WooCommerce's WC_Email, which is not loaded on every page.
	 *
	 * @param string $problem Problem key.
	 */
	public static function problem_text( string $problem ): string {
		return 'returned' === $problem
			? __( 'The courier could not deliver this parcel and is returning it to us. We will contact you to arrange a new delivery or a refund. You do not need to do anything yet.', 'supermall-core' )
			: __( 'The courier tried to deliver this parcel but could not. They usually try again within a few days, so please keep your phone on and someone at the address if you can. If it still cannot be delivered, we will contact you.', 'supermall-core' );
	}

	/**
	 * A parcel's state for the customer.
	 *
	 * @param array<string, mixed> $parcel Parcel (TrackingRules::parcels()).
	 */
	public static function parcel_state( array $parcel ): string {
		if ( 'returned' === $parcel['problem'] ) {
			return __( 'Returned to sender', 'supermall-core' );
		}
		if ( 'failed_attempt' === $parcel['problem'] ) {
			return __( 'Delivery attempt failed', 'supermall-core' );
		}
		return $parcel['delivered'] ? __( 'Delivered', 'supermall-core' ) : __( 'On the way', 'supermall-core' );
	}

	/**
	 * "Delivery" section on the customer's order page.
	 *
	 * @param mixed $order Order shown.
	 */
	public static function render( $order ): void {
		if ( ! $order instanceof \WC_Order || $order->get_parent_id() > 0 ) {
			return;
		}
		$parts    = self::parts( $order );
		$progress = TrackingRules::progress( $parts );
		$texts    = self::progress_texts();
		if ( ! isset( $texts[ $progress ] ) ) {
			return;
		}
		$parcels = TrackingRules::parcels( $parts );
		$more    = TrackingRules::more_to_follow( $parts );
		$total   = count( $parcels );

		echo '<section class="supermall-tracking" aria-labelledby="supermall-tracking-title">';
		echo '<h2 id="supermall-tracking-title" class="woocommerce-column__title">' . esc_html__( 'Delivery', 'supermall-core' ) . '</h2>';
		printf(
			'<p class="supermall-tracking__progress"><strong class="supermall-tracking__badge supermall-tracking__badge--%1$s">%2$s</strong> %3$s</p>',
			esc_attr( $progress ),
			esc_html( $texts[ $progress ][0] ),
			esc_html( $texts[ $progress ][1] )
		);
		if ( array() !== $parcels ) {
			echo '<ol class="supermall-tracking__parcels">';
			foreach ( $parcels as $parcel ) {
				$title = $more
					/* translators: %d: parcel number */
					? sprintf( __( 'Parcel %d', 'supermall-core' ), $parcel['number'] )
					/* translators: 1: parcel number, 2: number of parcels */
					: sprintf( __( 'Parcel %1$d of %2$d', 'supermall-core' ), $parcel['number'], $total );
				$number = '' !== $parcel['url']
					? sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url( $parcel['url'] ), esc_html( $parcel['tracking'] ) )
					: esc_html( $parcel['tracking'] );
				printf(
					'<li class="supermall-tracking__parcel"><strong>%1$s</strong> <span class="supermall-tracking__state">%2$s</span><br>%3$s: %4$s<br>%5$s: <code>%6$s</code><br><small>%7$s</small></li>',
					esc_html( $title ),
					esc_html( self::parcel_state( $parcel ) ),
					esc_html__( 'Courier', 'supermall-core' ),
					esc_html( $parcel['courier'] ),
					esc_html__( 'Tracking number', 'supermall-core' ),
					$number, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					/* translators: %s: date */
					esc_html( $parcel['shipped_at'] > 0 ? sprintf( __( 'Sent %s', 'supermall-core' ), wp_date( 'j M Y', $parcel['shipped_at'] ) ) : '' )
				);
			}
			echo '</ol>';
			foreach ( array_unique( array_filter( array_column( $parcels, 'problem' ) ) ) as $problem ) {
				echo '<p class="supermall-tracking__problem" role="status">' . esc_html( self::problem_text( (string) $problem ) ) . '</p>';
			}
			echo '<p class="supermall-tracking__help">' . esc_html__( 'Use the tracking number on the courier\'s website or app to follow your parcel.', 'supermall-core' ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * Adds the parcel email to WooCommerce's emails (WooCommerce → Settings → Emails).
	 *
	 * @param mixed $emails Email key => object.
	 * @return mixed
	 */
	public static function email_classes( $emails ) {
		if ( is_array( $emails ) && class_exists( '\WC_Email' ) ) {
			$emails[ self::EMAIL_KEY ]         = new ParcelShippedEmail();
			$emails[ self::PROBLEM_EMAIL_KEY ] = new ParcelProblemEmail();
		}
		return $emails;
	}

	/**
	 * Sends the parcel email for a supplier part's new parcel.
	 *
	 * @param mixed $sub_order_id Supplier part (or unsplit order) ID.
	 * @param mixed $tracking     Tracking number of the new parcel.
	 */
	public static function send_email( $sub_order_id, $tracking ): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ self::EMAIL_KEY ] ?? null;
		if ( $email instanceof ParcelShippedEmail ) {
			$email->trigger( (int) $sub_order_id, (string) $tracking );
		}
	}

	/**
	 * Whether the owner saved their own text for an email setting. Reads the saved option, because
	 * WC_Settings_API::get_option() with a fallback writes the fallback (the default) into the email's settings.
	 *
	 * @param \WC_Email $email Email.
	 * @param string    $key   Setting key (subject, heading).
	 */
	private static function customised( \WC_Email $email, string $key ): bool {
		$saved = get_option( $email->get_option_key(), array() );
		return is_array( $saved ) && '' !== trim( (string) ( $saved[ $key ] ?? '' ) );
	}

	/**
	 * Sends the delivery-problem email for a parcel.
	 *
	 * @param mixed $part_id  Supplier part (or unsplit order) ID.
	 * @param mixed $tracking Tracking number of the parcel.
	 * @param mixed $problem  Problem key.
	 */
	public static function send_problem_email( $part_id, $tracking, $problem ): void {
		if ( ! function_exists( 'WC' ) || ! in_array( $problem, FulfilmentRules::PROBLEMS, true ) ) {
			return;
		}
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ self::PROBLEM_EMAIL_KEY ] ?? null;
		if ( $email instanceof ParcelProblemEmail ) {
			$email->trigger( (int) $part_id, (string) $tracking, (string) $problem );
		}
	}

	/**
	 * Completed email subject: "delivered", unless the owner set their own.
	 *
	 * @param mixed $subject Subject.
	 * @param mixed $order   Order.
	 * @param mixed $email   WC_Email.
	 * @return mixed
	 */
	public static function completed_subject( $subject, $order, $email ) {
		unset( $order );
		if ( ! $email instanceof \WC_Email || self::customised( $email, 'subject' ) ) {
			return $subject;
		}
		return $email->format_string( __( 'Your {site_title} order #{order_number} has been delivered', 'supermall-core' ) );
	}

	/**
	 * Completed email heading: "delivered", unless the owner set their own.
	 *
	 * @param mixed $heading Heading.
	 * @param mixed $order   Order.
	 * @param mixed $email   WC_Email.
	 * @return mixed
	 */
	public static function completed_heading( $heading, $order, $email ) {
		unset( $order );
		if ( ! $email instanceof \WC_Email || self::customised( $email, 'heading' ) ) {
			return $heading;
		}
		return __( 'Your order has been delivered', 'supermall-core' );
	}

	/**
	 * Completed email body: says the order was delivered (WooCommerce: "We have finished processing your order.").
	 *
	 * @param mixed $translation Translated text.
	 * @param mixed $text        Original text.
	 * @return mixed
	 */
	public static function completed_text( $translation, $text ) {
		if ( 'We have finished processing your order.' === $text ) {
			return __( 'Your order has been delivered. We hope you enjoy it.', 'supermall-core' );
		}
		return $translation;
	}
}
