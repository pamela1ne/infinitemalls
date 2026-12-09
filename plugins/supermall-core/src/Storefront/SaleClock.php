<?php
/**
 * Finds when the nearest active product sale ends (for the Flash Deals countdown).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Reads WooCommerce's scheduled sale dates (`_sale_price_dates_from/_to`, unix timestamps).
 */
final class SaleClock {

	private const CACHE_GROUP = 'supermall';

	/**
	 * Unix timestamp of the soonest end among sales running now, or null if none has an end date.
	 *
	 * @param int|null $now Current time (for tests).
	 */
	public static function next_sale_end( ?int $now = null ): ?int {
		global $wpdb;

		$now    = $now ?? time();
		$bucket = (int) floor( $now / 300 ); // Re-evaluate at most every 5 minutes.
		$key    = 'next_sale_end:' . $bucket . ':' . wp_cache_get_last_changed( 'posts' );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return 0 === $cached ? null : (int) $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached above; no API returns MIN() over sale dates.
		$end = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN( CAST( pto.meta_value AS UNSIGNED ) )
				FROM {$wpdb->postmeta} pto
				INNER JOIN {$wpdb->posts} p ON p.ID = pto.post_id
				LEFT JOIN {$wpdb->postmeta} pfrom ON pfrom.post_id = pto.post_id AND pfrom.meta_key = '_sale_price_dates_from'
				WHERE pto.meta_key = '_sale_price_dates_to'
				AND pto.meta_value <> ''
				AND CAST( pto.meta_value AS UNSIGNED ) > %d
				AND ( pfrom.meta_value IS NULL OR pfrom.meta_value = '' OR CAST( pfrom.meta_value AS UNSIGNED ) <= %d )
				AND p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status = 'publish'",
				$now,
				$now
			)
		);

		$result = is_numeric( $end ) ? (int) $end : 0;
		wp_cache_set( $key, $result, self::CACHE_GROUP, 300 );
		return 0 === $result ? null : $result;
	}
}
