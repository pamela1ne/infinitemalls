<?php
/**
 * "Import batch" filter on wp-admin → Products, so one import can be reviewed or trashed in one go.
 *
 * Every row of a new-product file carries the batch tag in the meta column "_sm_import_batch" (see
 * docs/import/README.md). Selecting a batch narrows the list; WordPress's own bulk "Move to Trash" then
 * removes it, and the Trash can restore it. Read-only filter: it never widens what a user can see.
 *
 * Hooks verified against WordPress 6.9 (restrict_manage_posts, pre_get_posts).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

/**
 * Batch dropdown and query filter for the product list.
 */
final class ImportBatchFilter {

	public const META_KEY   = '_sm_import_batch';
	public const QUERY_VAR  = 'sm_batch';
	public const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hook in.
	 */
	public function register(): void {
		add_action( 'restrict_manage_posts', array( $this, 'dropdown' ), 20, 1 );
		add_action( 'pre_get_posts', array( $this, 'filter' ) );
	}

	/**
	 * A batch tag in the format the import checker enforces, or null.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function normalize( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = strtolower( trim( $value ) );
		return 1 === preg_match( '/^[a-z0-9][a-z0-9-]{2,39}$/', $value ) ? $value : null;
	}

	/**
	 * Dropdown above the product list.
	 *
	 * @param string $post_type Current list's post type.
	 */
	public function dropdown( $post_type ): void {
		if ( 'product' !== $post_type || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$batches = $this->batches();
		if ( array() === $batches ) {
			return;
		}
		$current = self::normalize( wp_unslash( $_GET[ self::QUERY_VAR ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list filter; validated by normalize().

		echo '<label class="screen-reader-text" for="sm-batch-filter">' . esc_html__( 'Filter by import batch', 'supermall-core' ) . '</label>';
		echo '<select name="' . esc_attr( self::QUERY_VAR ) . '" id="sm-batch-filter">';
		echo '<option value="">' . esc_html__( 'All import batches', 'supermall-core' ) . '</option>';
		foreach ( $batches as $batch ) {
			echo '<option value="' . esc_attr( $batch ) . '"' . selected( $current, $batch, false ) . '>' . esc_html( $batch ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Narrow the admin product list to one batch.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function filter( $query ): void {
		if ( ! is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( 'product' !== $query->get( 'post_type' ) || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$batch = self::normalize( wp_unslash( $_GET[ self::QUERY_VAR ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list filter; validated by normalize().
		if ( null === $batch ) {
			return;
		}
		$meta   = $query->get( 'meta_query' );
		$meta   = is_array( $meta ) ? $meta : array();
		$meta[] = array(
			'key'   => self::META_KEY,
			'value' => $batch,
		);
		$query->set( 'meta_query', $meta );
	}

	/**
	 * Most recent batch tags (newest first, at most 50).
	 *
	 * @return string[]
	 */
	private function batches(): array {
		global $wpdb;
		// Admin screen only; meta_key is indexed. Values are re-validated before output.
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY meta_value ORDER BY MAX(meta_id) DESC LIMIT 50",
				self::META_KEY
			)
		);
		return array_values( array_filter( array_map( array( self::class, 'normalize' ), (array) $rows ) ) );
	}
}
