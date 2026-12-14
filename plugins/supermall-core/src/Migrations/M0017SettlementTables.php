<?php
/**
 * Migration 0017: creates the supplier statement tables (Phase 7 step 5). Adds tables only; changes no existing data.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Creates {prefix}supermall_statements and {prefix}supermall_statement_lines.
 */
final class M0017SettlementTables implements Migration {

	/**
	 * Creates the tables; returns whether they exist afterwards.
	 *
	 * @var callable(): bool
	 */
	private $install;

	/**
	 * Constructor.
	 *
	 * @param callable(): bool $install Tables installer (StatementStore::install in production).
	 */
	public function __construct( callable $install ) {
		$this->install = $install;
	}

	/**
	 * Migration ID.
	 */
	public function id(): string {
		return '0017_settlement_tables';
	}

	/**
	 * Description for the log.
	 */
	public function description(): string {
		return 'Supplier statement tables supermall_statements and supermall_statement_lines created (weekly settlements).';
	}

	/**
	 * Creates the tables.
	 *
	 * @param OptionStore $options Unused.
	 * @return list<array<string, mixed>>
	 * @throws \RuntimeException When the table could not be created, so the runner retries on the next load.
	 */
	public function up( OptionStore $options ): array {
		unset( $options );
		if ( ! ( $this->install )() ) {
			throw new \RuntimeException( 'Settlement tables could not be created.' );
		}
		return array(
			array(
				'option' => 'table',
				'key'    => 'supermall_statements, supermall_statement_lines',
				'old'    => null,
				'new'    => 'created',
			),
		);
	}
}
