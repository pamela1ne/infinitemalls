<?php
/**
 * No Gravatar images: WordPress "Show avatars" off.
 *
 * WooCommerce 11.3.1's customer-account header block shows get_avatar() for signed-in customers
 * (BlockTypes/CustomerAccount::render_visual()), which loads an image from Gravatar using a hash of the
 * customer's email. With avatars off, get_avatar() returns false and the block shows our account icon.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\OptionsMigration;

/**
 * Turns off Settings → Discussion → Show avatars.
 */
final class M0010NoGravatar extends OptionsMigration {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0010_no_gravatar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Avatars off: no customer email hashes sent to Gravatar; the header shows the account icon.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function options(): array {
		return array(
			'show_avatars' => '0',
		);
	}
}
