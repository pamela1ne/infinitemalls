<?php
/**
 * LOCAL TESTING ONLY: permanently deletes every product and variation of one import batch.
 * On the live site use wp-admin → Products → "Import batch" filter → Move to Trash instead.
 * Usage: wp eval-file /seed/delete-import-batch.php BATCH
 *
 * @package Supermall
 */

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.DB -- WP-CLI test helper, local only.

global $wpdb;
$batch = $args[0] ?? '';
if ( '' === $batch ) {
	WP_CLI::error( 'Batch tag required.' );
}
$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sm_import_batch' AND meta_value = %s", $batch ) );
$n   = 0;
foreach ( $ids as $id ) {
	$product = wc_get_product( (int) $id );
	if ( $product ) {
		$product->delete( true );
		++$n;
	}
}
WP_CLI::success( "Deleted $n products/variations of batch $batch." );
