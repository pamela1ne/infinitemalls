<?php
/**
 * Visibility to AI answer engines and AI search (Phase 8 step 1b, AEO/GEO; owner decisions G1 and G2, 2026-12-15).
 *
 * - robots.txt: the AI crawlers below are named and get the same rules as every other crawler (owner decision G1:
 *   allow all, answer/search and training bots). Private pages stay blocked for them as for everyone. A crawler that
 *   robots.txt already names (for example through WordPress.com's "prevent third-party data sharing" setting) is left
 *   alone: that setting wins, and the SEO e2e reports it.
 * - llms.txt (Yoast SEO 29.1, switched on by migration 0018): pages are chosen by hand in Yoast (manual mode, with
 *   the Shop page always included) and private pages are removed even if picked; product and other link
 *   descriptions are plain text (Yoast printed raw HTML and shortcodes).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Seo;

/**
 * AI crawler rules and llms.txt content.
 */
final class AiVisibility {

	/**
	 * AI crawlers and control tokens named in robots.txt (as each operator documents its user agent). Answer and
	 * search fetchers first, then training crawlers.
	 */
	public const AI_AGENTS = array(
		'OAI-SearchBot',
		'ChatGPT-User',
		'Claude-SearchBot',
		'Claude-User',
		'PerplexityBot',
		'Perplexity-User',
		'DuckAssistBot',
		'MistralAI-User',
		'GPTBot',
		'ClaudeBot',
		'Google-Extended',
		'Applebot-Extended',
		'CCBot',
		'Meta-ExternalAgent',
		'Amazonbot',
	);

	/** Markers around the block this class adds. */
	public const BEGIN = '# BEGIN infinitemalls AI crawlers: allowed, same rules as all crawlers (Phase 8, owner decision G1)';
	public const END   = '# END infinitemalls AI crawlers';

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		// After Yoast SEO, which rebuilds robots.txt at priority 99999.
		add_filter( 'robots_txt', array( self::class, 'robots_txt' ), PHP_INT_MAX, 2 );
		add_filter( 'option_wpseo_llmstxt', array( self::class, 'llms_pages_option' ) );
		add_filter( 'wpseo_llmstxt_link_description', array( self::class, 'llms_description' ), 10, 3 );
	}

	/* ------------------------------------------------------------------ rules (pure, unit tested) */

	/**
	 * Rules (Allow/Disallow lines) of the group(s) for all crawlers ("User-agent: *"), in order.
	 *
	 * @param string $robots robots.txt text.
	 * @return string[]
	 */
	public static function star_rules( string $robots ): array {
		$rules    = array();
		$agents   = array();
		$in_rules = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $robots ) as $raw ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $raw ) );
			if ( '' === $line || ! str_contains( $line, ':' ) ) {
				continue;
			}
			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field                 = strtolower( $field );
			if ( 'user-agent' === $field ) {
				if ( $in_rules ) {
					$agents   = array();
					$in_rules = false;
				}
				$agents[] = $value;
			} elseif ( 'allow' === $field || 'disallow' === $field ) {
				$in_rules = true;
				// An empty "Disallow:" blocks nothing; it is not copied.
				if ( in_array( '*', $agents, true ) && '' !== $value ) {
					$rules[] = ( 'allow' === $field ? 'Allow' : 'Disallow' ) . ': ' . $value;
				}
			}
		}
		return array_values( array_unique( $rules ) );
	}

	/**
	 * User agents robots.txt already names (lower case).
	 *
	 * @param string $robots robots.txt text.
	 * @return string[]
	 */
	public static function named_agents( string $robots ): array {
		preg_match_all( '/^\s*user-agent\s*:\s*([^\s#]+)/im', $robots, $m );
		return array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
	}

	/**
	 * The robots.txt text with the AI crawler group added (once).
	 *
	 * @param string $robots robots.txt text.
	 */
	public static function with_ai_group( string $robots ): string {
		if ( str_contains( $robots, self::BEGIN ) ) {
			return $robots;
		}
		$named  = self::named_agents( $robots );
		$agents = array_values( array_filter( self::AI_AGENTS, static fn( $a ) => ! in_array( strtolower( $a ), $named, true ) ) );
		if ( array() === $agents ) {
			return $robots;
		}
		$rules = self::star_rules( $robots );
		if ( array() === $rules ) {
			$rules = array( 'Allow: /' );
		}
		$lines = array( '', self::BEGIN );
		foreach ( $agents as $agent ) {
			$lines[] = 'User-agent: ' . $agent;
		}
		$lines = array_merge( $lines, $rules, array( self::END, '' ) );
		return rtrim( $robots, "\r\n" ) . "\n" . implode( "\n", $lines );
	}

	/**
	 * Yoast llms.txt page choice: manual mode, Shop page included, private pages removed.
	 *
	 * @param mixed $value   Stored "wpseo_llmstxt" option.
	 * @param int   $shop    Shop page ID (0 if none).
	 * @param int[] $private_ids Private page IDs.
	 * @return mixed
	 */
	public static function llms_pages( $value, int $shop, array $private_ids ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value['llms_txt_selection_mode'] = 'manual';
		foreach ( array( 'about_us_page', 'contact_page', 'terms_page', 'privacy_policy_page', 'shop_page' ) as $slot ) {
			if ( isset( $value[ $slot ] ) && in_array( (int) $value[ $slot ], $private_ids, true ) ) {
				$value[ $slot ] = 0;
			}
		}
		if ( $shop > 0 && ! in_array( $shop, $private_ids, true ) ) {
			$value['shop_page'] = $shop;
		}
		$others                        = is_array( $value['other_included_pages'] ?? null ) ? $value['other_included_pages'] : array();
		$value['other_included_pages'] = array_values( array_filter( array_map( 'intval', $others ), static fn( $id ) => $id > 0 && ! in_array( $id, $private_ids, true ) ) );
		return $value;
	}

	/* ------------------------------------------------------------------ WordPress glue */

	/**
	 * Adds the AI crawler group to robots.txt for public sites.
	 *
	 * @param mixed $output robots.txt text.
	 * @param mixed $site_public Site is public ("1") or asks search engines not to index it.
	 * @return mixed
	 */
	public static function robots_txt( $output, $site_public = '1' ) {
		if ( ! is_string( $output ) || '0' === (string) $site_public ) {
			return $output;
		}
		return self::with_ai_group( $output );
	}

	/**
	 * Applies the llms.txt page rules to Yoast's stored choice.
	 *
	 * @param mixed $value Stored option.
	 * @return mixed
	 */
	public static function llms_pages_option( $value ) {
		$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		return self::llms_pages( $value, $shop, Seo::private_page_ids() );
	}

	/**
	 * Plain-text llms.txt link descriptions; products use the same text as their search description.
	 *
	 * @param mixed $description Yoast's description.
	 * @param mixed $post_id     Post ID.
	 * @param mixed $post_type   Post type.
	 * @return mixed
	 */
	public static function llms_description( $description, $post_id = 0, $post_type = '' ) {
		if ( 'product' === $post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $post_id );
			if ( $product instanceof \WC_Product ) {
				return Seo::describe( array( $product->get_short_description(), $product->get_description() ) );
			}
		}
		return is_string( $description ) ? Seo::describe( array( $description ) ) : $description;
	}
}
