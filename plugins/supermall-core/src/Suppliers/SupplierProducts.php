<?php
/**
 * Supplier products: retail price protection, review before publishing, and supplier cost prices (Phase 6 step 3).
 *
 * Checked against Dokan Lite 5.3.8 and WooCommerce 11.3 on the local store, 2026-12-11. A supplier can save a
 * product through: Dokan's product form (Dashboard\Templates\Products::handle_product_update, which writes the price
 * meta directly with update_post_meta, the status with wp_update_post and the product type from a hidden field that
 * Dokan Lite always sets to "simple"); Dokan's "new product" AJAX popup and REST product routes (both build a
 * WC_Product of the posted type, so a product with sizes saved as "simple" lost its sizes: reproduced locally);
 * WooCommerce REST (wc/v3) and the WordPress REST product route, which their edit_products capability allows.
 *
 * Protection is server-side and in layers, so a new route cannot skip it:
 * 1. routes: suppliers may not use WooCommerce REST, WordPress REST product writes, Dokan REST product writes or
 *    the popup AJAX action; they use Dokan's product form;
 * 2. form: before Dokan's handler runs, posted retail prices are replaced by the stored ones (attempts logged) and
 *    the product type by the stored type; products with sizes are not passed to Dokan's handler at all (it would
 *    rewrite their attributes), only their costs are saved;
 * 3. objects: WooCommerce product and variation saves by a supplier keep the stored prices and cannot publish;
 * 4. storage: supplier writes of price and cost meta, product status and product type are refused or restored.
 * Every refused change is written to the audit log.
 *
 * Costs: "_supermall_cost" is the approved cost; a supplier's new value waits in "_supermall_cost_pending" until an
 * admin approves it on the product screen (Admin\ProductCost). Suppliers can only send costs for their own products
 * and the sizes of those products.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Suppliers;

use Supermall\Audit\AuditLog;

/**
 * Hooks for supplier product saves.
 */
final class SupplierProducts {

	/**
	 * Nonce action and field for the cost fields.
	 */
	public const NONCE = 'supermall_cost';

	/**
	 * True while this class writes cost meta itself.
	 *
	 * @var bool
	 */
	private static bool $own_write = false;

	/**
	 * True while this class restores a product type.
	 *
	 * @var bool
	 */
	private static bool $restoring = false;

