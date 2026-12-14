<?php
/**
 * Statement storage (Phase 7 step 5): two tables owned by this plugin, added by migration 0017.
 *
 * `supermall_statements`: one row per supplier per week (unique), with its status, cached totals and the payout
 * record. `supermall_statement_lines`: sales, deductions, adjustments and carried amounts, each with a unique line
 * key, so the same item, refund step or carried balance can never be counted on two statements. Rows are never
 * deleted; a locked (paid or closed) statement is never changed.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Settlements;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- this class is the access layer of the plugin's own settlement tables: reads must be fresh (money); table names come from $wpdb->prefix and constants, every value goes through prepare().

/**
 * Database access for statements and their lines.
 */
final class StatementStore {

	/**
	 * Table names without the WordPress prefix.
	 */
	public const STATEMENTS = 'supermall_statements';
	public const LINES      = 'supermall_statement_lines';

	/**
	 * Option: withholding rate in basis points (0 = off).
	 */
	public const RATE_OPTION = 'supermall_settlement_withholding_bp';

	/**
	 * Full statements table name.
	 */
	public static function statements(): string {
		global $wpdb;
		return $wpdb->prefix . self::STATEMENTS;
	}

	/**
	 * Full lines table name.
	 */
	public static function lines_table(): string {
		global $wpdb;
		return $wpdb->prefix . self::LINES;
	}

	/**
	 * Creates or updates both tables (safe to run again).
	 *
	 * @return bool Whether both tables exist afterwards.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$statements = self::statements();
		$lines      = self::lines_table();
		$collate    = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$statements} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  supplier_id bigint(20) unsigned NOT NULL,
  week_start date NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'open',
  sales_cents bigint(20) NOT NULL DEFAULT 0,
  deductions_cents bigint(20) NOT NULL DEFAULT 0,
  adjustments_cents bigint(20) NOT NULL DEFAULT 0,
  carried_cents bigint(20) NOT NULL DEFAULT 0,
  total_cents bigint(20) NOT NULL DEFAULT 0,
  withholding_bp int(11) NOT NULL DEFAULT 0,
  withholding_cents bigint(20) NOT NULL DEFAULT 0,
  net_cents bigint(20) NOT NULL DEFAULT 0,
  line_count int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  approved_at datetime NULL DEFAULT NULL,
  approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
  paid_on date NULL DEFAULT NULL,
  paid_method varchar(20) NOT NULL DEFAULT '',
  paid_reference varchar(100) NOT NULL DEFAULT '',
  paid_cents bigint(20) NOT NULL DEFAULT 0,
  paid_by bigint(20) unsigned NOT NULL DEFAULT 0,
  paid_recorded_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY supplier_week (supplier_id,week_start),
  KEY week_status (week_start,status),
  KEY supplier_status (supplier_id,status)
) {$collate};"
		);
		dbDelta(
			"CREATE TABLE {$lines} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  statement_id bigint(20) unsigned NOT NULL,
  supplier_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL,
  line_key varchar(64) NOT NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  item_id bigint(20) unsigned NOT NULL DEFAULT 0,
  qty int(11) NOT NULL DEFAULT 0,
  unit_cents bigint(20) NOT NULL DEFAULT 0,
  amount_cents bigint(20) NOT NULL DEFAULT 0,
  note varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY line_key (line_key),
  KEY statement (statement_id),
  KEY supplier_item (supplier_id,item_id),
  KEY order_kind (order_id,kind)
) {$collate};"
		);
		$ok = $statements === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $statements ) ) )
			&& $lines === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $lines ) ) );
		return $ok;
	}

	/**
	 * Withholding rate in basis points.
	 */
	public static function rate(): int {
		return max( 0, min( SettlementRules::MAX_WITHHOLDING_BP, (int) get_option( self::RATE_OPTION, 0 ) ) );
	}

