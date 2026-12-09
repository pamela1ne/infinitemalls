<?php
/**
 * Environment status (versions, limits, HPOS, cron, background jobs).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Core;

/**
 * Collects a status snapshot. Contains no personal data or secrets.
 */
final class Status {

	/**
	 * Collects the snapshot.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		global $wp_version;

		$hpos = null;
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			$hpos = \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'custom_order_tables' );
		}

		return array(
			'supermall_core'      => SUPERMALL_CORE_VERSION,
			'wordpress'           => $wp_version,
			'php'                 => PHP_VERSION,
			'woocommerce'         => defined( 'WC_VERSION' ) ? WC_VERSION : null,
			'dokan'               => defined( 'DOKAN_PLUGIN_VERSION' ) ? DOKAN_PLUGIN_VERSION : null,
			'hpos_enabled'        => $hpos,
			'php_memory_limit'    => ini_get( 'memory_limit' ),
			'wp_memory_limit'     => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : null,
			'wp_max_memory_limit' => defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : null,
			'max_execution_time'  => ini_get( 'max_execution_time' ),
			'object_cache'        => (bool) wp_using_ext_object_cache(),
			'wp_cron_disabled'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'as_pending_past_due' => self::past_due_actions(),
			'currency'            => get_option( 'woocommerce_currency' ),
			'migrations_applied'  => array_keys( (array) get_option( \Supermall\Core\Migrations\Runner::LOG_OPTION, array() ) ),
		);
	}

	/**
	 * Number of Action Scheduler jobs that are pending and already due (a backlog means cron isn't keeping up).
	 */
	private static function past_due_actions(): ?int {
		if ( ! class_exists( \ActionScheduler::class ) || ! \ActionScheduler::is_initialized() ) {
			return null;
		}
		$count = \ActionScheduler::store()->query_actions(
			array(
				'status'       => \ActionScheduler_Store::STATUS_PENDING,
				'date'         => as_get_datetime_object( '-10 minutes' ),
				'date_compare' => '<=',
			),
			'count'
		);
		return is_numeric( $count ) ? (int) $count : null;
	}

	public const LOGGED_OPTION = 'supermall_status_logged_version';

	/**
	 * Writes one status line (plus the migration result) to the PHP log as a user notice,
	 * so it shows in WordPress.com's hosting logs. No personal data or secrets.
	 *
	 * @param array<string, mixed>|null $migration_result Runner result, if migrations just ran.
	 */
	public static function log( ?array $migration_result = null ): void {
		$line = '[supermall-core] ' . wp_json_encode(
			array(
				'migrations' => $migration_result,
				'status'     => self::collect(),
			)
		);
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error, WordPress.Security.EscapeOutput.OutputNotEscaped -- Operational log line, not output.
		trigger_error( $line, E_USER_NOTICE );
		update_option( self::LOGGED_OPTION, SUPERMALL_CORE_VERSION, false );
	}

	/**
	 * Logs the status once per deployed plugin version.
	 */
	public static function log_once_per_version(): void {
		if ( get_option( self::LOGGED_OPTION ) !== SUPERMALL_CORE_VERSION ) {
			self::log();
		}
	}
}
