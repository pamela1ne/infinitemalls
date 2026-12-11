<?php
/**
 * Page status storage, so content migrations can be tested without WordPress.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Content;

/**
 * Reads and changes a page's publish status.
 */
interface PageStore {

	/**
	 * Status of a page ("publish", "draft"…), or null if there is no such page.
	 *
	 * @param int $page_id Page ID.
	 */
	public function status( int $page_id ): ?string;

	/**
	 * Sets a page's status.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $status  New status.
	 */
	public function set_status( int $page_id, string $status ): void;
}