	/**
	 * Current UTC time for the datetime columns.
	 */
	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * One statement.
	 *
	 * @param int $id Statement ID.
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = self::statements();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? self::clean( $row ) : null;
	}

	/**
	 * A supplier's statement for a week, created (open) when there is none.
	 *
	 * @param int    $supplier Supplier user ID.
	 * @param string $week     Week key.
	 * @return array<string, mixed>|null
	 */
	public static function for_week( int $supplier, string $week ): ?array {
		global $wpdb;
		$table = self::statements();
		$now   = self::now();
		// INSERT IGNORE: the unique supplier/week key makes a second request reuse the first one's row.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (supplier_id, week_start, status, withholding_bp, created_at, updated_at) VALUES (%d, %s, %s, %d, %s, %s)", $supplier, $week, SettlementRules::OPEN, self::rate(), $now, $now ) );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE supplier_id = %d AND week_start = %s", $supplier, $week ), ARRAY_A );
		return is_array( $row ) ? self::clean( $row ) : null;
	}

	/**
	 * Statements of a week, by supplier.
	 *
	 * @param string $week Week key.
	 * @return list<array<string, mixed>>
	 */
	public static function of_week( string $week ): array {
		global $wpdb;
		$table = self::statements();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE week_start = %s ORDER BY supplier_id ASC LIMIT 500", $week ), ARRAY_A );
		return array_map( array( self::class, 'clean' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A supplier's statements, newest week first.
	 *
	 * @param int $supplier Supplier user ID.
	 * @param int $limit    Rows.
	 * @param int $offset   Rows to skip.
	 * @return list<array<string, mixed>>
	 */
	public static function of_supplier( int $supplier, int $limit, int $offset = 0 ): array {
		global $wpdb;
		$table = self::statements();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE supplier_id = %d ORDER BY week_start DESC LIMIT %d OFFSET %d", $supplier, max( 1, min( 100, $limit ) ), max( 0, $offset ) ), ARRAY_A );
		return array_map( array( self::class, 'clean' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Number of a supplier's statements.
	 *
	 * @param int $supplier Supplier user ID.
	 */
	public static function count_of_supplier( int $supplier ): int {
		global $wpdb;
		$table = self::statements();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE supplier_id = %d", $supplier ) );
	}

	/**
	 * Amount paid to a supplier with a payout date in a range.
	 *
	 * @param int    $supplier Supplier user ID.
	 * @param string $from     First day ('Y-m-d').
	 * @param string $to       Last day ('Y-m-d').
	 */
	public static function paid_between( int $supplier, string $from, string $to ): int {
		global $wpdb;
		$table = self::statements();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(paid_cents), 0) FROM {$table} WHERE supplier_id = %d AND status = %s AND paid_on BETWEEN %s AND %s", $supplier, SettlementRules::PAID, $from, $to ) );
	}

	/**
	 * Weeks with statements, newest first, with counts and totals per status.
	 *
	 * @param int $limit  Weeks.
	 * @param int $offset Weeks to skip.
	 * @return list<array{week: string, statements: int, net: int, open: int, approved: int, paid: int, closed: int}>
	 */
	public static function weeks( int $limit, int $offset = 0 ): array {
		global $wpdb;
		$table = self::statements();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT week_start, COUNT(*) AS statements, SUM(GREATEST(net_cents, 0)) AS net, SUM(status = 'open') AS open_count, SUM(status = 'approved') AS approved_count, SUM(status = 'paid') AS paid_count, SUM(status = 'closed') AS closed_count FROM {$table} GROUP BY week_start ORDER BY week_start DESC LIMIT %d OFFSET %d", max( 1, min( 100, $limit ) ), max( 0, $offset ) ), ARRAY_A );
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'week'       => (string) $row['week_start'],
				'statements' => (int) $row['statements'],
				'net'        => (int) $row['net'],
				'open'       => (int) $row['open_count'],
				'approved'   => (int) $row['approved_count'],
				'paid'       => (int) $row['paid_count'],
				'closed'     => (int) $row['closed_count'],
			);
		}
		return $out;
	}

	/**
	 * Number of weeks with statements.
	 */
	public static function count_weeks(): int {
		global $wpdb;
		$table = self::statements();
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT week_start) FROM {$table}" );
	}

	/**
	 * Statements in a status (oldest week first), e.g. closed ones whose negative balance may need carrying.
	 *
	 * @param string $status   Status.
	 * @param int    $supplier Supplier user ID (0 = all).
	 * @return list<array<string, mixed>>
	 */
	public static function with_status( string $status, int $supplier = 0 ): array {
		global $wpdb;
		$table = self::statements();
		$rows  = $supplier > 0
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s AND supplier_id = %d ORDER BY week_start ASC LIMIT 500", $status, $supplier ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY week_start ASC LIMIT 500", $status ), ARRAY_A );
		return array_map( array( self::class, 'clean' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Closed statements with a negative net that is not yet on a later statement, oldest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function to_carry(): array {
		global $wpdb;
		$table = self::statements();
		$lines = self::lines_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT s.* FROM {$table} s WHERE s.status = %s AND s.net_cents < 0 AND NOT EXISTS (SELECT 1 FROM {$lines} l WHERE l.line_key = CONCAT('carry:', s.id)) ORDER BY s.week_start ASC LIMIT 500", SettlementRules::CLOSED ), ARRAY_A );
		return array_map( array( self::class, 'clean' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Lines of a statement, in the order they were added.
	 *
	 * @param int $statement Statement ID.
	 * @return list<array<string, mixed>>
	 */
	public static function lines( int $statement ): array {
		global $wpdb;
		$table = self::lines_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE statement_id = %d ORDER BY id ASC", $statement ), ARRAY_A );
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'           => (int) $row['id'],
				'statement_id' => (int) $row['statement_id'],
				'supplier_id'  => (int) $row['supplier_id'],
				'kind'         => (string) $row['kind'],
				'line_key'     => (string) $row['line_key'],
				'order_id'     => (int) $row['order_id'],
				'item_id'      => (int) $row['item_id'],
				'qty'          => (int) $row['qty'],
				'unit_cents'   => (int) $row['unit_cents'],
				'amount_cents' => (int) $row['amount_cents'],
				'note'         => (string) $row['note'],
				'created_at'   => (string) $row['created_at'],
				'created_by'   => (int) $row['created_by'],
			);
		}
		return $out;
	}

	/**
	 * Sale lines of order lines, with what was already deducted from them.
	 *
	 * @param int[] $items Order line IDs.
	 * @return array<int, array{statement_id: int, supplier_id: int, qty: int, unit_cents: int, deducted: int}> Item ID => sale line.
	 */
	public static function sales_of_items( array $items ): array {
		global $wpdb;
		$items = array_values( array_unique( array_filter( array_map( 'intval', $items ), static fn( int $i ): bool => $i > 0 ) ) );
		if ( array() === $items ) {
			return array();
		}
		$table    = self::lines_table();
		$in       = implode( ',', array_fill( 0, count( $items ), '%d' ) );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT kind, statement_id, supplier_id, item_id, qty, unit_cents FROM {$table} WHERE item_id IN ({$in}) AND kind IN ('sale','deduction')", ...$items ), ARRAY_A );
		$out      = array();
		$deducted = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$item = (int) $row['item_id'];
			if ( SettlementRules::SALE === $row['kind'] ) {
				$out[ $item ] = array(
					'statement_id' => (int) $row['statement_id'],
					'supplier_id'  => (int) $row['supplier_id'],
					'qty'          => (int) $row['qty'],
					'unit_cents'   => (int) $row['unit_cents'],
					'deducted'     => 0,
				);
			} else {
				$deducted[ $item ] = ( $deducted[ $item ] ?? 0 ) + (int) $row['qty'];
			}
		}
		foreach ( $deducted as $item => $qty ) {
			if ( isset( $out[ $item ] ) ) {
				$out[ $item ]['deducted'] = $qty;
			}
		}
		return $out;
	}

	/**
	 * Whether a carried balance from a statement is already on a later statement.
	 *
	 * @param int $statement Statement ID.
	 */
	public static function is_carried( int $statement ): bool {
		global $wpdb;
		$table = self::lines_table();
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE line_key = %s", SettlementRules::carry_key( $statement ) ) );
	}

	/**
	 * Adds a line to an open statement. The unique line key makes a repeated or concurrent add a no-op.
	 *
	 * @param array<string, mixed> $statement Statement (must be open).
	 * @param array<string, mixed> $line      kind, line_key, order_id, item_id, qty, unit_cents, amount_cents, note.
	 * @return bool Whether the line was added.
	 */
	public static function add_line( array $statement, array $line ): bool {
		global $wpdb;
		if ( ! SettlementRules::is_open( (string) $statement['status'] ) ) {
			return false;
		}
		$table = self::lines_table();
		$from  = self::statements();
		$note  = (string) ( $line['note'] ?? '' );
		// INSERT … SELECT only while the statement is still open (an approval running at the same moment cannot miss a
		// line), and IGNORE keeps the line key unique without a database error.
		$done = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (statement_id, supplier_id, kind, line_key, order_id, item_id, qty, unit_cents, amount_cents, note, created_at, created_by) SELECT id, supplier_id, %s, %s, %d, %d, %d, %d, %d, %s, %s, %d FROM {$from} WHERE id = %d AND status = %s",
				substr( (string) $line['kind'], 0, 20 ),
				substr( (string) $line['line_key'], 0, 64 ),
				(int) ( $line['order_id'] ?? 0 ),
				(int) ( $line['item_id'] ?? 0 ),
				(int) ( $line['qty'] ?? 0 ),
				(int) ( $line['unit_cents'] ?? 0 ),
				(int) $line['amount_cents'],
				function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 255 ) : substr( $note, 0, 255 ),
				self::now(),
				get_current_user_id(),
				(int) $statement['id'],
				SettlementRules::OPEN
			)
		);
		return 1 === $done;
	}

	/**
	 * Works out and stores a statement's totals from its lines, while it is in the given status (open statements as
	 * lines are added; once more right after approval, when no line can be added any more, to freeze them).
	 *
	 * @param int    $id     Statement ID.
	 * @param string $status Status the statement must have.
	 * @return array<string, mixed>|null The statement afterwards.
	 */
	public static function refresh( int $id, string $status = SettlementRules::OPEN ): ?array {
		global $wpdb;
		$statement = self::find( $id );
		if ( null === $statement || $status !== $statement['status'] || SettlementRules::is_locked( $status ) ) {
			return $statement;
		}
		$bp     = self::rate();
		$lines  = self::lines( $id );
		$totals = SettlementRules::totals( $lines, $bp );
		$wpdb->update(
			self::statements(),
			array(
				'sales_cents'       => $totals['sales'],
				'deductions_cents'  => $totals['deductions'],
				'adjustments_cents' => $totals['adjustments'],
				'carried_cents'     => $totals['carried'],
				'total_cents'       => $totals['total'],
				'withholding_bp'    => $bp,
				'withholding_cents' => $totals['withholding'],
				'net_cents'         => $totals['net'],
				'line_count'        => count( $lines ),
				'updated_at'        => self::now(),
			),
			array(
				'id'     => $id,
				'status' => $status,
			),
			array( '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s' ),
			array( '%d', '%s' )
		);
		return self::find( $id );
	}

	/**
	 * Moves a statement from one status to another, only if it is still in the expected status.
	 *
	 * @param int                  $id     Statement ID.
	 * @param string               $from   Expected status.
	 * @param string               $to     New status.
	 * @param array<string, mixed> $fields Other columns to set (column => [value, format]).
	 * @return bool Whether the change was made.
	 */
	public static function transition( int $id, string $from, string $to, array $fields = array() ): bool {
		global $wpdb;
		$data    = array(
			'status'     => $to,
			'updated_at' => self::now(),
		);
		$formats = array( '%s', '%s' );
		foreach ( $fields as $column => $pair ) {
			$data[ $column ] = $pair[0];
			$formats[]       = $pair[1];
		}
		$done = $wpdb->update(
			self::statements(),
			$data,
			array(
				'id'     => $id,
				'status' => $from,
			),
			$formats,
			array( '%d', '%s' )
		);
		return 1 === $done;
	}

	/**
	 * Typed statement row.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return array<string, mixed>
	 */
	private static function clean( array $row ): array {
		$out = array();
		foreach ( $row as $key => $value ) {
			$out[ $key ] = in_array( $key, array( 'week_start', 'status', 'created_at', 'updated_at', 'approved_at', 'paid_on', 'paid_method', 'paid_reference', 'paid_recorded_at' ), true ) ? (string) $value : (int) $value;
		}
		return $out;
	}
}
