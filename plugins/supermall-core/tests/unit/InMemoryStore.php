<?php
declare( strict_types=1 );

namespace Supermall\Tests\unit;

use Supermall\Core\Migrations\OptionStore;

/** Test double for the options API. */
final class InMemoryStore implements OptionStore {
	/** @var array<string, mixed> */
	public array $data = array();
	public int $writes = 0;

	public function get( string $name, mixed $fallback = null ): mixed {
		return array_key_exists( $name, $this->data ) ? $this->data[ $name ] : $fallback;
	}
	public function set( string $name, mixed $value, bool $autoload = true ): void {
		$this->data[ $name ] = $value;
		++$this->writes;
	}
	public function add( string $name, mixed $value ): bool {
		if ( array_key_exists( $name, $this->data ) ) {
			return false;
		}
		$this->data[ $name ] = $value;
		return true;
	}
	public function delete( string $name ): void {
		unset( $this->data[ $name ] );
	}
}
