<?php
/**
 * Cancellation request rules (Phase 7 step 4a).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Orders\RequestRules;

/**
 * RequestRules tests.
 */
final class RequestRulesTest extends TestCase {

	/**
	 * Stored data is cleaned; bad entries dropped.
	 */
	public function test_requests_cleans_stored_list(): void {
		$clean = RequestRules::requests(
			array(
				array(
					'id'     => '2',
					'type'   => 'cancel',
					'items'  => array(
						'11' => '2',
						'12' => 0,
						'x'  => 5,
					),
					'reason' => 'nonsense',
					'status' => 'requested',
					'before' => array( 11 => -1 ),
				),
				array(
					'type'   => 'exchange',
					'items'  => array( 11 => 1 ),
					'status' => 'requested',
				),
				array(
					'type'   => 'cancel',
					'items'  => array( 11 => 1 ),
					'status' => 'weird',
				),
				array(
					'type'   => 'cancel',
					'items'  => array(),
					'status' => 'requested',
				),
				'junk',
			)
		);
		$this->assertCount( 1, $clean );
		$this->assertSame( 2, $clean[0]['id'] );
		$this->assertSame( array( 11 => 2 ), $clean[0]['items'] );
		$this->assertSame( 'other', $clean[0]['reason'] );
		$this->assertSame( array( 11 => 1 ), $clean[0]['before'] );
		$this->assertSame( '', $clean[0]['answer'] );
		$this->assertSame( array(), RequestRules::requests( 'nope' ) );
	}

	/**
	 * Open, waiting and pending quantities.
	 */
	public function test_open_waiting_and_pending(): void {
		$list = RequestRules::requests(
			array(
				array(
					'id'     => 1,
					'type'   => 'cancel',
					'items'  => array( 11 => 1 ),
					'status' => 'refused',
				),
				array(
					'id'     => 2,
					'type'   => 'cancel',
					'items'  => array( 11 => 2 ),
					'status' => 'approved',
				),
				array(
					'id'     => 3,
					'type'   => 'cancel',
					'items'  => array( 12 => 1 ),
					'status' => 'refunded',
				),
			)
		);
		$this->assertTrue( RequestRules::has_open( $list ) );
		$this->assertFalse( RequestRules::has_waiting( $list ) );
		$this->assertSame( array( 11 => 2 ), RequestRules::pending_quantities( $list ) );
		$this->assertSame( 4, RequestRules::next_id( $list ) );
		$this->assertSame( 1, RequestRules::next_id( array() ) );
		$closed = array( $list[0], $list[2] );
		$this->assertFalse( RequestRules::has_open( $closed ) );
	}

	/**
	 * Only unsent items of parts being prepared can be cancelled, less refunds and open requests.
	 */
	public function test_cancellable(): void {
		$lines = array(
			11 => array(
				'qty'          => 3,
				'refunded'     => -1,
				'part_status'  => 'processing',
				'part_parcels' => 0,
			),
			12 => array(
				'qty'          => 2,
				'refunded'     => 0,
				'part_status'  => 'processing',
				'part_parcels' => 1,
			),
			13 => array(
				'qty'          => 1,
				'refunded'     => 0,
				'part_status'  => 'shipped',
				'part_parcels' => 0,
			),
			14 => array(
				'qty'          => 1,
				'refunded'     => 0,
				'part_status'  => 'processing',
				'part_parcels' => 0,
			),
		);
		$this->assertSame(
			array(
				11 => 2,
				14 => 1,
			),
			RequestRules::cancellable( $lines, array() )
		);
		$this->assertSame(
			array( 11 => 1 ),
			RequestRules::cancellable(
				$lines,
				array(
					11 => 1,
					14 => 1,
				)
			)
		);
	}

