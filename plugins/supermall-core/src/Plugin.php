<?php
/**
 * Plugin bootstrap.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall;

use Supermall\Admin\ImportBatchFilter;
use Supermall\Admin\StatusPage;
use Supermall\Core\Dependencies;
use Supermall\Core\Migrations\Runner;
use Supermall\Core\Status;
use Supermall\Migrations\M0001WooCommerceBaseline;
use Supermall\Migrations\M0002DokanBaseline;
use Supermall\Migrations\M0003GeneralMerchandiseCategories;
use Supermall\Migrations\M0004DokanHideSuppliersOnStorefront;
use Supermall\Migrations\M0005PoultryCategories;
use Supermall\Migrations\M0006PoultryAttributes;
use Supermall\Migrations\M0007BagSizeNumericOrder;
use Supermall\Migrations\M0008DokanCustomerOnlyRegistration;
use Supermall\Migrations\M0009CheckoutPhoneRequired;
use Supermall\Migrations\M0010NoGravatar;
use Supermall\Migrations\M0011ProductWishlist;
use Supermall\Migrations\M0012EmailBranding;
use Supermall\Migrations\M0013ShippingRegions;
use Supermall\Migrations\M0014UnpublishStoreList;
use Supermall\Migrations\M0015AuditLogTable;
use Supermall\Migrations\M0016DokanEarningsPage;
use Supermall\Migrations\M0017SettlementTables;
use Supermall\Migrations\M0018YoastLlmsTxt;
use Supermall\Settlements\SettlementAdmin;
use Supermall\Marketing\MailPoetRules;
use Supermall\Privacy\Consent;
use Supermall\Seo\AiVisibility;
use Supermall\Seo\ProductData;
use Supermall\Seo\Seo;
use Supermall\Settlements\Settlements;
use Supermall\Settlements\StatementStore;
use Supermall\Audit\AuditLog;
use Supermall\Admin\ProductCost;
use Supermall\Admin\SupplierImport;
use Supermall\Admin\SupplierReview;
use Supermall\Suppliers\SupplierProducts;
use Supermall\Suppliers\SupplierOrders;
use Supermall\Suppliers\SupplierEarnings;
use Supermall\Orders\CostSnapshot;
use Supermall\Orders\ShippedStatus;
use Supermall\Orders\CustomerTracking;
use Supermall\Orders\StatusSync;
use Supermall\Orders\RefundMirror;
use Supermall\Orders\CancelRequests;
use Supermall\Orders\ReturnPhotos;
use Supermall\Admin\Fulfilment;
use Supermall\Suppliers\SupplierShipping;
use Supermall\Content\WpPageStore;
use Supermall\Storefront\SupplierPrivacy;
use Supermall\Suppliers\SupplierAccess;
use Supermall\Suppliers\SupplierDashboard;
use Supermall\Catalogue\WpAttributeStore;
use Supermall\Catalogue\WpTermStore;
use Supermall\Search\Suggestions;
use Supermall\Account\AccountMenu;
use Supermall\Checkout\PhAddress;
use Supermall\Email\CustomerEmails;
use Supermall\Payments\CodLimit;
use Supermall\Payments\PayMongoBlocks;
use Supermall\Shipping\DeliveryRates;
use Supermall\Shipping\WpZoneStore;
use Supermall\Storefront\Blocks;
use Supermall\Storefront\KeyFacts;
use Supermall\Storefront\FilterAttributes;
use Supermall\Storefront\RecentlyViewed;
use Supermall\Storefront\UnifiedStore;

/**
 * Wires the plugin's modules together.
 */
final class Plugin {

	/**
	 * Ordered list of settings/schema migrations. Append only; never reorder or remove.
	 *
	 * @return array<int, \Supermall\Core\Migrations\Migration>
	 */
	public static function migrations(): array {
		return array(
			new M0001WooCommerceBaseline(),
			new M0002DokanBaseline(),
			new M0003GeneralMerchandiseCategories( new WpTermStore() ),
			new M0004DokanHideSuppliersOnStorefront(),
			new M0005PoultryCategories( new WpTermStore() ),
			new M0006PoultryAttributes( new WpAttributeStore() ),
			new M0007BagSizeNumericOrder( new WpAttributeStore() ),
			new M0008DokanCustomerOnlyRegistration(),
			new M0009CheckoutPhoneRequired(),
			new M0010NoGravatar(),
			new M0011ProductWishlist(),
			new M0012EmailBranding(),
			new M0013ShippingRegions( new WpZoneStore() ),
			new M0014UnpublishStoreList( new WpPageStore() ),
			new M0015AuditLogTable( array( AuditLog::class, 'install' ) ),
			new M0016DokanEarningsPage(),
			new M0017SettlementTables( array( StatementStore::class, 'install' ) ),
			new M0018YoastLlmsTxt(),
		);
	}

	/**
	 * Builds the migration runner.
	 */
	public static function runner(): Runner {
		return new Runner( self::migrations(), new Core\Migrations\WpOptionStore() );
	}

	/**
	 * Activation: run pending migrations if dependencies are present, then log status.
	 */
	public static function activate(): void {
		if ( ! ( new Dependencies() )->met() ) {
			// Settings are applied on the first load once dependencies are active.
			return;
		}
		self::run_migrations();
	}

	/**
	 * Normal boot on every request.
	 */
	public static function boot(): void {
		$dependencies = new Dependencies();
		if ( ! $dependencies->met() ) {
			add_action( 'admin_notices', array( $dependencies, 'render_notice' ) );
			return;
		}

		// Cheap check: only touches the runner when the code has migrations the DB has not seen.
		add_action(
			'init',
			static function (): void {
				if ( self::runner()->has_pending() ) {
					self::run_migrations();
				}
				Status::log_once_per_version();
			},
			20
		);

		( new Blocks() )->register();
		( new UnifiedStore() )->register();
		( new SupplierPrivacy() )->register();
		( new SupplierAccess() )->register();
		( new SupplierDashboard() )->register();
		( new SupplierProducts() )->register();
		( new SupplierOrders() )->register();
		( new SupplierEarnings() )->register();
		( new CostSnapshot() )->register();
		( new ShippedStatus() )->register();
		( new SupplierShipping() )->register();
		( new CustomerTracking() )->register();
		( new StatusSync() )->register();
		( new RefundMirror() )->register();
		( new CancelRequests() )->register();
		( new ReturnPhotos() )->register();
		( new Settlements() )->register();
		( new SupplierImport() )->register();
		( new FilterAttributes() )->register();
		( new Suggestions() )->register();
		( new RecentlyViewed() )->register();
		( new PhAddress() )->register();
		( new AccountMenu() )->register();
		( new CustomerEmails() )->register();
		( new DeliveryRates() )->register();
		( new CodLimit() )->register();
		( new PayMongoBlocks() )->register();
		( new Seo() )->register();
		( new AiVisibility() )->register();
		( new ProductData() )->register();
		( new KeyFacts() )->register();
		( new Consent() )->register();
		( new MailPoetRules() )->register();

		if ( is_admin() ) {
			( new StatusPage() )->register();
			( new ImportBatchFilter() )->register();
			( new ProductCost() )->register();
			( new SupplierReview() )->register();
			( new Fulfilment() )->register();
			( new SettlementAdmin() )->register();
		}
	}

	/**
	 * Runs pending migrations and writes one status line to the PHP log.
	 */
	private static function run_migrations(): void {
		$result = self::runner()->run();
		if ( null === $result ) {
			return; // Another request holds the lock.
		}
		Status::log( $result );
	}
}
