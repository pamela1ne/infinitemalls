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
use Supermall\Orders\ReturnPhotos;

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
			'request_too_late'      => array( 'error', __( 'Not possible any more: some of these items have been sent (cancellation) or refunded meanwhile, so nothing was changed. Answer the customer with "Not approve".', 'supermall-core' ) ),
			/* translators: %d: maximum characters */
			'request_answer_needed' => array( 'error', sprintf( __( 'Please write an answer for the customer (up to %d characters) to not approve a request.', 'supermall-core' ), RequestRules::NOTE_MAX ) ),
			'request_invalid'       => array( 'error', __( 'That request was already decided or no longer exists.', 'supermall-core' ) ),
			'request_received'      => array( 'success', __( 'Item marked as received. The customer has been emailed. Now refund the items on the order.', 'supermall-core' ) ),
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
		echo '<p>' . esc_html__( 'Customer requests to cancel items not yet sent, or to return delivered items with a problem. Approving a cancellation stops the supplier at once; a return is collected, marked received, then refunded. Refund the items on the order (WooCommerce → Orders → Refund) to close a request.', 'supermall-core' ) . '</p>';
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
		$lines  = CancelRequests::lines( $order );
		$return = 'return' === $request['type'];
		$hours  = max( 0, intdiv( $now - (int) $request['created_at'], HOUR_IN_SECONDS ) );
		echo '<tr id="sm-request-' . (int) $order->get_id() . '-' . (int) $request['id'] . '">';
		printf(
			'<td><a href="%1$s"><strong>#%2$s</strong></a><br><small>%3$s</small></td>',
			esc_url( $order->get_edit_order_url() ),
			esc_html( (string) $order->get_order_number() ),
			esc_html( wc_get_order_status_name( $order->get_status() ) . ' · ' . ( 'cod' === $order->get_payment_method() ? __( 'Cash on delivery', 'supermall-core' ) : $order->get_payment_method_title() ) )
		);
		printf(
			'<td>%1$s<br><small>%2$s</small><br><strong>%3$s</strong></td>',
			esc_html(
				$return
					/* translators: %d: request number */
					? sprintf( __( 'Return %d', 'supermall-core' ), $request['id'] )
					/* translators: %d: request number */
					: sprintf( __( 'Cancellation %d', 'supermall-core' ), $request['id'] )
			),
			/* translators: %d: hours */
			esc_html( $hours < 48 ? sprintf( _n( '%d hour ago', '%d hours ago', $hours, 'supermall-core' ), $hours ) : sprintf( /* translators: %d: days */ _n( '%d day ago', '%d days ago', intdiv( $hours, 24 ), 'supermall-core' ), intdiv( $hours, 24 ) ) ),
			esc_html( self::state( $request ) )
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
				! $return && $sent && RequestRules::REQUESTED === $request['status'] ? ' · <span class="sm-late">' . esc_html__( 'already sent', 'supermall-core' ) . '</span>' : ''
			);
		}
		echo '</ul></td>';
		echo '<td>' . esc_html( CancelRequests::reason_label( $request ) );
		if ( '' !== $request['note'] ) {
			echo '<br><small>' . esc_html( $request['note'] ) . '</small>';
		}
		if ( array() !== $request['photos'] ) {
			echo '<br>';
			foreach ( $request['photos'] as $n => $photo ) {
				printf(
					'<a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="%2$s" width="64" height="64" loading="lazy" style="object-fit:cover;margin:2px"></a>',
					esc_url( ReturnPhotos::url( $order->get_id(), $photo ) ),
					/* translators: %d: photo number */
					esc_attr( sprintf( __( 'Customer photo %d', 'supermall-core' ), $n + 1 ) )
				);
			}
		}
		echo '</td><td>';
		if ( RequestRules::REQUESTED === $request['status'] ) {
			self::form( $order, $request );
		} elseif ( RequestRules::awaits_item( $request ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:block">';
			wp_nonce_field( CancelRequests::RECEIVED_NONCE . $order->get_id(), '_wpnonce', false );
			echo '<input type="hidden" name="action" value="supermall_return_received">';
			printf( '<input type="hidden" name="order" value="%d"><input type="hidden" name="request" value="%d">', (int) $order->get_id(), (int) $request['id'] );
			echo '<button type="submit" class="button">' . esc_html__( 'Mark item received', 'supermall-core' ) . '</button>';
			echo '<br><small>' . esc_html__( 'Arrange the collection with the customer (the store pays). The supplier can also mark it received; then refund it.', 'supermall-core' ) . '</small></form>';
		} elseif ( RequestRules::ready_to_refund( $request ) ) {
			echo '<a class="button button-primary" href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Refund these items', 'supermall-core' ) . '</a>';
			$cod_text = $return
				? __( 'Cash on delivery: pay the customer by GCash, Maya or bank, then record the refund (amounts only) with the reference.', 'supermall-core' )
				: __( 'Cash on delivery: record the refund without money (amounts only), so the courier collects less.', 'supermall-core' );
			echo '<br><small>' . esc_html( 'cod' === $order->get_payment_method() ? $cod_text : __( 'Use the refund button of the payment method so the money goes back to the customer.', 'supermall-core' ) ) . '</small>';
		} elseif ( '' !== $request['answer'] ) {
			echo esc_html( $request['answer'] );
		}
		echo '</td></tr>';
	}

	/**
	 * State of a request for the admin.
	 *
	 * @param array<string, mixed> $request Request.
	 */
	private static function state( array $request ): string {
		if ( RequestRules::awaits_item( $request ) ) {
			return __( 'Approved: waiting for the item', 'supermall-core' );
		}
		if ( RequestRules::ready_to_refund( $request ) ) {
			return RequestRules::RECEIVED === $request['status'] ? __( 'Item received: refund it', 'supermall-core' ) : __( 'Approved: refund it', 'supermall-core' );
		}
		$labels = array(
			RequestRules::REQUESTED => __( 'Waiting for your decision', 'supermall-core' ),
			RequestRules::REFUSED   => __( 'Not approved', 'supermall-core' ),
			RequestRules::REFUNDED  => __( 'Refunded', 'supermall-core' ),
		);
		return $labels[ $request['status'] ] ?? '';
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
		if ( 'return' === $request['type'] ) {
			printf(
				'<label><input type="checkbox" name="back" value="1" checked> %s</label><br>',
				esc_html__( 'The item comes back (store arranges and pays the collection). Untick for a missing item or one not worth collecting.', 'supermall-core' )
			);
		}
		echo '<button type="submit" name="decision" value="approve" class="button button-primary">' . esc_html__( 'Approve', 'supermall-core' ) . '</button> ';
		echo '<button type="submit" name="decision" value="refuse" class="button">' . esc_html__( 'Not approve', 'supermall-core' ) . '</button>';
		echo '</form>';
	}
}
