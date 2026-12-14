<?php
/**
 * Admin email: the weekly statements are built and wait for approval or payout (Phase 7 step 5).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Settlements;

use Supermall\Orders\RequestEmail;

/**
 * The email.
 */
class StatementsReadyEmail extends RequestEmail {

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id          = 'supermall_statements_ready';
		$this->title       = __( 'Supplier statements ready', 'supermall-core' );
		$this->description = __( 'Sent to you every Monday when the week\'s supplier statements are built.', 'supermall-core' );
		parent::__construct();
		$this->placeholders['{week}']  = '';
		$this->placeholders['{count}'] = '';
		$this->recipient               = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( '[{site_title}] {count} supplier statements for the week of {week}', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'Supplier statements are ready', 'supermall-core' );
	}

	/**
	 * Settings: recipient field like WooCommerce's admin emails.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'supermall-core' ),
					'type'        => 'text',
					/* translators: %s: admin email */
					'description' => sprintf( __( 'Enter recipients (comma separated). Defaults to %s.', 'supermall-core' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}

	/**
	 * Sends the email.
	 *
	 * @param string                     $week       Week key.
	 * @param list<array<string, mixed>> $statements Statements waiting for approval or payout.
	 */
	public function trigger_ready( string $week, array $statements ): void {
		$total = 0;
		foreach ( $statements as $statement ) {
			$total += max( 0, (int) $statement['net_cents'] );
		}
		$last                          = get_option( Settlements::LAST_BUILD );
		$holds                         = is_array( $last ) && isset( $last['holds'] ) && is_array( $last['holds'] ) ? count( $last['holds'] ) : 0;
		$count                         = count( $statements );
		$this->placeholders['{week}']  = SettlementAdmin::week_label( $week );
		$this->placeholders['{count}'] = (string) $count;
		$this->paragraphs              = array(
			/* translators: 1: number of statements, 2: week, 3: amount */
			sprintf( _n( '%1$d supplier statement for the week of %2$s is ready: %3$s to pay in all.', '%1$d supplier statements for the week of %2$s are ready: %3$s to pay in all.', $count, 'supermall-core' ), $count, SettlementAdmin::week_label( $week ), SettlementAdmin::peso( $total ) ),
			__( 'Check and approve each statement, pay it by bank, GCash or Maya, then record the payout with its reference. The supplier is emailed when you record it.', 'supermall-core' ),
		);
		if ( $holds > 0 ) {
			/* translators: %d: number of items */
			$this->paragraphs[] = sprintf( _n( '%d delivered item is on hold (open request, missing cost or waiting for a refund). See the Settlements page.', '%d delivered items are on hold (open request, missing cost or waiting for a refund). See the Settlements page.', $holds, 'supermall-core' ), $holds );
		}
		$this->link = array( SettlementAdmin::url( array( 'week' => $week ) ), __( 'Open WooCommerce → Settlements', 'supermall-core' ) );
		$this->deliver();
	}
}
