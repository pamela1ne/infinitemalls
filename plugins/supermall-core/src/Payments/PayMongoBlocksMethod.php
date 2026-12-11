<?php
/**
 * Checkout block payment method type for PayMongo Hosted Checkout (see PayMongoBlocks).
 *
 * Loaded only from PayMongoBlocks::register_method(), i.e. when WooCommerce Blocks is running.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Payments;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Describes the PayMongo gateway to the Checkout block.
 */
final class PayMongoBlocksMethod extends AbstractPaymentMethodType {

	public const SCRIPT = 'supermall-paymongo-blocks';

	/**
	 * Payment method name: must equal the gateway ID.
	 *
	 * @var string
	 */
	protected $name = PayMongoBlocks::GATEWAY_ID;

	/**
	 * Loads the gateway's saved settings.
	 */
	public function initialize() {
		$settings       = get_option( 'woocommerce_' . PayMongoBlocks::GATEWAY_ID . '_settings', array() );
		$this->settings = is_array( $settings ) ? $settings : array();
	}

	/**
	 * Active when the gateway is switched on in WooCommerce → Settings → Payments. Whether it is offered for a
	 * given cart is still decided on the server by the gateway (currency check) and our filters (COD limit).
	 */
	public function is_active() {
		return 'yes' === $this->get_setting( 'enabled', 'no' ) && null !== PayMongoBlocks::gateway();
	}

	/**
	 * Script that registers the method in the Checkout block.
	 *
	 * @return array<int, string>
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			self::SCRIPT,
			plugins_url( 'assets/js/paymongo-blocks.js', SUPERMALL_CORE_FILE ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			SUPERMALL_CORE_VERSION,
			true
		);
		return array( self::SCRIPT );
	}

	/**
	 * Title, description and supported features, read from the gateway itself.
	 *
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data() {
		$gateway = PayMongoBlocks::gateway();
		return array(
			'title'       => $gateway ? wp_strip_all_tags( (string) $gateway->get_title() ) : (string) $this->get_setting( 'title' ),
			'description' => $gateway ? wp_strip_all_tags( (string) $gateway->get_description() ) : (string) $this->get_setting( 'description' ),
			'supports'    => $gateway ? array_values( array_filter( (array) $gateway->supports, array( $gateway, 'supports' ) ) ) : array( 'products' ),
		);
	}
}
