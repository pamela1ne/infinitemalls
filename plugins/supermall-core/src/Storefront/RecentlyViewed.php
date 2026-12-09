<?php
/**
 * "Recently viewed" products row.
 *
 * The shopper's history is kept only in their own browser (localStorage: product IDs, max 12). Product names,
 * prices and images are fetched fresh from WooCommerce's public Store API (GET /wc/store/v1/products?include=...),
 * so prices are never stale and hidden/deleted products drop out. Nothing is stored on the server.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Registers block supermall/recently-viewed with its script and style (loaded only where the block renders).
 */
final class RecentlyViewed {

	private const HANDLE = 'supermall-recently-viewed';

	/**
	 * Hooks registration.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Registers assets and the block.
	 */
	public function register_block(): void {
		wp_register_script(
			self::HANDLE,
			plugins_url( 'assets/js/recently-viewed.js', SUPERMALL_CORE_FILE ),
			array(),
			SUPERMALL_CORE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_style(
			self::HANDLE,
			plugins_url( 'assets/css/recently-viewed.css', SUPERMALL_CORE_FILE ),
			array(),
			SUPERMALL_CORE_VERSION
		);
		register_block_type(
			'supermall/recently-viewed',
			array(
				'api_version'     => 3,
				'title'           => __( 'Recently viewed products', 'supermall-core' ),
				'category'        => 'widgets',
				'editor_script'   => 'supermall-blocks-editor',
				'style_handles'   => array( self::HANDLE ),
				'render_callback' => array( $this, 'render' ),
				'supports'        => array( 'html' => false ),
			)
		);
	}

	/**
	 * Empty, hidden container that the script fills. On a product page it also records that product.
	 */
	public function render(): string {
		wp_enqueue_script( self::HANDLE );
		$current = is_singular( 'product' ) ? (int) get_queried_object_id() : 0;
		$config  = array(
			'api'         => esc_url_raw( rest_url( 'wc/store/v1/products' ) ),
			'placeholder' => function_exists( 'wc_placeholder_img_src' ) ? esc_url_raw( wc_placeholder_img_src( 'woocommerce_thumbnail' ) ) : '',
		);

		return sprintf(
			'<section class="sm-section sm-recent" data-sm-recent data-current="%1$d" data-config="%2$s" hidden aria-labelledby="sm-recent-title">'
			. '<div class="sm-recent__head"><h2 class="sm-section__title" id="sm-recent-title">%3$s</h2>'
			. '<button type="button" class="sm-recent__clear">%4$s</button></div>'
			. '<ul class="sm-recent__list" role="list"></ul></section>',
			$current,
			esc_attr( (string) wp_json_encode( $config ) ),
			esc_html__( 'Recently viewed', 'supermall-core' ),
			esc_html__( 'Clear history', 'supermall-core' )
		);
	}
}
