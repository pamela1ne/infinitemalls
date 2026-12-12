<?php
/**
 * "Supplier" and "Supplier cost" columns for WooCommerce's own product import and export (Phase 6 step 6).
 *
 * Uses WooCommerce 11.3's importer/exporter hooks (verified in includes/import/abstract-wc-product-importer.php and
 * includes/admin/importers/class-wc-product-csv-importer-controller.php). The supplier is assigned with Dokan's own
 * dokan_override_product_author() (the same function as Dokan's "Vendor" box), so sizes follow their product.
 * Costs go through ProductCost::apply(), so every import change is in the change log. Admins only: WooCommerce's
 * importer and exporter need store-manager rights, and suppliers cannot open wp-admin.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

use Supermall\Audit\AuditLog;
use Supermall\Suppliers\ProductRules;

/**
 * Import/export columns and supplier-change logging.
 */
final class SupplierImport {

	/**
	 * Column keys.
	 */
	public const SUPPLIER = 'supermall_supplier';
	public const COST     = 'supermall_cost';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'woocommerce_csv_product_import_mapping_options', array( self::class, 'mapping_options' ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( self::class, 'default_columns' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( self::class, 'validate' ), 10, 2 );
		add_action( 'woocommerce_product_import_inserted_product_object', array( self::class, 'apply' ), 10, 2 );
		add_filter( 'woocommerce_product_export_column_names', array( self::class, 'export_columns' ) );
		add_filter( 'woocommerce_product_export_product_default_columns', array( self::class, 'export_columns' ) );
		add_filter( 'woocommerce_product_export_product_column_' . self::SUPPLIER, array( self::class, 'export_supplier' ), 10, 2 );
		add_filter( 'woocommerce_product_export_product_column_' . self::COST, array( self::class, 'export_cost' ), 10, 2 );
		add_action( 'post_updated', array( self::class, 'log_supplier_change' ), 10, 3 );
	}

	/**
	 * Column names.
	 *
	 * @return array<string, string>
	 */
	public static function columns(): array {
		return array(
			self::SUPPLIER => __( 'Supplier', 'supermall-core' ),
			self::COST     => __( 'Supplier cost', 'supermall-core' ),
		);
	}

	/**
	 * Adds the columns to the import mapping dropdown.
	 *
	 * @param mixed $options Options.
	 * @return mixed
	 */
	public static function mapping_options( $options ) {
		return is_array( $options ) ? $options + self::columns() : $options;
	}

