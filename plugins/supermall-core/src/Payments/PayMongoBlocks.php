<?php
/**
 * Lets the WooCommerce Checkout block offer PayMongo Hosted Checkout.
 *
 * PayMongo Hosted Checkout for WooCommerce 1.3.2 registers a classic payment gateway ("paymongo_hcp") but no
 * Checkout block integration, so the block checkout this store uses cannot show it (verified locally
 * 2026-12-11: Store API cart lists paymongo_hcp, the block checkout's payment registry has only cod).
 * This registers it with the block checkout. Paying still runs the plugin's own process_payment() through
 * WooCommerce's legacy-gateway path (StoreApi\Legacy::process_legacy_payment), which redirects the customer
 * to PayMongo's hosted page; webhooks, signatures and amounts stay with the PayMongo plugin.
 *
 * Does nothing if the PayMongo plugin is not active, and steps aside if the plugin ever registers its own
 * block integration.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Payments;

/**
 * Registers PayMongoBlocksMethod with the Checkout block.
 */
final class PayMongoBlocks {

	public const GATEWAY_ID = 'paymongo_hcp';

	/**
	 * Hooks into WooCommerce Blocks.
	 */
	public function register(): void {
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( self::class, 'register_method' ), 20 );
	}

	/**
	 * Adds the payment method type when the PayMongo gateway exists and nothing else registered it.
	 *
	 * @param mixed $registry Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry.
	 */
	public static function register_method( $registry ): void {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) || null === self::gateway() ) {
			return;
		}
		if ( method_exists( $registry, 'is_registered' ) && $registry->is_registered( self::GATEWAY_ID ) ) {
			return;
		}
		$registry->register( new PayMongoBlocksMethod() );
	}

	/**
	 * The PayMongo gateway instance, or null when the plugin is not active.
	 *
	 * @return \WC_Payment_Gateway|null
	 */
	public static function gateway(): ?\WC_Payment_Gateway {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return null;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = $gateways[ self::GATEWAY_ID ] ?? null;
		return $gateway instanceof \WC_Payment_Gateway ? $gateway : null;
	}
}
