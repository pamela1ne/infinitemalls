<?php
/**
 * Fulfilment → Requests tab (Phase 7 step 4a): customer cancellation requests waiting for a decision, and approved
 * ones waiting for their refund. Decisions post to CancelRequests::handle_decision().
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Admin;

use Supermall\Orders\CancelRequests;
use Supermall\Orders\RequestRules;

/**
 * The tab.
 */
final class RequestQueue {

	/**
	 * Orders per page.
	 */
	private const PER_PAGE = 20;

	/**
	 * Result notices (done=request_X).
	 *
	 * @return array<string, array{0: string, 1: string}> Key => [type, text].
	 */
	public static function notices(): array {
		return array(
			'request_approved'      => array( 'success', __( 'Cancellation approved. The customer and the supplier have been emailed. Now refund the items on the order to close the request.', 'supermall-core' ) ),
			'request_refused'       => array( 'success', __( 'Request not approved. The customer has been emailed your answer.', 'supermall-core' ) ),
			'request_too_late'      => array( 'error', __( 'Too late: some of these items have already been sent or refunded, so nothing was changed. Answer the customer with "Not approve".', 'supermall-core' ) ),
			/* translators: %d: maximum characters */
			'request_answer_needed' => array( 'error', sprintf( __( 'Please write an answer for the customer (up to %d characters) to not approve a request.', 'supermall-core' ), RequestRules::NOTE_MAX ) ),
			'request_invalid'       => array( 'error', __( 'That request was already decided or no longer exists.', 'supermall-core' ) ),
		);
	}