	/**
	 * Maps the "Supplier" and "Supplier cost" headings automatically.
	 *
	 * @param mixed $columns Heading => key.
	 * @return mixed
	 */
	public static function default_columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}
		foreach ( self::columns() as $key => $heading ) {
			$columns[ $heading ]               = $key;
			$columns[ strtolower( $heading ) ] = $key;
		}
		return $columns;
	}

	/**
	 * The supplier user ID for a username, or 0.
	 *
	 * @param string $login Username.
	 */
	private static function supplier_id( string $login ): int {
		$user = get_user_by( 'login', $login );
		if ( ! $user instanceof \WP_User || ! function_exists( 'dokan_is_user_seller' ) || ! dokan_is_user_seller( $user->ID ) ) {
			return 0;
		}
		return (int) $user->ID;
	}

	/**
	 * Row type for the checks.
	 *
	 * @param \WC_Product $product Product being imported.
	 */
	private static function type( \WC_Product $product ): string {
		return $product->is_type( 'variation' ) ? 'variation' : ( $product->is_type( 'variable' ) ? 'variable' : 'simple' );
	}

	/**
	 * Checks the two columns before WooCommerce saves the row; a bad value stops that row with a message.
	 *
	 * WooCommerce runs this filter inside its per-row try/catch, so the exception becomes that row's import error
	 * and nothing is saved for it.
	 *
	 * @param mixed $product Product object.
	 * @param mixed $data    Parsed row.
	 * @return mixed
	 * @throws \Exception When a value cannot be used.
	 */
	public static function validate( $product, $data ) {
		if ( ! $product instanceof \WC_Product || ! is_array( $data ) ) {
			return $product;
		}
		$supplier = (string) ( $data[ self::SUPPLIER ] ?? '' );
		$cost     = (string) ( $data[ self::COST ] ?? '' );
		if ( '' === trim( $supplier ) && '' === trim( $cost ) ) {
			return $product;
		}
		$problem = ReviewRules::row_problem( self::type( $product ), $supplier, $cost )['message'];
		if ( '' === $problem && '' !== trim( $supplier ) && 0 === self::supplier_id( trim( $supplier ) ) ) {
			/* translators: %s: username from the file */
			$problem = sprintf( __( 'No supplier has the username "%s". Check Dokan → Vendors.', 'supermall-core' ), trim( $supplier ) );
		}
		if ( '' !== $problem ) {
			throw new \Exception( esc_html( $problem ) );
		}
		return $product;
	}

	/**
	 * Applies the two columns after WooCommerce saved the row.
	 *
	 * @param mixed $product Product object.
	 * @param mixed $data    Parsed row.
	 */
	public static function apply( $product, $data ): void {
		if ( ! $product instanceof \WC_Product || ! is_array( $data ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$id = $product->get_id();
		if ( $product->is_type( 'variation' ) ) {
			// A size added after its product was assigned keeps the product's supplier.
			$parent = (int) get_post_field( 'post_author', $product->get_parent_id() );
			if ( $parent > 0 && (int) get_post_field( 'post_author', $id ) !== $parent ) {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_author' => $parent,
					)
				);
			}
		} else {
			$login       = trim( (string) ( $data[ self::SUPPLIER ] ?? '' ) );
			$supplier_id = '' !== $login ? self::supplier_id( $login ) : 0;
			if ( $supplier_id > 0 && (int) get_post_field( 'post_author', $id ) !== $supplier_id && function_exists( 'dokan_override_product_author' ) ) {
				dokan_override_product_author( $product, $supplier_id );
			}
		}
		$cost = trim( (string) ( $data[ self::COST ] ?? '' ) );
		if ( '' !== $cost && null !== ProductRules::parse_cost( $cost ) ) {
			ProductCost::apply( $id, '', $cost, 'import' );
		}
	}

	/**
	 * Adds the columns to the exporter.
	 *
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public static function export_columns( $columns ) {
		if ( ! is_array( $columns ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return $columns;
		}
		return $columns + self::columns();
	}

	/**
	 * Supplier username for a product row (empty for sizes and for products without a supplier).
	 *
	 * @param mixed $value   Value.
	 * @param mixed $product Product.
	 * @return string
	 */
	public static function export_supplier( $value, $product ): string {
		unset( $value );
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) ) {
			return '';
		}
		$author = (int) get_post_field( 'post_author', $product->get_id() );
		$user   = $author > 0 ? get_userdata( $author ) : false;
		return ( $user instanceof \WP_User && function_exists( 'dokan_is_user_seller' ) && dokan_is_user_seller( $author ) ) ? (string) $user->user_login : '';
	}

	/**
	 * Approved supplier cost for a row.
	 *
	 * @param mixed $value   Value.
	 * @param mixed $product Product.
	 * @return string
	 */
	public static function export_cost( $value, $product ): string {
		unset( $value );
		return $product instanceof \WC_Product ? (string) get_post_meta( $product->get_id(), ProductRules::COST_META, true ) : '';
	}

	/**
	 * Logs a product's supplier change, whatever made it (import, Dokan's "Vendor" box, code).
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $after   Post after the update.
	 * @param mixed $before  Post before the update.
	 */
	public static function log_supplier_change( $post_id, $after, $before ): void {
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || 'product' !== $after->post_type ) {
			return;
		}
		if ( (int) $after->post_author === (int) $before->post_author ) {
			return;
		}
		AuditLog::record( 'product', (int) $post_id, 'supplier_set', (string) $before->post_author, (string) $after->post_author, 'user IDs' );
	}
}