	/**
	 * Customer form checks.
	 */
	public function test_check(): void {
		$can = array(
			11 => 2,
			14 => 1,
		);
		$ok  = RequestRules::check(
			array(
				14 => '1',
				11 => '0',
			),
			$can,
			'changed_mind',
			'',
			false
		);
		$this->assertTrue( $ok['ok'] );
		$this->assertSame( array( 14 => 1 ), $ok['items'] );
		$this->assertSame( 'open', RequestRules::check( array( 14 => '1' ), $can, 'changed_mind', '', true )['problem'] );
		$this->assertSame( 'quantity', RequestRules::check( array( 11 => '3' ), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'quantity', RequestRules::check( array( 12 => '1' ), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'quantity', RequestRules::check( array( 11 => '-1' ), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'quantity', RequestRules::check( array( 11 => '1.5' ), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'quantity', RequestRules::check( array( 11 => 'x' ), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'none', RequestRules::check( array( 11 => '0' ), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'none', RequestRules::check( array(), $can, 'changed_mind', '', false )['problem'] );
		$this->assertSame( 'reason', RequestRules::check( array( 11 => '1' ), $can, 'bogus', '', false )['problem'] );
		$this->assertSame( 'note_needed', RequestRules::check( array( 11 => '1' ), $can, 'other', '', false )['problem'] );
		$this->assertSame( 'note', RequestRules::check( array( 11 => '1' ), $can, 'other', str_repeat( 'é', RequestRules::NOTE_MAX + 1 ), false )['problem'] );
		$this->assertTrue( RequestRules::check( array( 11 => '2' ), $can, 'other', str_repeat( 'é', RequestRules::NOTE_MAX ), false )['ok'] );
	}

	/**
	 * Refund coverage counts only refunds made after approval.
	 */
	public function test_is_refunded(): void {
		$this->assertFalse( RequestRules::is_refunded( array( 11 => 2 ), array( 11 => -2 ), array( 11 => 1 ) ) );
		$this->assertTrue( RequestRules::is_refunded( array( 11 => 2 ), array( 11 => -3 ), array( 11 => 1 ) ) );
		$this->assertFalse(
			RequestRules::is_refunded(
				array(
					11 => 1,
					12 => 1,
				),
				array( 11 => -1 ),
				array()
			)
		);
		$this->assertTrue( RequestRules::is_refunded( array( 11 => 1 ), array( 11 => 1 ), array() ), 'either sign' );
	}

	/**
	 * Quantity still to send and the part's held cancellations.
	 */
	public function test_to_send_and_part_cancelled(): void {
		$this->assertSame( 1, RequestRules::to_send( 4, -1, 2 ) );
		$this->assertSame( 0, RequestRules::to_send( 2, -1, 2 ) );
		$this->assertSame( 4, RequestRules::to_send( 4, 0, -3 ), 'negative held quantity ignored' );
		$this->assertSame( array( 5 => 2 ), RequestRules::part_cancelled( array( 5 => 1 ), array( 5 => 1 ) ) );
		$this->assertSame(
			array( 6 => 1 ),
			RequestRules::part_cancelled(
				array(
					5 => 2,
					6 => 1,
				),
				array( 5 => -2 )
			)
		);
		$this->assertSame( array(), RequestRules::part_cancelled( 'junk', array( 5 => -1 ) ) );
		$this->assertSame(
			array(
				3 => 1,
				5 => 1,
			),
			RequestRules::part_cancelled(
				array(
					5   => 1,
					'x' => 4,
				),
				array( 3 => 1 )
			)
		);
	}

	/**
	 * Returns: stored fields cleaned (photos are only our own names, at most 3; back defaults to true).
	 */
	public function test_return_requests_cleaned(): void {
		$name  = str_repeat( 'a', 32 ) . '.jpg';
		$clean = RequestRules::requests(
			array(
				array(
					'id'     => 1,
					'type'   => 'return',
					'items'  => array( 11 => 1 ),
					'reason' => 'changed_mind',
					'status' => 'received',
					'photos' => array( $name, '../../wp-config.php', 'x.jpg', str_repeat( 'b', 32 ) . '.jpg', str_repeat( 'c', 32 ) . '.jpg', str_repeat( 'd', 32 ) . '.jpg' ),
				),
				array(
					'id'     => 2,
					'type'   => 'cancel',
					'items'  => array( 11 => 1 ),
					'status' => 'received',
				),
				array(
					'id'     => 3,
					'type'   => 'return',
					'items'  => array( 12 => 1 ),
					'reason' => 'damaged',
					'status' => 'approved',
					'back'   => false,
				),
			)
		);
		$this->assertCount( 2, $clean, 'a cancellation is never "received"' );
		$this->assertSame( 'not_as_described', $clean[0]['reason'], 'change of mind is not a return reason (R1)' );
		$this->assertTrue( $clean[0]['back'] );
		$this->assertSame( array( $name, str_repeat( 'b', 32 ) . '.jpg', str_repeat( 'c', 32 ) . '.jpg' ), $clean[0]['photos'] );
		$this->assertFalse( $clean[1]['back'] );
		$this->assertTrue( RequestRules::has_open( $clean ) );
		$this->assertSame(
			array(
				11 => 1,
				12 => 1,
			),
			RequestRules::pending_quantities( $clean )
		);
		$this->assertTrue( RequestRules::ready_to_refund( $clean[0] ) );
		$this->assertTrue( RequestRules::ready_to_refund( $clean[1] ), 'approved, not collected' );
		$this->assertFalse( RequestRules::awaits_item( $clean[1] ) );
	}

	/**
	 * Returnable: delivered parts within 7 days only, less refunds and open requests.
	 */
	public function test_returnable_window(): void {
		$now   = 1_800_000_000;
		$day   = 86400;
		$lines = array(
			11 => array(
				'qty'          => 2,
				'refunded'     => 0,
				'part_status'  => 'completed',
				'delivered_at' => $now - 7 * $day,
			),
			12 => array(
				'qty'          => 1,
				'refunded'     => 0,
				'part_status'  => 'completed',
				'delivered_at' => $now - 7 * $day - 1,
			),
			13 => array(
				'qty'          => 1,
				'refunded'     => 0,
				'part_status'  => 'shipped',
				'delivered_at' => 0,
			),
			14 => array(
				'qty'          => 3,
				'refunded'     => -1,
				'part_status'  => 'completed',
				'delivered_at' => $now - $day,
			),
			15 => array(
				'qty'          => 1,
				'refunded'     => 0,
				'part_status'  => 'completed',
				'delivered_at' => 0,
			),
		);
		$this->assertSame(
			array(
				11 => 2,
				14 => 2,
			),
			RequestRules::returnable( $lines, array(), $now )
		);
		$this->assertSame(
			array(
				11 => 1,
				14 => 2,
			),
			RequestRules::returnable( $lines, array( 11 => 1 ), $now )
		);
		$this->assertSame( $now, RequestRules::return_deadline( $now - 7 * $day ) );
		$this->assertSame( 0, RequestRules::return_deadline( 0 ) );
	}

	/**
	 * Return form checks: fault reasons only, details always needed.
	 */
	public function test_return_check(): void {
		$can = array( 11 => 2 );
		$this->assertSame( 'reason', RequestRules::check( array( 11 => '1' ), $can, 'changed_mind', 'x', false, 'return' )['problem'] );
		$this->assertSame( 'note_needed', RequestRules::check( array( 11 => '1' ), $can, 'damaged', '', false, 'return' )['problem'] );
		$this->assertTrue( RequestRules::check( array( 11 => '2' ), $can, 'damaged', 'Box crushed', false, 'return' )['ok'] );
		$this->assertSame( 'reason', RequestRules::check( array( 11 => '1' ), $can, 'damaged', 'x', false, 'cancel' )['problem'], 'return reasons are not cancellation reasons' );
	}

	/**
	 * Photo names: only 32 hex characters + .jpg.
	 */
	public function test_photo_names(): void {
		$this->assertTrue( RequestRules::is_photo_name( str_repeat( 'f', 32 ) . '.jpg' ) );
		foreach ( array( '', 'a.jpg', str_repeat( 'g', 32 ) . '.jpg', str_repeat( 'a', 32 ) . '.php', '../' . str_repeat( 'a', 32 ) . '.jpg', str_repeat( 'A', 32 ) . '.jpg', str_repeat( 'a', 32 ) . ".jpg\n" ) as $bad ) {
			$this->assertFalse( RequestRules::is_photo_name( $bad ), $bad );
		}
	}
}
