<?php
/**
 * Dependency checks.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core;

/**
 * Checks that WooCommerce and Dokan are active.
 */
final class Dependencies {

	/**
	 * Whether all required plugins are loaded.
	 */
	public function met(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'dokan' );
	}

	/**
	 * Admin notice when a dependency is missing.
	 */
	public function render_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Supermall Core needs WooCommerce and Dokan to be active. Its features are paused until they are.', 'supermall-core' )
		);
	}
}
