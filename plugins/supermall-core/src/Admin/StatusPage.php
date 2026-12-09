<?php
/**
 * Admin page: WooCommerce → Supermall Status.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

use Supermall\Core\Status;
use Supermall\Plugin;

/**
 * Read-only status page for administrators.
 */
final class StatusPage {

	private const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hooks the menu entry.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 99 );
	}

	/**
	 * Adds the submenu.
	 */
	public function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Supermall Status', 'supermall-core' ),
			__( 'Supermall Status', 'supermall-core' ),
			self::CAPABILITY,
			'supermall-status',
			array( $this, 'render' )
		);
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'supermall-core' ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Supermall Status', 'supermall-core' ) . '</h1>';

		echo '<h2>' . esc_html__( 'Environment', 'supermall-core' ) . '</h2><table class="widefat striped"><tbody>';
		foreach ( Status::collect() as $key => $value ) {
			printf(
				'<tr><th scope="row">%s</th><td><code>%s</code></td></tr>',
				esc_html( $key ),
				esc_html( (string) wp_json_encode( $value ) )
			);
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Applied settings migrations', 'supermall-core' ) . '</h2><table class="widefat striped"><thead><tr><th>ID</th><th>'
			. esc_html__( 'Applied', 'supermall-core' ) . '</th><th>' . esc_html__( 'Changes (old → new)', 'supermall-core' ) . '</th></tr></thead><tbody>';
		foreach ( Plugin::runner()->applied() as $id => $entry ) {
			$lines = array();
			foreach ( $entry['changes'] as $change ) {
				$lines[] = $change['option'] . ( null !== $change['key'] ? '[' . $change['key'] . ']' : '' ) . ': '
					. wp_json_encode( $change['old'] ) . ' → ' . wp_json_encode( $change['new'] );
			}
			printf(
				'<tr><td><code>%s</code><br>%s</td><td>%s</td><td><pre style="white-space:pre-wrap">%s</pre></td></tr>',
				esc_html( (string) $id ),
				esc_html( $entry['description'] ),
				esc_html( wp_date( 'Y-m-d H:i', (int) $entry['applied_at'] ) ),
				esc_html( array() === $lines ? '(no changes needed)' : implode( "\n", $lines ) )
			);
		}
		echo '</tbody></table></div>';
	}
}
