<?php
/**
 * SEO foundation (Phase 8 step 1).
 *
 * Works with Yoast SEO free 29.1 (hooks checked against its source, 2026-12-15) and keeps the private-page rules
 * when Yoast is off (WordPress's own robots tag and sitemaps):
 * - cart, checkout, account, the supplier dashboard and every Dokan page: noindex and out of every sitemap;
 * - filter, price, rating and sort URLs of the catalogue: "noindex, follow" (the canonical already points to the
 *   unfiltered page);
 * - Yoast settings that protect suppliers and the admin are enforced in code: no author, date or attachment pages,
 *   so no author sitemap (it listed the admin's login, step 0); the site represents the company (never a person
 *   user), named after the site when no name is set;
 * - a plain-text description when none is written (product short description, else its description; category
 *   description; the site tagline on the home page);
 * - products shared as "product" with price and availability;
 * - no author tag on blog posts (Yoast printed the admin's display name, found by the step 1 e2e);
 * - structured data never names a person: Yoast's Person pieces and author references are removed (WooCommerce's
 *   Product keeps the store as seller);
 * Product photos without alt text already get the product name from WooCommerce (checked by the e2e, not
 * repeated here).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Seo;

/**
 * Search engine output rules.
 */
final class Seo {

	/** Longest description, in characters (search results show about 155). */
	public const DESCRIPTION_MAX = 155;

	/** Query keys that make a catalogue page a filtered or re-sorted copy. */
	public const FILTER_KEYS = array( 'min_price', 'max_price', 'rating_filter', 'orderby', 'order' );

	/** Query key prefixes for WooCommerce's attribute and stock filters. */
	public const FILTER_PREFIXES = array( 'filter_', 'query_type_' );

