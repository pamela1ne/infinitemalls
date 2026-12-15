<?php
/**
 * MailPoet rules: marketing email only reaches customers who said yes (Phase 8 step 3, owner decisions E1–E3).
 *
 * Checked against MailPoet 5.48.0 source:
 * - MailPoet copies every WordPress account (suppliers and admins too) into its "WordPress Users" list. A new copy is
 *   "unconfirmed", and with "subscribe on registration" on, MailPoet emails it a confirmation request even when the
 *   account never ticked the box (e.g. an account made at checkout or by an admin). Here, being copied is never
 *   consent: a new copy is "unsubscribed" (`mailpoet_subscriber_data_before_save`). Ticking the box still works,
 *   because that creates the subscriber before the account and the copy then only updates it.
 * - Supplier, admin and other staff accounts are always "unsubscribed": when copied, when they subscribe through any
 *   form or the API, when their role changes, and in a daily check. MailPoet never sends marketing email to an
 *   unsubscribed address.
 * - MailPoet sends an automation email to anyone, subscribed or not, when an order or cart event leads to it with no
 *   "Delay" step in between (it calls those transactional). Saving such an automation as active is refused here.
 * - MailPoet's site cookies (only at tracking level "full") also need "Analytics" consent (WP Consent API).
 * - Supplier roles are removed from every MailPoet permission (by default only administrators and editors have any).
 * - An automation email about an order is not sent for a supplier part of the order (Dokan sub-order; MailPoet's
 *   order triggers would otherwise fire once per supplier), nor when the order was cancelled, failed or refunded, or has
 *   any refund or cancel/return request that was not refused (owner decision R1 b). The step then fails and is logged.
 * - WooCommerce back-in-stock sign-ups always need the confirmation click.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Marketing;

use Supermall\Orders\CancelRequests;
use Supermall\Orders\RequestRules;

/**
 * Hooks into MailPoet's public filters and actions; does nothing when MailPoet is not active.
 */
final class MailPoetRules {

	/** Roles that may receive marketing email when they opted in. Every other role is staff or supplier. */
	public const CUSTOMER_ROLES = array( 'customer', 'subscriber' );

	/** Roles that must never get any MailPoet permission. */
	public const SUPPLIER_ROLES = array( 'seller', 'vendor_staff' );

	public const RECONCILE_HOOK = 'supermall_mailpoet_staff_check';
	public const GROUP          = 'supermall';
	public const RULE_ID        = 'supermall-marketing-needs-delay';

	/**
	 * Addresses to check at the end of the request.
	 *
	 * @var array<string,bool>
	 */
	private static array $pending = array();

	/** Most accounts checked by one daily run. */
	private const RECONCILE_LIMIT = 1000;

	private const SEND_EMAIL = 'mailpoet:send-email';
	private const DELAY      = 'core:delay';

	/**
	 * Triggers after which MailPoet sends without checking the subscription when no "Delay" step comes first.
	 * Copied from MailPoet 5.48.0 SendEmailAction::TRANSACTIONAL_TRIGGERS; the live constant is used when present.
	 */
	private const TRANSACTIONAL_TRIGGERS = array(
		'mailpoet:custom-trigger',
		'woocommerce:order-status-changed',
		'woocommerce:order-created',
		'woocommerce:order-paid',
		'woocommerce:order-completed',
		'woocommerce:order-cancelled',
		'woocommerce:abandoned-cart',
		'woocommerce-subscriptions:subscription-created',
	);

	/** Settings agreed with the owner (PROGRESS, step 3 plan): key => expected value. */
	public const EXPECTED_SETTINGS = array(
		'tracking.level'                         => 'partial',
		'signup_confirmation.enabled'            => true,
		'subscribe.on_register.enabled'          => true,
		'woocommerce.optin_on_checkout.enabled'  => true,
		'mailpoet_subscribe_old_woocommerce_customers.enabled' => false,
		'woocommerce.use_mailpoet_editor'        => false,
		'woocommerce.optin_on_checkout.segments' => self::A_LIST,
		'subscribe.on_register.segments'         => self::A_LIST,
	);

