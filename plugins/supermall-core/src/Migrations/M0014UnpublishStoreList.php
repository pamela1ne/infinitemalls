<?php
/**
 * Unpublishes Dokan's "Store List" page (the public supplier directory). Owner approved in the Phase 6 plan,
 * step 0 ("yes", 2026-12-11): unpublish, not delete. The page becomes a draft, so it can be published again.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Content\PageStore;
use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Sets the page named in Dokan's settings (dokan_pages → store_listing) to draft, if it is published.
 */
final class M0014UnpublishStoreList implements Migration {

	/**
	 * Constructor.
	 *
	 * @param PageStore $pages Page storage.
	 */
	public function __construct( private readonly PageStore $pages ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return '0014_unpublish_store_list';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Dokan "Store List" page (public supplier directory) set to draft.';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param OptionStore $options Option storage (reads dokan_pages).
	 */
	public function up( OptionStore $options ): array {
		$dokan_pages = $options->get( 'dokan_pages', array() );
		$page_id     = is_array( $dokan_pages ) ? (int) ( $dokan_pages['store_listing'] ?? 0 ) : 0;
		$old         = $this->pages->status( $page_id );
		if ( 'publish' !== $old ) {
			return array();
		}
		$this->pages->set_status( $page_id, 'draft' );
		return array(
			array(
				'option' => 'post_status',
				'key'    => 'page ' . $page_id,
				'old'    => $old,
				'new'    => 'draft',
			),
		);
	}
}
