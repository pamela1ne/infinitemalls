<?php
/**
 * Migration 0018: switches on Yoast SEO's llms.txt (Phase 8 step 1b, owner decision G2, 2026-12-15).
 *
 * Yoast SEO 29.1 keeps the switch in its "wpseo" option ("enable_llms_txt", off by default). Saving the option through
 * update_option() runs Yoast's own watcher (Enable_Llms_Txt_Option_Watcher), which writes /llms.txt and schedules its
 * weekly refresh. Which pages it lists is set by Seo\AiVisibility (manual page selection, private pages removed).
 *
 * If Yoast has never been active (no "wpseo" option), nothing is changed and the skip is recorded; the setting can
 * then be switched on in Yoast → Settings → Site features. The old value is recorded for rollback. The owner can
 * switch llms.txt off in Yoast at any time; this migration never runs again.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Turns on Yoast's llms.txt.
 */
final class M0018YoastLlmsTxt implements Migration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0018_yoast_llms_txt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Yoast SEO llms.txt switched on (owner decision G2).';
	}

	/**
	 * Sets "enable_llms_txt" in Yoast's option, or records the skip.
	 *
	 * @param OptionStore $store Options.
	 * @return array<int, array<string, mixed>>
	 */
	public function up( OptionStore $store ): array {
		$current = $store->get( 'wpseo', null );
		if ( ! is_array( $current ) ) {
			return array(
				array(
					'option'  => 'wpseo',
					'key'     => 'enable_llms_txt',
					'skipped' => 'Yoast SEO has not been active on this site; switch llms.txt on in Yoast instead.',
				),
			);
		}
		$old = $current['enable_llms_txt'] ?? null;
		if ( true === $old ) {
			return array();
		}
		$current['enable_llms_txt'] = true;
		$store->set( 'wpseo', $current );
		return array(
			array(
				'option' => 'wpseo',
				'key'    => 'enable_llms_txt',
				'old'    => $old,
				'new'    => true,
			),
		);
	}
}
