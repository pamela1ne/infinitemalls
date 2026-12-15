<?php
/**
 * LOCAL TEST ONLY: makes every pending MailPoet background action due now and runs it, a few rounds, so tests can
 * follow automations past their "Delay" steps and let MailPoet's sending worker deliver to the local Mailpit.
 * Run: wp eval-file /seed/mailpoet-tick.php
 */
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}
global $wpdb;
$table = $wpdb->prefix . 'actionscheduler_actions';
$ran   = 0;
for ( $round = 0; $round < 6; $round++ ) {
	$wpdb->query( "UPDATE {$table} SET scheduled_date_gmt = UTC_TIMESTAMP() - INTERVAL 1 SECOND, scheduled_date_local = NOW() - INTERVAL 1 SECOND WHERE status = 'pending' AND hook LIKE 'mailpoet/%'" ); // phpcs:ignore
	$ids = $wpdb->get_col( "SELECT action_id FROM {$table} WHERE status = 'pending' AND hook LIKE 'mailpoet/%' ORDER BY action_id LIMIT 50" ); // phpcs:ignore
	if ( ! $ids ) {
		break;
	}
	foreach ( $ids as $id ) {
		try {
			ActionScheduler::runner()->process_action( (int) $id, 'local-test' );
			++$ran;
		} catch ( \Throwable $e ) {
			++$ran; // Failures are logged by Action Scheduler and MailPoet.
		}
	}
}
// MailPoet's own scheduler and sending worker (its background daemon does the same on a live site).
$container = \MailPoet\DI\ContainerWrapper::getInstance();
for ( $round = 0; $round < 3; $round++ ) {
	$container->get( \MailPoet\Cron\Workers\Scheduler::class )->process( microtime( true ) );
	$container->get( \MailPoet\Cron\Workers\SendingQueue\SendingQueue::class )->process( microtime( true ) );
}
echo $ran . "\n";