	/** Expected value meaning "at least one list chosen" (the welcome email only follows a newsletter list). */
	public const A_LIST = '(a list)';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'mailpoet_is_cookie_tracking_enabled', array( self::class, 'cookie_tracking' ), 99 );
		add_filter( 'mailpoet_subscriber_data_before_save', array( self::class, 'sync_data' ), 99 );
		add_action( 'mailpoet_segment_subscribed', array( self::class, 'on_segment_subscribed' ), 1 );
		add_action( 'mailpoet_subscription_confirmed', array( self::class, 'on_subscriber' ), 1 );
		add_action( 'mailpoet_subscription_after_subscribe', array( self::class, 'on_subscriber' ), 1 );
		add_action( 'mailpoet_subscriber_created', array( self::class, 'on_subscriber_id' ), 20 );
		add_action( 'mailpoet_subscriber_status_changed', array( self::class, 'on_subscriber_id' ), 20 );
		add_action( 'set_user_role', array( self::class, 'on_user_changed' ), 20 );
		add_action( 'add_user_role', array( self::class, 'on_user_changed' ), 20 );
		add_action( 'profile_update', array( self::class, 'on_user_changed' ), 20 );
		add_action( 'mailpoet/automation/before_save', array( self::class, 'check_automation' ), 20 );
		add_filter( 'mailpoet_automation_send_email_action_meta', array( self::class, 'check_order_email' ), 20, 2 );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
		add_action( self::RECONCILE_HOOK, array( self::class, 'reconcile' ) );
		add_filter( 'option_woocommerce_customer_stock_notifications_require_double_opt_in', array( self::class, 'yes' ) );
		add_filter( 'default_option_woocommerce_customer_stock_notifications_require_double_opt_in', array( self::class, 'yes' ) );
		foreach ( array( 'access_plugin_admin', 'manage_settings', 'manage_features', 'manage_emails', 'manage_subscribers', 'manage_forms', 'manage_segments', 'manage_help' ) as $permission ) {
			add_filter( 'mailpoet_permission_' . $permission, array( self::class, 'permission_roles' ), 99 );
		}
		add_action( 'admin_notices', array( self::class, 'settings_notice' ) );
	}

	/**
	 * MailPoet's cookies (`mailpoet_subscriber`, `mailpoet_page_view`, `mailpoet_revenue_tracking`) need "Analytics".
	 *
	 * @param mixed $enabled MailPoet's own answer (true only at tracking level "full").
	 */
	public static function cookie_tracking( $enabled ): bool {
		return (bool) $enabled && function_exists( 'wp_has_consent' ) && wp_has_consent( 'statistics' );
	}

	/**
	 * Being copied from a WordPress account is never consent; staff and suppliers are always unsubscribed.
	 *
	 * @param mixed $data Subscriber data from MailPoet's WordPress-user copy.
	 * @return mixed
	 */
	public static function sync_data( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		if ( ! isset( $data['id'] ) ) {
			$data['status'] = 'unsubscribed';
		}
		$user = isset( $data['wp_user_id'] ) ? get_userdata( (int) $data['wp_user_id'] ) : false;
		if ( $user instanceof \WP_User && self::is_staff( (array) $user->roles ) ) {
			$data['status'] = 'unsubscribed';
		}
		return $data;
	}

	/**
	 * Whether an account with these roles must never receive marketing email.
	 *
	 * @param array<int|string,mixed> $roles Account roles.
	 */
	public static function is_staff( array $roles ): bool {
		$roles = array_map( 'strval', array_values( $roles ) );
		if ( array() === $roles ) {
			return true; // An account without a role is not a customer account.
		}
		return array() !== array_diff( $roles, self::CUSTOMER_ROLES );
	}

	/**
	 * A subscriber was added to a list.
	 *
	 * @param mixed $subscriber_segment MailPoet SubscriberSegmentEntity.
	 */
	public static function on_segment_subscribed( $subscriber_segment ): void {
		if ( is_object( $subscriber_segment ) && method_exists( $subscriber_segment, 'getSubscriber' ) ) {
			self::on_subscriber( $subscriber_segment->getSubscriber() );
		}
	}

	/**
	 * A subscriber subscribed or confirmed.
	 *
	 * @param mixed $subscriber MailPoet SubscriberEntity.
	 */
	public static function on_subscriber( $subscriber ): void {
		if ( is_object( $subscriber ) && method_exists( $subscriber, 'getEmail' ) ) {
			self::enforce_email( (string) $subscriber->getEmail() );
		}
	}

	/**
	 * MailPoet's end-of-request notice that a subscriber was created or changed status (sent at shutdown, after
	 * MailPoet saved everything, so it also covers its API and forms, which set the status after the list hook).
	 *
	 * @param mixed $subscriber_id MailPoet subscriber ID.
	 */
	public static function on_subscriber_id( $subscriber_id ): void {
		global $wpdb;
		$id = (int) $subscriber_id;
		if ( $id <= 0 ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One row of MailPoet's own table.
		$email = $wpdb->get_var( $wpdb->prepare( 'SELECT email FROM %i WHERE id = %d', $wpdb->prefix . 'mailpoet_subscribers', $id ) );
		if ( is_string( $email ) ) {
			self::enforce_email( $email );
		}
	}

	/**
	 * An account's role or details changed.
	 *
	 * @param mixed $user_id Account ID.
	 */
	public static function on_user_changed( $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof \WP_User && self::is_staff( (array) $user->roles ) ) {
			self::unsubscribe( (string) $user->user_email );
		}
	}

	/**
	 * Queues the address; staff and supplier addresses are unsubscribed at the end of the request, after MailPoet has
	 * saved (its API and forms set the status after the hooks that report a new subscription).
	 *
	 * @param string $email Address.
	 */
	public static function enforce_email( string $email ): void {
		if ( '' === $email ) {
			return;
		}
		if ( array() === self::$pending ) {
			add_action( 'shutdown', array( self::class, 'enforce_pending' ), 100 );
		}
		self::$pending[ strtolower( $email ) ] = true;
	}

	/**
	 * Unsubscribes every queued address that belongs to a staff or supplier account.
	 */
	public static function enforce_pending(): void {
		$emails        = array_keys( self::$pending );
		self::$pending = array();
		foreach ( $emails as $email ) {
			$user = get_user_by( 'email', (string) $email );
			if ( $user instanceof \WP_User && self::is_staff( (array) $user->roles ) ) {
				self::unsubscribe( (string) $email );
			}
		}
	}

	/**
	 * Unsubscribes through MailPoet's public API (status and every list). Quiet when it already is unsubscribed.
	 *
	 * @param string $email Address.
	 */
	private static function unsubscribe( string $email ): bool {
		if ( '' === $email || ! class_exists( '\MailPoet\API\API' ) ) {
			return false;
		}
		try {
			$api = \MailPoet\API\API::MP( 'v1' );
			$row = $api->getSubscriber( $email );
			if ( is_array( $row ) && 'unsubscribed' === ( $row['status'] ?? '' ) ) {
				return false;
			}
			$api->unsubscribe( $email );
			return true;
		} catch ( \Throwable $e ) {
			return false; // Not a subscriber, or already unsubscribed.
		}
	}

	/**
	 * Refuses to activate an automation that would email people who did not agree to marketing email.
	 *
	 * @param mixed $automation MailPoet Automation.
	 * @throws \MailPoet\Automation\Engine\Exceptions MailPoet's validation exception (shown in the automation editor).
	 * @throws \UnexpectedValueException When MailPoet's exception class is missing.
	 */
	public static function check_automation( $automation ): void {
		if ( ! is_object( $automation ) || ! method_exists( $automation, 'getStatus' ) || ! method_exists( $automation, 'getSteps' ) ) {
			return;
		}
		if ( 'active' !== $automation->getStatus() ) {
			return;
		}
		$steps = array();
		foreach ( (array) $automation->getSteps() as $step ) {
			$steps[ (string) $step->getId() ] = array(
				'key'  => (string) $step->getKey(),
				'next' => array_map( 'strval', (array) $step->getNextStepIds() ),
			);
		}
		if ( ! self::sends_without_delay( $steps, self::transactional_triggers() ) ) {
			return;
		}
		$message = __( 'Supermall: an email in this automation would go out straight after an order or cart event to every customer, including those who did not agree to marketing emails. Add a "Delay" step before each email, then activate it again.', 'supermall-core' );
		if ( class_exists( '\MailPoet\Automation\Engine\Exceptions' ) && method_exists( '\MailPoet\Automation\Engine\Exceptions', 'automationStructureNotValid' ) ) {
			throw \MailPoet\Automation\Engine\Exceptions::automationStructureNotValid( $message, self::RULE_ID ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- MailPoet returns it as JSON.
		}
		throw new \UnexpectedValueException( esc_html( $message ) );
	}

	/**
	 * Stops an automation email about an order that should not get one (runs just before MailPoet queues the email).
	 *
	 * @param mixed $meta Email meta MailPoet built.
	 * @param mixed $args MailPoet StepRunArgs.
	 * @return mixed
	 * @throws \RuntimeException When the order must not get the email (MailPoet marks the run failed and logs it).
	 */
	public static function check_order_email( $meta, $args ) {
		// No leading backslash: MailPoet matches payloads with get_class().
		$class = 'MailPoet\\Automation\\Integrations\\WooCommerce\\Payloads\\OrderPayload';
		if ( ! is_object( $args ) || ! method_exists( $args, 'getSinglePayloadByClass' ) || ! class_exists( $class ) ) {
			return $meta;
		}
		try {
			$order = $args->getSinglePayloadByClass( $class )->getOrder();
		} catch ( \Throwable $e ) {
			return $meta; // Not about an order.
		}
		if ( ! $order instanceof \WC_Order ) {
			return $meta;
		}
		$reason = self::order_skip_reason( (int) $order->get_parent_id(), (string) $order->get_status(), count( $order->get_refunds() ), CancelRequests::requests( $order ) );
		if ( '' !== $reason ) {
			throw new \RuntimeException( esc_html( 'Supermall: no marketing email for order ' . $order->get_id() . ': ' . $reason ) );
		}
		return $meta;
	}

	/**
	 * Why an order must not get an automation email ('' when it may).
	 *
	 * @param int                            $parent_id Parent order ID (non-zero for a supplier part).
	 * @param string                         $status    Order status without "wc-".
	 * @param int                            $refunds   Number of refunds.
	 * @param array<int,array<string,mixed>> $requests  Cancel/return requests (CancelRequests::requests()).
	 */
	public static function order_skip_reason( int $parent_id, string $status, int $refunds, array $requests ): string {
		if ( $parent_id > 0 ) {
			return 'supplier part of an order';
		}
		if ( in_array( $status, array( 'cancelled', 'failed', 'refunded', 'pending', 'checkout-draft' ), true ) ) {
			return 'order ' . $status;
		}
		if ( $refunds > 0 ) {
			return 'order has a refund';
		}
		foreach ( $requests as $request ) {
			if ( RequestRules::REFUSED !== ( $request['status'] ?? '' ) ) {
				return 'order has a ' . ( 'return' === ( $request['type'] ?? '' ) ? 'return' : 'cancel' ) . ' request';
			}
		}
		return '';
	}

	/**
	 * Whether a send-email step can be reached from one of the given triggers without a "Delay" step on the way.
	 *
	 * @param array<string,array{key:string,next:array<int,string>}> $steps    Steps by ID.
	 * @param array<int,string>                                      $triggers Trigger keys that skip the opt-in check.
	 */
	public static function sends_without_delay( array $steps, array $triggers ): bool {
		foreach ( $steps as $id => $step ) {
			if ( ! in_array( $step['key'], $triggers, true ) ) {
				continue;
			}
			$queue = array( (string) $id );
			$seen  = array();
			while ( $queue ) {
				$current = (string) array_pop( $queue );
				if ( isset( $seen[ $current ] ) || ! isset( $steps[ $current ] ) ) {
					continue;
				}
				$seen[ $current ] = true;
				$key              = $steps[ $current ]['key'];
				if ( self::DELAY === $key ) {
					continue; // Everything after a delay is checked against the subscription.
				}
				if ( self::SEND_EMAIL === $key ) {
					return true;
				}
				foreach ( $steps[ $current ]['next'] as $next ) {
					$queue[] = $next;
				}
			}
		}
		return false;
	}

	/**
	 * Trigger keys MailPoet treats as transactional.
	 *
	 * @return array<int,string>
	 */
	private static function transactional_triggers(): array {
		$class = '\MailPoet\Automation\Integrations\MailPoet\Actions\SendEmailAction';
		$live  = ( class_exists( $class ) && defined( $class . '::TRANSACTIONAL_TRIGGERS' ) ) ? (array) constant( $class . '::TRANSACTIONAL_TRIGGERS' ) : array();
		return array_values( array_unique( array_merge( self::TRANSACTIONAL_TRIGGERS, array_map( 'strval', $live ) ) ) );
	}

	/**
	 * Schedules the daily staff check (Action Scheduler). Checked at most once a day.
	 */
	public static function schedule(): void {
		if ( ! class_exists( '\MailPoet\API\API' ) || ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) || get_transient( 'supermall_mailpoet_check_scheduled' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::RECONCILE_HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::RECONCILE_HOOK, array(), self::GROUP );
		}
		set_transient( 'supermall_mailpoet_check_scheduled', '1', DAY_IN_SECONDS );
	}

	/**
	 * Daily: every staff or supplier account that MailPoet holds as subscribed or unconfirmed is unsubscribed.
	 *
	 * @return int Addresses unsubscribed.
	 */
	public static function reconcile(): int {
		global $wpdb;
		if ( ! class_exists( '\MailPoet\API\API' ) ) {
			return 0;
		}
		$staff_roles = array_values( array_diff( array_keys( wp_roles()->get_names() ), self::CUSTOMER_ROLES ) );
		if ( array() === $staff_roles ) {
			return 0;
		}
		$users  = get_users(
			array(
				'role__in' => $staff_roles,
				'fields'   => array( 'user_email' ),
				'number'   => self::RECONCILE_LIMIT,
			)
		);
		$emails = array_values( array_filter( array_map( static fn( $u ) => strtolower( (string) $u->user_email ), $users ) ) );
		if ( array() === $emails ) {
			return 0;
		}
		$table = $wpdb->prefix . 'mailpoet_subscribers';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Daily check of MailPoet's own table.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $emails ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name from $wpdb->prefix; placeholders built above.
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT email FROM {$table} WHERE status IN ('subscribed','unconfirmed') AND email IN ({$placeholders})", ...$emails ) );
		$count = 0;
		foreach ( (array) $found as $email ) {
			$count += self::unsubscribe( (string) $email ) ? 1 : 0;
		}
		return $count;
	}

	/**
	 * WooCommerce back-in-stock sign-ups always need the confirmation click.
	 */
	public static function yes(): string {
		return 'yes';
	}

	/**
	 * Removes supplier roles from a MailPoet permission.
	 *
	 * @param mixed $roles Roles MailPoet allows.
	 * @return array<int,string>
	 */
	public static function permission_roles( $roles ): array {
		return array_values( array_diff( array_map( 'strval', (array) $roles ), self::SUPPLIER_ROLES ) );
	}

	/**
	 * Settings that differ from the agreed ones.
	 *
	 * @param callable(string):mixed $get Reads one MailPoet setting.
	 * @return array<string,array{expected:mixed,actual:mixed}>
	 */
	public static function settings_drift( callable $get ): array {
		$drift = array();
		foreach ( self::EXPECTED_SETTINGS as $key => $expected ) {
			$actual = $get( $key );
			if ( self::A_LIST === $expected ) {
				$same = is_array( $actual ) && array() !== array_filter( $actual );
			} else {
				$same = is_bool( $expected ) ? ( (bool) $actual === $expected ) : ( is_scalar( $actual ) && (string) $actual === (string) $expected );
			}
			if ( ! $same ) {
				$drift[ $key ] = array(
					'expected' => $expected,
					'actual'   => $actual,
				);
			}
		}
		return $drift;
	}

	/**
	 * Tells administrators on MailPoet screens and the dashboard when MailPoet's settings differ from the agreed ones.
	 */
	public static function settings_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( '\MailPoet\Settings\SettingsController' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'dashboard' !== $screen->id && false === strpos( (string) $screen->id, 'mailpoet' ) ) ) {
			return;
		}
		try {
			$settings = \MailPoet\Settings\SettingsController::getInstance();
			$drift    = self::settings_drift( static fn( string $key ) => $settings->get( $key ) );
		} catch ( \Throwable $e ) {
			return;
		}
		if ( array() === $drift ) {
			return;
		}
		$items = '';
		foreach ( $drift as $key => $row ) {
			$items .= '<li><code>' . esc_html( $key ) . '</code>: ' . esc_html( self::label( $row['actual'] ) ) . ' → ' . esc_html( self::label( $row['expected'] ) ) . '</li>';
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p><ul>%s</ul></div>',
			esc_html__( 'Supermall: these MailPoet settings differ from the ones agreed for the store (see docs/settings-log.md):', 'supermall-core' ),
			$items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	/**
	 * Readable value.
	 *
	 * @param mixed $value Setting value.
	 */
	private static function label( $value ): string {
		if ( is_bool( $value ) || null === $value || '' === $value ) {
			return $value ? 'on' : 'off';
		}
		if ( is_array( $value ) ) {
			return array() === $value ? 'no list' : 'list ' . implode( ', ', array_map( 'strval', $value ) );
		}
		return is_scalar( $value ) ? (string) $value : 'set';
	}
}
