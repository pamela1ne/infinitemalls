<?php
/**
 * MailPoet rules (Phase 8 step 3).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Marketing\MailPoetRules;

/**
 * Checks the pure rules: who counts as staff, which automations send without consent, sync status, permissions,
 * settings drift and the cookie switch.
 */
final class MailPoetRulesTest extends TestCase {

	public function test_only_customer_roles_may_receive_marketing(): void {
		$this->assertFalse( MailPoetRules::is_staff( array( 'customer' ) ) );
		$this->assertFalse( MailPoetRules::is_staff( array( 'subscriber' ) ) );
		$this->assertFalse( MailPoetRules::is_staff( array( 'customer', 'subscriber' ) ) );
		$this->assertTrue( MailPoetRules::is_staff( array( 'seller' ) ) );
		$this->assertTrue( MailPoetRules::is_staff( array( 'customer', 'seller' ) ) );
		$this->assertTrue( MailPoetRules::is_staff( array( 'administrator' ) ) );
		$this->assertTrue( MailPoetRules::is_staff( array( 'shop_manager' ) ) );
		$this->assertTrue( MailPoetRules::is_staff( array( 'vendor_staff' ) ) );
		$this->assertTrue( MailPoetRules::is_staff( array() ), 'An account without a role is not a customer.' );
		$this->assertTrue( MailPoetRules::is_staff( array( 3 => 'editor' ) ) );
	}

	public function test_new_copy_of_an_account_is_never_subscribed(): void {
		$new = MailPoetRules::sync_data(
			array(
				'email'  => 'a@example.test',
				'status' => 'unconfirmed',
			)
		);
		$this->assertSame( 'unsubscribed', $new['status'] );

		$existing = MailPoetRules::sync_data(
			array(
				'id'    => 7,
				'email' => 'a@example.test',
			)
		);
		$this->assertArrayNotHasKey( 'status', $existing, 'An existing subscriber keeps the status the customer chose.' );

		$this->assertSame( 'x', MailPoetRules::sync_data( 'x' ), 'Non-array data is passed through.' );
	}

	/**
	 * Builds a step map.
	 *
	 * @param array<string,array{0:string,1:array<int,string>}> $steps id => [key, next ids].
	 * @return array<string,array{key:string,next:array<int,string>}>
	 */
	private function steps( array $steps ): array {
		$out = array();
		foreach ( $steps as $id => $row ) {
			$out[ $id ] = array(
				'key'  => $row[0],
				'next' => $row[1],
			);
		}
		return $out;
	}

	public function test_order_or_cart_email_without_delay_is_refused(): void {
		$triggers = array( 'woocommerce:abandoned-cart', 'woocommerce:order-completed' );

		$cart_direct = $this->steps(
			array(
				'root' => array( 'core:root', array( 't' ) ),
				't'    => array( 'woocommerce:abandoned-cart', array( 'e' ) ),
				'e'    => array( 'mailpoet:send-email', array() ),
			)
		);
		$this->assertTrue( MailPoetRules::sends_without_delay( $cart_direct, $triggers ) );

		$cart_delayed = $this->steps(
			array(
				't' => array( 'woocommerce:abandoned-cart', array( 'd' ) ),
				'd' => array( 'core:delay', array( 'e' ) ),
				'e' => array( 'mailpoet:send-email', array() ),
			)
		);
		$this->assertFalse( MailPoetRules::sends_without_delay( $cart_delayed, $triggers ) );

		$branch = $this->steps(
			array(
				't'  => array( 'woocommerce:order-completed', array( 'if' ) ),
				'if' => array( 'core:if-else', array( 'd', 'e2' ) ),
				'd'  => array( 'core:delay', array( 'e1' ) ),
				'e1' => array( 'mailpoet:send-email', array() ),
				'e2' => array( 'mailpoet:send-email', array() ),
			)
		);
		$this->assertTrue( MailPoetRules::sends_without_delay( $branch, $triggers ), 'One branch without a delay is enough to refuse.' );

		$subscribe = $this->steps(
			array(
				't' => array( 'mailpoet:someone-subscribes', array( 'e' ) ),
				'e' => array( 'mailpoet:send-email', array() ),
			)
		);
		$this->assertFalse( MailPoetRules::sends_without_delay( $subscribe, $triggers ), 'Subscription triggers already check consent.' );

		$loop = $this->steps(
			array(
				't' => array( 'woocommerce:order-completed', array( 'a' ) ),
				'a' => array( 'core:if-else', array( 'a', 'missing' ) ),
			)
		);
		$this->assertFalse( MailPoetRules::sends_without_delay( $loop, $triggers ), 'Loops and missing steps end the walk.' );
	}

