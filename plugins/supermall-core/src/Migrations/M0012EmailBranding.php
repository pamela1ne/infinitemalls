<?php
/**
 * Customer email colours from the theme palette (theme.json).
 *
 * WooCommerce 11.3.1 can copy colours from the theme ("Sync with theme"), but locally it left the
 * WooCommerce defaults (purple #6D44FF) in place, so the colours are set here and the sync is turned off
 * to stop them being overwritten. Settings → Emails can still change them by hand.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Sets WooCommerce email colours to the infinitemalls palette.
 */
final class M0012EmailBranding extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0012_email_branding';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Customer emails use the store colours (flame, warm white, ink); theme colour sync off.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function options(): array {
		return array(
			'woocommerce_email_auto_sync_with_theme'  => 'no',
			'woocommerce_email_base_color'            => '#CF3417', // Flame: header title, links, accents.
			'woocommerce_email_background_color'      => '#FFF6F1', // Warm white: around the email.
			'woocommerce_email_body_background_color' => '#FFFFFF', // White: the email body.
			'woocommerce_email_text_color'            => '#231815', // Ink.
			'woocommerce_email_footer_text_color'     => '#6F6460', // Muted text.
		);
	}
}
