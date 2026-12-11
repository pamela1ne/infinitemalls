<?php
/**
 * Supermall theme setup.
 *
 * @package Supermall
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'woocommerce' );
		add_theme_support( 'wp-block-styles' );
		add_theme_support( 'responsive-embeds' );
		add_editor_style( array( 'assets/css/theme.css', 'assets/css/product.css', 'assets/css/commerce.css' ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$version = (string) wp_get_theme()->get( 'Version' );
		// Production uses the minified build (scripts/build-theme.sh); fall back to the source file.
		$file = file_exists( get_theme_file_path( 'assets/css/theme.min.css' ) ) ? 'assets/css/theme.min.css' : 'assets/css/theme.css';
		wp_enqueue_style( 'supermall', get_theme_file_uri( $file ), array(), $version );

		// Product page styles are kept out of the global stylesheet to stay within the CSS budget.
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product_css = file_exists( get_theme_file_path( 'assets/css/product.min.css' ) ) ? 'assets/css/product.min.css' : 'assets/css/product.css';
			wp_enqueue_style( 'supermall-product', get_theme_file_uri( $product_css ), array( 'supermall' ), $version );
		}

		// Cart, checkout and My Account styles, same reasoning.
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			$commerce_css = file_exists( get_theme_file_path( 'assets/css/commerce.min.css' ) ) ? 'assets/css/commerce.min.css' : 'assets/css/commerce.css';
			wp_enqueue_style( 'supermall-commerce', get_theme_file_uri( $commerce_css ), array( 'supermall' ), $version );
		}
	}
);

// Preload the one self-hosted font file (theme.json registers it with font-display: swap).
add_action(
	'wp_head',
	static function (): void {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( get_theme_file_uri( 'assets/fonts/urbanist-latin-wght.woff2' ) )
		);
	},
	1
);

// Product search: the header search form only searches products.
add_filter(
	'render_block_core/search',
	static function ( string $html, array $block ): string {
		if ( ! empty( $block['attrs']['className'] ) && str_contains( (string) $block['attrs']['className'], 'sm-search' ) && ! str_contains( $html, 'name="post_type"' ) ) {
			$html = str_replace( '</form>', '<input type="hidden" name="post_type" value="product" /></form>', $html );
		}
		return $html;
	},
	10,
	2
);
