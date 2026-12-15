<?php
/**
 * Cookie consent: nothing that tracks visitors loads until they say yes (Data Privacy Act; owner decisions M2, C1, C2).
 *
 * - Choices are stored by WP Consent API (cookies `wp_consent_statistics`, `wp_consent_marketing`), which Google
 *   Analytics for WooCommerce and Google for WooCommerce read. Consent type "optin": no choice = no.
 * - Tracking scripts (Google tag, Google Ads, Meta, Microsoft Clarity…) are printed as inert `text/plain` and only
 *   started by assets/js/consent.js once their category is allowed. Without WP Consent API they never start.
 * - Both Google plugins default to "denied" only for visitors in Europe; here it is "denied" for everyone.
 * - Jetpack Stats (16.5) already waits for "statistics" with WP Consent API; its script from stats.wp.com is held too.
 * - WooCommerce order attribution (first-party `sbjs_*` cookies: which site or link brought the visitor, saved with the
 *   order) waits for "statistics" here instead of WooCommerce's "marketing"; it never runs without WP Consent API.
 * - The banner only appears when something needs consent (order attribution on, a GA4 ID set, or an ads plugin).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Privacy;

/**
 * Banner, script gate and consent defaults.
 */
final class Consent {

	public const HANDLE = 'supermall-consent';

	/** Days a choice is kept before the visitor is asked again. */
	public const KEEP_DAYS = 180;

	/**
	 * Script address fragments and the consent each needs. First match wins, so more specific entries come first.
	 */
	private const GATED = array(
		'googletagmanager.com/gtag/js?id=G-' => 'statistics',
		'google-analytics.com/'              => 'statistics',
		'clarity.ms/'                        => 'statistics',
		'stats.wp.com/'                      => 'statistics',
		'googletagmanager.com/'              => 'marketing',
		'googleadservices.com/'              => 'marketing',
		'doubleclick.net/'                   => 'marketing',
		'connect.facebook.net/'              => 'marketing',
		'facebook.com/tr'                    => 'marketing',
		'analytics.tiktok.com/'              => 'marketing',
		'snap.licdn.com/'                    => 'marketing',
		'bat.bing.com/'                      => 'marketing',
	);

	/** Google consent defaults for everyone (no region list). */
	private const DENIED = array(
		'analytics_storage'  => 'denied',
		'ad_storage'         => 'denied',
		'ad_user_data'       => 'denied',
		'ad_personalization' => 'denied',
	);

