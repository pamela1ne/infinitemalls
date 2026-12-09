<?php
/**
 * Base class for migrations that set option values.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core\Migrations;

/**
 * Applies desired option values, changing only what differs and recording old values.
 */
abstract class OptionsMigration implements Migration {

	/**
	 * Whole-option values: option name => desired value.
	 *
	 * @return array<string, mixed>
	 */
	protected function options(): array {
		return array();
	}

	/**
	 * Keys inside array options (e.g. Dokan settings sections): option name => [key => value].
	 * Other keys in the array are left untouched.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function option_keys(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param OptionStore $store Option storage.
	 */
	public function up( OptionStore $store ): array {
		$changes = array();

		foreach ( $this->options() as $name => $desired ) {
			$current = $store->get( $name, null );
			if ( $current !== $desired ) {
				$store->set( $name, $desired );
				$changes[] = array(
					'option' => $name,
					'key'    => null,
					'old'    => $current,
					'new'    => $desired,
				);
			}
		}

		foreach ( $this->option_keys() as $name => $pairs ) {
			$current = $store->get( $name, array() );
			$current = is_array( $current ) ? $current : array();
			$updated = $current;
			foreach ( $pairs as $key => $desired ) {
				$old = $current[ $key ] ?? null;
				if ( $old !== $desired ) {
					$updated[ $key ] = $desired;
					$changes[]       = array(
						'option' => $name,
						'key'    => $key,
						'old'    => $old,
						'new'    => $desired,
					);
				}
			}
			if ( $updated !== $current ) {
				$store->set( $name, $updated );
			}
		}

		return $changes;
	}
}
