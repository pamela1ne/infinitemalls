<?php
/**
 * Search suggestions while typing: REST endpoint, cache and front-end script.
 *
 * GET /wp-json/supermall/v1/suggest?q=... returns up to 6 products and 3 categories (public data only: name,
 * link, price text, thumbnail). Results are cached per term and the cache is invalidated by bumping a version
 * number whenever products or categories change. Requests are rate limited per client.
 *
 * APIs verified against WooCommerce 11.3.1: wc_get_products() with 'visibility' => 'search'
 * (WC_Product_Data_Store_CPT excludes "exclude-from-search"), WC_Product::get_price_html(), get_image_id().
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Search;

/**
 * Registers the endpoint, invalidation hooks and the script.
 */
final class Suggestions {

	public const NAMESPACE      = 'supermall/v1';
	public const ROUTE          = '/suggest';
	public const VERSION_OPTION = 'supermall_suggest_version';
	private const SCRIPT        = 'supermall-search-suggest';
	private const CACHE_TTL     = 600;
	private const MAX_PRODUCTS  = 6;
	private const MAX_TERMS     = 3;

	/**
	 * Hooks registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );

		// Invalidate cached suggestions when anything they show can change.
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_delete_product', 'woocommerce_trash_product', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ) as $hook ) {
			add_action( $hook, array( self::class, 'bump_version' ) );
		}
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		foreach ( array( 'created_product_cat', 'edited_product_cat', 'delete_product_cat' ) as $hook ) {
			add_action( $hook, array( self::class, 'bump_version' ) );
		}
	}

	/**
	 * Registers the public, read-only route.
	 */
	public function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle' ),
				// Public catalogue data only (what the shop pages already show); rate limited in handle().
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Endpoint callback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		$limiter = new RateLimiter( new TransientCounterStore(), 120, 60 ); // Generous: many PH mobile users share one IP (carrier NAT).
		if ( ! $limiter->allow( self::client_hash(), time() ) ) {
			return new \WP_Error( 'supermall_rate_limited', __( 'Too many requests. Please wait a moment.', 'supermall-core' ), array( 'status' => 429 ) );
		}

		$term = SuggestQuery::normalize( $request->get_param( 'q' ) );
		if ( null === $term ) {
			return $this->response(
				array(
					'products'   => array(),
					'categories' => array(),
				)
			);
		}

		$key  = SuggestQuery::cache_key( $term, (int) get_option( self::VERSION_OPTION, 1 ) );
		$data = get_transient( $key );
		if ( ! is_array( $data ) ) {
			$data = array(
				'products'   => $this->products( $term ),
				'categories' => $this->categories( $term ),
			);
			set_transient( $key, $data, self::CACHE_TTL );
		}
		return $this->response( $data );
	}

	/**
	 * Matching published products that are visible in search.
	 *
	 * @param string $term Normalised term.
	 * @return array<int, array{name: string, url: string, price: string, image: string}>
	 */
	private function products( string $term ): array {
		$products = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'search',
				's'          => $term,
				'limit'      => self::MAX_PRODUCTS,
				'orderby'    => 'relevance',
				'return'     => 'objects',
			)
		);
		$out      = array();
		foreach ( is_array( $products ) ? $products : array() as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$image_id = (int) $product->get_image_id();
			$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_gallery_thumbnail' ) : false;
			$out[]    = array(
				'name'  => wp_strip_all_tags( $product->get_name() ),
				'url'   => (string) get_permalink( $product->get_id() ),
				'price' => self::price_text( (string) $product->get_price_html() ),
				'image' => $image ? (string) $image : (string) wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' ),
			);
		}
		return $out;
	}

	/**
	 * Matching categories that have products.
	 *
	 * @param string $term Normalised term.
	 * @return array<int, array{name: string, url: string}>
	 */
	private function categories( string $term ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'name__like' => $term,
				'hide_empty' => true,
				'number'     => self::MAX_TERMS,
				'exclude'    => array( (int) get_option( 'default_product_cat', 0 ) ),
			)
		);
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $cat ) {
			$link = get_term_link( $cat );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$out[] = array(
				'name' => html_entity_decode( $cat->name, ENT_QUOTES, 'UTF-8' ),
				'url'  => $link,
			);
		}
		return $out;
	}

	/**
	 * Price HTML as plain text, e.g. "₱100.00 – ₱1,950.00"; sale prices keep only the current price.
	 *
	 * @param string $html Price HTML.
	 */
	public static function price_text( string $html ): string {
		$html = preg_replace( '#<del[^>]*>.*?</del>#s', '', $html ) ?? '';
		$html = preg_replace( '#<span class="screen-reader-text">.*?</span>#s', '', $html ) ?? '';
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) ?? '' );
	}

	/**
	 * Response with short public caching allowed.
	 *
	 * @param array<string, mixed> $data Data.
	 */
	private function response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}

	/**
	 * Salted hash of the client address; the raw address is never stored.
	 */
	private static function client_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return wp_hash( 'sm-suggest|' . $ip );
	}

	/**
	 * Invalidates all cached suggestions.
	 */
	public static function bump_version(): void {
		update_option( self::VERSION_OPTION, (int) get_option( self::VERSION_OPTION, 1 ) + 1, false );
	}

	/**
	 * Products published, unpublished or trashed.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_status_change( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && 'product' === $post->post_type ) {
			self::bump_version();
		}
	}

	/**
	 * Front-end script (small, deferred, no dependencies).
	 */
	public function enqueue(): void {
		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'assets/js/search-suggest.js', SUPERMALL_CORE_FILE ),
			array(),
			SUPERMALL_CORE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			self::SCRIPT,
			'window.smSuggest = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( self::NAMESPACE . self::ROUTE ) ),
					'labels'   => array(
						'products'   => __( 'Products', 'supermall-core' ),
						'categories' => __( 'Categories', 'supermall-core' ),
						'none'       => __( 'No matches. Press Enter to search.', 'supermall-core' ),
						/* translators: %d: number of suggestions shown. */
						'count'      => __( '%d suggestions available. Use up and down arrows to choose.', 'supermall-core' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
