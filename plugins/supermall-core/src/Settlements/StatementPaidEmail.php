<?php
/**
 * Supplier email: a weekly statement was paid (Phase 7 step 5). No customer data.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Settlements;

use Supermall\Orders\RequestEmail;
use Supermall\Suppliers\SupplierEarnings;

/**
 * The email.
 */
class StatementPaidEmail extends RequestEmail {

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'supermall_statement_paid';
		$this->customer_email = true;
		$this->title          = __( 'Supplier statement paid', 'supermall-core' );
		$this->description    = __( 'Sent to a supplier when you record the payout of their weekly statement.', 'supermall-core' );
		parent::__construct();
		$this->placeholders['{week}']   = '';
		$this->placeholders['{amount}'] = '';
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Your statement for the week of {week} is paid: {amount}', 'supermall-core' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'Your statement is paid', 'supermall-core' );
	}

	/**
	 * Sends the email.
	 *
	 * @param array<string, mixed> $statement Paid statement.
	 */
	public function trigger_paid( array $statement ): void {
		$user = get_userdata( (int) $statement['supplier_id'] );
		if ( ! $user instanceof \WP_User || '' === (string) $user->user_email ) {
			return;
		}
		$this->recipient                = (string) $user->user_email;
		$amount                         = SettlementAdmin::peso( (int) $statement['paid_cents'] );
		$week                           = SettlementAdmin::week_label( (string) $statement['week_start'] );
		$this->placeholders['{week}']   = $week;
		$this->placeholders['{amount}'] = $amount;
		$this->paragraphs               = array(
			/* translators: 1: amount, 2: week */
			sprintf( __( 'We paid %1$s for your statement for the week of %2$s.', 'supermall-core' ), $amount, $week ),
			/* translators: 1: payout method, 2: reference, 3: date */
			sprintf( __( "Method: %1\$s\nReference: %2\$s\nPaid on: %3\$s", 'supermall-core' ), SettlementAdmin::method_label( (string) $statement['paid_method'] ), (string) $statement['paid_reference'], SettlementAdmin::date_label( (string) $statement['paid_on'] ) ),
		);
		if ( (int) $statement['withholding_cents'] > 0 ) {
			/* translators: 1: total before withholding, 2: amount withheld */
			$this->paragraphs[] = sprintf( __( 'Total %1$s, less %2$s withholding tax.', 'supermall-core' ), SettlementAdmin::peso( (int) $statement['total_cents'] ), SettlementAdmin::peso( (int) $statement['withholding_cents'] ) );
		}
		$this->paragraphs[] = __( 'The statement and its items are on your Earnings page. If something does not look right, reply to this email.', 'supermall-core' );
		$url                = function_exists( 'dokan_get_navigation_url' ) ? add_query_arg( 'statement', (int) $statement['id'], (string) dokan_get_navigation_url( SupplierEarnings::PAGE ) ) : '';
		$this->link         = '' !== $url ? array( $url, __( 'Open the statement', 'supermall-core' ) ) : null;
		$this->deliver();
	}
}
