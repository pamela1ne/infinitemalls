<?php
require __DIR__ . '/../vendor/autoload.php';

// Translation stub so pure-logic classes that build labels can be unit tested without WordPress.
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string { // phpcs:ignore
		return $text;
	}
}

// Minimal stubs for URL and escaping helpers used by pure-logic classes.
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( string $key, string $value, string $url ): string { // phpcs:ignore
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string { // phpcs:ignore
		return htmlspecialchars( $url, ENT_QUOTES );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( string $text, string $domain = 'default' ): string { // phpcs:ignore
		return htmlspecialchars( $text, ENT_QUOTES );
	}
}
