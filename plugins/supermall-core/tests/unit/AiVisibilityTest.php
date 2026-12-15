<?php
/**
 * AI crawler rules, llms.txt page choice and migration 0018 (Phase 8 step 1b).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Migrations\M0018YoastLlmsTxt;
use Supermall\Seo\AiVisibility;

require_once __DIR__ . '/InMemoryStore.php';

/**
 * Checks the pure AEO/GEO rules.
 */
final class AiVisibilityTest extends TestCase {

	private const YOAST = "# START YOAST BLOCK\n# ---------------------------\nUser-agent: *\nDisallow: /wp-content/uploads/wc-logs/\nDisallow: /*?add-to-cart=\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: https://shop.example/sitemap_index.xml\n# ---------------------------\n# END YOAST BLOCK";

	public function test_star_rules(): void {
		$this->assertSame(
			array( 'Disallow: /wp-content/uploads/wc-logs/', 'Disallow: /*?add-to-cart=', 'Disallow: /wp-admin/', 'Allow: /wp-admin/admin-ajax.php' ),
			AiVisibility::star_rules( self::YOAST )
		);
		// A group naming several agents including "*", comments, other groups ignored.
		$txt = "User-agent: Googlebot\nDisallow: /g/\n\nuser-agent: bingbot\nUSER-AGENT: * # all\ndisallow: /x/ # private\nUser-agent: Foo\nDisallow: /\n";
		$this->assertSame( array( 'Disallow: /x/' ), AiVisibility::star_rules( $txt ) );
		$this->assertSame( array(), AiVisibility::star_rules( "User-agent: Foo\nDisallow: /\n" ) );
		$this->assertSame( array( 'Disallow: /a/' ), AiVisibility::star_rules( "User-agent: *\nDisallow: /a/\n\nUser-agent: *\nDisallow:\n" ) );
	}

	public function test_ai_group_copies_rules_for_every_ai_agent(): void {
		$out = AiVisibility::with_ai_group( self::YOAST );
		$this->assertStringStartsWith( self::YOAST, $out );
		$this->assertStringContainsString( AiVisibility::BEGIN, $out );
		foreach ( AiVisibility::AI_AGENTS as $agent ) {
			$this->assertStringContainsString( "\nUser-agent: {$agent}\n", $out );
		}
		$block = substr( $out, strpos( $out, AiVisibility::BEGIN ) );
		foreach ( AiVisibility::star_rules( self::YOAST ) as $rule ) {
			$this->assertStringContainsString( "\n{$rule}\n", $block );
		}
		$this->assertStringNotContainsString( "Disallow: /\n", $block, 'never blocks the whole site' );
		// Same AI rules as for all crawlers: parsing the block as its own group gives the star rules back.
		$this->assertSame( AiVisibility::star_rules( self::YOAST ), AiVisibility::star_rules( str_replace( 'User-agent: GPTBot', 'User-agent: *', $block ) ) );
		// Once only.
		$this->assertSame( $out, AiVisibility::with_ai_group( $out ) );
	}

	public function test_agents_already_named_are_left_alone(): void {
		// WordPress.com's data-sharing opt-out names AI crawlers itself: that choice is kept.
		$txt   = self::YOAST . "\n\nUser-agent: GPTBot\nUser-agent: ccbot\nDisallow: /\n";
		$out   = AiVisibility::with_ai_group( $txt );
		$block = substr( $out, strpos( $out, AiVisibility::BEGIN ) );
		$this->assertStringNotContainsString( 'User-agent: GPTBot', $block );
		$this->assertStringNotContainsString( 'User-agent: CCBot', $block );
		$this->assertStringContainsString( 'User-agent: OAI-SearchBot', $block );
		$this->assertSame( array( 'gptbot', 'ccbot' ), array_slice( AiVisibility::named_agents( $txt ), 1 ) );
	}

	public function test_empty_robots_gets_allow_all(): void {
		$out = AiVisibility::with_ai_group( '' );
		$this->assertStringContainsString( "User-agent: GPTBot\n", $out );
		$this->assertStringContainsString( "Allow: /\n", $out );
	}

	public function test_llms_pages(): void {
		$stored = array(
			'llms_txt_selection_mode' => 'auto',
			'about_us_page'           => 6,
			'terms_page'              => 44,
			'privacy_policy_page'     => 0,
			'shop_page'               => 0,
			'other_included_pages'    => array( 7, '50', 10, 0, -1 ),
		);
		$out    = AiVisibility::llms_pages( $stored, 5, array( 6, 7, 8, 10 ) );
		$this->assertSame( 'manual', $out['llms_txt_selection_mode'] );
		$this->assertSame( 0, $out['about_us_page'], 'private page removed from a slot' );
		$this->assertSame( 44, $out['terms_page'] );
		$this->assertSame( 5, $out['shop_page'] );
		$this->assertSame( array( 50 ), $out['other_included_pages'] );
		$this->assertSame( 0, AiVisibility::llms_pages( array( 'shop_page' => 0 ), 0, array() )['shop_page'] );
		$this->assertFalse( AiVisibility::llms_pages( false, 5, array() ) );
	}

	public function test_migration_switches_llms_txt_on_and_records_old_value(): void {
		$store = new InMemoryStore();
		$store->set(
			'wpseo',
			array(
				'enable_llms_txt' => false,
				'other'           => 'kept',
			)
		);
		$m       = new M0018YoastLlmsTxt();
		$changes = $m->up( $store );
		$this->assertSame(
			array(
				'enable_llms_txt' => true,
				'other'           => 'kept',
			),
			$store->get( 'wpseo' )
		);
		$this->assertFalse( $changes[0]['old'] );
		$this->assertTrue( $changes[0]['new'] );
		$this->assertSame( array(), $m->up( $store ), 'second run changes nothing' );
	}

	public function test_migration_skips_without_yoast(): void {
		$store   = new InMemoryStore();
		$changes = ( new M0018YoastLlmsTxt() )->up( $store );
		$this->assertNull( $store->get( 'wpseo' ) );
		$this->assertArrayHasKey( 'skipped', $changes[0] );
	}
}
