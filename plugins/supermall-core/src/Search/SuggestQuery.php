<?php
/**
 * Normalises what a shopper typed into the search box.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Search;

/**
 * Pure helpers (no WordPress calls) so they can be unit-tested.
 */
final class SuggestQuery {

	public const MIN_LENGTH = 2;
	public const MAX_LENGTH = 64;

	/**
	 * Cleans the term: strips tags and control characters, collapses spaces, trims, caps the length.
	 * Returns null when it is too short to search.
	 *
	 * @param mixed $raw Raw input.
	 */
	public static function normalize( $raw ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$term = preg_replace( '/<[^>]*>/', ' ', $raw ) ?? '';
		$term = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $term ) ?? '';
		$term = trim( preg_replace( '/\s+/u', ' ', $term ) ?? '' );
		if ( mb_strlen( $term ) < self::MIN_LENGTH ) {
			return null;
		}
		return mb_substr( $term, 0, self::MAX_LENGTH );
	}

	/**
	 * Cache key for a normalised term and cache version (case-insensitive).
	 *
	 * @param string $term    Normalised term.
	 * @param int    $version Cache version.
	 */
	public static function cache_key( string $term, int $version ): string {
		return 'sm_sugg_' . $version . '_' . md5( mb_strtolower( $term ) );
	}
}
