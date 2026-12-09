<?php
/**
 * Option storage abstraction (testable without WordPress).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core\Migrations;

/**
 * Minimal option API used by migrations and the runner.
 */
interface OptionStore {

	/**
	 * Reads an option.
	 *
	 * @param string $name    Option name.
	 * @param mixed  $fallback Value when missing.
	 * @return mixed
	 */
	public function get( string $name, mixed $fallback = null ): mixed;

	/**
	 * Writes an option.
	 *
	 * @param string $name     Option name.
	 * @param mixed  $value    Value.
	 * @param bool   $autoload Whether to autoload.
	 */
	public function set( string $name, mixed $value, bool $autoload = true ): void;

	/**
	 * Adds an option only if it does not exist (atomic in WordPress). Used as a lock.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 * @return bool True if added.
	 */
	public function add( string $name, mixed $value ): bool;

	/**
	 * Deletes an option.
	 *
	 * @param string $name Option name.
	 */
	public function delete( string $name ): void;
}
