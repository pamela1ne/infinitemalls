<?php
/**
 * Audit log: who changed (or tried to change) what, when, from which value to which (Phase 6 step 3).
 *
 * Stored in its own table, {prefix}supermall_audit, created by migration 0015. Rows are only ever added; nothing in
 * the plugin updates or deletes them. Values are short strings (prices, costs, statuses), never personal data.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Audit;

/**
 * Writes and reads audit rows.
 */
final class AuditLog {

	/**
	 * Table name without the WordPress prefix.
	 */
	public const TABLE = 'supermall_audit';

	/**
	 * Full table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Creates or updates the table (safe to run again).
	 *
	 * @return bool Whether the table exists afterwards.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  object_type varchar(32) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(40) NOT NULL,
  old_value varchar(255) NOT NULL DEFAULT '',
  new_value varchar(255) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY object (object_type,object_id),
  KEY action (action,created_at)
) {$collate};"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check at install.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Adds one row. Failures are reported to the PHP log (without the values) and never stop the request.
	 *
	 * @param string $object_type 'product' or 'variation'.
	 * @param int    $object_id   Post ID.
	 * @param string $action      What happened, e.g. 'price_blocked', 'cost_proposed', 'cost_approved'.
	 * @param string $old_value   Value before.
	 * @param string $new_value   Value asked for or set.
	 * @param string $note        Short context, e.g. the field or the route.
	 * @param int    $user_id     Who; defaults to the current user.
	 */
	public static function record( string $object_type, int $object_id, string $action, string $old_value = '', string $new_value = '', string $note = '', ?int $user_id = null ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- append-only log table owned by this plugin.
		$ok = $wpdb->insert(
			self::table(),
			array(
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'user_id'     => $user_id ?? get_current_user_id(),
				'object_type' => substr( $object_type, 0, 32 ),
				'object_id'   => $object_id,
				'action'      => substr( $action, 0, 40 ),
				'old_value'   => substr( $old_value, 0, 255 ),
				'new_value'   => substr( $new_value, 0, 255 ),
				'note'        => substr( $note, 0, 255 ),
			),
			array( '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operator signal; no values logged.
			error_log( 'supermall-core: audit row not written (' . $action . ' on ' . $object_type . ' ' . $object_id . ')' );
		}
	}

	/**
	 * Latest rows for one object, newest first.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param int    $limit       Rows (1–100).
	 * @return list<array<string, string>>
	 */
	public static function for_object( string $object_type, int $object_id, int $limit = 10 ): array {
		global $wpdb;
		$limit = max( 1, min( 100, $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- small indexed read on the admin screen.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT created_at, user_id, object_type, object_id, action, old_value, new_value, note FROM %i WHERE object_type = %s AND object_id = %d ORDER BY id DESC LIMIT %d',
				self::table(),
				$object_type,
				$object_id,
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * A page of the log, newest first, optionally for one action and/or one object.
	 *
	 * @param int    $limit     Rows (1–100).
	 * @param int    $offset    Rows to skip.
	 * @param string $action    Action, or '' for all.
	 * @param int    $object_id Object ID, or 0 for all.
	 * @return array{rows: list<array<string, string>>, total: int}
	 */
	public static function page( int $limit, int $offset, string $action = '', int $object_id = 0 ): array {
		global $wpdb;
		$limit  = max( 1, min( 100, $limit ) );
		$offset = max( 0, $offset );
		$where  = '1=1';
		$args   = array( self::table() );
		if ( '' !== $action ) {
			$where .= ' AND action = %s';
			$args[] = $action;
		}
		if ( $object_id > 0 ) {
			$where .= ' AND object_id = %d';
			$args[] = $object_id;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- admin screen; $where holds placeholders only, values are prepared.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $args ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, user_id, object_type, object_id, action, old_value, new_value, note FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $args, array( $limit, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable
		return array(
			'rows'  => is_array( $rows ) ? array_values( $rows ) : array(),
			'total' => $total,
		);
	}
}
