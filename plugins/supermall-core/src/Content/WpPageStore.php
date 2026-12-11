<?php
/**
 * WordPress implementation of PageStore.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Content;

/**
 * Uses get_post_status() / wp_update_post().
 */
final class WpPageStore implements PageStore {

	/**
	 * Status of a page, or null if there is no such page.
	 *
	 * @param int $page_id Page ID.
	 */
	public function status( int $page_id ): ?string {
		if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
			return null;
		}
		$status = get_post_status( $page_id );
		return false === $status ? null : (string) $status;
	}

	/**
	 * Sets a page's status.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $status  New status.
	 */
	public function set_status( int $page_id, string $status ): void {
		wp_update_post(
			array(
				'ID'          => $page_id,
				'post_status' => $status,
			)
		);
	}
}
