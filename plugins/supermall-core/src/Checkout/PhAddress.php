<?php
/**
 * Philippine address details on the checkout block: a required Barangay field and a mobile number check.
 *
 * Uses WooCommerce's additional checkout fields API and the address validation action, both verified in
 * WooCommerce 11.3.1 (src/Blocks/Domain/Services/CheckoutFields.php: register_checkout_field(),
 * validate_fields_for_location() → `woocommerce_blocks_validate_location_address_fields`). The Store API runs this
 * validation on the server when the order is placed (StoreApi/Utilities/OrderController.php), so a request that
 * skips the browser form is checked the same way. The phone field itself is made required by migration 0009.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Checkout;

/**
 * Registers the Barangay field and validates the phone number as a PH mobile number.
 */
final class PhAddress {

	public const BARANGAY_FIELD = 'supermall/barangay';
	public const BARANGAY_MAX   = 80;

	/**
	 * Hooks into WooCommerce.
	 */
	public function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_blocks_validate_location_address_fields', array( self::class, 'validate_address' ), 10, 3 );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'ph_locale' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'normalize_order_phones' ) );
		add_filter( 'woocommerce_formatted_address_replacements', array( self::class, 'address_replacements' ), 10, 2 );
		add_filter( 'woocommerce_order_formatted_shipping_address', array( self::class, 'add_shipping_barangay' ), 10, 2 );
		add_filter( 'woocommerce_order_formatted_billing_address', array( self::class, 'add_billing_barangay' ), 10, 2 );
		add_action( 'dokan_create_sub_order_before_calculate_totals', array( self::class, 'copy_to_sub_order' ), 10, 2 );
		add_filter( 'woocommerce_address_to_edit', array( self::class, 'order_edit_address_fields' ), 20 );
		add_action( 'woocommerce_after_save_address_validation', array( self::class, 'validate_saved_address' ), 10, 4 );
	}

	/**
	 * My Account → Addresses form: WooCommerce appends the Barangay field after Phone (WooCommerce 11.3.1,
	 * CheckoutFieldsFrontend::edit_address_fields() adds it at priority 10 with no priority). Give it the same place
	 * as at checkout, after the apartment line, and re-sort.
	 *
	 * @param mixed $address Field key => field settings.
	 * @return mixed
	 */
	public static function order_edit_address_fields( $address ) {
		if ( ! is_array( $address ) ) {
			return $address;
		}
		foreach ( $address as $key => $field ) {
			if ( is_array( $field ) && str_ends_with( (string) $key, '/' . self::BARANGAY_FIELD ) ) {
				$address[ $key ]['priority'] = 65;
			}
		}
		$position = 0;
		$order    = array();
		foreach ( $address as $key => $field ) {
			$order[ $key ] = array( is_array( $field ) && isset( $field['priority'] ) ? (float) $field['priority'] : 1000.0, $position++ );
		}
		uksort(
			$address,
			static function ( $a, $b ) use ( $order ): int {
				return $order[ $a ] <=> $order[ $b ];
			}
		);
		return $address;
	}

	/**
	 * My Account → Addresses save: the phone must be a Philippine mobile number, like at checkout, and is stored
	 * as 09XXXXXXXXX. WooCommerce has already put the posted values on $customer and saves it after this action
	 * only when no error notice was added (WC_Form_Handler::save_address(), WooCommerce 11.3.1).
	 *
	 * @param mixed $user_id      User ID.
	 * @param mixed $address_type billing or shipping.
	 * @param mixed $address      Address fields.
	 * @param mixed $customer     Customer being saved.
	 */
	public static function validate_saved_address( $user_id, $address_type, $address, $customer ): void {
		if ( ! $customer instanceof \WC_Customer || ! in_array( $address_type, array( 'billing', 'shipping' ), true ) ) {
			return;
		}
		$phone = trim( (string) ( 'shipping' === $address_type ? $customer->get_shipping_phone() : $customer->get_billing_phone() ) );
		if ( '' === $phone ) {
			return; // WooCommerce's own required check reports an empty phone.
		}
		$normalized = self::normalize_ph_mobile( $phone );
		if ( '' === $normalized ) {
			wc_add_notice( __( 'Please enter a valid Philippine mobile number, e.g. 0917 123 4567. Our courier will call or text this number.', 'supermall-core' ), 'error' );
			return;
		}
		if ( 'shipping' === $address_type ) {
			$customer->set_shipping_phone( $normalized );
		} else {
			$customer->set_billing_phone( $normalized );
		}
	}

	/**
	 * Dokan copies only the core address fields into each supplier's sub-order (Dokan Lite 5.3.8,
	 * Order\Manager::create_sub_order(): no shipping phone, no additional fields). Suppliers need the delivery
	 * phone and barangay to ship, so copy them; Dokan saves the sub-order right after this action.
	 *
	 * @param mixed $sub_order    Supplier sub-order.
	 * @param mixed $parent_order Customer's order.
	 */
	public static function copy_to_sub_order( $sub_order, $parent_order ): void {
		if ( ! $sub_order instanceof \WC_Order || ! $parent_order instanceof \WC_Order ) {
			return;
		}
		$sub_order->set_shipping_phone( (string) $parent_order->get_shipping_phone() );
		foreach ( array( 'shipping', 'billing' ) as $group ) {
			$key   = '_wc_' . $group . '/' . self::BARANGAY_FIELD;
			$value = (string) $parent_order->get_meta( $key );
			if ( '' !== $value ) {
				$sub_order->update_meta_data( $key, $value );
			}
		}
	}

	/**
	 * Stores valid mobile numbers as 09XXXXXXXXX, the form couriers expect. Runs before WooCommerce validates and
	 * saves the order (StoreApi CheckoutTrait::update_order_from_request, WooCommerce 11.3.1); invalid numbers are
	 * left as typed so validation still rejects them.
	 *
	 * @param mixed $order Order being placed.
	 */
	public static function normalize_order_phones( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$shipping = self::normalize_ph_mobile( (string) $order->get_shipping_phone() );
		if ( '' !== $shipping ) {
			$order->set_shipping_phone( $shipping );
		}
		$billing = self::normalize_ph_mobile( (string) $order->get_billing_phone() );
		if ( '' !== $billing ) {
			$order->set_billing_phone( $billing );
		}
	}

	/**
	 * Prints the barangay on its own line after the apartment line in server-made addresses (emails, admin, order
	 * pages, packing slips). It is added to the {address_2} value rather than as a new placeholder because the
	 * checkout block's address card fills only placeholders it knows and would show a new one as text.
	 * get_formatted_address() splits the result on new lines and drops empty ones (WooCommerce 11.3.1).
	 *
	 * @param mixed $replacements Placeholder => value.
	 * @param mixed $args         Address parts.
	 * @return mixed
	 */
	public static function address_replacements( $replacements, $args ) {
		if ( ! is_array( $replacements ) || ! is_array( $args ) ) {
			return $replacements;
		}
		$barangay = isset( $args['barangay'] ) && is_string( $args['barangay'] ) ? trim( str_replace( array( "\r", "\n" ), ' ', $args['barangay'] ) ) : '';
		if ( '' !== $barangay ) {
			$replacements['{address_2}'] = ( isset( $replacements['{address_2}'] ) ? (string) $replacements['{address_2}'] : '' ) . "\n" . $barangay;
		}
		return $replacements;
	}

	/**
	 * Adds the order's shipping barangay to its address parts.
	 *
	 * @param mixed $address Address parts.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public static function add_shipping_barangay( $address, $order ) {
		return self::add_barangay( $address, $order, 'shipping' );
	}

	/**
	 * Adds the order's billing barangay to its address parts.
	 *
	 * @param mixed $address Address parts.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public static function add_billing_barangay( $address, $order ) {
		return self::add_barangay( $address, $order, 'billing' );
	}

	/**
	 * Reads the barangay WooCommerce stored for an address group (meta `_wc_{group}/supermall/barangay`,
	 * verified on an order placed through the checkout block in WooCommerce 11.3.1).
	 *
	 * @param mixed  $address Address parts.
	 * @param mixed  $order   Order.
	 * @param string $group   shipping or billing.
	 * @return mixed
	 */
	private static function add_barangay( $address, $order, string $group ) {
		if ( ! is_array( $address ) || ! $order instanceof \WC_Order ) {
			return $address;
		}
		$address['barangay'] = (string) $order->get_meta( '_wc_' . $group . '/' . self::BARANGAY_FIELD );
		return $address;
	}

	/**
	 * Philippine address labels and field order: street, apartment, barangay, city, province, ZIP, phone.
	 *
	 * WooCommerce merges these keys over its defaults for PH only; the checkout block turns `priority` into its
	 * field `index` (CartCheckoutUtils::get_country_data(), WooCommerce 11.3.1). Classic address forms (My Account)
	 * use the same locale.
	 *
	 * @param mixed $locale Locale settings per country code.
	 * @return mixed
	 */
	public static function ph_locale( $locale ) {
		if ( ! is_array( $locale ) ) {
			return $locale;
		}
		$ph = isset( $locale['PH'] ) && is_array( $locale['PH'] ) ? $locale['PH'] : array();

		$overrides = array(
			self::BARANGAY_FIELD => array( 'priority' => 65 ),
			'city'               => array( 'label' => __( 'City / Municipality', 'supermall-core' ) ),
			'state'              => array( 'label' => __( 'Province', 'supermall-core' ) ),
			'postcode'           => array( 'label' => __( 'ZIP code', 'supermall-core' ) ),
			'phone'              => array( 'label' => __( 'Mobile number', 'supermall-core' ) ),
		);
		foreach ( $overrides as $field => $settings ) {
			$ph[ $field ] = array_merge( isset( $ph[ $field ] ) && is_array( $ph[ $field ] ) ? $ph[ $field ] : array(), $settings );
		}
		$locale['PH'] = $ph;
		return $locale;
	}

	/**
	 * Adds the Barangay field to shipping and billing addresses.
	 */
	public static function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::BARANGAY_FIELD,
				'label'                      => __( 'Barangay', 'supermall-core' ),
				'location'                   => 'address',
				'type'                       => 'text',
				'required'                   => true,
				// Shown inside the formatted address instead (see address_replacements()), so not repeated below it.
				'show_in_order_confirmation' => false,
				'attributes'                 => array(
					'autocomplete' => 'address-level3',
					'maxLength'    => self::BARANGAY_MAX,
				),
				'validate_callback'          => array( self::class, 'validate_barangay' ),
			)
		);
	}

	/**
	 * Checks the Barangay value (WooCommerce has already sanitised it as text).
	 *
	 * @param mixed $value Field value.
	 * @return true|\WP_Error
	 */
	public static function validate_barangay( $value ) {
		if ( self::is_valid_barangay( is_string( $value ) ? $value : '' ) ) {
			return true;
		}
		return new \WP_Error( 'supermall_invalid_barangay', __( 'Please enter your barangay (up to 80 characters).', 'supermall-core' ) );
	}

	/**
	 * Adds an error when the delivery address phone is not a Philippine mobile number.
	 *
	 * Only the shipping address is checked: that is the number couriers use, and the checkout copies it into the
	 * billing address by default, so checking both showed the same error twice. An empty phone is left to
	 * WooCommerce's own "required" check, so there is one message, not two.
	 *
	 * @param \WP_Error $errors Errors collected for this address.
	 * @param mixed     $fields Address fields (core and additional), key => value.
	 * @param string    $group  shipping or billing.
	 */
	public static function validate_address( $errors, $fields, $group ): void {
		if ( 'shipping' !== $group || ! $errors instanceof \WP_Error || ! is_array( $fields ) ) {
			return;
		}
		$phone = isset( $fields['phone'] ) && is_string( $fields['phone'] ) ? trim( $fields['phone'] ) : '';
		if ( '' === $phone || self::is_valid_ph_mobile( $phone ) ) {
			return;
		}
		$errors->add(
			'supermall_invalid_phone',
			__( 'Please enter a valid Philippine mobile number, e.g. 0917 123 4567. Our courier will call or text this number.', 'supermall-core' )
		);
	}

	/**
	 * True for 09XXXXXXXXX, 639XXXXXXXXX or +639XXXXXXXXX, ignoring spaces, dashes, dots and brackets.
	 *
	 * @param string $phone Phone as typed.
	 */
	public static function is_valid_ph_mobile( string $phone ): bool {
		return '' !== self::normalize_ph_mobile( $phone );
	}

	/**
	 * Returns the number as 09XXXXXXXXX, or '' when it is not a Philippine mobile number.
	 *
	 * @param string $phone Phone as typed.
	 */
	public static function normalize_ph_mobile( string $phone ): string {
		$compact = (string) preg_replace( '/[\s\-.()]+/', '', $phone );
		if ( 1 !== preg_match( '/^(?:\+?63|0)(9\d{9})$/', $compact, $m ) ) {
			return '';
		}
		return '0' . $m[1];
	}

	/**
	 * True for 2–80 characters after trimming, with at least one letter or digit.
	 *
	 * @param string $value Barangay as entered.
	 */
	public static function is_valid_barangay( string $value ): bool {
		$value  = trim( $value );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
		return $length >= 2 && $length <= self::BARANGAY_MAX && 1 === preg_match( '/[\p{L}\p{N}]/u', $value );
	}
}
