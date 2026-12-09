<?php
/**
 * Allowed values for product import files, read from the same code that creates the terms.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Import;

use Supermall\Catalogue\CategoryTree;
use Supermall\Migrations\M0006PoultryAttributes;

/**
 * Category paths, brands and fixed attribute values that an import file may use.
 */
final class ImportReference {

	/**
	 * Attributes whose values are a fixed list (attribute name => allowed term names).
	 *
	 * @return array<string, list<string>>
	 */
	public static function fixed_attributes(): array {
		$out = array();
		foreach ( M0006PoultryAttributes::ATTRIBUTES as $attribute ) {
			if ( array() !== $attribute['terms'] ) {
				$out[ $attribute['name'] ] = array_values( $attribute['terms'] );
			}
		}
		return $out;
	}

	/**
	 * Attributes whose values grow with the catalogue (new values are allowed).
	 *
	 * @return list<string>
	 */
	public static function open_attributes(): array {
		$out = array();
		foreach ( M0006PoultryAttributes::ATTRIBUTES as $attribute ) {
			if ( array() === $attribute['terms'] ) {
				$out[] = $attribute['name'];
			}
		}
		return $out;
	}

	/**
	 * Category paths as WooCommerce's importer expects them ("Department > Subcategory").
	 *
	 * Products go in a subcategory; a department on its own is accepted but reported as a warning.
	 *
	 * @return array{departments: list<string>, subcategories: list<string>}
	 */
	public static function category_paths(): array {
		$departments   = array();
		$subcategories = array();
		foreach ( CategoryTree::definition() as $department ) {
			$departments[] = $department['name'];
			foreach ( $department['children'] as $child ) {
				$subcategories[] = $department['name'] . ' > ' . $child;
			}
		}
		return array(
			'departments'   => $departments,
			'subcategories' => $subcategories,
		);
	}

	/**
	 * Brands created by code. Others may exist in wp-admin, so unknown brands are a warning, not an error.
	 *
	 * @return list<string>
	 */
	public static function known_brands(): array {
		return array_values( M0006PoultryAttributes::BRANDS );
	}
}
