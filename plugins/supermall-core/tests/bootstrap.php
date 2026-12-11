<?php
require __DIR__ . '/../vendor/autoload.php';

// Translation stub so pure-logic classes that build labels can be unit tested without WordPress.
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string { // phpcs:ignore
		return $text;
	}
}
