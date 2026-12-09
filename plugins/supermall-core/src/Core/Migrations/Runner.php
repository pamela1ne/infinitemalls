<?php
/**
 * Runs pending migrations exactly once, under a lock.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core\Migrations;

/**
 * Migration runner. Applied migrations are recorded with their changes for audit/rollback.
 */
final class Runner {

	public const LOG_OPTION  = 'supermall_migrations';
	public const LOCK_OPTION = 'supermall_migrations_lock';
	public const LOCK_TTL    = 300;

	/**
	 * Migrations in order.
	 *
	 * @var array<int, Migration>
	 */
	private array $migrations;

	/**
	 * Option storage.
	 *
	 * @var OptionStore
	 */
	private OptionStore $store;

	/**
	 * Clock (unix seconds), injectable for tests.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param array<int, Migration> $migrations Ordered migrations.
	 * @param OptionStore           $store      Option storage.
	 * @param callable|null         $clock      Returns current unix time.
	 * @throws \InvalidArgumentException When two migrations share an ID.
	 */
	public function __construct( array $migrations, OptionStore $store, ?callable $clock = null ) {
		$ids = array_map( static fn( Migration $m ): string => $m->id(), $migrations );
		if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
			throw new \InvalidArgumentException( 'Duplicate migration IDs.' );
		}
		$this->migrations = $migrations;
		$this->store      = $store;
		$this->clock      = $clock ?? static fn(): int => time();
	}

	/**
	 * Applied migrations log.
	 *
	 * @return array<string, array{applied_at: int, description: string, changes: array<int, array<string, mixed>>}>
	 */
	public function applied(): array {
		$log = $this->store->get( self::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * IDs of migrations not yet applied.
	 *
	 * @return array<int, string>
	 */
	public function pending_ids(): array {
		$applied = $this->applied();
		$pending = array();
		foreach ( $this->migrations as $migration ) {
			if ( ! isset( $applied[ $migration->id() ] ) ) {
				$pending[] = $migration->id();
			}
		}
		return $pending;
	}

	/**
	 * Whether any migration is pending.
	 */
	public function has_pending(): bool {
		return array() !== $this->pending_ids();
	}

	/**
	 * Runs pending migrations in order. Stops at the first failure.
	 *
	 * @return array{applied: array<int, string>, failed: ?string, error: ?string}|null Null if locked by another process.
	 */
	public function run(): ?array {
		if ( ! $this->acquire_lock() ) {
			return null;
		}

		$result = array(
			'applied' => array(),
			'failed'  => null,
			'error'   => null,
		);

		try {
			$log = $this->applied();
			foreach ( $this->migrations as $migration ) {
				if ( isset( $log[ $migration->id() ] ) ) {
					continue;
				}
				try {
					$changes = $migration->up( $this->store );
				} catch ( \Throwable $e ) {
					$result['failed'] = $migration->id();
					$result['error']  = $e->getMessage();
					break;
				}
				$log[ $migration->id() ] = array(
					'applied_at'  => ( $this->clock )(),
					'description' => $migration->description(),
					'changes'     => $changes,
				);
				// Persist after each migration so a later failure doesn't re-run earlier ones.
				$this->store->set( self::LOG_OPTION, $log, false );
				$result['applied'][] = $migration->id();
			}
		} finally {
			$this->store->delete( self::LOCK_OPTION );
		}

		return $result;
	}

	/**
	 * Takes the lock, clearing a stale one.
	 */
	private function acquire_lock(): bool {
		$now = ( $this->clock )();
		if ( $this->store->add( self::LOCK_OPTION, $now ) ) {
			return true;
		}
		$held_since = (int) $this->store->get( self::LOCK_OPTION, 0 );
		if ( $now - $held_since > self::LOCK_TTL ) {
			$this->store->delete( self::LOCK_OPTION );
			return $this->store->add( self::LOCK_OPTION, $now );
		}
		return false;
	}
}