	/**
	 * Yoast "Search appearance" values enforced in code (the wp-admin fields show them and cannot change them).
	 */
	public const YOAST_TITLES = array(
		'disable-author'          => true,
		'disable-date'            => true,
		'disable-attachment'      => true,
		'separator'               => 'sc-ndash',
		'company_or_person'       => 'company',
		// Store listings without Yoast's "Archives" word: "Layer Feeds – infinitemalls".
		'title-tax-product_cat'   => '%%term_title%% %%page%% %%sep%% %%sitename%%',
		'title-tax-product_tag'   => '%%term_title%% %%page%% %%sep%% %%sitename%%',
		'title-tax-product_brand' => '%%term_title%% %%page%% %%sep%% %%sitename%%',
	);

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'option_wpseo_titles', array( self::class, 'yoast_titles' ) );
		add_filter( 'wp_robots', array( self::class, 'robots' ), PHP_INT_MAX );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( self::class, 'yoast_sitemap_exclude' ) );
		add_filter( 'wpseo_sitemap_exclude_author', array( self::class, 'no_authors' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'core_sitemap_args' ), 10, 2 );
		add_filter( 'wpseo_metadesc', array( self::class, 'description' ) );
		add_filter( 'wpseo_opengraph_desc', array( self::class, 'description' ) );
		add_filter( 'wpseo_twitter_description', array( self::class, 'description' ) );
		add_filter( 'wpseo_opengraph_type', array( self::class, 'og_type' ) );
		add_action( 'wpseo_head', array( self::class, 'product_tags' ), 50 );
		add_filter( 'wpseo_schema_graph', array( self::class, 'scrub_graph' ) );
		add_filter( 'wpseo_enhanced_slack_data', array( self::class, 'slack_data' ) );
		add_filter( 'wpseo_meta_author', '__return_empty_string' );
		add_filter( 'wpseo_title', array( self::class, 'trim_title' ) );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( self::class, 'one_breadcrumb' ) );
	}

	/* ------------------------------------------------------------------ rules (pure, unit tested) */

	/**
	 * Applies the enforced Yoast values to its stored "titles" option.
	 *
	 * @param mixed $value Stored option.
	 * @return mixed
	 */
	public static function yoast_titles( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value                              = array_merge( $value, self::YOAST_TITLES );
		$value['company_or_person_user_id'] = false;
		if ( empty( $value['company_name'] ) && function_exists( 'get_bloginfo' ) ) {
			$value['company_name'] = (string) get_bloginfo( 'name' );
		}
		return $value;
	}

	/**
	 * True when the query string filters or re-sorts a catalogue listing.
	 *
	 * @param array<string, mixed> $query Query arguments ($_GET).
	 */
	public static function is_filtered( array $query ): bool {
		foreach ( $query as $key => $value ) {
			if ( '' === $value || null === $value || array() === $value ) {
				continue;
			}
			$key = strtolower( (string) $key );
			if ( in_array( $key, self::FILTER_KEYS, true ) ) {
				return true;
			}
			foreach ( self::FILTER_PREFIXES as $prefix ) {
				if ( str_starts_with( $key, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Turns a robots directive list into "noindex" while keeping links followed (unless already "nofollow").
	 *
	 * @param array<string, mixed> $robots WordPress robots list (directive => true or value).
	 * @return array<string, mixed>
	 */
	public static function noindex( array $robots ): array {
		unset( $robots['index'] );
		$robots['noindex'] = true;
		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
		return $robots;
	}

	/**
	 * Private page IDs from WooCommerce and Dokan page settings.
	 *
	 * @param array<int|string, mixed> $ids Page IDs (unset pages are 0 or -1).
	 * @return int[]
	 */
	public static function clean_ids( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$out[] = (int) $id;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/**
	 * Plain-text description from the first text that has words, shortened at a word to $max characters.
	 *
	 * @param string[] $texts Candidate texts (HTML allowed), best first.
	 * @param int      $max   Longest result.
	 */
	public static function describe( array $texts, int $max = self::DESCRIPTION_MAX ): string {
		foreach ( $texts as $text ) {
			$plain = self::plain( (string) $text );
			if ( '' === $plain ) {
				continue;
			}
			if ( mb_strlen( $plain ) <= $max ) {
				return $plain;
			}
			$cut   = mb_substr( $plain, 0, $max - 1 );
			$space = mb_strrpos( $cut, ' ' );
			if ( false !== $space && $space > (int) ( $max * 0.6 ) ) {
				$cut = mb_substr( $cut, 0, $space );
			}
			return rtrim( $cut, " \t\n\r\0\x0B,.;:–-" ) . '…';
		}
		return '';
	}

	/**
	 * HTML to one line of plain text: no scripts, styles, shortcodes or tags; entities decoded; spaces collapsed.
	 *
	 * @param string $html Text.
	 */
	public static function plain( string $html ): string {
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html );
		$text = (string) preg_replace( '/\[\/?[a-z][^\]]*\]/i', ' ', $text );
		$text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		$text = (string) preg_replace( '/ ([,.;:!?)])/', '$1', $text );
		$text = (string) preg_replace( '/\( /', '(', $text );
		return trim( $text );
	}

	/**
	 * Removes people from Yoast's structured data: Person pieces, and author/creator links in every piece.
	 *
	 * @param mixed $graph Yoast schema graph (list of pieces).
	 * @return mixed
	 */
	public static function scrub_graph( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		$out = array();
		foreach ( $graph as $piece ) {
			if ( is_array( $piece ) && self::is_person( $piece ) ) {
				continue;
			}
			if ( is_array( $piece ) ) {
				unset( $piece['author'], $piece['creator'] );
				foreach ( $piece as $key => $value ) {
					if ( self::is_person_ref( $value ) ) {
						unset( $piece[ $key ] );
					}
				}
			}
			$out[] = $piece;
		}
		return $out;
	}

	/**
	 * Piece is a Person (its @type is or includes "Person").
	 *
	 * @param array<string, mixed> $piece Schema piece.
	 */
	private static function is_person( array $piece ): bool {
		$type = $piece['@type'] ?? '';
		return in_array( 'Person', (array) $type, true );
	}

	/**
	 * Value is a reference to a Yoast person piece ({"@id": ".../#/schema/person/..."}).
	 *
	 * @param mixed $value Property value.
	 */
	private static function is_person_ref( $value ): bool {
		return is_array( $value ) && isset( $value['@id'] ) && is_string( $value['@id'] ) && str_contains( $value['@id'], '/schema/person/' );
	}

	/**
	 * Removes separators left at the start or end of a title (e.g. "infinitemalls –" when the tagline is empty).
	 *
	 * @param mixed $title Title.
	 * @return mixed
	 */
	public static function trim_title( $title ) {
		if ( ! is_string( $title ) ) {
			return $title;
		}
		$sep = '(?:\s|&nbsp;|&#8211;|&ndash;|&#8212;|&mdash;|&#124;|&raquo;|&laquo;|[–—\-|·•»«~:])+';
		return (string) preg_replace( '/^' . $sep . '|' . $sep . '$/u', '', $title );
	}

	/**
	 * Open Graph availability word for a WooCommerce stock status.
	 *
	 * @param string $status instock, outofstock or onbackorder.
	 */
	public static function availability( string $status ): string {
		return match ( $status ) {
			'instock'     => 'in stock',
			'onbackorder' => 'available for order',
			default       => 'out of stock',
		};
	}

	/* ------------------------------------------------------------------ WordPress glue */

	/**
	 * Pages that must never be in search results or sitemaps.
	 *
	 * @return int[]
	 */
	public static function private_page_ids(): array {
		$ids = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$ids[] = wc_get_page_id( $page );
			}
		}
		$dokan = get_option( 'dokan_pages', array() );
		if ( is_array( $dokan ) ) {
			$ids = array_merge( $ids, array_values( $dokan ) );
		}
		return self::clean_ids( $ids );
	}

	/**
	 * Adds noindex to private pages and filtered catalogue listings (runs after Yoast's own robots values).
	 *
	 * @param mixed $robots Robots list.
	 * @return mixed
	 */
	public static function robots( $robots ) {
		if ( ! is_array( $robots ) || is_admin() ) {
			return $robots;
		}
		if ( self::current_is_private() || self::current_is_filtered_listing() ) {
			return self::noindex( $robots );
		}
		return $robots;
	}

	/**
	 * Current request shows a private page (or one of its endpoints, e.g. /my-account/orders/).
	 */
	private static function current_is_private(): bool {
		if ( ! is_singular( 'page' ) ) {
			return false;
		}
		return in_array( (int) get_queried_object_id(), self::private_page_ids(), true );
	}

	/**
	 * Current request is a catalogue listing with filter or sort arguments.
	 */
	private static function current_is_filtered_listing(): bool {
		$listing = ( function_exists( 'is_shop' ) && is_shop() )
			|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
			|| ( is_search() );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which public URL is shown.
		return $listing && self::is_filtered( wp_unslash( $_GET ) );
	}

	/**
	 * Yoast sitemap: leave the private pages out.
	 *
	 * @param mixed $ids Excluded post IDs.
	 * @return int[]
	 */
	public static function yoast_sitemap_exclude( $ids ): array {
		return self::clean_ids( array_merge( is_array( $ids ) ? $ids : array(), self::private_page_ids() ) );
	}

	/**
	 * Yoast author sitemap: nobody (author pages are closed; Phase 6).
	 *
	 * @param mixed $users Users Yoast would list.
	 * @return array<int, mixed>
	 */
	public static function no_authors( $users ): array {
		unset( $users );
		return array();
	}

	/**
	 * WordPress sitemap (used when Yoast is off): leave the private pages out.
	 *
	 * @param array<string, mixed> $args      WP_Query arguments.
	 * @param string               $post_type Post type of this sitemap.
	 * @return array<string, mixed>
	 */
	public static function core_sitemap_args( $args, $post_type ) {
		if ( 'page' !== $post_type || ! is_array( $args ) ) {
			return $args;
		}
		$args['post__not_in'] = self::clean_ids( array_merge( (array) ( $args['post__not_in'] ?? array() ), self::private_page_ids() ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a handful of IDs, sitemap only.
		return $args;
	}

	/**
	 * Description written in Yoast, else a fallback for products, product categories/brands/tags and the home page.
	 *
	 * @param mixed $description Description Yoast has.
	 * @return mixed
	 */
	public static function description( $description ) {
		if ( is_string( $description ) && '' !== trim( $description ) ) {
			return $description;
		}
		$fallback = self::fallback_description();
		return '' === $fallback ? $description : $fallback;
	}

	/**
	 * Fallback description for the current page.
	 */
	private static function fallback_description(): string {
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product instanceof \WC_Product ) {
				return self::describe( array( $product->get_short_description(), $product->get_description() ) );
			}
			return '';
		}
		if ( is_tax() || is_category() || is_tag() ) {
			$term = get_queried_object();
			return $term instanceof \WP_Term ? self::describe( array( $term->description ) ) : '';
		}
		if ( is_front_page() ) {
			return self::describe( array( (string) get_bloginfo( 'description' ) ) );
		}
		return '';
	}

	/**
	 * One breadcrumb set: while Yoast prints its BreadcrumbList in its graph, WooCommerce's copy is dropped (an
	 * empty array makes WooCommerce skip it). Without Yoast, WooCommerce's stays.
	 *
	 * @param mixed $markup WooCommerce BreadcrumbList.
	 * @return mixed
	 */
	public static function one_breadcrumb( $markup ) {
		return defined( 'WPSEO_VERSION' ) ? array() : $markup;
	}

	/**
	 * Products are shared as "product".
	 *
	 * @param mixed $type Open Graph type.
	 * @return mixed
	 */
	public static function og_type( $type ) {
		return ( function_exists( 'is_product' ) && is_product() ) ? 'product' : $type;
	}

	/**
	 * Price and availability share tags for a product (Yoast head block).
	 */
	public static function product_tags(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$price = $product->get_price();
		if ( '' !== (string) $price && is_numeric( $price ) ) {
			printf( '<meta property="product:price:amount" content="%s" />' . "\n", esc_attr( number_format( (float) $price, 2, '.', '' ) ) );
			printf( '<meta property="product:price:currency" content="%s" />' . "\n", esc_attr( get_woocommerce_currency() ) );
		}
		printf( '<meta property="product:availability" content="%s" />' . "\n", esc_attr( self::availability( (string) $product->get_stock_status() ) ) );
	}

	/**
	 * Slack previews: no "Written by".
	 *
	 * @param mixed $data Label => value.
	 * @return mixed
	 */
	public static function slack_data( $data ) {
		if ( is_array( $data ) ) {
			unset( $data[ __( 'Written by', 'wordpress-seo' ) ], $data['Written by'] ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Yoast's own label, removed.
		}
		return $data;
	}
}