	/**
	 * Per-request cache of the supplier check.
	 *
	 * @var array<int, bool>
	 */
	private static array $supplier_cache = array();

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_rest' ), 12, 3 );
		add_action( 'admin_init', array( self::class, 'guard_ajax' ), 0 );
		add_filter( 'dokan_json_search_found_products', array( self::class, 'own_search_results' ), 99 );
		add_action( 'template_redirect', array( self::class, 'prepare_form_save' ), 5 );
		add_action( 'woocommerce_before_product_object_save', array( self::class, 'guard_object' ), 1 );
		add_action( 'woocommerce_before_product_variation_object_save', array( self::class, 'guard_object' ), 1 );
		add_filter( 'update_post_metadata', array( self::class, 'guard_meta_write' ), 1, 4 );
		add_filter( 'add_post_metadata', array( self::class, 'guard_meta_write' ), 1, 4 );
		add_filter( 'delete_post_metadata', array( self::class, 'guard_meta_delete' ), 1, 3 );
		add_filter( 'wp_insert_post_data', array( self::class, 'guard_post_status' ), 99, 2 );
		add_action( 'set_object_terms', array( self::class, 'guard_type' ), 1, 6 );
		add_filter( 'woocommerce_delete_variations_on_product_type_change', array( self::class, 'keep_variations' ), 99 );
		add_action( 'dokan_product_edit_after_pricing', array( self::class, 'render_cost_fields' ), 10, 2 );
		add_action( 'dokan_product_updated', array( self::class, 'save_cost_from_form' ), 10, 1 );
		add_action( 'dokan_new_product_added', array( self::class, 'save_cost_from_form' ), 10, 1 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 21 );
		add_filter( 'dokan_product_listing_arg', array( self::class, 'list_sized_products' ), 20 );
	}

	/**
	 * Product types a supplier's product list shows.
	 */
	public const LISTED_TYPES = array( 'simple', 'variable' );

	/**
	 * Dokan Lite lists only simple products in the supplier's product list (a type query hard-coded in its template),
	 * so a supplier could not reach a product with sizes to send its costs. Lists products with sizes too.
	 *
	 * @param mixed $args Query arguments.
	 * @return mixed
	 */
	public static function list_sized_products( $args ) {
		if ( ! is_array( $args ) || ! isset( $args['tax_query'] ) || ! is_array( $args['tax_query'] ) || ! self::supplier() ) {
			return $args;
		}
		foreach ( $args['tax_query'] as $i => $clause ) {
			if ( is_array( $clause ) && 'product_type' === ( $clause['taxonomy'] ?? '' ) && 'IN' === ( $clause['operator'] ?? 'IN' ) && array( 'simple' ) === (array) ( $clause['terms'] ?? array() ) ) {
				$args['tax_query'][ $i ]['terms'] = self::LISTED_TYPES; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- adjusts Dokan's existing clause.
			}
		}
		return $args;
	}

	/**
	 * Whether the current user is a supplier (not an admin).
	 */
	public static function supplier(): bool {
		$user_id = get_current_user_id();
		if ( 0 === $user_id ) {
			return false;
		}
		if ( ! isset( self::$supplier_cache[ $user_id ] ) ) {
			$user                             = wp_get_current_user();
			self::$supplier_cache[ $user_id ] = SupplierAccess::is_supplier( (array) $user->roles, (array) $user->allcaps );
		}
		return self::$supplier_cache[ $user_id ];
	}

	/**
	 * Rule for REST routes a supplier may use for products.
	 *
	 * @param string $route  REST route.
	 * @param string $method HTTP method.
	 */
	public static function product_route_allowed( string $route, string $method ): bool {
		$read = 'GET' === strtoupper( $method ) || 'HEAD' === strtoupper( $method );
		if ( preg_match( '#^/wc/v\d+(/|$)#', $route ) ) {
			return false;
		}
		if ( preg_match( '#^/wp/v2/(product|product_variation)(/|$)#', $route ) ) {
			return $read;
		}
		if ( preg_match( '#^/dokan/v\d+/products(/|$)#', $route ) ) {
			return $read;
		}
		return true;
	}

	/**
	 * Refuses product-writing REST routes for suppliers.
	 *
	 * @param mixed $result  Earlier result (null to continue).
	 * @param mixed $server  WP_REST_Server.
	 * @param mixed $request WP_REST_Request.
	 * @return mixed
	 */
	public static function guard_rest( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! $request instanceof \WP_REST_Request || ! self::supplier() ) {
			return $result;
		}
		if ( ! self::product_route_allowed( $request->get_route(), $request->get_method() ) ) {
			return new \WP_Error( 'supermall_forbidden', __( 'Sorry, you are not allowed to do that.', 'supermall-core' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * WooCommerce AJAX actions that change sizes (variations) or product attributes. Suppliers only send a cost per
	 * size through the product form; a partial request here could hide a size or clear its label.
	 */
	public const SIZE_WRITE_AJAX = array(
		'woocommerce_save_variations',
		'woocommerce_add_variation',
		'woocommerce_remove_variations',
		'woocommerce_bulk_edit_variations',
		'woocommerce_link_all_variations',
		'woocommerce_save_attributes',
	);

	/**
	 * Rule for AJAX actions a supplier may use for products.
	 *
	 * @param string $action AJAX action (sanitised).
	 */
	public static function ajax_allowed( string $action ): bool {
		return ! in_array( $action, self::SIZE_WRITE_AJAX, true );
	}

	/**
	 * Refuses Dokan's "new product" popup for suppliers (they use the product form, where prices are protected) and
	 * WooCommerce's size and attribute writes.
	 */
	public static function guard_ajax(): void {
		if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'] ) || ! self::supplier() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
			return;
		}
		$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		if ( 'dokan_create_new_product' === $action ) {
			wp_send_json_error( __( 'Please add products from the Products page.', 'supermall-core' ), 403 );
		}
		if ( ! self::ajax_allowed( $action ) ) {
			wp_send_json_error( __( 'Sizes are changed by the store. Please contact us.', 'supermall-core' ), 403 );
		}
	}

	/**
	 * Dokan's product search (linked products on the product form) lists every supplier's products and takes any
	 * supplier ID from the request: a supplier keeps only their own products and sizes.
	 *
	 * @param mixed $products Product ID => name.
	 * @return mixed
	 */
	public static function own_search_results( $products ) {
		if ( ! is_array( $products ) || ! self::supplier() ) {
			return $products;
		}
		$owners = array();
		foreach ( array_keys( $products ) as $id ) {
			$post_id       = 'product_variation' === get_post_type( (int) $id ) ? (int) wp_get_post_parent_id( (int) $id ) : (int) $id;
			$owners[ $id ] = 'product' === get_post_type( $post_id ) ? (int) get_post_field( 'post_author', $post_id ) : 0;
		}
		return self::keep_owned( $products, $owners, get_current_user_id() );
	}

	/**
	 * Keeps the entries whose owner is the given user.
	 *
	 * @param array<int|string, mixed> $products Product ID => anything.
	 * @param array<int|string, int>   $owners   Product ID => owner user ID.
	 * @param int                      $user_id  Current user ID.
	 * @return array<int|string, mixed>
	 */
	public static function keep_owned( array $products, array $owners, int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		return array_filter(
			$products,
			static fn( $id ): bool => ( $owners[ $id ] ?? 0 ) === $user_id,
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Runs before Dokan saves its product form (template_redirect priority 11): replaces posted retail prices and
	 * product type with the stored ones, and saves the sizes' costs of products with sizes without passing them to
	 * Dokan's handler.
	 */
	public static function prepare_form_save(): void {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce is sanitised with sanitize_key below; prices are compared, then replaced by stored values.
		if ( ! isset( $_POST['dokan_update_product'], $_POST['dokan_edit_product_nonce'] ) || ! self::supplier() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['dokan_edit_product_nonce'] ) ), 'dokan_edit_product' ) ) {
			return; // Dokan refuses it too.
		}
		$product_id = isset( $_POST['dokan_product_id'] ) ? absint( $_POST['dokan_product_id'] ) : 0;

		if ( $product_id > 0 ) {
			if ( ! self::owns_product( $product_id ) ) {
				return; // Dokan refuses another supplier's product.
			}
			$type = (string) \WC_Product_Factory::get_product_type( $product_id );
			$type = '' === $type ? 'simple' : $type;
			if ( 'simple' !== $type ) {
				self::save_variation_costs( $product_id );
				unset( $_POST['dokan_update_product'] );
				wp_safe_redirect( add_query_arg( 'message', 'success', (string) dokan_edit_product_url( $product_id ) ) );
				exit;
			}
			$_POST['product_type'] = 'simple';
		} else {
			$_POST['product_type'] = 'simple';
		}

		foreach ( ProductRules::PRICE_PROPS as $meta_key ) {
			$stored = $product_id > 0 ? self::form_value( $product_id, $meta_key ) : '';
			$posted = isset( $_POST[ $meta_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $meta_key ] ) ) : null;
			if ( null !== $posted && ! ProductRules::same_value( $posted, $stored ) ) {
				AuditLog::record( 'product', $product_id, 'price_blocked', $stored, $posted, $meta_key . ' (product form)' );
			}
			$_POST[ $meta_key ] = $stored;
		}
		// phpcs:enable
	}

	/**
	 * A stored price field as Dokan's form shows it (dates as Y-m-d in the site timezone).
	 *
	 * @param int    $product_id Product ID.
	 * @param string $meta_key   Meta key.
	 */
	private static function form_value( int $product_id, string $meta_key ): string {
		$value = (string) get_post_meta( $product_id, $meta_key, true );
		if ( str_contains( $meta_key, '_dates_' ) && '' !== $value ) {
			return (string) wp_date( 'Y-m-d', (int) $value );
		}
		return $value;
	}

	/**
	 * Keeps prices and publishing in the store's hands on every WooCommerce product or variation save by a supplier.
	 *
	 * @param mixed $product Product being saved.
	 */
	public static function guard_object( $product ): void {
		if ( ! $product instanceof \WC_Product || ! self::supplier() ) {
			return;
		}
		$is_new      = 0 === $product->get_id();
		$data        = $product->get_data();
		$changes     = $product->get_changes();
		$object_type = $product->is_type( 'variation' ) ? 'variation' : 'product';

		foreach ( array_keys( ProductRules::PRICE_PROPS ) as $prop ) {
			$old = $is_new ? null : ( $data[ $prop ] ?? null );
			$new = $is_new ? ( $changes[ $prop ] ?? null ) : ( array_key_exists( $prop, $changes ) ? $changes[ $prop ] : $old );
			if ( ProductRules::same_value( self::text( $new ), self::text( $old ) ) ) {
				continue;
			}
			AuditLog::record( $object_type, $product->get_id(), 'price_blocked', self::text( $old ), self::text( $new ), $prop );
			$setter = 'set_' . $prop;
			$product->{$setter}( $is_new ? ( str_starts_with( $prop, 'date_' ) ? null : '' ) : $old );
		}

		if ( 'product' === $object_type ) {
			$old_status = $is_new ? '' : (string) ( $data['status'] ?? '' );
			$requested  = (string) $product->get_status( 'edit' );
			$allowed    = ProductRules::supplier_status( $is_new || 'auto-draft' === $old_status, $old_status, $requested );
			if ( $allowed !== $requested ) {
				$product->set_status( $allowed );
				AuditLog::record( 'product', $product->get_id(), 'status_held', $old_status, $requested, 'sent for review' );
			}
		}
	}

	/**
	 * A product property as text for comparison and the log.
	 *
	 * @param mixed $value Value (string, number, WC_DateTime or null).
	 */
	private static function text( $value ): string {
		if ( $value instanceof \DateTimeInterface ) {
			return (string) $value->getTimestamp();
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Whether the post is a product or variation.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function is_product_post( int $post_id ): bool {
		return in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true );
	}

	/**
	 * Refuses supplier writes of price or cost meta that differ from the stored value (update and add).
	 *
	 * @param mixed  $check     Earlier result (null to continue).
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     New value.
	 * @return mixed
	 */
	public static function guard_meta_write( $check, $object_id, $meta_key, $value ) {
		if ( null !== $check || self::$own_write || ! in_array( $meta_key, ProductRules::protected_meta(), true ) ) {
			return $check;
		}
		$object_id = (int) $object_id;
		if ( ! self::supplier() || ! self::is_product_post( $object_id ) ) {
			return $check;
		}
		if ( self::meta_write_allowed( $object_id, (string) $meta_key, $value ) ) {
			return $check;
		}
		AuditLog::record( self::object_type( $object_id ), $object_id, 'price_blocked', self::text( get_post_meta( $object_id, $meta_key, true ) ), self::text( $value ), $meta_key . ' (stored value kept)' );
		return false;
	}

	/**
	 * Whether a supplier may write this meta value.
	 *
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     New value.
	 */
	private static function meta_write_allowed( int $object_id, string $meta_key, $value ): bool {
		if ( in_array( $meta_key, array( ProductRules::COST_META, ProductRules::PENDING_META, ProductRules::PENDING_AT_META ), true ) ) {
			return false;
		}
		if ( '_price' === $meta_key ) {
			$type = (string) \WC_Product_Factory::get_product_type( $object_id );
			if ( in_array( $type, array( 'variable', 'grouped' ), true ) ) {
				return true; // A parent's "_price" rows are copied from its sizes' prices, which are protected.
			}
			return ProductRules::active_price_allowed(
				$value,
				array(
					get_post_meta( $object_id, '_price', true ),
					get_post_meta( $object_id, '_regular_price', true ),
					get_post_meta( $object_id, '_sale_price', true ),
				)
			);
		}
		return ProductRules::same_value( self::text( $value ), self::text( get_post_meta( $object_id, $meta_key, true ) ) );
	}

	/**
	 * Refuses supplier deletes of cost meta and of set retail prices.
	 *
	 * @param mixed  $check     Earlier result (null to continue).
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @return mixed
	 */
	public static function guard_meta_delete( $check, $object_id, $meta_key ) {
		if ( null !== $check || self::$own_write || '_price' === $meta_key || ! in_array( $meta_key, ProductRules::protected_meta(), true ) ) {
			return $check;
		}
		$object_id = (int) $object_id;
		if ( $object_id <= 0 || ! self::supplier() || ! self::is_product_post( $object_id ) ) {
			return $check;
		}
		$stored = self::text( get_post_meta( $object_id, $meta_key, true ) );
		if ( '' === $stored ) {
			return $check;
		}
		AuditLog::record( self::object_type( $object_id ), $object_id, 'price_blocked', $stored, '', $meta_key . ' (delete refused)' );
		return false;
	}

	/**
	 * Holds supplier attempts to publish a product that is not already on sale (sent for review instead).
	 *
	 * @param mixed $data    Sanitised post data.
	 * @param mixed $postarr Raw post data.
	 * @return mixed
	 */
	public static function guard_post_status( $data, $postarr ) {
		if ( ! is_array( $data ) || 'product' !== ( $data['post_type'] ?? '' ) || ! self::supplier() ) {
			return $data;
		}
		$post_id   = is_array( $postarr ) ? (int) ( $postarr['ID'] ?? 0 ) : 0;
		$old       = $post_id > 0 ? (string) get_post_status( $post_id ) : '';
		$requested = (string) ( $data['post_status'] ?? '' );
		$allowed   = ProductRules::supplier_status( 0 === $post_id || 'auto-draft' === $old, $old, $requested );
		if ( $allowed !== $requested ) {
			$data['post_status'] = $allowed;
			AuditLog::record( 'product', $post_id, 'status_held', $old, $requested, 'sent for review' );
		}
		return $data;
	}

	/**
	 * Restores the product type when a supplier save changes it (and keeps supplier-created products simple).
	 *
	 * @param int        $object_id  Object ID.
	 * @param mixed      $terms      Terms asked for.
	 * @param mixed      $tt_ids     New term taxonomy IDs.
	 * @param string     $taxonomy   Taxonomy.
	 * @param bool       $append     Whether terms were appended.
	 * @param array<int> $old_tt_ids Term taxonomy IDs before.
	 */
	public static function guard_type( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
		unset( $terms, $append );
		if ( 'product_type' !== $taxonomy || self::$restoring || ! self::supplier() ) {
			return;
		}
		$old = array_map( 'intval', (array) $old_tt_ids );
		$new = array_map( 'intval', (array) $tt_ids );
		sort( $old );
		sort( $new );
		if ( $old === $new ) {
			return;
		}
		$old_slugs = self::slugs( $old );
		$new_slugs = self::slugs( $new );
		if ( array() === $old && array( 'simple' ) === $new_slugs ) {
			return; // New supplier product: simple is allowed.
		}
		$restore = array() === $old ? array( 'simple' ) : $old_slugs;

		self::$restoring = true;
		wp_set_object_terms( (int) $object_id, $restore, 'product_type' );
		self::$restoring = false;
		if ( class_exists( '\WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::invalidate_cache_group( 'product_' . (int) $object_id );
		}
		AuditLog::record( 'product', (int) $object_id, 'type_blocked', implode( ',', $old_slugs ), implode( ',', $new_slugs ), 'product type kept' );
	}

	/**
	 * Term slugs for term taxonomy IDs.
	 *
	 * @param int[] $tt_ids Term taxonomy IDs.
	 * @return list<string>
	 */
	private static function slugs( array $tt_ids ): array {
		$slugs = array();
		foreach ( $tt_ids as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', $tt_id, 'product_type' );
			if ( $term instanceof \WP_Term ) {
				$slugs[] = $term->slug;
			}
		}
		return $slugs;
	}

	/**
	 * Never deletes a product's sizes because of a supplier save (WooCommerce deletes them when a product stops
	 * being "variable").
	 *
	 * @param mixed $delete Whether WooCommerce would delete them.
	 * @return mixed
	 */
	public static function keep_variations( $delete ) {
		return self::supplier() ? false : $delete;
	}

	/**
	 * Whether the current user is the product's supplier.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function owns_product( int $product_id ): bool {
		return 'product' === get_post_type( $product_id ) && (int) get_post_field( 'post_author', $product_id ) === get_current_user_id();
	}

	/**
	 * Object type for the log.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function object_type( int $post_id ): string {
		return 'product_variation' === get_post_type( $post_id ) ? 'variation' : 'product';
	}

	/**
	 * Records a cost a supplier sent: it waits for admin approval; the approved cost keeps applying until then.
	 *
	 * @param int    $object_id Product or variation ID (ownership already checked).
	 * @param string $raw       Typed value.
	 * @return bool False when the value was invalid.
	 */
	public static function submit_cost( int $object_id, string $raw ): bool {
		$parsed = ProductRules::parse_cost( $raw );
		if ( null === $parsed ) {
			return false;
		}
		$approved = (string) get_post_meta( $object_id, ProductRules::COST_META, true );
		$pending  = (string) get_post_meta( $object_id, ProductRules::PENDING_META, true );
		$decision = ProductRules::cost_decision( $approved, $pending, $parsed );
		if ( 'none' === $decision ) {
			return true;
		}
		self::$own_write = true;
		try {
			if ( 'withdraw' === $decision ) {
				delete_post_meta( $object_id, ProductRules::PENDING_META );
				delete_post_meta( $object_id, ProductRules::PENDING_AT_META );
				AuditLog::record( self::object_type( $object_id ), $object_id, 'cost_withdrawn', $pending, $approved, 'back to approved cost' );
			} else {
				update_post_meta( $object_id, ProductRules::PENDING_META, $parsed );
				update_post_meta( $object_id, ProductRules::PENDING_AT_META, (string) time() );
				AuditLog::record( self::object_type( $object_id ), $object_id, 'cost_proposed', $approved, $parsed, '' === $pending ? '' : 'replaces waiting ' . $pending );
			}
		} finally {
			self::$own_write = false;
		}
		return true;
	}

	/**
	 * Saves the cost field of a simple product after Dokan saved the form.
	 *
	 * @param mixed $product_id Product ID.
	 */
	public static function save_cost_from_form( $product_id ): void {
		$product_id = (int) $product_id;
		if ( ! self::supplier() || ! isset( $_POST[ self::NONCE . '_nonce' ], $_POST['supermall_cost'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! self::owns_product( $product_id ) ) {
			return;
		}
		if ( ! self::submit_cost( $product_id, sanitize_text_field( wp_unslash( $_POST['supermall_cost'] ) ) ) ) {
			self::flag_invalid();
		}
	}

	/**
	 * Saves the cost of each size of a product with sizes. Only sizes of this (owned) product are accepted.
	 *
	 * @param int $product_id Product ID (ownership already checked).
	 */
	private static function save_variation_costs( int $product_id ): void {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ], $_POST['supermall_cost_var'] ) || ! is_array( $_POST['supermall_cost_var'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		$invalid = false;
		foreach ( wp_unslash( $_POST['supermall_cost_var'] ) as $variation_id => $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below.
			$variation_id = absint( $variation_id );
			if ( 'product_variation' !== get_post_type( $variation_id ) || wp_get_post_parent_id( $variation_id ) !== $product_id ) {
				AuditLog::record( 'variation', $variation_id, 'cost_blocked', '', '', 'not a size of product ' . $product_id );
				continue;
			}
			if ( ! self::submit_cost( $variation_id, sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' ) ) ) {
				$invalid = true;
			}
		}
		if ( $invalid ) {
			self::flag_invalid();
		}
	}

	/**
	 * Remembers for one minute that the supplier's last cost was not a valid amount (shown on the form).
	 */
	private static function flag_invalid(): void {
		set_transient( 'supermall_cost_invalid_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	}

	/**
	 * Formats an amount in pesos.
	 *
	 * @param string $amount Amount.
	 */
	private static function peso( string $amount ): string {
		return '₱' . number_format( (float) $amount, 2 );
	}

	/**
	 * Status line for one cost.
	 *
	 * @param int $object_id Product or variation ID.
	 */
	private static function cost_status( int $object_id ): string {
		$approved = (string) get_post_meta( $object_id, ProductRules::COST_META, true );
		$pending  = (string) get_post_meta( $object_id, ProductRules::PENDING_META, true );
		$parts    = array();
		$parts[]  = '' === $approved
			? __( 'No cost approved yet.', 'supermall-core' )
			/* translators: %s: amount in pesos */
			: sprintf( __( 'Approved cost: %s.', 'supermall-core' ), self::peso( $approved ) );
		if ( '' !== $pending ) {
			$parts[] = '' === $approved
				/* translators: %s: amount in pesos */
				? sprintf( __( 'Waiting for approval: %s.', 'supermall-core' ), self::peso( $pending ) )
				/* translators: %s: amount in pesos */
				: sprintf( __( 'Waiting for approval: %s. Until then the approved cost applies.', 'supermall-core' ), self::peso( $pending ) );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Cost fields on Dokan's product form: one field, or one per size.
	 *
	 * @param mixed $post    Post.
	 * @param mixed $post_id Product ID (0 when new).
	 */
	public static function render_cost_fields( $post, $post_id ): void {
		unset( $post );
		$post_id = (int) $post_id;
		if ( ! self::supplier() || ( $post_id > 0 && ! self::owns_product( $post_id ) ) ) {
			return;
		}
		$product  = $post_id > 0 ? wc_get_product( $post_id ) : null;
		$user_key = 'supermall_cost_invalid_' . get_current_user_id();
		$invalid  = (bool) get_transient( $user_key );
		if ( $invalid ) {
			delete_transient( $user_key );
		}

		$sized = $product instanceof \WC_Product && $product->is_type( 'variable' );
		echo '<div class="supermall-cost' . ( $sized ? ' supermall-cost--sized' : '' ) . '">';
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		if ( $invalid ) {
			echo '<p class="supermall-cost__error" role="alert">' . esc_html__( 'A cost was not saved: enter an amount in pesos, for example 1250 or 1250.50.', 'supermall-core' ) . '</p>';
		}

		if ( $sized ) {
			echo '<p class="supermall-cost__intro">' . esc_html__( 'This product has sizes. The store manages its details and prices; here you can send your cost for each size. Other changes on this page are not saved for products with sizes.', 'supermall-core' ) . '</p>';
			echo '<table class="supermall-cost__table"><thead><tr><th scope="col">' . esc_html__( 'Size', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Retail price (set by the store)', 'supermall-core' ) . '</th><th scope="col">' . esc_html__( 'Your cost price (₱)', 'supermall-core' ) . '</th></tr></thead><tbody>';
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation instanceof \WC_Product_Variation ) {
					continue;
				}
				$field   = 'supermall_cost_var_' . $child_id;
				$pending = (string) get_post_meta( $child_id, ProductRules::PENDING_META, true );
				$value   = '' !== $pending ? $pending : (string) get_post_meta( $child_id, ProductRules::COST_META, true );
				$retail  = (string) $variation->get_price( 'edit' );
				printf(
					'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td>%3$s</td><td><input type="text" inputmode="decimal" class="dokan-form-control" id="%1$s" name="supermall_cost_var[%4$d]" value="%5$s" aria-describedby="%1$s_status"><small id="%1$s_status" class="supermall-cost__status">%6$s</small></td></tr>',
					esc_attr( $field ),
					esc_html( wc_get_formatted_variation( $variation, true, false, false ) ),
					esc_html( '' === $retail ? __( 'Not priced yet', 'supermall-core' ) : self::peso( $retail ) ),
					(int) $child_id,
					esc_attr( $value ),
					esc_html( self::cost_status( $child_id ) )
				);
			}
			echo '</tbody></table>';
		} else {
			$pending = $post_id > 0 ? (string) get_post_meta( $post_id, ProductRules::PENDING_META, true ) : '';
			$value   = '' !== $pending ? $pending : ( $post_id > 0 ? (string) get_post_meta( $post_id, ProductRules::COST_META, true ) : '' );
			echo '<p class="supermall-cost__note">' . esc_html__( 'The retail price and any sale are set by the store.', 'supermall-core' ) . '</p>';
			echo '<label for="supermall_cost" class="form-label">' . esc_html__( 'Your cost price (₱)', 'supermall-core' ) . '</label>';
			printf(
				'<input type="text" inputmode="decimal" class="dokan-form-control" id="supermall_cost" name="supermall_cost" value="%1$s" aria-describedby="supermall_cost_help">',
				esc_attr( $value )
			);
			echo '<p id="supermall_cost_help" class="supermall-cost__status">' . esc_html( $post_id > 0 ? self::cost_status( $post_id ) : __( 'What the store pays you for one unit. The store checks new costs before they apply.', 'supermall-core' ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Supplier product form: locks the retail price fields in the browser (the server enforces it regardless).
	 */
	public static function enqueue(): void {
		if ( ! self::supplier() || ! function_exists( 'dokan_is_seller_dashboard' ) || ! dokan_is_seller_dashboard() ) {
			return;
		}
		wp_enqueue_script(
			'supermall-supplier-products',
			plugins_url( 'assets/js/supplier-products.js', SUPERMALL_CORE_FILE ),
			array(),
			SUPERMALL_CORE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
}
