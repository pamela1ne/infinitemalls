<?php
declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Email\CustomerEmails;
use Supermall\Migrations\M0012EmailBranding;
use Supermall\Tests\unit\InMemoryStore;

/**
 * Customer email rule and email colour migration.
 */
final class CustomerEmailsTest extends TestCase {

	public function test_sub_orders_never_email_the_customer(): void {
		foreach ( array( 'customer_processing_order', 'customer_completed_order', 'customer_refunded_order', 'customer_note', 'customer_invoice' ) as $id ) {
			$this->assertFalse( CustomerEmails::decide( true, $id, true, true, false ), $id );
		}
	}

	public function test_split_main_order_completed_email_follows_its_setting_not_dokans_skip(): void {
		// Dokan already returned false (its flag); the email is switched on → send.
		$this->assertTrue( CustomerEmails::decide( false, 'customer_completed_order', true, false, true ) );
		// Switched off in WooCommerce → Settings → Emails → stays off.
		$this->assertFalse( CustomerEmails::decide( true, 'customer_completed_order', false, false, true ) );
	}

	public function test_other_emails_and_unsplit_orders_unchanged(): void {
		$this->assertFalse( CustomerEmails::decide( false, 'customer_processing_order', true, false, true ) );
		$this->assertTrue( CustomerEmails::decide( true, 'customer_processing_order', true, false, true ) );
		$this->assertFalse( CustomerEmails::decide( false, 'customer_completed_order', true, false, false ) );
		$this->assertTrue( CustomerEmails::decide( true, 'customer_refunded_order', true, false, false ) );
	}

	public function test_non_order_objects_pass_through(): void {
		$email = (object) array( 'id' => 'customer_new_account', 'enabled' => 'yes' );
		$this->assertTrue( CustomerEmails::filter_enabled( true, null, $email ) );
		$this->assertFalse( CustomerEmails::filter_enabled( false, new \stdClass(), $email ) );
	}

	public function test_branding_migration_sets_palette_and_is_idempotent(): void {
		$store = new InMemoryStore();
		$store->set( 'woocommerce_email_base_color', '#6D44FF' );
		$store->set( 'woocommerce_email_auto_sync_with_theme', 'yes' );
		$this->assertCount( 6, ( new M0012EmailBranding() )->up( $store ) );
		$this->assertSame( '#CF3417', $store->get( 'woocommerce_email_base_color', null ) );
		$this->assertSame( 'no', $store->get( 'woocommerce_email_auto_sync_with_theme', null ) );
		$this->assertSame( array(), ( new M0012EmailBranding() )->up( $store ) );
	}
}