	/**
	 * Customer orders with an open request, oldest first (or the one order searched for).
	 *
	 * @param int $page Page number.
	 * @param int $find Customer order ID to show (0 = all).
	 * @return array{orders: list<\WC_Order>, total: int, pages: int}
	 */
	public static function orders( int $page, int $find = 0 ): array {
		if ( $find > 0 ) {
			$order = wc_get_order( $find );
			if ( $order instanceof \WC_Order && $order->get_parent_id() > 0 ) {
				$order = wc_get_order( $order->get_parent_id() );
			}
			$found = $order instanceof \WC_Order && 'shop_order' === $order->get_type() && array() !== CancelRequests::requests( $order ) ? array( $order ) : array();
			return array(
				'orders' => $found,
				'total'  => count( $found ),
				'pages'  => 1,
			);
		}
		$result = wc_get_orders(
			array(
				'type'       => 'shop_order',
				'status'     => array_keys( wc_get_order_statuses() ),
				'limit'      => self::PER_PAGE,
				'paged'      => max( 1, $page ),
				'paginate'   => true,
				'orderby'    => 'date',
				'order'      => 'ASC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- paginated admin list on a flag meta.
					array(
						'key'   => RequestRules::OPEN_META,
						'value' => '1',
					),
				),
			)
		);
		$orders = array();
		foreach ( is_object( $result ) && isset( $result->orders ) ? $result->orders : array() as $order ) {
			if ( $order instanceof \WC_Order ) {
				$orders[] = $order;
			}
		}
		return array(
			'orders' => $orders,
			'total'  => (int) ( $result->total ?? 0 ),
			'pages'  => (int) ( $result->max_num_pages ?? 0 ),
		);
	}

	/**
	 * Tab body.
	 *
	 * @param int $page Page number.
	 * @param int $find Customer order searched for.
	 */
	public static function render( int $page, int $find ): void {
		$result = self::orders( $page, $find );
		echo '<p>' . esc_html__( 'Customer requests to cancel items not yet sent. Approving stops the supplier at once; then refund the items on the order (WooCommerce → Orders → Refund) to close the request.', 'supermall-core' ) . '</p>';
		/* translators: %d: number of orders */
		echo '<p>' . esc_html( sprintf( _n( '%d order with an open request', '%d orders with an open request', $result['total'], 'supermall-core' ), $result['total'] ) ) . '</p>';
		if ( array() === $result['orders'] ) {
			echo '<p>' . esc_html__( 'Nothing here.', 'supermall-core' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Customer order', 'supermall-core' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Request', 'supermall-core' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Items (supplier, state now)', 'supermall-core' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Reason', 'supermall-core' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Decision', 'supermall-core' ) . '</th>';
		echo '</tr></thead><tbody>';
		$now = time();
		foreach ( $result['orders'] as $order ) {
			foreach ( CancelRequests::requests( $order ) as $request ) {
				if ( $find > 0 || in_array( $request['status'], array( RequestRules::REQUESTED, RequestRules::APPROVED ), true ) ) {
					self::row( $order, $request, $now );
				}
			}
		}
		echo '</tbody></table>';
		if ( $result['pages'] > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => Fulfilment::url(
							array(
								'tab'   => 'requests',
								'paged' => 999999999,
							)
						),
						'format'  => '',
						'current' => $page,
						'total'   => $result['pages'],
					)
				)
			);
			echo '</div></div>';
		}
	}

	/**
	 * One request row.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 * @param int                  $now     Current time.
	 */
	private static function row( \WC_Order $order, array $request, int $now ): void {
		$lines   = CancelRequests::lines( $order );
		$reasons = CancelRequests::reasons();
		$states  = CancelRequests::states();
		$hours   = max( 0, intdiv( $now - (int) $request['created_at'], HOUR_IN_SECONDS ) );
		echo '<tr id="sm-request-' . (int) $order->get_id() . '-' . (int) $request['id'] . '">';
		printf(
			'<td><a href="%1$s"><strong>#%2$s</strong></a><br><small>%3$s</small></td>',
			esc_url( $order->get_edit_order_url() ),
			esc_html( (string) $order->get_order_number() ),
			esc_html( wc_get_order_status_name( $order->get_status() ) . ' · ' . ( 'cod' === $order->get_payment_method() ? __( 'Cash on delivery', 'supermall-core' ) : $order->get_payment_method_title() ) )
		);
		printf(
			'<td>%1$s<br><small>%2$s</small><br><strong>%3$s</strong></td>',
			/* translators: %d: request number */
			esc_html( sprintf( __( 'Request %d', 'supermall-core' ), $request['id'] ) ),
			/* translators: %d: hours */
			esc_html( $hours < 48 ? sprintf( _n( '%d hour ago', '%d hours ago', $hours, 'supermall-core' ), $hours ) : sprintf( /* translators: %d: days */ _n( '%d day ago', '%d days ago', intdiv( $hours, 24 ), 'supermall-core' ), intdiv( $hours, 24 ) ) ),
			esc_html( $states[ $request['status'] ] ?? '' )
		);
		echo '<td><ul style="margin:0">';
		foreach ( $request['items'] as $item => $qty ) {
			$line = $lines[ $item ] ?? null;
			if ( null === $line ) {
				/* translators: %d: line ID */
				echo '<li>' . esc_html( sprintf( __( 'Line #%d (removed)', 'supermall-core' ), $item ) ) . '</li>';
				continue;
			}
			$sent = $line['part_parcels'] > 0 || 'processing' !== $line['part_status'];
			printf(
				'<li>%1$s × %2$s<br><small>%3$s · %4$s%5$s</small></li>',
				(int) $qty,
				esc_html( $line['name'] ),
				esc_html( Fulfilment::store( $line['part'] ) ),
				esc_html( wc_get_order_status_name( $line['part_status'] ) ),
				$sent && RequestRules::REQUESTED === $request['status'] ? ' · <span class="sm-late">' . esc_html__( 'already sent', 'supermall-core' ) . '</span>' : ''
			);
		}
		echo '</ul></td>';
		echo '<td>' . esc_html( $reasons[ $request['reason'] ] ?? '' );
		if ( '' !== $request['note'] ) {
			echo '<br><small>' . esc_html( $request['note'] ) . '</small>';
		}
		echo '</td><td>';
		if ( RequestRules::REQUESTED === $request['status'] ) {
			self::form( $order, $request );
		} elseif ( RequestRules::APPROVED === $request['status'] ) {
			echo '<a class="button button-primary" href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Refund these items', 'supermall-core' ) . '</a>';
			echo '<br><small>' . esc_html( 'cod' === $order->get_payment_method() ? __( 'Cash on delivery: record the refund without money (amounts only), so the courier collects less.', 'supermall-core' ) : __( 'Use the refund button of the payment method so the money goes back to the customer.', 'supermall-core' ) ) . '</small>';
		} elseif ( '' !== $request['answer'] ) {
			echo esc_html( $request['answer'] );
		}
		echo '</td></tr>';
	}

	/**
	 * Approve / not approve form.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 */
	private static function form( \WC_Order $order, array $request ): void {
		$id = 'sm-answer-' . $order->get_id() . '-' . $request['id'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:block">';
		wp_nonce_field( CancelRequests::DECIDE_NONCE . $order->get_id(), '_wpnonce', false );
		echo '<input type="hidden" name="action" value="supermall_request_decision">';
		printf( '<input type="hidden" name="order" value="%d"><input type="hidden" name="request" value="%d">', (int) $order->get_id(), (int) $request['id'] );
		printf(
			'<label for="%1$s">%2$s</label><br><textarea id="%1$s" name="answer" rows="2" cols="30" maxlength="%3$d"></textarea><br>',
			esc_attr( $id ),
			esc_html__( 'Answer to the customer (needed to not approve)', 'supermall-core' ),
			(int) RequestRules::NOTE_MAX
		);
		echo '<button type="submit" name="decision" value="approve" class="button button-primary">' . esc_html__( 'Approve', 'supermall-core' ) . '</button> ';
		echo '<button type="submit" name="decision" value="refuse" class="button">' . esc_html__( 'Not approve', 'supermall-core' ) . '</button>';
		echo '</form>';
	}
}
