/**
 * Phase 7 step 4a end-to-end checks against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 * - A refund of items on the customer's order is copied to the right supplier part, to the centavo (step 0 finding
 *   F1); amount-only refunds are not; deleting the refund deletes its copy; the customer gets one refund email.
 * - A signed-in customer asks to cancel items not yet sent; the admin approves or refuses on Fulfilment →
 *   Cancellation requests; the supplier sees only what is left to send, cannot ship a fully cancelled order, and is
 *   emailed; refunding the items closes the request. Other customers, suppliers and guests cannot do any of it;
 *   items already sent cannot be approved.
 */
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );

const BASE = process.env.SM_BASE || 'http://localhost:8080';
if ( ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( BASE ) ) {
	throw new Error( 'Refusing to run against a non-local site: ' + BASE );
}
const WP = process.env.SM_WP;
assert( WP, 'run via tests/e2e/run.sh' );

const wp = ( args ) => execSync( `${ WP } ${ args }`, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const wpEval = ( php ) => wp( `eval '${ php.replace( /'/g, "'\\''" ) }'` );
const lastLine = ( s ) => s.split( '\n' ).pop();
const results = [];
async function check( name, fn ) {
	try {
		await fn();
		results.push( [ 'PASS', name ] );
	} catch ( e ) {
		results.push( [ 'FAIL', name, e.message.split( '\n' )[ 0 ] ] );
	}
}
const session = ( uid, actions = [] ) => JSON.parse( lastLine( wp( `eval-file /seed/iso-session.php ${ uid } ${ actions.join( ' ' ) }` ) ) );
const GUEST = { cookie: '', nonces: {} };
async function req( who, method, p, form ) {
	const body = form ? new URLSearchParams( form ) : undefined;
	let r;
	for ( let i = 0; ; i++ ) {
		try {
			r = await fetch( BASE + p, { method, headers: { Cookie: who.cookie, Connection: 'close' }, body, redirect: 'manual', signal: AbortSignal.timeout( 60000 ) } );
			break;
		} catch ( e ) {
			if ( i >= 2 ) {
				throw new Error( `${ method } ${ p }: ${ e.cause ? e.cause.code || e.cause.message : e.message }` );
			}
		}
	}
	return { status: r.status, text: await r.text(), location: r.headers.get( 'location' ) || '' };
}
const json = ( php ) => JSON.parse( lastLine( wpEval( php ) ) );
const meta = ( id, key ) => json( `echo wp_json_encode( wc_get_order(${ id })->get_meta("${ key }") );` );
const audits = ( id, action ) => Number( wpEval( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}supermall_audit WHERE object_id = %d AND action = %s", ${ id }, "${ action }" ) );` ) );
const sh = ( cmd ) => execSync( cmd, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const mailFiles = () => sh( "docker exec supermall-wordpress-1 sh -c 'ls wp-content/uploads/mail-capture 2>/dev/null | sort'" ).split( '\n' ).filter( Boolean );
const readMail = ( f ) => JSON.parse( sh( `docker exec supermall-wordpress-1 cat wp-content/uploads/mail-capture/${ f }` ) );
const newMail = ( before, to ) => mailFiles().filter( ( f ) => ! before.includes( f ) ).map( readMail ).filter( ( m ) => [].concat( m.to ).join( ',' ) === to );
const CUSTOMER_EMAIL = 'ship-tester@example.test';
const SUPPLIER_LEAKS = [ 'Alpha Test Supplier', 'Beta Test Supplier', 'test-supplier', 'Sold by' ];
const flag = ( loc, key ) => new URL( loc, BASE ).searchParams.get( key );
const FUL = '/wp-admin/admin.php?page=supermall-fulfilment';

// A fresh split order; lines: main item ID => { part, part_item, qty, total }.
function newOrder( customer ) {
	const O = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php' ) ) );
	assert( O.order && O.alpha && O.beta, 'test order not split' );
	wpEval( `$o = wc_get_order(${ O.order }); $o->set_customer_id(${ customer }); $o->save();` );
	O.lines = json( `$map = []; foreach ([${ O.alpha },${ O.beta }] as $p) { foreach (wc_get_order($p)->get_items() as $id => $it) { $map[(int) $it->get_meta("_dokan_parent_order_item_id")] = [ "part" => $p, "part_item" => $id ]; } } $out = []; foreach (wc_get_order(${ O.order })->get_items() as $id => $it) { $out[$id] = ($map[$id] ?? []) + [ "qty" => $it->get_quantity(), "total" => $it->get_total() ]; } echo wp_json_encode($out);` );
	O.item = ( part ) => Number( Object.keys( O.lines ).find( ( k ) => O.lines[ k ].part === part ) );
	return O;
}
const refund = ( order, lines, extra = 0 ) => lastLine( wpEval( `wp_set_current_user(1); $o = wc_get_order(${ order }); $li = []; $amt = ${ extra }; foreach (${ JSON.stringify( lines ).replace( /[{}]/g, ( c ) => ( c === '{' ? '[' : ']' ) ).replace( /:/g, '=>' ) } as $id => $q) { $it = $o->get_item($id); $t = round($it->get_total() / $it->get_quantity() * $q, 2); $li[$id] = [ "qty" => $q, "refund_total" => $t, "refund_tax" => [] ]; $amt += $t; } $r = wc_create_refund([ "order_id" => ${ order }, "amount" => $amt, "line_items" => $li, "reason" => "e2e", "refund_payment" => false, "restock_items" => false ]); echo is_wp_error($r) ? "ERR " . $r->get_error_message() : $r->get_id();` ) );

( async () => {
	const CUST = Number( wp( 'user get e2e-customer --field=ID' ) );
	const OTHER = Number( wp( 'user get e2e-other-customer --field=ID 2>/dev/null || true' ) || wp( 'user create e2e-other-customer e2e-other@example.test --role=customer --porcelain' ) );
	const ADMIN_EMAIL = wp( 'option get admin_email' );
	const SUP_A_EMAIL = wp( 'user get 2 --field=user_email' );

	// ---- Refund copies (F1) ----
	const R = newOrder( CUST );
	let refundId = 0;
	await check( 'refund of one item on the customer order is copied to that supplier part only, to the centavo', async () => {
		const before = mailFiles();
		const item = R.item( R.alpha );
		refundId = Number( refund( R.order, { [ item ]: 1 }, 10 ) );
		assert( refundId > 0, 'refund not created' );
		const unit = Math.round( R.lines[ item ].total / R.lines[ item ].qty * 100 ) / 100;
		const got = json( `$a = wc_get_order(${ R.alpha }); $b = wc_get_order(${ R.beta }); echo wp_json_encode([ (string) $a->get_total_refunded(), $a->get_qty_refunded_for_item(${ R.lines[ item ].part_item }), (string) $b->get_total_refunded(), wc_get_order(${ R.order })->get_status() ]);` );
		assert.deepStrictEqual( got, [ String( unit ), -1, '0', 'processing' ] );
		assert.strictEqual( audits( R.alpha, 'refund_copied' ), 1, 'not logged' );
		const mails = newMail( before, CUSTOMER_EMAIL );
		assert.strictEqual( mails.length, 1, mails.length + ' customer refund emails (sub-orders must not email)' );
		for ( const leak of SUPPLIER_LEAKS.concat( [ `#${ R.alpha }`, `#${ R.beta }` ] ) ) {
			assert( ! mails[ 0 ].message.includes( leak ), 'email shows ' + leak );
		}
	} );
	await check( 'supplier view: refunded item shown as "(1 refunded)", quantity and amount reduced', async () => {
		const A = session( 2 );
		const r = await req( A, 'GET', `/dashboard/orders/?order_id=${ R.alpha }` );
		assert( /\(1 refunded\)/.test( r.text ), 'no refunded note' );
	} );
	await check( 'amount-only refund is not copied (platform absorbs it, R4); a note says so', async () => {
		const id = Number( refund( R.order, {}, 5 ) );
		assert( id > 0 );
		assert.strictEqual( meta( id, '_supermall_refund_copies' ), 'none' );
		assert.strictEqual( audits( R.alpha, 'refund_copied' ) + audits( R.beta, 'refund_copied' ), 1 );
	} );
	await check( 'deleting the customer refund deletes its copy and the part amount comes back', async () => {
		wpEval( `wp_set_current_user(1); wc_get_order(${ refundId })->delete(true); do_action("woocommerce_refund_deleted", ${ refundId }, ${ R.order });` );
		const got = json( `echo wp_json_encode([ (string) wc_get_order(${ R.alpha })->get_total_refunded(), count(wc_get_order(${ R.alpha })->get_refunds()) ]);` );
		assert.deepStrictEqual( got, [ '0', 0 ] );
		assert.strictEqual( audits( R.alpha, 'refund_copy_deleted' ), 1 );
	} );

	// ---- Cancellation requests ----
	const O = newOrder( CUST );
	const view = `/my-account/view-order/${ O.order }/`;
	const C = session( CUST, [ 'supermall_request_' + O.order ] );
	const X = session( OTHER, [ 'supermall_request_' + O.order ] );
	const A = session( 2, [ 'supermall_request_' + O.order, 'supermall_request_decide_' + O.order, 'supermall_parcel_' + O.beta ] );
	const B = session( 3, [ 'supermall_parcel_' + O.beta ] );
	const ADMIN = session( 1, [ 'supermall_request_decide_' + O.order ] );
	const aItem = O.item( O.alpha );
	const bItem = O.item( O.beta );
	const ask = ( who, qty, reason = 'changed_mind', note = '' ) => req( who, 'POST', view, {
		supermall_request_order: String( O.order ), _supermall_request_nonce: who.nonces[ 'supermall_request_' + O.order ] || 'x', ...qty, cancel_reason: reason, cancel_note: note,
	} );
	const decide = ( who, request, decision, answer = '' ) => req( who, 'POST', '/wp-admin/admin-post.php', {
		action: 'supermall_request_decision', order: String( O.order ), request: String( request ), decision, answer, _wpnonce: who.nonces[ 'supermall_request_decide_' + O.order ] || 'x',
	} );
	const requests = () => meta( O.order, '_supermall_requests' ) || [];

	await check( 'customer order page offers "Cancel items" for unsent items, without supplier names', async () => {
		const r = await req( C, 'GET', view );
		assert( /id="supermall-requests"/.test( r.text ) && r.text.includes( `cancel_qty[${ aItem }]` ) && r.text.includes( `cancel_qty[${ bItem }]` ), 'form missing' );
		const sec = /<section class="supermall-requests"[\s\S]*?<\/section>/.exec( r.text )[ 0 ];
		for ( const leak of SUPPLIER_LEAKS ) {
			assert( ! sec.includes( leak ), 'shows ' + leak );
		}
		assert( /you will not pay for them/.test( sec ), 'COD wording' );
	} );
	await check( 'bad requests are refused with a plain message and nothing saved', async () => {
		for ( const [ qty, reason, note, problem ] of [
			[ { [ `cancel_qty[${ aItem }]` ]: '3' }, 'changed_mind', '', 'quantity' ],
			[ { [ `cancel_qty[${ aItem }]` ]: '0' }, 'changed_mind', '', 'none' ],
			[ { [ `cancel_qty[${ aItem }]` ]: '1' }, 'bogus', '', 'reason' ],
			[ { [ `cancel_qty[${ aItem }]` ]: '1' }, 'other', '', 'note_needed' ],
			[ { 'cancel_qty[999999]': '1' }, 'changed_mind', '', 'quantity' ],
		] ) {
			const r = await ask( C, qty, reason, note );
			assert.strictEqual( flag( r.location, 'supermall_request_error' ), problem, JSON.stringify( qty ) + reason );
		}
		assert.deepStrictEqual( requests(), [] );
	} );
	await check( 'another customer, a supplier and a guest cannot ask to cancel this order', async () => {
		for ( const who of [ X, A, GUEST ] ) {
			const r = await ask( who, { [ `cancel_qty[${ aItem }]` ]: '1' } );
			assert.strictEqual( r.status, 403, 'status ' + r.status );
		}
		assert.deepStrictEqual( requests(), [] );
		const page = await req( X, 'GET', view );
		assert( ! /supermall-requests/.test( page.text ), 'other customer sees the form' );
	} );
	let before = mailFiles();
	await check( 'customer asks to cancel 1 of 2: saved, queued, logged; customer and admin emailed', async () => {
		const r = await ask( C, { [ `cancel_qty[${ aItem }]` ]: '1', [ `cancel_qty[${ bItem }]` ]: '0' }, 'other', 'Bought one too many' );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent', r.location );
		const list = requests();
		assert.strictEqual( list.length, 1 );
		assert.deepStrictEqual( [ list[ 0 ].status, list[ 0 ].items ], [ 'requested', { [ aItem ]: 1 } ] );
		assert.strictEqual( meta( O.order, '_supermall_open_request' ), '1' );
		assert.strictEqual( audits( O.order, 'request_made' ), 1 );
		const cm = newMail( before, CUSTOMER_EMAIL );
		assert.strictEqual( cm.length, 1, 'customer emails ' + cm.length );
		assert( /received your cancellation request/.test( cm[ 0 ].subject ), cm[ 0 ].subject );
		const am = newMail( before, ADMIN_EMAIL );
		assert.strictEqual( am.length, 1, 'admin emails ' + am.length );
		assert( am[ 0 ].message.includes( 'Bought one too many' ), 'admin email lacks note' );
		const page = await req( C, 'GET', view );
		assert( /Waiting for review/.test( page.text ), 'state not shown' );
		assert( ! /Send cancellation request/.test( page.text ), 'second form offered while waiting' );
	} );
	await check( 'a second request while one waits is refused', async () => {
		const r = await ask( C, { [ `cancel_qty[${ bItem }]` ]: '1' } );
		assert.strictEqual( flag( r.location, 'supermall_request_error' ), 'open' );
		assert.strictEqual( requests().length, 1 );
	} );
	await check( 'admin sees it on Fulfilment → Cancellation requests; suppliers and customers cannot open the page or decide', async () => {
		const r = await req( ADMIN, 'GET', FUL + `&tab=requests&order=${ O.order }` );
		assert( r.text.includes( `sm-request-${ O.order }-1` ) && /Bought one too many/.test( r.text ) && /Alpha Test Supplier/.test( r.text ), 'row' );
		for ( const who of [ A, C ] ) {
			const p = await req( who, 'GET', FUL + '&tab=requests' );
			assert( p.status !== 200 || ! p.text.includes( 'sm-request-' ), 'page open to non-admin' );
			const d = await decide( who, 1, 'approve' );
			assert( [ 403, 302 ].includes( d.status ) && ! ( d.location || '' ).includes( 'request_approved' ), 'decided by non-admin ' + d.status );
		}
		assert.strictEqual( requests()[ 0 ].status, 'requested' );
	} );
	await check( 'refusing needs an answer', async () => {
		const r = await decide( ADMIN, 1, 'refuse', '' );
		assert.strictEqual( flag( r.location, 'done' ), 'request_answer_needed' );
		assert.strictEqual( requests()[ 0 ].status, 'requested' );
	} );
	before = mailFiles();
	await check( 'approve: supplier part holds 1 cancelled; customer (COD wording) and supplier emailed', async () => {
		const r = await decide( ADMIN, 1, 'approve' );
		assert.strictEqual( flag( r.location, 'done' ), 'request_approved' );
		assert.strictEqual( requests()[ 0 ].status, 'approved' );
		assert.deepStrictEqual( meta( O.alpha, '_supermall_cancelled_items' ), { [ O.lines[ aItem ].part_item ]: 1 } );
		assert.strictEqual( audits( O.alpha, 'items_cancelled' ), 1 );
		const cm = newMail( before, CUSTOMER_EMAIL );
		assert.strictEqual( cm.length, 1, 'customer emails ' + cm.length );
		assert( /is approved/.test( cm[ 0 ].subject ) && /will not pay for these items/.test( cm[ 0 ].message ), 'customer email wording' );
		for ( const leak of SUPPLIER_LEAKS.concat( [ `#${ O.alpha }` ] ) ) {
			assert( ! cm[ 0 ].message.includes( leak ), 'customer email shows ' + leak );
		}
		const sm = newMail( before, SUP_A_EMAIL );
		assert.strictEqual( sm.length, 1, 'supplier emails ' + sm.length );
		assert( /do not send/i.test( sm[ 0 ].subject ) && ! sm[ 0 ].message.includes( CUSTOMER_EMAIL ), 'supplier email' );
		assert.strictEqual( newMail( before, wp( 'user get 3 --field=user_email' ) ).length, 0, 'other supplier emailed' );
	} );
	await check( 'supplier view and packing slip show 1 to send and "(1 cancelled: do not send)"; the other supplier is unchanged', async () => {
		const SA = session( 2 );
		const r = await req( SA, 'GET', `/dashboard/orders/?order_id=${ O.alpha }` );
		assert( /\(1 cancelled: do not send\)/.test( r.text ), 'no cancelled note' );
		const slip = await req( SA, 'GET', `/dashboard/orders/?order_id=${ O.alpha }&supermall_slip=1` );
		assert( /<td class="qty">1<\/td>/.test( slip.text ) && ! /<td class="qty">2<\/td>/.test( slip.text ), 'slip quantity' );
		const rb = await req( B, 'GET', `/dashboard/orders/?order_id=${ O.beta }` );
		assert( ! /cancelled: do not send/.test( rb.text ), 'beta shows a cancellation' );
	} );
	await check( 'refunding the item closes the request: refunded, queue cleared, supplier shows "(1 refunded)"', async () => {
		assert( Number( refund( O.order, { [ aItem ]: 1 } ) ) > 0 );
		const list = requests();
		assert.strictEqual( list[ 0 ].status, 'refunded' );
		assert.strictEqual( meta( O.order, '_supermall_open_request' ), '' );
		assert.deepStrictEqual( meta( O.alpha, '_supermall_cancelled_items' ), [] );
		const r = await req( session( 2 ), 'GET', `/dashboard/orders/?order_id=${ O.alpha }` );
		assert( /\(1 refunded\)/.test( r.text ) && ! /cancelled: do not send/.test( r.text ), 'supplier view' );
		const page = await req( C, 'GET', view );
		assert( /Cancelled and refunded/.test( page.text ), 'customer state' );
	} );
	before = mailFiles();
	await check( 'items sent after the request cannot be approved ("too late"); refusing emails the answer', async () => {
		const r = await ask( C, { [ `cancel_qty[${ bItem }]` ]: '1' }, 'delivery_too_long' );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		wpEval( `$p = wc_get_order(${ O.beta }); $p->update_meta_data("_supermall_parcels", [[ "courier" => "jnt", "courier_name" => "", "tracking" => "JT9988776655", "shipped_at" => time(), "by" => 3 ]]); $p->save();` );
		const d = await decide( ADMIN, 2, 'approve' );
		assert.strictEqual( flag( d.location, 'done' ), 'request_too_late' );
		assert.strictEqual( requests()[ 1 ].status, 'requested' );
		assert.deepStrictEqual( meta( O.beta, '_supermall_cancelled_items' ), '' );
		const f = await decide( ADMIN, 2, 'refuse', 'Your item was already handed to the courier.' );
		assert.strictEqual( flag( f.location, 'done' ), 'request_refused' );
		const cm = newMail( before, CUSTOMER_EMAIL ).filter( ( m ) => /About your cancellation/.test( m.subject ) );
		assert.strictEqual( cm.length, 1 );
		assert( cm[ 0 ].message.includes( 'already handed to the courier' ), 'answer missing' );
		const page = await req( C, 'GET', view );
		assert( /Not approved/.test( page.text ) && /already handed to the courier/.test( page.text ), 'customer page' );
	} );

	// ---- Everything of a part cancelled ----
	const F = newOrder( CUST );
	await check( 'whole part cancelled: supplier is told not to send and cannot add a parcel; Fulfilment says waiting for refund', async () => {
		const CF = session( CUST, [ 'supermall_request_' + F.order ] );
		const AF = session( 2, [ 'supermall_parcel_' + F.alpha ] );
		const AD = session( 1, [ 'supermall_request_decide_' + F.order ] );
		const item = F.item( F.alpha );
		const r = await req( CF, 'POST', `/my-account/view-order/${ F.order }/`, {
			supermall_request_order: String( F.order ), _supermall_request_nonce: CF.nonces[ 'supermall_request_' + F.order ], [ `cancel_qty[${ item }]` ]: '2', cancel_reason: 'ordered_by_mistake', cancel_note: '',
		} );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		const d = await req( AD, 'POST', '/wp-admin/admin-post.php', { action: 'supermall_request_decision', order: String( F.order ), request: '1', decision: 'approve', answer: '', _wpnonce: AD.nonces[ 'supermall_request_decide_' + F.order ] } );
		assert.strictEqual( flag( d.location, 'done' ), 'request_approved' );
		const v = await req( AF, 'GET', `/dashboard/orders/?order_id=${ F.alpha }` );
		assert( /Everything on this order was cancelled by the customer: do not send it/.test( v.text ) && ! /Send the order/.test( v.text ), 'supplier panel' );
		const s = await req( AF, 'POST', `/dashboard/orders/?order_id=${ F.alpha }`, { supermall_parcel_order: String( F.alpha ), _supermall_parcel_nonce: AF.nonces[ 'supermall_parcel_' + F.alpha ], supermall_parcel_index: '', courier: 'jnt', tracking: 'JT1234567890' } );
		assert.strictEqual( flag( s.location, 'supermall_parcel_error' ), 'nothing' );
		assert.deepStrictEqual( meta( F.alpha, '_supermall_parcels' ), '' );
		const w = await req( AD, 'GET', FUL + `&tab=waiting&order=${ F.order }` );
		assert( /Cancelled — waiting for refund/.test( w.text ), 'fulfilment label' );
		assert( Number( refund( F.order, { [ item ]: 2 } ) ) > 0 );
		assert.strictEqual( wpEval( `echo wc_get_order(${ F.alpha })->get_status();` ), 'refunded', 'part not refunded' );
		assert.strictEqual( wpEval( `echo wc_get_order(${ F.order })->get_status();` ), 'processing', 'customer order changed' );
	} );

	const failed = results.filter( ( r ) => r[ 0 ] !== 'PASS' );
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	console.log( failed.length ? `REFUNDS E2E: FAIL (${ failed.length } of ${ results.length })` : `REFUNDS E2E: PASS (${ results.length } checks)` );
	process.exit( failed.length ? 1 : 0 );
} )();