	/**
	 * Hooks registration.
	 */
	public function register(): void {
		add_filter( 'wp_get_consent_type', array( self::class, 'consent_type' ) );
		add_filter( 'wp_consent_api_cookie_expiration', array( self::class, 'keep_days' ) );
		add_filter( 'wp_consent_api_registered_' . plugin_basename( SUPERMALL_CORE_FILE ), '__return_true' );
		add_filter( 'woocommerce_ga_gtag_consent_modes', array( self::class, 'ga_modes' ) );
		add_filter( 'woocommerce_gla_gtag_consent', array( self::class, 'gla_snippet' ) );
		add_filter( 'option_woocommerce_google_analytics_settings', array( self::class, 'ga_settings' ) );
		add_filter( 'script_loader_tag', array( self::class, 'gate_tag' ), PHP_INT_MAX, 3 );
		add_filter( 'wc_order_attribution_allow_tracking', array( self::class, 'attribution_allowed' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'attribution_category' ), 99 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'render' ), 5 );
		add_action( 'admin_notices', array( self::class, 'missing_api_notice' ) );
	}

	/**
	 * Opt-in everywhere.
	 *
	 * @return string
	 */
	public static function consent_type(): string {
		return 'optin';
	}

	/**
	 * Choice lifetime in days.
	 *
	 * @return int
	 */
	public static function keep_days(): int {
		return self::KEEP_DAYS;
	}

	/**
	 * Google Analytics for WooCommerce: one "denied" default for every visitor, whatever the plugin passed.
	 *
	 * @param mixed $modes The plugin's defaults (a region-limited list).
	 * @return array<int, array<string, string>>
	 */
	public static function ga_modes( $modes ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- replaced on purpose.
		return array( self::DENIED );
	}

	/**
	 * Google for WooCommerce: the same default as a gtag snippet.
	 *
	 * @param mixed $snippet The plugin's snippet (EEA only).
	 * @return string
	 */
	public static function gla_snippet( $snippet ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- replaced on purpose.
		return "gtag( 'consent', 'default', " . wp_json_encode( self::DENIED + array( 'wait_for_update' => 500 ) ) . ' );';
	}

	/**
	 * Settings the store relies on, enforced in code: no Google advertising features (Signals, ad personalisation).
	 *
	 * @param mixed $settings Stored settings.
	 * @return mixed
	 */
	public static function ga_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
		$settings['ga_support_display_advertising'] = 'no';
		return $settings;
	}

	/**
	 * Order attribution only with "statistics" consent, and never without WP Consent API to ask for it.
	 *
	 * @return bool
	 */
	public static function attribution_allowed(): bool {
		return function_exists( 'wp_has_consent' ) && wp_has_consent( 'statistics' );
	}

	/**
	 * Tells WooCommerce's consent bridge script to wait for "statistics" (runs after WooCommerce's own "marketing").
	 */
	public static function attribution_category(): void {
		if ( wp_script_is( 'wp-consent-api-integration', 'enqueued' ) ) {
			wp_add_inline_script( 'wp-consent-api-integration', 'window.wc_order_attribution.params.consentCategory = "statistics";', 'before' );
		}
	}

	/**
	 * Consent category a script address needs, or '' when it is not a tracker.
	 *
	 * @param string $src Script address.
	 * @return string
	 */
	public static function category_for( string $src ): string {
		$src = strtolower( $src );
		foreach ( self::GATED as $fragment => $category ) {
			if ( str_contains( $src, strtolower( $fragment ) ) ) {
				return $category;
			}
		}
		return '';
	}

	/**
	 * Makes a script tag inert until consent: `type="text/plain"`, address moved to `data-sm-src`.
	 *
	 * @param string $tag      Script tag HTML.
	 * @param string $category Consent category.
	 * @return string
	 */
	public static function inert( string $tag, string $category ): string {
		return (string) preg_replace_callback(
			'/<script\b([^>]*)>/i',
			static function ( array $m ) use ( $category ): string {
				$attrs = (string) preg_replace( '/\s(?:type|async|defer)(?:=(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?/i', '', $m[1] );
				if ( ! preg_match( '/\ssrc=/i', $attrs ) ) {
					return $m[0]; // Inline script in the same output: leave it (it only queues commands).
				}
				$attrs = (string) preg_replace( '/\ssrc=/i', ' data-sm-src=', $attrs, 1 );
				return '<script type="text/plain" data-sm-consent="' . esc_attr( $category ) . '"' . $attrs . '>';
			},
			$tag
		);
	}

	/**
	 * `script_loader_tag`: holds back tracker scripts on the front end.
	 *
	 * @param string $tag    Tag HTML.
	 * @param string $handle Handle.
	 * @param string $src    Address.
	 * @return string
	 */
	public static function gate_tag( $tag, $handle, $src ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- hook signature.
		if ( ! is_string( $tag ) || ! is_string( $src ) || is_admin() ) {
			return $tag;
		}
		$category = self::category_for( $src );
		return '' === $category ? $tag : self::inert( $tag, $category );
	}

	/**
	 * Categories the banner asks about, from what is active.
	 *
	 * @param string $ga_id       GA4 measurement ID setting.
	 * @param bool   $attribution WooCommerce order attribution is on.
	 * @param bool   $marketing   An ads plugin is active (Google for WooCommerce, Meta).
	 * @return string[]
	 */
	public static function categories( string $ga_id, bool $attribution, bool $marketing ): array {
		$out = array();
		if ( $attribution || 1 === preg_match( '/^G-[A-Z0-9]+$/i', trim( $ga_id ) ) ) {
			$out[] = 'statistics';
		}
		if ( $marketing ) {
			$out[] = 'marketing';
		}
		return $out;
	}

	/**
	 * Categories for this site.
	 *
	 * @return string[]
	 */
	public static function site_categories(): array {
		$ga    = get_option( 'woocommerce_google_analytics_settings' );
		$ga_id = is_array( $ga ) && isset( $ga['ga_id'] ) && is_string( $ga['ga_id'] ) ? $ga['ga_id'] : '';
		$ads   = class_exists( '\Automattic\WooCommerce\GoogleListingsAndAds\PluginFactory' ) || function_exists( 'facebook_for_woocommerce' );
		$attr  = class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) && \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'order_attribution' );
		$cats  = self::categories( $ga_id, $attr, $ads );
		return array_values( array_intersect( array( 'statistics', 'marketing' ), (array) apply_filters( 'supermall_consent_categories', $cats ) ) );
	}

	/**
	 * Whether the banner and its script run: something needs consent and WP Consent API is there to store it.
	 *
	 * @return bool
	 */
	private static function active(): bool {
		return function_exists( 'wp_has_consent' ) && array() !== self::site_categories() && ! is_admin();
	}

	/**
	 * Script and style.
	 */
	public static function enqueue(): void {
		if ( ! self::active() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/js/consent.js', SUPERMALL_CORE_FILE ), array( 'wp-consent-api' ), SUPERMALL_CORE_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/consent.css', SUPERMALL_CORE_FILE ), array(), SUPERMALL_CORE_VERSION );
	}

	/**
	 * Banner (hidden until the script finds no choice) and the "Cookie settings" button.
	 */
	public static function render(): void {
		if ( ! self::active() ) {
			return;
		}
		$ga = get_option( 'woocommerce_google_analytics_settings' );
		$ga = is_array( $ga ) && isset( $ga['ga_id'] ) && is_string( $ga['ga_id'] ) && 1 === preg_match( '/^G-[A-Z0-9]+$/i', trim( $ga['ga_id'] ) );
		echo self::markup( self::site_categories(), $ga, wp_script_is( 'jetpack-stats', 'enqueued' ), (string) get_privacy_policy_url(), get_bloginfo( 'name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup().
	}

	/**
	 * Banner HTML.
	 *
	 * @param string[] $categories Categories asked about.
	 * @param bool     $ga         Google Analytics is set up (named in the Analytics text).
	 * @param bool     $wpstats    WordPress.com (Jetpack) Stats runs (named in the Analytics text).
	 * @param string   $privacy    Privacy Policy address ('' when not published).
	 * @param string   $site       Store name.
	 * @return string
	 */
	public static function markup( array $categories, bool $ga, bool $wpstats, string $privacy, string $site ): string {
		$labels = array(
			'statistics' => array( __( 'Analytics', 'supermall-core' ), self::analytics_text( $ga, $wpstats ) ),
			'marketing'  => array( __( 'Marketing', 'supermall-core' ), __( 'Lets advertising partners (Google, Meta) measure our ads and show you relevant ones.', 'supermall-core' ) ),
		);
		$text   = in_array( 'marketing', $categories, true )
			? __( 'We use necessary cookies to run the store (cart, sign-in, checkout). With your permission we also use analytics and marketing cookies. Nothing optional is used until you choose, and you can change your mind any time under "Cookie settings".', 'supermall-core' )
			: __( 'We use necessary cookies to run the store (cart, sign-in, checkout). With your permission we also use analytics cookies to see how the store is used. Nothing optional is used until you choose, and you can change your mind any time under "Cookie settings".', 'supermall-core' );

		$html  = '<div class="sm-consent" id="sm-consent" role="region" aria-labelledby="sm-consent-title" hidden data-sm-consent-banner data-categories="' . esc_attr( implode( ',', $categories ) ) . '">';
		$html .= '<p class="sm-consent__title" id="sm-consent-title">' . esc_html( sprintf( /* translators: %s: store name */ __( 'Cookies on %s', 'supermall-core' ), $site ) ) . '</p>';
		$html .= '<p class="sm-consent__text">' . esc_html( $text );
		if ( '' !== $privacy ) {
			$html .= ' <a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy Policy', 'supermall-core' ) . '</a>';
		}
		$html .= '</p><fieldset class="sm-consent__choices" id="sm-consent-choices" hidden><legend class="screen-reader-text">' . esc_html__( 'Cookie choices', 'supermall-core' ) . '</legend>';
		$html .= '<label class="sm-consent__choice"><input type="checkbox" checked disabled> <span><strong>' . esc_html__( 'Necessary', 'supermall-core' ) . '</strong> ' . esc_html__( 'Always on: cart, sign-in, checkout and remembering this choice.', 'supermall-core' ) . '</span></label>';
		foreach ( $categories as $cat ) {
			$html .= '<label class="sm-consent__choice"><input type="checkbox" data-sm-cat="' . esc_attr( $cat ) . '"> <span><strong>' . esc_html( $labels[ $cat ][0] ) . '</strong> ' . esc_html( $labels[ $cat ][1] ) . '</span></label>';
		}
		$html .= '</fieldset><div class="sm-consent__actions">';
		$html .= '<button type="button" class="sm-consent__btn" data-sm-consent-action="reject">' . esc_html__( 'Reject', 'supermall-core' ) . '</button>';
		$html .= '<button type="button" class="sm-consent__btn" data-sm-consent-action="settings" aria-expanded="false" aria-controls="sm-consent-choices">' . esc_html__( 'Settings', 'supermall-core' ) . '</button>';
		$html .= '<button type="button" class="sm-consent__btn" data-sm-consent-action="save" hidden>' . esc_html__( 'Save choices', 'supermall-core' ) . '</button>';
		$html .= '<button type="button" class="sm-consent__btn" data-sm-consent-action="accept">' . esc_html__( 'Accept', 'supermall-core' ) . '</button>';
		$html .= '</div></div>';
		$html .= '<p class="sm-consent-link"><button type="button" data-sm-consent-open aria-controls="sm-consent">' . esc_html__( 'Cookie settings', 'supermall-core' ) . '</button></p>';
		return $html;
	}

	/**
	 * What the Analytics choice covers, naming only the services that run.
	 *
	 * @param bool $ga      Google Analytics is set up.
	 * @param bool $wpstats WordPress.com Stats runs.
	 * @return string
	 */
	public static function analytics_text( bool $ga, bool $wpstats ): string {
		if ( $ga && $wpstats ) {
			$who = __( 'Google Analytics and WordPress.com Stats', 'supermall-core' );
		} elseif ( $ga ) {
			$who = __( 'Google Analytics', 'supermall-core' );
		} elseif ( $wpstats ) {
			$who = __( 'WordPress.com Stats', 'supermall-core' );
		} else {
			return __( 'Records which website or link brought you to the store, saved with your order, so we can see what works.', 'supermall-core' );
		}
		/* translators: %s: analytics services, e.g. "Google Analytics" */
		return sprintf( __( 'Records which website or link brought you to the store (saved with your order) and lets %s count visits and purchases, so we can improve the store. They do not get your name or contact details.', 'supermall-core' ), $who );
	}

	/**
	 * Tells admins when tracking is set up but WP Consent API is missing (scripts stay blocked, no banner).
	 */
	public static function missing_api_notice(): void {
		if ( function_exists( 'wp_has_consent' ) || ! current_user_can( 'manage_options' ) || array() === self::site_categories() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Supermall: analytics or ads are set up, but the WP Consent API plugin is not active. Tracking stays switched off until it is activated (it stores visitors\' cookie choices).', 'supermall-core' ) . '</p></div>';
	}
}
