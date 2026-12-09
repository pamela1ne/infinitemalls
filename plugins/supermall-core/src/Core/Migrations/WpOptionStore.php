<?php
/**
 * WordPress implementation of OptionStore.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core\Migrations;

/**
 * Wraps the WordPress options API.
 */
final class WpOptionStore implements OptionStore {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name    Option name.
	 * @param mixed  $fallback Value when missing.
	 */
	public function get( string $name, mixed $fallback = null ): mixed {
		return get_option( $name, $fallback );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name     Option name.
	 * @param mixed  $value    Value.
	 * @param bool   $autoload Whether to autoload.
	 */
	public function set( string $name, mixed $value, bool $autoload = true ): void {
		update_option( $name, $value, $autoload );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 */
	public function add( string $name, mixed $value ): bool {
		return add_option( $name, $value, '', false );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name Option name.
	 */
	public function delete( string $name ): void {
		delete_option( $name );
	}
}
