<?php
/**
 * Base for migrations that create (part of) the category tree.
 *
 * Additive only: creates categories whose slug doesn't exist yet and never renames, moves
 * or deletes existing ones, so changes the owner makes in wp-admin are preserved.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Catalogue\CategoryTree;
use Supermall\Catalogue\TermStore;
use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Walks CategoryTree in display order and creates missing categories. Subclasses can limit the walk to
 * some departments (so a later migration adds only new departments and never re-creates categories the
 * owner deleted on purpose), while display order still follows the department's position in the full tree.
 */
abstract class CategoryTreeMigration implements Migration {

	/**
	 * Category storage.
	 *
	 * @var TermStore
	 */
	private TermStore $terms;

	/**
	 * Category tree to create.
	 *
	 * @var array<string, array{name: string, icon: string, children: array<string, string>}>
	 */
	private array $tree;

	/**
	 * Constructor.
	 *
	 * @param TermStore                                                                              $terms Category storage.
	 * @param array<string, array{name: string, icon: string, children: array<string, string>}>|null $tree  Tree (defaults to CategoryTree).
	 */
	public function __construct( TermStore $terms, ?array $tree = null ) {
		$this->terms = $terms;
		$this->tree  = $tree ?? CategoryTree::definition();
	}

	/**
	 * Department slugs this migration creates, or null for all.
	 *
	 * @return array<int, string>|null
	 */
	protected function only_departments(): ?array {
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param OptionStore $store Unused (categories are terms, not options).
	 */
	public function up( OptionStore $store ): array {
		unset( $store );
		$changes  = array();
		$position = 0;
		$only     = $this->only_departments();
		foreach ( $this->tree as $slug => $department ) {
			$order = $position++;
			if ( null !== $only && ! in_array( $slug, $only, true ) ) {
				continue;
			}
			$parent_id = $this->ensure( $department['name'], $slug, 0, $order, $changes );
			$child_pos = 0;
			foreach ( $department['children'] as $child_slug => $child_name ) {
				$this->ensure( $child_name, $child_slug, $parent_id, $child_pos++, $changes );
			}
		}
		return $changes;
	}

	/**
	 * Returns the existing term's ID, or creates it (with its display order) and records the change.
	 *
	 * @param string                                                                  $name     Name.
	 * @param string                                                                  $slug     Slug.
	 * @param int                                                                     $parent_id Parent ID.
	 * @param int                                                                     $order    Display order.
	 * @param array<int, array{option: string, key: ?string, old: mixed, new: mixed}> $changes Change log (by reference).
	 */
	private function ensure( string $name, string $slug, int $parent_id, int $order, array &$changes ): int {
		$existing = $this->terms->find( $slug );
		if ( null !== $existing ) {
			return $existing;
		}
		$id = $this->terms->create( $name, $slug, $parent_id );
		$this->terms->set_order( $id, $order );
		$changes[] = array(
			'option' => 'product_cat',
			'key'    => $slug,
			'old'    => null,
			'new'    => $name,
		);
		return $id;
	}
}
