<?php
/**
 * Supplier cost on the wp-admin product screens (Phase 6 step 3).
 *
 * The product edit screen shows, for a simple product and for each size of a product with sizes: the approved
 * supplier cost (admins may set it directly), a cost waiting for approval with Approve / Reject, and the store margin
 * at the current retail price. The products list gets a "Cost" column. Every change is written to the audit log.
 * Only users who can manage WooCommerce see or change costs.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

use Supermall\Audit\AuditLog;
use Supermall\Suppliers\ProductRules;

/**
 * Admin cost fields, approval and list column.
 */
final class ProductCost {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_product_options_pricing', array( self::class, 'render_product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_product' ) );
		add_action( 'woocommerce_variation_options_pricing', array( self::class, 'render_variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( self::class, 'save_variation' ), 10, 2 );
		add_filter( 'manage_edit-product_columns', array( self::class, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'column_style' ) );
	}

	/**
	 * Gives the Cost column room in the products list.
	 */
	public static function column_style(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}
		wp_register_style( 'supermall-admin-cost', false, array(), SUPERMALL_CORE_VERSION );
		wp_enqueue_style( 'supermall-admin-cost' );
		wp_add_inline_style( 'supermall-admin-cost', '.wp-list-table .column-supermall_cost{width:11em}.wp-list-table .column-supermall_cost mark{background:#fef3c7;color:#78350f;padding:0 .25em}' );
	}

