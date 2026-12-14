<?php
/**
 * WooCommerce → Settlements (Phase 7 step 5): weekly supplier statements for the admin.
 *
 * Overview (build, items on hold, weeks, withholding rate) → week (statements per supplier, CSV for the payout
 * batch) → statement (lines, adjustments, approve, record payout, history, CSV). Every action needs
 * manage_woocommerce and its own nonce, and is written to the audit log. Nothing is ever deleted.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Settlements;

use Supermall\Audit\AuditLog;

/**
 * Admin page and its form handlers.
 */
final class SettlementAdmin {

	/**
	 * Page slug.
	 */
	public const PAGE = 'supermall-settlements';

	/**
	 * Form actions (admin-post.php).
	 */
	public const ACTION     = 'supermall_settlement';
	public const CSV_ACTION = 'supermall_settlement_csv';

	/**
	 * Nonce prefix.
	 */
	public const NONCE = 'supermall_settlement_';

	/**
	 * Weeks per page on the overview.
	 */
	public const WEEKS_PER_PAGE = 12;

	/**
	 * Hooks (admin only).
	 */
	public function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::CSV_ACTION, array( self::class, 'csv' ) );
	}

	/**
	 * Adds the page under WooCommerce.
	 */
	public static function menu(): void {
		add_submenu_page( 'woocommerce', __( 'Supplier settlements', 'supermall-core' ), __( 'Settlements', 'supermall-core' ), 'manage_woocommerce', self::PAGE, array( self::class, 'render' ) );
	}

	/**
	 * Page URL.
	 *
	 * @param array<string, mixed> $args Query args.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Centavos as pesos, e.g. "₱1,234.50" or "−₱20.00".
	 *
	 * @param int $cents Centavos.
	 */
	public static function peso( int $cents ): string {
		$text = '₱' . number_format( abs( $cents ) / 100, 2, '.', ',' );
		return $cents < 0 ? '−' . $text : $text;
	}

	/**
	 * Week label, e.g. "7–13 Dec 2026".
	 *
	 * @param string $week Week key.
	 */
	public static function week_label( string $week ): string {
		if ( '' === SettlementRules::week( $week ) ) {
			return $week;
		}
		$first = new \DateTimeImmutable( $week . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
		$last  = $first->modify( '+6 days' );
		$from  = $first->format( 'Y' ) !== $last->format( 'Y' ) ? 'j M Y' : ( $first->format( 'm' ) !== $last->format( 'm' ) ? 'j M' : 'j' );
		return $first->format( $from ) . '–' . $last->format( 'j M Y' );
	}

	/**
	 * Date label for a 'Y-m-d' day.
	 *
	 * @param string $day Day.
	 */
	public static function date_label( string $day ): string {
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $day ) ) {
			return '';
		}
		return ( new \DateTimeImmutable( $day . ' 12:00:00', new \DateTimeZone( 'UTC' ) ) )->format( 'j M Y' );
	}

	/**
	 * Payout method names.
	 *
	 * @return array<string, string>
	 */
	public static function methods(): array {
		return array(
			'bank'  => __( 'Bank transfer', 'supermall-core' ),
			'gcash' => __( 'GCash', 'supermall-core' ),
			'maya'  => __( 'Maya', 'supermall-core' ),
		);
	}

	/**
	 * Payout method name.
	 *
	 * @param string $method Method key.
	 */
	public static function method_label( string $method ): string {
		return self::methods()[ $method ] ?? $method;
	}

	/**
	 * Admin status names.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			SettlementRules::OPEN     => __( 'Open: check and approve', 'supermall-core' ),
			SettlementRules::APPROVED => __( 'Approved: to pay', 'supermall-core' ),
			SettlementRules::PAID     => __( 'Paid', 'supermall-core' ),
			SettlementRules::CLOSED   => __( 'Closed: nothing to pay', 'supermall-core' ),
		);
	}

	/**
	 * Line kind names.
	 *
	 * @return array<string, string>
	 */
	public static function kinds(): array {
		return array(
			SettlementRules::SALE       => __( 'Delivered item', 'supermall-core' ),
			SettlementRules::DEDUCTION  => __( 'Refund deduction', 'supermall-core' ),
			SettlementRules::ADJUSTMENT => __( 'Adjustment', 'supermall-core' ),
			SettlementRules::CARRY      => __( 'Carried balance', 'supermall-core' ),
		);
	}

	/**
	 * Hold reason names.
	 *
	 * @return array<string, string>
	 */
	public static function hold_labels(): array {
		return array(
			SettlementRules::HOLD_REQUEST  => __( 'Cancellation or return request open', 'supermall-core' ),
			SettlementRules::HOLD_CANCEL   => __( 'Cancelled, waiting for the refund', 'supermall-core' ),
			SettlementRules::HOLD_COST     => __( 'No cost recorded at checkout', 'supermall-core' ),
			SettlementRules::HOLD_SUPPLIER => __( 'No supplier on the order', 'supermall-core' ),
		);
	}

	/**
	 * Problem and result messages.
	 *
	 * @return array<string, string>
	 */
	public static function messages(): array {
		return array(
			'built'        => __( 'Statements built.', 'supermall-core' ),
			'built_more'   => __( 'Statements built in part: the build stopped at its time limit. Press Build now again to add the rest.', 'supermall-core' ),
			'busy'         => __( 'A build is already running. Try again in a minute.', 'supermall-core' ),
			'approved'     => __( 'Statement approved.', 'supermall-core' ),
			'reopened'     => __( 'Statement reopened.', 'supermall-core' ),
			'adjusted'     => __( 'Adjustment added.', 'supermall-core' ),
			'paid'         => __( 'Payout recorded. The supplier has been emailed.', 'supermall-core' ),
			'rate'         => __( 'Withholding rate saved. Open statements were updated.', 'supermall-core' ),
			'not_found'    => __( 'That statement does not exist.', 'supermall-core' ),
			'not_open'     => __( 'This statement is no longer open.', 'supermall-core' ),
			'not_approved' => __( 'Only an approved, unpaid statement can be paid or reopened.', 'supermall-core' ),
			'amount'       => __( 'Enter an amount. For a payout it must equal the net to pay, to the centavo.', 'supermall-core' ),
			'reason'       => __( 'Enter a reason of up to 200 characters.', 'supermall-core' ),
			'date'         => __( 'Enter the payout date: not before the statement week and not in the future.', 'supermall-core' ),
			'method'       => __( 'Choose the payout method.', 'supermall-core' ),
			'reference'    => __( 'Enter the bank, GCash or Maya reference (up to 100 characters).', 'supermall-core' ),
			'bad_rate'     => __( 'Enter a rate from 0 to 15 with up to two decimals.', 'supermall-core' ),
		);
	}

	/**
	 * Supplier's store name (falls back to the account name).
	 *
	 * @param int $supplier Supplier user ID.
	 */
	public static function supplier_name( int $supplier ): string {
		$store = function_exists( 'dokan_get_store_info' ) ? (string) ( dokan_get_store_info( $supplier )['store_name'] ?? '' ) : '';
		if ( '' !== $store ) {
			return $store;
		}
		$user = get_userdata( $supplier );
		/* translators: %d: user ID */
		return $user instanceof \WP_User ? (string) $user->display_name : sprintf( __( 'Supplier %d', 'supermall-core' ), $supplier );
	}

	/**
	 * Payout methods the supplier has on file in Dokan (names only; account details stay in Dokan → Vendors).
	 *
	 * @param int $supplier Supplier user ID.
	 */
	public static function method_on_file( int $supplier ): string {
		$profile = get_user_meta( $supplier, 'dokan_profile_settings', true );
		$payment = is_array( $profile ) && isset( $profile['payment'] ) && is_array( $profile['payment'] ) ? $profile['payment'] : array();
		$names   = array();
		foreach ( $payment as $key => $details ) {
			if ( is_array( $details ) && array() !== array_filter( $details, static fn( $v ): bool => is_scalar( $v ) && '' !== trim( (string) $v ) ) ) {
				$names[] = 'bank' === $key ? __( 'Bank transfer', 'supermall-core' ) : ucfirst( sanitize_key( (string) $key ) );
			}
		}
		return array() === $names ? __( 'None on file', 'supermall-core' ) : implode( ', ', $names );
	}

	/**
	 * Redirects back to the page with a message.
	 *
	 * @param array<string, mixed> $args Query args.
	 */
	private static function back( array $args ): void {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Form handler (admin-post.php).
	 */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below, per action and statement.
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['statement'] ) ? absint( $_POST['statement'] ) : 0;
		// phpcs:enable
		check_admin_referer( self::NONCE . $do . '_' . $id );

		if ( 'build' === $do ) {
			$result = Settlements::build( time() );
			self::back(
				null === $result ? array( 'msg' => 'busy' ) : array(
					'msg'  => empty( $result['more'] ) ? 'built' : 'built_more',
					'week' => $result['week'],
				)
			);
		}
		if ( 'rate' === $do ) {
			$bp = SettlementRules::rate_bp( isset( $_POST['rate'] ) ? sanitize_text_field( wp_unslash( $_POST['rate'] ) ) : '' );
			if ( null === $bp ) {
				self::back( array( 'msg' => 'bad_rate' ) );
			}
			Settlements::set_rate( (int) $bp );
			self::back( array( 'msg' => 'rate' ) );
		}
		$problems = array( 'not_found' );
		$done     = '';
		if ( 'approve' === $do ) {
			$problem  = Settlements::approve( $id );
			$problems = '' === $problem ? array() : array( $problem );
			$done     = 'approved';
		} elseif ( 'reopen' === $do ) {
			$problem  = Settlements::reopen( $id );
			$problems = '' === $problem ? array() : array( $problem );
			$done     = 'reopened';
		} elseif ( 'adjust' === $do ) {
			$problems = Settlements::adjust(
				$id,
				SettlementRules::to_cents( isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '', true ),
				isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : ''
			);
			$done     = 'adjusted';
		} elseif ( 'pay' === $do ) {
			$problems = Settlements::pay(
				$id,
				array(
					'date'      => isset( $_POST['paid_on'] ) ? sanitize_text_field( wp_unslash( $_POST['paid_on'] ) ) : '',
					'method'    => isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '',
					'reference' => isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '',
					'cents'     => SettlementRules::to_cents( isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '' ),
				)
			);
			$done     = 'paid';
		}
		self::back(
			array(
				'statement' => $id,
				'msg'       => array() === $problems ? $done : implode( ',', array_map( 'sanitize_key', $problems ) ),
			)
		);
	}

	/**
	 * Nonce and action fields of a form.
	 *
	 * @param string $task Action.
	 * @param int    $id   Statement ID (0 for page-wide actions).
	 */
	private static function fields( string $task, int $id = 0 ): void {
		wp_nonce_field( self::NONCE . $task . '_' . $id );
		printf( '<input type="hidden" name="action" value="%1$s"><input type="hidden" name="do" value="%2$s"><input type="hidden" name="statement" value="%3$d">', esc_attr( self::ACTION ), esc_attr( $task ), (int) $id );
	}

	/**
	 * Renders the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$id    = isset( $_GET['statement'] ) ? absint( $_GET['statement'] ) : 0;
		$week  = SettlementRules::week( isset( $_GET['week'] ) ? sanitize_text_field( wp_unslash( $_GET['week'] ) ) : '' );
		$msg   = isset( $_GET['msg'] ) ? sanitize_text_field( wp_unslash( $_GET['msg'] ) ) : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		echo '<div class="wrap supermall-settlements"><h1>' . esc_html__( 'Supplier settlements', 'supermall-core' ) . '</h1>';
		self::notices( $msg );
		if ( $id > 0 ) {
			self::render_statement( $id );
		} elseif ( '' !== $week ) {
			self::render_week( $week );
		} else {
			self::render_overview( $paged );
		}
		echo '</div>';
	}

	/**
	 * Result and problem notices.
	 *
	 * @param string $msg Comma-separated message keys.
	 */
	private static function notices( string $msg ): void {
		$messages = self::messages();
		foreach ( array_filter( explode( ',', $msg ) ) as $key ) {
			$key = sanitize_key( $key );
			if ( ! isset( $messages[ $key ] ) ) {
				continue;
			}
			$ok = in_array( $key, array( 'built', 'approved', 'reopened', 'adjusted', 'paid', 'rate' ), true );
			printf( '<div class="notice %1$s"><p>%2$s</p></div>', $ok ? 'notice-success' : 'notice-error', esc_html( $messages[ $key ] ) );
		}
	}

	/**
	 * Overview: build, holds, weeks, withholding.
	 *
	 * @param int $paged Page of weeks.
	 */
	private static function render_overview( int $paged ): void {
		$last = get_option( Settlements::LAST_BUILD );
		$last = is_array( $last ) ? $last : array();
		echo '<p>' . esc_html__( 'One statement per supplier per week (Monday to Sunday). An item goes on a statement once it was delivered, its 7-day return window has ended, no request on it is open and its cost was recorded. Statements are built every Monday morning; you can also build now. The site does not send money: pay by bank, GCash or Maya, then record the payout here.', 'supermall-core' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:12px 0">';
		self::fields( 'build' );
		/* translators: %s: week */
		submit_button( sprintf( __( 'Build now (week of %s)', 'supermall-core' ), self::week_label( SettlementRules::last_closed_week( time(), wp_timezone() )['week'] ) ), 'primary', 'submit', false );
		echo '</form>';
		if ( isset( $last['built_at'] ) ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: date and time, 2: week, 3: items added, 4: deductions, 5: carried balances */
						__( 'Last build: %1$s, week of %2$s: %3$d items, %4$d refund deductions, %5$d carried balances added.', 'supermall-core' ),
						wp_date( 'j M Y H:i', (int) $last['built_at'] ),
						self::week_label( (string) ( $last['week'] ?? '' ) ),
						(int) ( $last['sales'] ?? 0 ),
						(int) ( $last['deductions'] ?? 0 ),
						(int) ( $last['carried'] ?? 0 )
					)
				)
			);
			if ( ! empty( $last['more'] ) ) {
				echo '<p class="description"><strong>' . esc_html__( 'That build stopped at its time limit: more delivered orders are waiting. Press Build now again (the weekly job does this by itself).', 'supermall-core' ) . '</strong></p>';
			}
			if ( (int) ( $last['store'] ?? 0 ) > 0 ) {
				/* translators: %d: number of orders */
				echo '<p class="description">' . esc_html( sprintf( _n( '%d order of the store\'s own products (no supplier) left out: nothing to pay.', '%d orders of the store\'s own products (no supplier) left out: nothing to pay.', (int) $last['store'], 'supermall-core' ), (int) $last['store'] ) ) . '</p>';
			}
			if ( (int) ( $last['waiting'] ?? 0 ) > 0 ) {
				/* translators: %d: number of lines */
				echo '<p class="description">' . esc_html( sprintf( __( '%d lines wait for next week: that week\'s statement was already approved or paid.', 'supermall-core' ), (int) $last['waiting'] ) ) . '</p>';
			}
		}

		$holds = isset( $last['holds'] ) && is_array( $last['holds'] ) ? $last['holds'] : array();
		echo '<h2>' . esc_html__( 'Delivered items on hold', 'supermall-core' ) . '</h2>';
		if ( array() === $holds ) {
			echo '<p>' . esc_html__( 'None at the last build.', 'supermall-core' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:960px"><thead><tr><th>' . esc_html__( 'Order', 'supermall-core' ) . '</th><th>' . esc_html__( 'Item', 'supermall-core' ) . '</th><th>' . esc_html__( 'Supplier', 'supermall-core' ) . '</th><th>' . esc_html__( 'Why', 'supermall-core' ) . '</th></tr></thead><tbody>';
			$labels = self::hold_labels();
			foreach ( $holds as $hold ) {
				$order = wc_get_order( (int) ( $hold['order'] ?? 0 ) );
				$link  = $order instanceof \WC_Order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( (string) ( $hold['number'] ?? '' ) ) . '</a>' : '#' . esc_html( (string) ( $hold['number'] ?? '' ) );
				printf(
					'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td></tr>',
					$link, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					esc_html( (string) ( $hold['item'] ?? '' ) ),
					esc_html( (int) ( $hold['supplier'] ?? 0 ) > 0 ? self::supplier_name( (int) $hold['supplier'] ) : '—' ),
					esc_html( $labels[ (string) ( $hold['reason'] ?? '' ) ] ?? (string) ( $hold['reason'] ?? '' ) )
				);
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Weeks', 'supermall-core' ) . '</h2>';
		$weeks = StatementStore::weeks( self::WEEKS_PER_PAGE, ( $paged - 1 ) * self::WEEKS_PER_PAGE );
		if ( array() === $weeks ) {
			echo '<p>' . esc_html__( 'No statements yet.', 'supermall-core' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:960px"><thead><tr><th>' . esc_html__( 'Week', 'supermall-core' ) . '</th><th>' . esc_html__( 'Statements', 'supermall-core' ) . '</th><th>' . esc_html__( 'Net to pay', 'supermall-core' ) . '</th><th>' . esc_html__( 'Status', 'supermall-core' ) . '</th></tr></thead><tbody>';
			foreach ( $weeks as $row ) {
				$parts = array();
				foreach ( array( 'open', 'approved', 'paid', 'closed' ) as $status ) {
					if ( $row[ $status ] > 0 ) {
						$parts[] = $row[ $status ] . ' ' . strtolower( strtok( self::statuses()[ $status ], ':' ) );
					}
				}
				printf(
					'<tr><td><a href="%1$s">%2$s</a></td><td>%3$d</td><td>%4$s</td><td>%5$s</td></tr>',
					esc_url( self::url( array( 'week' => $row['week'] ) ) ),
					esc_html( self::week_label( $row['week'] ) ),
					(int) $row['statements'],
					esc_html( self::peso( $row['net'] ) ),
					esc_html( implode( ', ', $parts ) )
				);
			}
			echo '</tbody></table>';
			$pages = (int) ceil( StatementStore::count_weeks() / self::WEEKS_PER_PAGE );
			if ( $pages > 1 ) {
				echo '<p>' . wp_kses_post(
					(string) paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%', self::url() ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				) . '</p>';
			}
		}

		echo '<h2>' . esc_html__( 'Withholding tax', 'supermall-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'If your accountant confirms that you must withhold tax on supplier payouts (BIR RR 16-2023), enter the rate. It applies to open statements and to every statement built afterwards; approved and paid ones keep their rate. Leave 0 until confirmed.', 'supermall-core' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::fields( 'rate' );
		printf(
			'<label for="supermall-rate">%1$s</label> <input id="supermall-rate" name="rate" type="text" inputmode="decimal" size="6" value="%2$s"> %% ',
			esc_html__( 'Rate', 'supermall-core' ),
			esc_attr( rtrim( rtrim( number_format( StatementStore::rate() / 100, 2, '.', '' ), '0' ), '.' ) )
		);
		submit_button( __( 'Save rate', 'supermall-core' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * A week's statements.
	 *
	 * @param string $week Week key.
	 */
	private static function render_week( string $week ): void {
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← All weeks', 'supermall-core' ) . '</a></p>';
		/* translators: %s: week */
		echo '<h2>' . esc_html( sprintf( __( 'Week of %s', 'supermall-core' ), self::week_label( $week ) ) ) . '</h2>';
		$statements = StatementStore::of_week( $week );
		if ( array() === $statements ) {
			echo '<p>' . esc_html__( 'No statements for this week.', 'supermall-core' ) . '</p>';
			return;
		}
		$csv = wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::CSV_ACTION,
					'week'   => $week,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE . 'csv_week_' . $week
		);
		echo '<p><a class="button" href="' . esc_url( $csv ) . '">' . esc_html__( 'Download CSV for the payout batch', 'supermall-core' ) . '</a></p>';
		$heads = array( __( 'Supplier', 'supermall-core' ), __( 'Lines', 'supermall-core' ), __( 'Items delivered', 'supermall-core' ), __( 'Deductions', 'supermall-core' ), __( 'Adjustments and carried', 'supermall-core' ), __( 'Withholding', 'supermall-core' ), __( 'Net to pay', 'supermall-core' ), __( 'Status', 'supermall-core' ) );
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $heads as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$total = 0;
		foreach ( $statements as $s ) {
			$total += max( 0, (int) $s['net_cents'] );
			printf(
				'<tr><td><a href="%1$s">%2$s</a></td><td>%3$d</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td><td><strong>%8$s</strong></td><td>%9$s</td></tr>',
				esc_url( self::url( array( 'statement' => (int) $s['id'] ) ) ),
				esc_html( self::supplier_name( (int) $s['supplier_id'] ) ),
				(int) $s['line_count'],
				esc_html( self::peso( (int) $s['sales_cents'] ) ),
				esc_html( self::peso( (int) $s['deductions_cents'] ) ),
				esc_html( self::peso( (int) $s['adjustments_cents'] + (int) $s['carried_cents'] ) ),
				esc_html( self::peso( (int) $s['withholding_cents'] ) ),
				esc_html( self::peso( (int) $s['net_cents'] ) ),
				esc_html( self::statuses()[ $s['status'] ] ?? $s['status'] )
			);
		}
		/* translators: %s: amount */
		echo '</tbody><tfoot><tr><th colspan="6">' . esc_html__( 'Total to pay (positive statements)', 'supermall-core' ) . '</th><th colspan="2">' . esc_html( self::peso( $total ) ) . '</th></tr></tfoot></table>';
	}

	/**
	 * One statement.
	 *
	 * @param int $id Statement ID.
	 */
	private static function render_statement( int $id ): void {
		$s = StatementStore::find( $id );
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← All weeks', 'supermall-core' ) . '</a>';
		if ( null === $s ) {
			echo '</p><p>' . esc_html__( 'That statement does not exist.', 'supermall-core' ) . '</p>';
			return;
		}
		echo ' · <a href="' . esc_url( self::url( array( 'week' => $s['week_start'] ) ) ) . '">' . esc_html( self::week_label( (string) $s['week_start'] ) ) . '</a></p>';
		printf(
			'<h2>%1$s — %2$s</h2><p><strong>%3$s</strong></p>',
			esc_html( self::supplier_name( (int) $s['supplier_id'] ) ),
			/* translators: %s: week */
			esc_html( sprintf( __( 'week of %s', 'supermall-core' ), self::week_label( (string) $s['week_start'] ) ) ),
			esc_html( self::statuses()[ $s['status'] ] ?? $s['status'] )
		);
		self::render_totals( $s );
		self::render_lines( StatementStore::lines( $id ), true );

		$post = esc_url( admin_url( 'admin-post.php' ) );
		if ( SettlementRules::OPEN === $s['status'] ) {
			echo '<h3>' . esc_html__( 'Add an adjustment', 'supermall-core' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'A negative amount is a charge to the supplier (e.g. a courier claim); a positive one is extra pay. The supplier sees the reason. To undo an adjustment, add the opposite amount.', 'supermall-core' ) . '</p>';
			echo '<form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			self::fields( 'adjust', $id );
			printf(
				'<p><label>%1$s <input name="amount" type="text" inputmode="decimal" size="10" placeholder="-250.00" required></label> <label>%2$s <input name="reason" type="text" maxlength="200" size="50" required></label> ',
				esc_html__( 'Amount (₱)', 'supermall-core' ),
				esc_html__( 'Reason', 'supermall-core' )
			);
			submit_button( __( 'Add adjustment', 'supermall-core' ), 'secondary', 'submit', false );
			echo '</p></form>';
			echo '<h3>' . esc_html__( 'Approve', 'supermall-core' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'Approving freezes the amounts. With nothing to pay the statement is closed; a negative amount is carried to the supplier\'s next statement.', 'supermall-core' ) . '</p>';
			echo '<form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			self::fields( 'approve', $id );
			/* translators: %s: amount */
			submit_button( sprintf( __( 'Approve %s', 'supermall-core' ), self::peso( (int) $s['net_cents'] ) ), 'primary', 'submit', false );
			echo '</form>';
		} elseif ( SettlementRules::APPROVED === $s['status'] ) {
			echo '<h3>' . esc_html__( 'Record the payout', 'supermall-core' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'Send the money first (bank, GCash or Maya; the supplier\'s account details are in Dokan → Vendors), then record it. The statement is then locked and the supplier is emailed.', 'supermall-core' ) . '</p>';
			echo '<form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			self::fields( 'pay', $id );
			echo '<table class="form-table" role="presentation"><tbody>';
			printf( '<tr><th><label for="sm-paid-on">%1$s</label></th><td><input id="sm-paid-on" name="paid_on" type="date" required value="%2$s" min="%3$s" max="%2$s"></td></tr>', esc_html__( 'Paid on', 'supermall-core' ), esc_attr( wp_date( 'Y-m-d' ) ), esc_attr( (string) $s['week_start'] ) );
			echo '<tr><th><label for="sm-method">' . esc_html__( 'Method', 'supermall-core' ) . '</label></th><td><select id="sm-method" name="method" required><option value="">' . esc_html__( 'Choose…', 'supermall-core' ) . '</option>';
			foreach ( self::methods() as $key => $label ) {
				printf( '<option value="%1$s">%2$s</option>', esc_attr( $key ), esc_html( $label ) );
			}
			/* translators: %s: payout methods */
			echo '</select> <span class="description">' . esc_html( sprintf( __( 'On file in Dokan: %s', 'supermall-core' ), self::method_on_file( (int) $s['supplier_id'] ) ) ) . '</span></td></tr>';
			printf( '<tr><th><label for="sm-ref">%s</label></th><td><input id="sm-ref" name="reference" type="text" maxlength="100" required size="30"></td></tr>', esc_html__( 'Reference', 'supermall-core' ) );
			/* translators: %s: amount */
			printf( '<tr><th><label for="sm-amount">%1$s</label></th><td><input id="sm-amount" name="amount" type="text" inputmode="decimal" required size="12"> <span class="description">%2$s</span></td></tr>', esc_html__( 'Amount paid (₱)', 'supermall-core' ), esc_html( sprintf( __( 'Must be %s', 'supermall-core' ), self::peso( (int) $s['net_cents'] ) ) ) );
			echo '</tbody></table>';
			submit_button( __( 'Record payout', 'supermall-core' ), 'primary', 'submit', false );
			echo '</form>';
			echo '<form method="post" action="' . $post . '" style="margin-top:16px">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			self::fields( 'reopen', $id );
			submit_button( __( 'Reopen for corrections', 'supermall-core' ), 'secondary', 'submit', false );
			echo '</form>';
		} elseif ( SettlementRules::PAID === $s['status'] ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: amount, 2: date, 3: method, 4: reference */
						__( 'Paid %1$s on %2$s by %3$s, reference %4$s. This statement is locked.', 'supermall-core' ),
						self::peso( (int) $s['paid_cents'] ),
						self::date_label( (string) $s['paid_on'] ),
						self::method_label( (string) $s['paid_method'] ),
						(string) $s['paid_reference']
					)
				)
			);
		} else {
			echo '<p>' . esc_html( (int) $s['net_cents'] < 0 ? __( 'Nothing to pay. The negative amount is carried to the supplier\'s next statement. This statement is locked.', 'supermall-core' ) : __( 'Nothing to pay. This statement is locked.', 'supermall-core' ) ) . '</p>';
		}

		$csv = wp_nonce_url(
			add_query_arg(
				array(
					'action'    => self::CSV_ACTION,
					'statement' => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE . 'csv_statement_' . $id
		);
		echo '<p><a class="button" href="' . esc_url( $csv ) . '">' . esc_html__( 'Download statement CSV', 'supermall-core' ) . '</a></p>';

		$history = AuditLog::for_object( 'statement', $id, 20 );
		if ( array() !== $history ) {
			echo '<h3>' . esc_html__( 'History', 'supermall-core' ) . '</h3><ul>';
			foreach ( $history as $row ) {
				$user = get_userdata( (int) $row['user_id'] );
				printf(
					'<li>%1$s — %2$s %3$s %4$s (%5$s)</li>',
					esc_html( get_date_from_gmt( (string) $row['created_at'], 'j M Y H:i' ) ),
					esc_html( str_replace( '_', ' ', (string) $row['action'] ) ),
					esc_html( (string) $row['new_value'] ),
					esc_html( (string) $row['note'] ),
					esc_html( $user instanceof \WP_User ? $user->display_name : __( 'system', 'supermall-core' ) )
				);
			}
			echo '</ul>';
		}
	}

	/**
	 * Totals box.
	 *
	 * @param array<string, mixed> $s Statement.
	 */
	public static function render_totals( array $s ): void {
		$rows = array(
			__( 'Items delivered', 'supermall-core' )   => (int) $s['sales_cents'],
			__( 'Refund deductions', 'supermall-core' ) => (int) $s['deductions_cents'],
			__( 'Adjustments', 'supermall-core' )       => (int) $s['adjustments_cents'],
			__( 'Carried from earlier weeks', 'supermall-core' ) => (int) $s['carried_cents'],
			__( 'Total', 'supermall-core' )             => (int) $s['total_cents'],
		);
		if ( (int) $s['withholding_bp'] > 0 || (int) $s['withholding_cents'] > 0 ) {
			/* translators: %s: rate */
			$rows[ sprintf( __( 'Withholding tax (%s%%)', 'supermall-core' ), rtrim( rtrim( number_format( (int) $s['withholding_bp'] / 100, 2, '.', '' ), '0' ), '.' ) ) ] = - (int) $s['withholding_cents'];
		}
		$rows[ __( 'Net to pay', 'supermall-core' ) ] = max( 0, (int) $s['net_cents'] );
		echo '<table class="widefat supermall-statement__totals" style="max-width:420px;margin:12px 0"><tbody>';
		foreach ( $rows as $label => $cents ) {
			if ( 0 === $cents && ! in_array( $label, array( __( 'Total', 'supermall-core' ), __( 'Net to pay', 'supermall-core' ), __( 'Items delivered', 'supermall-core' ) ), true ) ) {
				continue;
			}
			printf( '<tr><th scope="row">%1$s</th><td style="text-align:right">%2$s</td></tr>', esc_html( (string) $label ), esc_html( self::peso( $cents ) ) );
		}
		echo '</tbody></table>';
		if ( (int) $s['net_cents'] < 0 ) {
			/* translators: %s: amount */
			echo '<p>' . esc_html( sprintf( __( 'Below zero by %s: nothing is paid; the difference carries to the next statement.', 'supermall-core' ), self::peso( - (int) $s['net_cents'] ) ) ) . '</p>';
		}
	}

	/**
	 * Order reference of a line: the customer's order number and, for the admin, a link to the supplier part.
	 *
	 * @param array<string, mixed> $line  Statement line.
	 * @param bool                 $admin Admin view (links to the order screen).
	 */
	private static function line_order( array $line, bool $admin ): string {
		if ( (int) $line['order_id'] <= 0 ) {
			return '';
		}
		$part = wc_get_order( (int) $line['order_id'] );
		if ( ! $part instanceof \WC_Order ) {
			return '#' . (int) $line['order_id'];
		}
		if ( ! $admin ) {
			return '#' . $part->get_order_number();
		}
		$parent = $part->get_parent_id() > 0 ? wc_get_order( $part->get_parent_id() ) : null;
		$number = $parent instanceof \WC_Order ? $parent->get_order_number() . ' / ' . $part->get_order_number() : $part->get_order_number();
		return '<a href="' . esc_url( $part->get_edit_order_url() ) . '">#' . esc_html( $number ) . '</a>';
	}

	/**
	 * Lines table (admin and supplier views).
	 *
	 * @param list<array<string, mixed>> $lines Statement lines.
	 * @param bool                       $admin Admin view.
	 * @param string                     $orders_url Supplier Orders page URL (supplier view links).
	 */
	public static function render_lines( array $lines, bool $admin, string $orders_url = '' ): void {
		if ( array() === $lines ) {
			echo '<p>' . esc_html__( 'No lines yet.', 'supermall-core' ) . '</p>';
			return;
		}
		$class = $admin ? 'widefat striped' : 'supermall-orders__table supermall-statement__lines';
		$heads = array( __( 'Type', 'supermall-core' ), __( 'Order', 'supermall-core' ), __( 'Item or reason', 'supermall-core' ), __( 'Qty', 'supermall-core' ), __( 'Unit cost', 'supermall-core' ), __( 'Amount', 'supermall-core' ) );
		echo '<table class="' . esc_attr( $class ) . '"><thead><tr>';
		foreach ( $heads as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$kinds = self::kinds();
		foreach ( $lines as $line ) {
			$order = self::line_order( $line, $admin );
			if ( ! $admin && '' !== $order && '' !== $orders_url ) {
				$order = '<a href="' . esc_url( add_query_arg( 'order_id', (int) $line['order_id'], $orders_url ) ) . '">' . esc_html( $order ) . '</a>';
			} elseif ( ! $admin ) {
				$order = esc_html( $order );
			}
			$has_qty = in_array( $line['kind'], array( SettlementRules::SALE, SettlementRules::DEDUCTION ), true );
			printf(
				'<tr><td data-title="%1$s">%2$s</td><td data-title="%3$s">%4$s</td><td data-title="%5$s">%6$s</td><td data-title="%7$s">%8$s</td><td data-title="%9$s">%10$s</td><td data-title="%11$s">%12$s</td></tr>',
				esc_attr__( 'Type', 'supermall-core' ),
				esc_html( $kinds[ $line['kind'] ] ?? $line['kind'] ),
				esc_attr__( 'Order', 'supermall-core' ),
				$order, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in line_order() or above.
				esc_attr__( 'Item or reason', 'supermall-core' ),
				esc_html( (string) $line['note'] ),
				esc_attr__( 'Qty', 'supermall-core' ),
				esc_html( $has_qty ? (string) (int) $line['qty'] : '' ),
				esc_attr__( 'Unit cost', 'supermall-core' ),
				esc_html( $has_qty ? self::peso( (int) $line['unit_cents'] ) : '' ),
				esc_attr__( 'Amount', 'supermall-core' ),
				esc_html( self::peso( (int) $line['amount_cents'] ) )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * A text cell for CSV: formula characters at the start are neutralised (spreadsheet injection).
	 *
	 * @param string $text Text.
	 */
	public static function csv_text( string $text ): string {
		return 1 === preg_match( '/^[=+\-@\t\r]/', $text ) ? "'" . $text : $text;
	}

	/**
	 * Sends CSV rows as a download and stops.
	 *
	 * @param string                   $name File name.
	 * @param list<array<int, string>> $rows Rows.
	 */
	public static function send_csv( string $name, array $rows ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		if ( false !== $out ) {
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM so spreadsheets read ₱ and names correctly.
			foreach ( $rows as $row ) {
				fputcsv( $out, $row, ',', '"', '' );
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output.
		}
		exit;
	}

	/**
	 * Statement lines as CSV rows (shared with the supplier download).
	 *
	 * @param array<string, mixed>       $s     Statement.
	 * @param list<array<string, mixed>> $lines Lines.
	 * @param bool                       $admin Admin download (customer order / part numbers).
	 * @return list<array<int, string>>
	 */
	public static function statement_rows( array $s, array $lines, bool $admin ): array {
		$kinds = self::kinds();
		$rows  = array( array( __( 'Type', 'supermall-core' ), __( 'Order', 'supermall-core' ), __( 'Item or reason', 'supermall-core' ), __( 'Qty', 'supermall-core' ), __( 'Unit cost', 'supermall-core' ), __( 'Amount', 'supermall-core' ) ) );
		foreach ( $lines as $line ) {
			$has_qty = in_array( $line['kind'], array( SettlementRules::SALE, SettlementRules::DEDUCTION ), true );
			$rows[]  = array(
				$kinds[ $line['kind'] ] ?? (string) $line['kind'],
				wp_strip_all_tags( self::line_order( $line, $admin ) ),
				self::csv_text( (string) $line['note'] ),
				$has_qty ? (string) (int) $line['qty'] : '',
				$has_qty ? SettlementRules::money( (int) $line['unit_cents'] ) : '',
				SettlementRules::money( (int) $line['amount_cents'] ),
			);
		}
		$rows[] = array();
		$rows[] = array( __( 'Total', 'supermall-core' ), '', '', '', '', SettlementRules::money( (int) $s['total_cents'] ) );
		$rows[] = array( __( 'Withholding tax', 'supermall-core' ), '', '', '', '', SettlementRules::money( - (int) $s['withholding_cents'] ) );
		$rows[] = array( __( 'Net to pay', 'supermall-core' ), '', '', '', '', SettlementRules::money( max( 0, (int) $s['net_cents'] ) ) );
		return $rows;
	}

	/**
	 * CSV downloads (admin-post.php, GET with nonce).
	 */
	public static function csv(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'supermall-core' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified below.
		$id   = isset( $_GET['statement'] ) ? absint( $_GET['statement'] ) : 0;
		$week = SettlementRules::week( isset( $_GET['week'] ) ? sanitize_text_field( wp_unslash( $_GET['week'] ) ) : '' );
		// phpcs:enable
		if ( $id > 0 ) {
			check_admin_referer( self::NONCE . 'csv_statement_' . $id );
			$s = StatementStore::find( $id );
			if ( null === $s ) {
				wp_die( esc_html__( 'That statement does not exist.', 'supermall-core' ), '', array( 'response' => 404 ) );
			}
			self::send_csv( 'statement-' . $s['week_start'] . '-' . $s['supplier_id'] . '.csv', self::statement_rows( $s, StatementStore::lines( $id ), true ) );
		}
		check_admin_referer( self::NONCE . 'csv_week_' . $week );
		if ( '' === $week ) {
			wp_die( esc_html__( 'Choose a week.', 'supermall-core' ), '', array( 'response' => 400 ) );
		}
		$rows = array( array( __( 'Week', 'supermall-core' ), __( 'Supplier ID', 'supermall-core' ), __( 'Supplier', 'supermall-core' ), __( 'Status', 'supermall-core' ), __( 'Items delivered', 'supermall-core' ), __( 'Deductions', 'supermall-core' ), __( 'Adjustments', 'supermall-core' ), __( 'Carried', 'supermall-core' ), __( 'Total', 'supermall-core' ), __( 'Withholding', 'supermall-core' ), __( 'Net to pay', 'supermall-core' ), __( 'Payout method on file', 'supermall-core' ), __( 'Paid on', 'supermall-core' ), __( 'Method', 'supermall-core' ), __( 'Reference', 'supermall-core' ) ) );
		foreach ( StatementStore::of_week( $week ) as $s ) {
			$rows[] = array(
				$week,
				(string) (int) $s['supplier_id'],
				self::csv_text( self::supplier_name( (int) $s['supplier_id'] ) ),
				(string) $s['status'],
				SettlementRules::money( (int) $s['sales_cents'] ),
				SettlementRules::money( (int) $s['deductions_cents'] ),
				SettlementRules::money( (int) $s['adjustments_cents'] ),
				SettlementRules::money( (int) $s['carried_cents'] ),
				SettlementRules::money( (int) $s['total_cents'] ),
				SettlementRules::money( (int) $s['withholding_cents'] ),
				SettlementRules::money( max( 0, (int) $s['net_cents'] ) ),
				self::csv_text( self::method_on_file( (int) $s['supplier_id'] ) ),
				(string) $s['paid_on'],
				(string) $s['paid_method'],
				self::csv_text( (string) $s['paid_reference'] ),
			);
		}
		self::send_csv( 'settlements-' . $week . '.csv', $rows );
	}
}
