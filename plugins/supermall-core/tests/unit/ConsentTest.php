<?php
/**
 * Cookie consent rules (Phase 8 step 2).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Privacy\Consent;

/**
 * Checks the pure consent rules: which scripts wait, how they are held back, Google defaults, banner content.
 */
final class ConsentTest extends TestCase {

	public function test_category_for_tracker_addresses(): void {
		$cases = array(
			'https://www.googletagmanager.com/gtag/js?id=G-ABC123'   => 'statistics',
			'https://www.google-analytics.com/analytics.js'          => 'statistics',
			'https://www.clarity.ms/tag/abc'                         => 'statistics',
			'https://www.googletagmanager.com/gtag/js?id=AW-123'     => 'marketing',
			'https://www.googletagmanager.com/gtag/js?id=GT-123'     => 'marketing',
			'https://www.googletagmanager.com/gtm.js?id=GTM-1'       => 'marketing',
			'https://www.googleadservices.com/pagead/conversion.js'  => 'marketing',
			'https://connect.facebook.net/en_US/fbevents.js'         => 'marketing',
			'https://analytics.tiktok.com/i18n/pixel/events.js'      => 'marketing',
			'https://bat.bing.com/bat.js'                            => 'marketing',
			'https://stats.wp.com/e-202651.js'                       => 'statistics',
			'HTTPS://WWW.GOOGLETAGMANAGER.COM/GTAG/JS?ID=G-ABC'      => 'statistics',
		);
		foreach ( $cases as $src => $cat ) {
			$this->assertSame( $cat, Consent::category_for( $src ), $src );
		}
		foreach ( array( 'http://localhost/wp-content/plugins/woocommerce/assets/js/frontend/order-attribution.min.js', 'https://example.com/googletag.js', 'https://fonts.gstatic.com/x.woff2', '' ) as $src ) {
			$this->assertSame( '', Consent::category_for( $src ), $src );
		}
	}

	public function test_inert_holds_the_script_back(): void {
		$tag = '<script data-wp-strategy="async" async id="google-tag-manager-js" src="https://www.googletagmanager.com/gtag/js?id=G-X"></script>' . "\n";
		$out = Consent::inert( $tag, 'statistics' );
		$this->assertSame( '<script type="text/plain" data-sm-consent="statistics" data-wp-strategy="async" id="google-tag-manager-js" data-sm-src="https://www.googletagmanager.com/gtag/js?id=G-X"></script>' . "\n", $out );
		$this->assertStringNotContainsString( ' src=', $out );

		$typed = Consent::inert( "<script type='text/javascript' defer src='https://connect.facebook.net/fbevents.js'></script>", 'marketing' );
		$this->assertStringStartsWith( '<script type="text/plain" data-sm-consent="marketing"', $typed );
		$this->assertStringNotContainsString( 'text/javascript', $typed );
		$this->assertStringNotContainsString( 'defer', $typed );
		$this->assertStringContainsString( "data-sm-src='https://connect.facebook.net/fbevents.js'", $typed );
	}

	public function test_inert_leaves_inline_scripts_in_the_same_output(): void {
		$tag = '<script id="x-before">gtag("consent","default",{});</script>' . "\n" . '<script id="x" src="https://www.googletagmanager.com/gtag/js?id=G-X"></script>';
		$out = Consent::inert( $tag, 'statistics' );
		$this->assertStringContainsString( '<script id="x-before">gtag(', $out );
		$this->assertSame( 1, substr_count( $out, 'type="text/plain"' ) );
	}

	public function test_google_defaults_denied_for_everyone(): void {
		$modes = Consent::ga_modes( array( array( 'analytics_storage' => 'denied', 'region' => array( 'DE' ) ) ) );
		$this->assertCount( 1, $modes );
		$this->assertArrayNotHasKey( 'region', $modes[0] );
		foreach ( array( 'analytics_storage', 'ad_storage', 'ad_user_data', 'ad_personalization' ) as $k ) {
			$this->assertSame( 'denied', $modes[0][ $k ], $k );
		}
		$snippet = Consent::gla_snippet( "gtag('consent','default',{region:['DE']})" );
		$this->assertStringNotContainsString( 'region', $snippet );
		$this->assertStringContainsString( '"ad_storage":"denied"', $snippet );
		$this->assertStringContainsString( '"analytics_storage":"denied"', $snippet );
		$this->assertStringStartsWith( "gtag( 'consent', 'default', {", $snippet );
	}