	/**
	 * Whether the current user may see and change costs.
	 */
	private static function allowed(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Applies an admin's cost change to a product or variation.
	 *
	 * @param int    $object_id Post ID.
	 * @param string $action    'approve', 'reject' or ''.
	 * @param string $raw       Value typed in the approved-cost field.
	 * @param string $note      Change-log note for a cost set directly.
	 * @return bool False when the typed cost was invalid (nothing changed for it).
	 */
	public static function apply( int $object_id, string $action, string $raw, string $note = 'set by admin' ): bool {
		$type     = 'product_variation' === get_post_type( $object_id ) ? 'variation' : 'product';
		$approved = (string) get_post_meta( $object_id, ProductRules::COST_META, true );
		$pending  = (string) get_post_meta( $object_id, ProductRules::PENDING_META, true );

		if ( 'approve' === $action && '' !== $pending ) {
			update_post_meta( $object_id, ProductRules::COST_META, $pending );
			delete_post_meta( $object_id, ProductRules::PENDING_META );
			delete_post_meta( $object_id, ProductRules::PENDING_AT_META );
			AuditLog::record( $type, $object_id, 'cost_approved', $approved, $pending );
			return true;
		}
		if ( 'reject' === $action && '' !== $pending ) {
			delete_post_meta( $object_id, ProductRules::PENDING_META );
			delete_post_meta( $object_id, ProductRules::PENDING_AT_META );
			AuditLog::record( $type, $object_id, 'cost_rejected', $approved, $pending );
			return true;
		}

		$parsed = ProductRules::parse_cost( $raw );
		if ( null === $parsed ) {
			return false;
		}
		if ( '' === $parsed || ProductRules::same_value( $parsed, $approved ) ) {
			return true; // Clearing an approved cost is not offered: earnings history depends on it.
		}
		update_post_meta( $object_id, ProductRules::COST_META, $parsed );
		AuditLog::record( $type, $object_id, 'cost_set', $approved, $parsed, $note );
		if ( '' !== $pending && ProductRules::same_value( $parsed, $pending ) ) {
			delete_post_meta( $object_id, ProductRules::PENDING_META );
			delete_post_meta( $object_id, ProductRules::PENDING_AT_META );
		}
		return true;
	}

	/**
	 * Margin text for a retail price and cost.
	 *
	 * @param string $retail Price customers pay.
	 * @param string $cost   Approved cost.
	 */
	public static function margin_text( string $retail, string $cost ): string {
		$margin = ProductRules::margin( $retail, $cost );
		if ( null === $margin ) {
			return '' === $cost ? __( 'Cost missing', 'supermall-core' ) : __( 'No retail price yet', 'supermall-core' );
		}
		/* translators: 1: margin in pesos, 2: margin as a percentage of retail */
		return sprintf( __( 'Margin %1$s (%2$s%%)', 'supermall-core' ), ( $margin['amount'] < 0 ? '−₱' : '₱' ) . number_format( abs( $margin['amount'] ), 2 ), ( $margin['percent'] < 0 ? '−' : '' ) . number_format( abs( $margin['percent'] ), 1 ) );
	}

	/**
	 * Shared field markup.
	 *
	 * @param int    $object_id Product or variation ID.
	 * @param string $cost_name Name of the approved-cost input.
	 * @param string $act_name  Name of the approve/reject select.
	 * @param string $retail    Current retail price.
	 */
	private static function fields( int $object_id, string $cost_name, string $act_name, string $retail ): void {
		$approved = (string) get_post_meta( $object_id, ProductRules::COST_META, true );
		$pending  = (string) get_post_meta( $object_id, ProductRules::PENDING_META, true );
		$sent_at  = (int) get_post_meta( $object_id, ProductRules::PENDING_AT_META, true );
		$id       = 'supermall_cost_' . $object_id;

		echo '<p class="form-field supermall-admin-cost">';
		printf( '<label for="%1$s">%2$s</label>', esc_attr( $id ), esc_html__( 'Supplier cost (₱)', 'supermall-core' ) );
		printf(
			'<input type="text" class="short wc_input_price" inputmode="decimal" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s"> ',
			esc_attr( $id ),
			esc_attr( $cost_name ),
			esc_attr( $approved ),
			esc_attr__( 'Not set', 'supermall-core' )
		);
		echo '<span class="description">' . esc_html( self::margin_text( $retail, $approved ) ) . '</span>';
		echo '</p>';

		if ( '' !== $pending ) {
			echo '<p class="form-field supermall-admin-cost-pending">';
			printf( '<label for="%1$s_act">%2$s</label>', esc_attr( $id ), esc_html__( 'Cost waiting for approval', 'supermall-core' ) );
			printf(
				/* translators: 1: amount in pesos, 2: date sent, 3: margin text at that cost */
				esc_html__( '%1$s, sent %2$s. %3$s at this cost.', 'supermall-core' ),
				esc_html( '₱' . number_format( (float) $pending, 2 ) ),
				esc_html( $sent_at > 0 ? (string) wp_date( 'j M Y, g:i a', $sent_at ) : '—' ),
				esc_html( self::margin_text( $retail, $pending ) )
			);
			printf(
				' <select id="%1$s_act" name="%2$s"><option value="">%3$s</option><option value="approve">%4$s</option><option value="reject">%5$s</option></select>',
				esc_attr( $id ),
				esc_attr( $act_name ),
				esc_html__( 'Decide later', 'supermall-core' ),
				esc_html__( 'Approve', 'supermall-core' ),
				esc_html__( 'Reject', 'supermall-core' )
			);
			echo '</p>';
		}
	}

	/**
	 * Cost fields on the General tab of a simple product.
	 */
	public static function render_product_fields(): void {
		global $post;
		if ( ! self::allowed() || ! $post instanceof \WP_Post ) {
			return;
		}
		echo '<div class="options_group show_if_simple">';
		wp_nonce_field( 'supermall_admin_cost', 'supermall_admin_cost_nonce' );
		self::fields( (int) $post->ID, 'supermall_cost', 'supermall_cost_action', (string) get_post_meta( $post->ID, '_price', true ) );
		echo '</div>';
	}

	/**
	 * Saves the simple product cost fields (WooCommerce has checked its own nonce and edit rights).
	 *
	 * @param mixed $product Product being saved.
	 */
	public static function save_product( $product ): void {
		if ( ! $product instanceof \WC_Product || ! self::allowed() || ! isset( $_POST['supermall_admin_cost_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['supermall_admin_cost_nonce'] ) ), 'supermall_admin_cost' ) ) {
			return;
		}
		$action = isset( $_POST['supermall_cost_action'] ) ? sanitize_key( wp_unslash( $_POST['supermall_cost_action'] ) ) : '';
		$raw    = isset( $_POST['supermall_cost'] ) ? sanitize_text_field( wp_unslash( $_POST['supermall_cost'] ) ) : '';
		if ( ! self::apply( $product->get_id(), $action, $raw ) && class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( __( 'Supplier cost not saved: enter an amount in pesos, for example 1250 or 1250.50.', 'supermall-core' ) );
		}
	}

	/**
	 * Cost fields for one size.
	 *
	 * @param mixed $loop           Row index.
	 * @param mixed $variation_data Unused.
	 * @param mixed $variation      Variation post.
	 */
	public static function render_variation_fields( $loop, $variation_data, $variation ): void {
		unset( $variation_data );
		if ( ! self::allowed() || ! $variation instanceof \WP_Post ) {
			return;
		}
		$i = (int) $loop;
		echo '<div class="supermall-admin-cost-variation">';
		self::fields( (int) $variation->ID, 'supermall_cost_v[' . $i . ']', 'supermall_cost_action_v[' . $i . ']', (string) get_post_meta( $variation->ID, '_price', true ) );
		echo '</div>';
	}

	/**
	 * Saves the cost fields for one size (WooCommerce has checked the save-variations nonce and edit rights).
	 *
	 * @param mixed $variation_id Variation ID.
	 * @param mixed $i            Row index.
	 */
	public static function save_variation( $variation_id, $i ): void {
		// This action also runs for REST and import saves; only the product screen's variations form carries the fields.
		if ( ! self::allowed() || ! wp_doing_ajax() || ! isset( $_POST['security'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['security'] ) ), 'save-variations' ) ) {
			return;
		}
		$i      = (int) $i;
		$costs  = isset( $_POST['supermall_cost_v'] ) && is_array( $_POST['supermall_cost_v'] ) ? wp_unslash( $_POST['supermall_cost_v'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the one value used is sanitised below.
		$acts   = isset( $_POST['supermall_cost_action_v'] ) && is_array( $_POST['supermall_cost_action_v'] ) ? wp_unslash( $_POST['supermall_cost_action_v'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the one value used is sanitised below.
		$raw    = isset( $costs[ $i ] ) && is_scalar( $costs[ $i ] ) ? sanitize_text_field( (string) $costs[ $i ] ) : '';
		$action = isset( $acts[ $i ] ) && is_scalar( $acts[ $i ] ) ? sanitize_key( (string) $acts[ $i ] ) : '';
		if ( ! self::apply( (int) $variation_id, $action, $raw ) && class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( __( 'A size\'s supplier cost was not saved: enter an amount in pesos.', 'supermall-core' ) );
		}
	}

	/**
	 * Adds the Cost column after Price.
	 *
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public static function add_column( $columns ) {
		if ( ! is_array( $columns ) || ! self::allowed() ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'price' === $key ) {
				$out['supermall_cost'] = __( 'Cost', 'supermall-core' );
			}
		}
		if ( ! isset( $out['supermall_cost'] ) ) {
			$out['supermall_cost'] = __( 'Cost', 'supermall-core' );
		}
		return $out;
	}

	/**
	 * Cost column: cost and margin, "Cost missing", and whether a change waits for approval.
	 *
	 * @param mixed $column  Column key.
	 * @param mixed $post_id Product ID.
	 */
	public static function render_column( $column, $post_id ): void {
		if ( 'supermall_cost' !== $column || ! self::allowed() ) {
			return;
		}
		$post_id = (int) $post_id;
		$product = wc_get_product( $post_id );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$ids = $product->is_type( 'variable' ) ? $product->get_children() : array( $post_id );
		if ( $product->is_type( 'variable' ) ) {
			$missing = 0;
			$waiting = 0;
			foreach ( $ids as $id ) {
				$missing += '' === (string) get_post_meta( $id, ProductRules::COST_META, true ) ? 1 : 0;
				$waiting += '' !== (string) get_post_meta( $id, ProductRules::PENDING_META, true ) ? 1 : 0;
			}
			/* translators: %d: number of sizes */
			echo esc_html( sprintf( _n( '%d size', '%d sizes', count( $ids ), 'supermall-core' ), count( $ids ) ) );
			if ( $missing > 0 ) {
				/* translators: %d: number of sizes without a cost */
				echo '<br><mark class="supermall-cost-missing">' . esc_html( sprintf( __( 'Cost missing: %d', 'supermall-core' ), $missing ) ) . '</mark>';
			}
			if ( $waiting > 0 ) {
				/* translators: %d: number of sizes with a cost waiting for approval */
				echo '<br><mark class="supermall-cost-waiting">' . esc_html( sprintf( __( 'Waiting for approval: %d', 'supermall-core' ), $waiting ) ) . '</mark>';
			}
			return;
		}
		$cost    = (string) get_post_meta( $post_id, ProductRules::COST_META, true );
		$pending = (string) get_post_meta( $post_id, ProductRules::PENDING_META, true );
		if ( '' === $cost ) {
			echo '<mark class="supermall-cost-missing">' . esc_html__( 'Cost missing', 'supermall-core' ) . '</mark>';
		} else {
			echo esc_html( '₱' . number_format( (float) $cost, 2 ) ) . '<br><small>' . esc_html( self::margin_text( (string) $product->get_price( 'edit' ), $cost ) ) . '</small>';
		}
		if ( '' !== $pending ) {
			/* translators: %s: amount in pesos */
			echo '<br><mark class="supermall-cost-waiting">' . esc_html( sprintf( __( 'Waiting for approval: %s', 'supermall-core' ), '₱' . number_format( (float) $pending, 2 ) ) ) . '</mark>';
		}
	}
}
