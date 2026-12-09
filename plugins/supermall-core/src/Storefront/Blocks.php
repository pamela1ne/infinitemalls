<?php
/**
 * Server-rendered storefront blocks used by the Supermall theme.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Storefront;

/**
 * Registers and renders: category-menu, category-bar, category-grid, sale-countdown, bottom-nav.
 */
final class Blocks {

	private const VIEW_HANDLE   = 'supermall-storefront';
	private const EDITOR_HANDLE = 'supermall-blocks-editor';

	/**
	 * Hooks registration.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers scripts and block types.
	 */
	public function register_blocks(): void {
		wp_register_script(
			self::VIEW_HANDLE,
			plugins_url( 'assets/js/storefront.js', SUPERMALL_CORE_FILE ),
			array(),
			SUPERMALL_CORE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			self::EDITOR_HANDLE,
			plugins_url( 'assets/js/blocks-editor.js', SUPERMALL_CORE_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render' ),
			SUPERMALL_CORE_VERSION,
			true
		);

		$blocks = array(
			'category-menu'  => array( __( 'Category menu', 'supermall-core' ), array( $this, 'render_category_menu' ) ),
			'category-bar'   => array( __( 'Category bar', 'supermall-core' ), array( $this, 'render_category_bar' ) ),
			'category-grid'  => array( __( 'Category tiles', 'supermall-core' ), array( $this, 'render_category_grid' ) ),
			'sale-countdown' => array( __( 'Flash sale countdown', 'supermall-core' ), array( $this, 'render_sale_countdown' ) ),
			'bottom-nav'     => array( __( 'Mobile bottom navigation', 'supermall-core' ), array( $this, 'render_bottom_nav' ) ),
		);
		foreach ( $blocks as $name => $def ) {
			register_block_type(
				'supermall/' . $name,
				array(
					'api_version'     => 3,
					'title'           => $def[0],
					'category'        => 'widgets',
					'editor_script'   => self::EDITOR_HANDLE,
					'render_callback' => $def[1],
					'supports'        => array( 'html' => false ),
				)
			);
		}
	}

	/**
	 * Enqueues the shared front-end script (only on pages that render a Supermall block).
	 */
	private function enqueue_view(): void {
		wp_enqueue_script( self::VIEW_HANDLE );
	}

	/**
	 * Inline SVG icon (decorative).
	 *
	 * @param string $name Icon name.
	 */
	private static function icon( string $name ): string {
		$paths = array(
			'menu'    => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'home'    => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
			'grid'    => '<path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/>',
			'search'  => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
			'cart'    => '<path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L20 8H6"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/>',
			'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'close'   => '<path d="M6 6l12 12M18 6L6 18"/>',
			'bolt'    => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
			'chevron' => '<path d="M9 6l6 6-6 6"/>',
		);
		return '<svg class="sm-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
			. ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/**
	 * Department icon for a tile, falling back to the name's initial.
	 *
	 * @param string $slug Category slug.
	 * @param string $name Category name.
	 */
	private static function tile_icon( string $slug, string $name ): string {
		$svg = CategoryIcons::svg( $slug );
		if ( '' !== $svg ) {
			return '<span class="sm-cattile__initial sm-cattile__initial--icon" aria-hidden="true">' . $svg . '</span>';
		}
		return '<span class="sm-cattile__initial" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>';
	}

	/**
	 * Shop page URL.
	 */
	private static function shop_url(): string {
		$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		return is_string( $url ) ? $url : home_url( '/' );
	}

	/**
	 * "Categories" button + mega menu panel listing every top category with its subcategories.
	 */
	public function render_category_menu(): string {
		$this->enqueue_view();
		$tree = Categories::tree();

		$items = '';
		foreach ( $tree as $cat ) {
			$children = '';
			foreach ( $cat['children'] as $child ) {
				$children .= sprintf( '<li><a href="%s">%s</a></li>', esc_url( $child['url'] ), esc_html( $child['name'] ) );
			}
			$items .= sprintf(
				'<li class="sm-megamenu__group"><a class="sm-megamenu__top" href="%s">%s<span>%s</span></a>%s</li>',
				esc_url( $cat['url'] ),
				CategoryIcons::svg( $cat['slug'] ),
				esc_html( $cat['name'] ),
				'' !== $children ? '<ul class="sm-megamenu__children">' . $children . '</ul>' : ''
			);
		}

		$all = sprintf(
			'<a class="sm-megamenu__all" href="%s">%s %s</a>',
			esc_url( self::shop_url() ),
			esc_html__( 'Browse all products', 'supermall-core' ),
			self::icon( 'chevron' )
		);

		return sprintf(
			'<div class="sm-catmenu" data-sm-catmenu>
				<button type="button" class="sm-catmenu__toggle" aria-expanded="false" aria-controls="sm-megamenu">%1$s<span>%2$s</span></button>
				<div class="sm-megamenu" id="sm-megamenu" hidden>
					<div class="sm-megamenu__head"><strong>%3$s</strong><button type="button" class="sm-megamenu__close" data-sm-catmenu-close aria-label="%4$s">%5$s</button></div>
					%6$s
					%7$s
				</div>
			</div>',
			self::icon( 'menu' ),
			esc_html__( 'Categories', 'supermall-core' ),
			esc_html__( 'Shop by category', 'supermall-core' ),
			esc_attr__( 'Close categories', 'supermall-core' ),
			self::icon( 'close' ),
			'' !== $items ? '<ul class="sm-megamenu__list">' . $items . '</ul>' : '<p class="sm-megamenu__empty">' . esc_html__( 'Categories will appear here as products are added.', 'supermall-core' ) . '</p>',
			$all
		);
	}

	/**
	 * Horizontal list of top categories (desktop header).
	 */
	public function render_category_bar(): string {
		$tree = Categories::tree();
		if ( array() === $tree ) {
			return '';
		}
		$links = '';
		foreach ( array_slice( $tree, 0, 24 ) as $cat ) {
			$links .= sprintf( '<li><a href="%s">%s</a></li>', esc_url( $cat['url'] ), esc_html( $cat['name'] ) );
		}
		return '<nav class="sm-catbar" aria-label="' . esc_attr__( 'Popular categories', 'supermall-core' ) . '"><ul>' . $links . '</ul></nav>';
	}

	/**
	 * Category tiles for the homepage.
	 */
	public function render_category_grid(): string {
		$tree = Categories::tree();
		if ( array() === $tree ) {
			return '';
		}
		$tiles = '';
		foreach ( array_slice( $tree, 0, 24 ) as $cat ) {
			$image  = $cat['thumbnail_id']
				? wp_get_attachment_image(
					$cat['thumbnail_id'],
					'thumbnail',
					false,
					array(
						'class'   => 'sm-cattile__img',
						'loading' => 'lazy',
						'alt'     => '',
					)
				)
				: self::tile_icon( $cat['slug'], $cat['name'] );
			$tiles .= sprintf(
				'<li><a class="sm-cattile" href="%s">%s<span class="sm-cattile__name">%s</span></a></li>',
				esc_url( $cat['url'] ),
				$image,
				esc_html( $cat['name'] )
			);
		}
		return '<ul class="sm-catgrid">' . $tiles . '</ul>';
	}

	/**
	 * Countdown to the soonest end of a running sale. Renders nothing when no sale has an end date.
	 */
	public function render_sale_countdown(): string {
		$end = SaleClock::next_sale_end();
		if ( null === $end ) {
			return '';
		}
		$this->enqueue_view();
		$iso = gmdate( 'c', $end );
		return sprintf(
			'<div class="sm-countdown" data-sm-countdown="%1$s">%2$s<span class="sm-countdown__label">%3$s</span> <time datetime="%1$s" class="sm-countdown__time" aria-live="off">%4$s</time></div>',
			esc_attr( $iso ),
			self::icon( 'bolt' ),
			esc_html__( 'Ends in', 'supermall-core' ),
			esc_html( wp_date( 'M j, g:i a', $end ) )
		);
	}

	/**
	 * Fixed bottom navigation for small screens.
	 */
	public function render_bottom_nav(): string {
		$this->enqueue_view();
		$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
		$cart    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );

		$item = static fn( string $href, string $icon, string $label ): string => sprintf(
			'<li><a href="%s">%s<span>%s</span></a></li>',
			esc_url( $href ),
			self::icon( $icon ),
			esc_html( $label )
		);

		return '<nav class="sm-bottomnav" aria-label="' . esc_attr__( 'Quick navigation', 'supermall-core' ) . '"><ul>'
			. $item( home_url( '/' ), 'home', __( 'Home', 'supermall-core' ) )
			. '<li><button type="button" data-sm-catmenu-open aria-controls="sm-megamenu">' . self::icon( 'grid' ) . '<span>' . esc_html__( 'Categories', 'supermall-core' ) . '</span></button></li>'
			. '<li><button type="button" data-sm-search-focus>' . self::icon( 'search' ) . '<span>' . esc_html__( 'Search', 'supermall-core' ) . '</span></button></li>'
			. $item( (string) $cart, 'cart', __( 'Cart', 'supermall-core' ) )
			. $item( (string) $account, 'user', __( 'Account', 'supermall-core' ) )
			. '</ul></nav>';
	}
}