	public function test_ga_settings_never_turn_on_advertising_features(): void {
		$this->assertSame( 'no', Consent::ga_settings( array( 'ga_id' => 'G-1', 'ga_support_display_advertising' => 'yes' ) )['ga_support_display_advertising'] );
		$this->assertSame( 'no', Consent::ga_settings( array( 'ga_id' => 'G-1' ) )['ga_support_display_advertising'] );
		$this->assertFalse( Consent::ga_settings( false ) );
	}

	public function test_analytics_text_names_only_what_runs(): void {
		$this->assertStringContainsString( 'lets Google Analytics and WordPress.com Stats count', Consent::analytics_text( true, true ) );
		$this->assertStringContainsString( 'lets WordPress.com Stats count', Consent::analytics_text( false, true ) );
		$this->assertStringNotContainsString( 'Google', Consent::analytics_text( false, true ) );
		$this->assertStringNotContainsString( 'Stats', Consent::analytics_text( true, false ) );
		$this->assertStringNotContainsString( 'count visits', Consent::analytics_text( false, false ) );
	}

	public function test_categories_from_what_is_active(): void {
		$this->assertSame( array(), Consent::categories( '', false, false ) );
		$this->assertSame( array( 'statistics' ), Consent::categories( '', true, false ) );
		$this->assertSame( array( 'statistics' ), Consent::categories( 'G-ABC123', false, false ) );
		$this->assertSame( array( 'statistics' ), Consent::categories( ' G-ABC123 ', false, false ) );
		$this->assertSame( array(), Consent::categories( 'UA-1234-1', false, false ) );
		$this->assertSame( array(), Consent::categories( 'G-<x>', false, false ) );
		$this->assertSame( array( 'marketing' ), Consent::categories( '', false, true ) );
		$this->assertSame( array( 'statistics', 'marketing' ), Consent::categories( 'G-1', true, true ) );
	}

	public function test_banner_markup(): void {
		$html = Consent::markup( array( 'statistics' ), true, false, 'https://shop.test/privacy-policy/', 'Shop <b>' );
		$this->assertStringContainsString( 'hidden data-sm-consent-banner data-categories="statistics"', $html );
		$this->assertStringContainsString( 'Cookies on Shop &lt;b&gt;', $html );
		$this->assertStringContainsString( 'href="https://shop.test/privacy-policy/"', $html );
		$this->assertStringContainsString( 'lets Google Analytics count visits', $html );
		$this->assertStringContainsString( 'They do not get your name', $html );
		$this->assertStringContainsString( 'data-sm-cat="statistics"', $html );
		$this->assertStringNotContainsString( 'data-sm-cat="marketing"', $html );
		$this->assertStringNotContainsString( 'marketing cookies', $html );
		foreach ( array( 'reject', 'settings', 'save', 'accept' ) as $action ) {
			$this->assertStringContainsString( 'data-sm-consent-action="' . $action . '"', $html );
		}
		$this->assertLessThan( strpos( $html, 'action="accept"' ), strpos( $html, 'action="reject"' ), 'Reject comes first, not hidden behind Accept' );
		$this->assertStringContainsString( 'data-sm-consent-open', $html );
		$this->assertSame( 0, preg_match( '/type="checkbox" data-sm-cat="[a-z]+" checked/', $html ), 'optional boxes start unticked' );

		$no_privacy = Consent::markup( array( 'statistics' ), false, false, '', 'Shop' );
		$this->assertStringNotContainsString( 'Privacy Policy</a>', $no_privacy );
		$this->assertStringNotContainsString( 'Google Analytics', $no_privacy );

		$both = Consent::markup( array( 'statistics', 'marketing' ), true, false, '', 'Shop' );
		$this->assertStringContainsString( 'data-sm-cat="marketing"', $both );
		$this->assertStringContainsString( 'analytics and marketing cookies', $both );
	}
}
