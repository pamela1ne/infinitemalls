<?php
/**
 * Migration 0015: creates the audit log table (Phase 6 step 3). Adds a table only; changes no existing data.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Migrations;

use Supermall\Core\Migrations\Migration;
use Supermall\Core\Migrations\OptionStore;

/**
 * Creates {prefix}supermall_audit.
 */
final class M0015AuditLogTable implements Migration {

	/**
	 * Creates the table; returns whether it exists afterwards.
	 *
	 * @var callable(): bool
	 */
	private $install;

	/**
	 * Constructor.
	 *
	 * @param callable(): bool $install Table installer (AuditLog::install in production).
	 */
	public function __construct( callable $install ) {
		$this->install = $install;
	}

	/**
	 * Migration ID.
	 */
	public function id(): string {
		return '0015_audit_log_table';
	}

	/**
	 * Description for the log.
	 */
	public function description(): string {
		return 'Audit log table supermall_audit created (price, status and cost changes on supplier products).';
	}

	/**
	 * Creates the table.
	 *
	 * @param OptionStore $options Unused.
	 * @return list<array<string, mixed>>
	 * @throws \RuntimeException When the table could not be created, so the runner retries on the next load.
	 */
	public function up( OptionStore $options ): array {
		unset( $options );
		if ( ! ( $this->install )() ) {
			throw new \RuntimeException( 'Audit log table could not be created.' );
		}
		return array(
			array(
				'option' => 'table',
				'key'    => 'supermall_audit',
				'old'    => null,
				'new'    => 'created',
			),
		);
	}
}