	public function test_suppliers_never_get_mailpoet_permissions(): void {
		$this->assertSame( array( 'administrator', 'editor' ), MailPoetRules::permission_roles( array( 'administrator', 'seller', 'editor', 'vendor_staff' ) ) );
		$this->assertSame( array(), MailPoetRules::permission_roles( 'seller' ) );
	}

	public function test_settings_drift_lists_only_differences(): void {
		$agreed = MailPoetRules::EXPECTED_SETTINGS;
		$agreed['woocommerce.optin_on_checkout.segments'] = array( '3' );
		$agreed['subscribe.on_register.segments']         = array( '3' );
		$this->assertSame( array(), MailPoetRules::settings_drift( static fn( string $k ) => $agreed[ $k ] ) );

		$no_list                                   = $agreed;
		$no_list['subscribe.on_register.segments'] = array();
		$this->assertSame( array( 'subscribe.on_register.segments' ), array_keys( MailPoetRules::settings_drift( static fn( string $k ) => $no_list[ $k ] ) ) );

		$stored                                    = $agreed;
		$stored['tracking.level']                  = 'full';
		$stored['signup_confirmation.enabled']     = '1';
		$stored['woocommerce.use_mailpoet_editor'] = '1';
		$drift                                     = MailPoetRules::settings_drift( static fn( string $k ) => $stored[ $k ] );
		$this->assertSame( array( 'tracking.level', 'woocommerce.use_mailpoet_editor' ), array_keys( $drift ) );
		$this->assertSame( 'partial', $drift['tracking.level']['expected'] );
	}

	public function test_mailpoet_cookies_need_consent(): void {
		$this->assertFalse( MailPoetRules::cookie_tracking( true ), 'Without WP Consent API there is no consent.' );
		$this->assertFalse( MailPoetRules::cookie_tracking( false ) );
	}

	public function test_order_emails_skip_supplier_parts_refunds_and_requests(): void {
		$this->assertSame( '', MailPoetRules::order_skip_reason( 0, 'completed', 0, array() ) );
		$this->assertSame( 'supplier part of an order', MailPoetRules::order_skip_reason( 41, 'completed', 0, array() ) );
		foreach ( array( 'cancelled', 'failed', 'refunded', 'pending' ) as $status ) {
			$this->assertNotSame( '', MailPoetRules::order_skip_reason( 0, $status, 0, array() ), $status );
		}
		$this->assertSame( 'order has a refund', MailPoetRules::order_skip_reason( 0, 'completed', 1, array() ) );
		$this->assertSame(
			'order has a return request',
			MailPoetRules::order_skip_reason(
				0,
				'completed',
				0,
				array(
					array(
						'type'   => 'return',
						'status' => 'requested',
					),
				)
			)
		);
		$this->assertSame(
			'order has a cancel request',
			MailPoetRules::order_skip_reason(
				0,
				'processing',
				0,
				array(
					array(
						'type'   => 'cancel',
						'status' => 'approved',
					),
				)
			)
		);
		$this->assertSame(
			'',
			MailPoetRules::order_skip_reason(
				0,
				'completed',
				0,
				array(
					array(
						'type'   => 'return',
						'status' => 'refused',
					),
				)
			),
			'A refused request leaves the order as it was.'
		);
	}
}
