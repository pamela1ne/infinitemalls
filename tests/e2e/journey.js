/**
 * Phase 7 step 6: one order through its whole life, against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 *
 * A two-supplier cash-on-delivery order: alpha ships in two parcels, beta later; both deliver; the customer returns
 * one of alpha's items (approved, received by alpha, refunded). A second order is cancelled before shipping and
 * refunded. Time then passes: the return window ends inside a closed week, the weekly statements are built with
 * amounts exact to the centavo, approved and paid (suppliers emailed); a refund after payment becomes a deduction on
 * the next week's statement. Every email of the journey is checked: customers never see a supplier; suppliers never
 * see the customer's email, payment method or retail prices, nor the other supplier, and get the delivery contact
 * only in their order emails (new and completed order).
 *
 * Each run uses its own past weeks (a run counter in a local option), far behind the settlements suite's weeks.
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
const json = ( php ) => JSON.parse( lastLine( wpEval( php ) ) );
const results = [];
let stop = false;
async function check( name, fn ) {
	if ( stop ) {
		results.push( [ 'SKIP', name, 'an earlier step failed' ] );
		return;
	}
	try {
		await fn();
		results.push( [ 'PASS', name ] );
	} catch ( e ) {
		results.push( [ 'FAIL', name, e.message.split( '\n' )[ 0 ] ] );
		stop = true; // Each step builds on the one before.
	}
}
const session = ( uid, actions = [] ) => JSON.parse( lastLine( wp( `eval-file /seed/iso-session.php ${ uid } ${ actions.join( ' ' ) }` ) ) );
async function req( who, method, p, form ) {
	let r;
	for ( let i = 0; ; i++ ) {
		try {
			r = await fetch( BASE + p, { method, headers: { Cookie: who.cookie, Connection: 'close' }, body: form ? new URLSearchParams( form ) : undefined, redirect: 'manual', signal: AbortSignal.timeout( 60000 ) } );
			break;
		} catch ( e ) {
			if ( i >= 2 ) {
				throw new Error( `${ method } ${ p }: ${ e.cause ? e.cause.code || e.cause.message : e.message }` );
			}
		}
	}
	return { status: r.status, text: await r.text(), location: r.headers.get( 'location' ) || '' };
}
const sh = ( cmd ) => execSync( cmd, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const mailFiles = () => sh( "docker exec supermall-wordpress-1 sh -c 'ls wp-content/uploads/mail-capture 2>/dev/null | sort'" ).split( '\n' ).filter( Boolean );
const readMail = ( f ) => JSON.parse( sh( `docker exec supermall-wordpress-1 cat wp-content/uploads/mail-capture/${ f }` ) );
const mailsSince = ( before ) => mailFiles().filter( ( f ) => ! before.includes( f ) ).map( readMail );
const to = ( mails, addr ) => mails.filter( ( m ) => [].concat( m.to ).join( ',' ) === addr );
const flag = ( loc, key ) => new URL( loc, BASE ).searchParams.get( key );
const S = '\\Supermall\\Settlements\\';
const { chromium, devices } = require( 'playwright' );
const SHOTS = process.env.SM_SHOTS || '';
let browser;
// Sideways scroll (px) of a page on a phone, with every <details> opened; screenshot when SM_SHOTS is set.
async function phoneOverflow( who, url, name ) {
	browser = browser || await chromium.launch();
	const ctx = await browser.newContext( { ...devices[ 'iPhone 13' ] } );
	if ( who.cookie ) {
		await ctx.addCookies( who.cookie.split( '; ' ).map( ( c ) => {
			const [ n, v ] = c.split( /=(.*)/s );
			return { name: n, value: v, url: BASE };
		} ) );
	}
	const page = await ctx.newPage();
	await page.goto( BASE + url );
	await page.evaluate( () => document.querySelectorAll( 'details' ).forEach( ( d ) => {
		d.open = true;
	} ) );
	if ( SHOTS ) {
		await page.screenshot( { path: require( 'path' ).join( SHOTS, name + '.png' ), fullPage: true } );
	}
	const wide = await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
	await ctx.close();
	return wide;
}
const POST = '/wp-admin/admin-post.php';
const peso = ( c ) => ( c < 0 ? '−' : '' ) + '₱' + ( Math.abs( c ) / 100 ).toLocaleString( 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
const CUSTOMER_EMAIL = 'ship-tester@example.test';
// Suppliers never get the customer's email or payment method; the delivery contact only in the supplier order emails
// (new and completed order: the same name, mobile and address their order page shows, ISO-3).
const CUSTOMER_PRIVATE = [ CUSTOMER_EMAIL, 'Cash on delivery' ];
const DELIVERY_CONTACT = [ '09171234567', 'Sampaguita' ];
const SUPPLIER_NAMES = [ 'Alpha Test Supplier', 'Beta Test Supplier', 'test-supplier', 'Sold by' ];

function newOrder( customer, betaProduct = 167 ) {
	const O = JSON.parse( lastLine( wp( `eval-file /seed/phase7-order.php 165 ${ betaProduct }` ) ) );
	assert( O.order && O.alpha && O.beta, 'test order not split' );
	wpEval( `$o = wc_get_order(${ O.order }); $o->set_customer_id(${ customer }); $o->save();` );
	// The beta test product has no supplier cost; record one on its line as checkout would.
	wpEval( `foreach (wc_get_order(${ O.beta })->get_items() as $it) { if ("" === (string) $it->get_meta("_supermall_unit_cost")) { $it->update_meta_data("_supermall_unit_cost", "450.00"); $it->save(); } }` );
	O.map = json( `$out = []; foreach ([${ O.alpha },${ O.beta }] as $p) { foreach (wc_get_order($p)->get_items() as $id => $it) { $out[] = [ "part" => $p, "part_item" => $id, "item" => (int) $it->get_meta("_dokan_parent_order_item_id"), "qty" => $it->get_quantity(), "unit" => (string) $it->get_meta("_supermall_unit_cost"), "retail" => round( $it->get_total() / $it->get_quantity(), 2 ) ]; } } echo wp_json_encode($out);` );
	O.line = ( part ) => O.map.find( ( l ) => l.part === part );
	return O;
}
const status = ( id ) => lastLine( wpEval( `echo wc_get_order(${ id })->get_status();` ) );
const refund = ( order, item, qty ) => lastLine( wpEval( `wp_set_current_user(1); $o = wc_get_order(${ order }); $it = $o->get_item(${ item }); $t = round($it->get_total() / $it->get_quantity() * ${ qty }, 2); $r = wc_create_refund([ "order_id" => ${ order }, "amount" => $t, "line_items" => [ ${ item } => [ "qty" => ${ qty }, "refund_total" => $t, "refund_tax" => [] ] ], "reason" => "e2e journey", "refund_payment" => false, "restock_items" => false ]); echo is_wp_error($r) ? "ERR " . $r->get_error_message() : $r->get_id();` ) );
const refunded = ( id ) => Math.round( Number( lastLine( wpEval( `echo wc_get_order(${ id })->get_total_refunded();` ) ) ) * 100 );
const requests = ( order ) => json( `echo wp_json_encode( wc_get_order(${ order })->get_meta("_supermall_requests") ?: [] );` );
const build = ( now ) => json( `echo wp_json_encode(${ S }Settlements::build(${ now }));` );
const stmt = ( supplier, week ) => json( `global $wpdb; $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}supermall_statements WHERE supplier_id = %d AND week_start = %s", ${ supplier }, "${ week }"), ARRAY_A); echo wp_json_encode($r ? array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $r) : null);` );
const lines = ( id ) => json( `echo wp_json_encode(${ S }StatementStore::lines(${ id }));` );

( async () => {
	const CUST = Number( wp( 'user get e2e-customer --field=ID' ) );
	const SUP_A_EMAIL = wp( 'user get 2 --field=user_email' );
	const SUP_B_EMAIL = wp( 'user get 3 --field=user_email' );
	const START = mailFiles();
	const OLD_RATE = Number( lastLine( wpEval( `echo ${ S }StatementStore::rate();` ) ) );

	const J = newOrder( CUST );
	const K = newOrder( CUST );
	const a = J.line( J.alpha );
	const b = J.line( J.beta );
	const ids = [ J.order, J.alpha, J.beta, K.order, K.alpha, K.beta ];
	const N = [ 'supermall_parcel_', 'supermall_complete_order_', 'supermall_return_received_', 'supermall_request_decide_', 'supermall_request_' ].flatMap( ( x ) => ids.map( ( i ) => x + i ) );
	const A = session( 2, N );
	const B = session( 3, N );
	const C = session( CUST, N );
	const ADM = session( 1, N );
	const custPage = async ( order ) => {
		const r = await req( C, 'GET', `/my-account/view-order/${ order }/` );
		assert.strictEqual( r.status, 200, 'customer order page ' + r.status );
		for ( const leak of SUPPLIER_NAMES.concat( [ `#${ J.alpha }`, `#${ J.beta }`, `#${ K.alpha }`, `#${ K.beta }` ] ) ) {
			assert( ! r.text.includes( leak ), 'customer page shows ' + leak );
		}
		return r.text;
	};
	const ship = ( who, part, fields ) => req( who, 'POST', `/dashboard/orders/?order_id=${ part }`, { supermall_parcel_order: String( part ), _supermall_parcel_nonce: who.nonces[ 'supermall_parcel_' + part ], supermall_parcel_index: '', ...fields } );
	const deliver = ( who, part ) => req( who, 'POST', `/dashboard/orders/?order_id=${ part }`, { supermall_complete_order: String( part ), _supermall_nonce: who.nonces[ 'supermall_complete_order_' + part ] } );
	const ask = ( order, type, qty, reason, note ) => req( C, 'POST', `/my-account/view-order/${ order }/`, { supermall_request_order: String( order ), _supermall_request_nonce: C.nonces[ 'supermall_request_' + order ], supermall_request_type: type, ...qty, cancel_reason: reason, cancel_note: note } );
	const decide = ( order, back ) => req( ADM, 'POST', POST, { action: 'supermall_request_decision', order: String( order ), request: '1', decision: 'approve', answer: '', ...( back ? { back: '1' } : {} ), _wpnonce: ADM.nonces[ 'supermall_request_decide_' + order ] } );

	// ---------------------------------------------------------------- shipping and delivery
	await check( 'order placed (COD): customer sees "Being prepared"; each supplier sees only their own part', async () => {
		assert( /Being prepared/.test( await custPage( J.order ) ), 'progress' );
		const pa = await req( A, 'GET', `/dashboard/orders/?order_id=${ J.alpha }` );
		assert( pa.status === 200 && /supermall-shipping/.test( pa.text ), 'alpha view' );
		const cross = await req( A, 'GET', `/dashboard/orders/?order_id=${ J.beta }` );
		assert( ! /supermall-shipping/.test( cross.text ), 'alpha sees beta\'s part' );
	} );
	let mark = mailFiles();
	await check( 'alpha ships in two parcels: "Partly shipped", then alpha\'s part Shipped; one customer email per parcel', async () => {
		let r = await ship( A, J.alpha, { courier: 'jnt', tracking: 'JRNY0000001' } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'parcel' );
		assert( /Partly shipped/.test( await custPage( J.order ) ), 'partly shipped' );
		r = await ship( A, J.alpha, { courier: 'lbc', tracking: 'JRNY0000002', last_parcel: '1' } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'shipped' );
		assert.strictEqual( status( J.alpha ), 'shipped' );
		assert.strictEqual( status( J.beta ), 'processing' );
		assert.notStrictEqual( status( J.order ), 'shipped', 'customer order shipped before beta sent anything' );
		const mails = to( mailsSince( mark ), CUSTOMER_EMAIL ).filter( ( m ) => /is on its way/.test( m.subject ) );
		assert.strictEqual( mails.length, 2, mails.length + ' parcel emails' );
		assert( mails[ 0 ].message.includes( 'JRNY0000001' ) && mails[ 1 ].message.includes( 'JRNY0000002' ), 'tracking numbers' );
	} );
	await check( 'beta ships: customer order "Shipped" with three parcels listed', async () => {
		const r = await ship( B, J.beta, { courier: 'ninjavan', tracking: 'JRNY0000003', last_parcel: '1' } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'shipped' );
		assert.strictEqual( status( J.order ), 'shipped' );
		const page = await custPage( J.order );
		for ( const t of [ 'JRNY0000001', 'JRNY0000002', 'JRNY0000003' ] ) {
			assert( page.includes( t ), 'parcel ' + t );
		}
	} );
	mark = mailFiles();
	await check( 'both suppliers mark delivered: customer order completed, "Delivered", one completed email', async () => {
		assert.strictEqual( flag( ( await deliver( A, J.alpha ) ).location, 'supermall_done' ), '1' );
		assert.notStrictEqual( status( J.order ), 'completed', 'completed with beta still on the way' );
		assert.strictEqual( flag( ( await deliver( B, J.beta ) ).location, 'supermall_done' ), '1' );
		assert.strictEqual( status( J.order ), 'completed' );
		assert( /Delivered/.test( await custPage( J.order ) ), 'delivered' );
		assert.strictEqual( to( mailsSince( mark ), CUSTOMER_EMAIL ).filter( ( m ) => /deliver/i.test( m.subject ) ).length, 1, 'completed email' );
	} );

	await check( 'phone: customer request forms (cancel on an unsent order, return on a delivered one): no sideways scrolling', async () => {
		for ( const [ order, form, name ] of [ [ K.order, /Cancel items/, 'journey-cancel-form' ], [ J.order, /Return items with a problem/, 'journey-return-form' ] ] ) {
			assert( form.test( await custPage( order ) ), 'form missing on ' + order );
			const wide = await phoneOverflow( C, `/my-account/view-order/${ order }/`, name );
			assert( wide <= 1, `${ name } scrolls sideways by ${ wide }px` );
		}
	} );

	// ---------------------------------------------------------------- return and refund
	mark = mailFiles();
	await check( 'return of 1 of alpha\'s 2: approved (comes back), alpha emailed, alpha marks received, refund to the centavo', async () => {
		let r = await ask( J.order, 'return', { [ `cancel_qty[${ a.item }]` ]: '1' }, 'damaged', 'Journey: torn bag' );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		r = await decide( J.order, true );
		assert.strictEqual( flag( r.location, 'done' ), 'request_approved' );
		assert.strictEqual( to( mailsSince( mark ), SUP_A_EMAIL ).filter( ( m ) => /coming back/.test( m.subject ) ).length, 1, 'alpha email' );
		assert.strictEqual( to( mailsSince( mark ), SUP_B_EMAIL ).length, 0, 'beta emailed about alpha\'s return' );
		r = await req( A, 'POST', `/dashboard/orders/?order_id=${ J.alpha }`, { supermall_return_part: String( J.alpha ), supermall_return_received: '1', _supermall_return_nonce: A.nonces[ 'supermall_return_received_' + J.alpha ] } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'return_received' );
		assert( Number( refund( J.order, a.item, 1 ) ) > 0, 'refund' );
		const unit = Math.round( a.retail * 100 );
		assert.strictEqual( refunded( J.order ), unit, 'customer refund' );
		assert.strictEqual( refunded( J.alpha ), unit, 'copied to alpha\'s part' );
		assert.strictEqual( refunded( J.beta ), 0, 'beta\'s part touched' );
		assert.strictEqual( requests( J.order )[ 0 ].status, 'refunded' );
		assert( /Returned and refunded/.test( await custPage( J.order ) ), 'customer state' );
	} );
	mark = mailFiles();
	await check( 'second order cancelled before shipping: both suppliers told not to send; refunds close it', async () => {
		const ka = K.line( K.alpha );
		const kb = K.line( K.beta );
		let r = await ask( K.order, 'cancel', { [ `cancel_qty[${ ka.item }]` ]: String( ka.qty ), [ `cancel_qty[${ kb.item }]` ]: String( kb.qty ) }, 'changed_mind', '' );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		r = await decide( K.order, false );
		assert.strictEqual( flag( r.location, 'done' ), 'request_approved' );
		const mails = mailsSince( mark );
		assert.strictEqual( to( mails, SUP_A_EMAIL ).filter( ( m ) => /do not send/.test( m.subject ) ).length, 1, 'alpha told' );
		assert.strictEqual( to( mails, SUP_B_EMAIL ).filter( ( m ) => /do not send/.test( m.subject ) ).length, 1, 'beta told' );
		r = await ship( A, K.alpha, { courier: 'jnt', tracking: 'JRNYCANCEL1', last_parcel: '1' } );
		assert.notStrictEqual( flag( r.location, 'supermall_done' ), 'shipped', 'parcel accepted for a cancelled part' );
		assert( Number( refund( K.order, ka.item, ka.qty ) ) > 0 && Number( refund( K.order, kb.item, kb.qty ) ) > 0, 'refunds' );
		assert.strictEqual( requests( K.order )[ 0 ].status, 'refunded' );
		const total = Math.round( Number( lastLine( wpEval( `echo wc_get_order(${ K.order })->get_total();` ) ) ) * 100 );
		assert.strictEqual( refunded( K.order ), total, 'whole order refunded' );
	} );

	// ---------------------------------------------------------------- settlement
	const RUN = Number( wpEval( '$n = (int) get_option("supermall_e2e_journey_run", 0) + 1; update_option("supermall_e2e_journey_run", $n, false); echo $n;' ) );
	const back = 300 + 3 * RUN;
	const NOW1 = Number( wpEval( `echo ${ S }SettlementRules::week_start(time(), wp_timezone())->modify("-${ back * 7 } days")->modify("+2 days")->setTime(10, 0)->getTimestamp();` ) );
	const NOW2 = NOW1 + 7 * 86400;
	const closed = ( now ) => json( `echo wp_json_encode(${ S }SettlementRules::last_closed_week(${ now }, wp_timezone()));` );
	const W1 = closed( NOW1 );
	const W2 = closed( NOW2 );
	// Time passes: both parts were delivered 8 days before the end of week 1, so the return window ended inside it.
	wpEval( `foreach ([${ J.alpha },${ J.beta }] as $p) { $o = wc_get_order($p); $o->set_date_completed(${ W1.end - 8 * 86400 }); $o->save(); }` );
	wpEval( `${ S }Settlements::set_rate(100);` ); // 1% withholding for this journey; put back at the end.
	let sA;
	let sB;
	const expectA = Math.round( Number( a.unit ) * 100 ) * ( a.qty - 1 ); // One of alpha's items came back.
	const expectB = Math.round( Number( b.unit ) * 100 ) * b.qty;
	await check( `statements built for week ${ W1.week }: alpha ${ peso( expectA ) }, beta ${ peso( expectB ) }, 1% withheld, exact to the centavo; the cancelled order adds nothing`, async () => {
		assert( build( NOW1 ), 'build busy' );
		sA = stmt( 2, W1.week );
		sB = stmt( 3, W1.week );
		assert( sA && sB, 'statements missing' );
		const la = lines( sA.id );
		const lb = lines( sB.id );
		assert.deepStrictEqual( la.map( ( l ) => [ l.kind, l.order_id, l.qty, l.unit_cents, l.amount_cents ] ), [ [ 'sale', J.alpha, a.qty - 1, Math.round( Number( a.unit ) * 100 ), expectA ] ], 'alpha lines' );
		assert.deepStrictEqual( lb.map( ( l ) => [ l.kind, l.order_id, l.qty, l.unit_cents, l.amount_cents ] ), [ [ 'sale', J.beta, b.qty, Math.round( Number( b.unit ) * 100 ), expectB ] ], 'beta lines' );
		const wA = Math.floor( ( expectA + 50 ) / 100 );
		const wB = Math.floor( ( expectB + 50 ) / 100 );
		assert.deepStrictEqual( [ sA.total_cents, sA.withholding_cents, sA.net_cents ], [ expectA, wA, expectA - wA ], 'alpha totals' );
		assert.deepStrictEqual( [ sB.total_cents, sB.withholding_cents, sB.net_cents ], [ expectB, wB, expectB - wB ], 'beta totals' );
		assert( ! la.concat( lb ).some( ( l ) => [ K.alpha, K.beta, K.order ].includes( l.order_id ) ), 'cancelled order on a statement' );
	} );
	mark = mailFiles();
	await check( 'admin approves and pays both (exact net only); each supplier gets one "paid" email with their own amount', async () => {
		const P = session( 1, [ sA.id, sB.id ].flatMap( ( id ) => [ `supermall_settlement_approve_${ id }`, `supermall_settlement_pay_${ id }` ] ) );
		const today = lastLine( wpEval( 'echo wp_date("Y-m-d");' ) );
		for ( const [ s, method ] of [ [ sA, 'gcash' ], [ sB, 'bank' ] ] ) {
			let r = await req( P, 'POST', POST, { action: 'supermall_settlement', do: 'approve', statement: String( s.id ), _wpnonce: P.nonces[ `supermall_settlement_approve_${ s.id }` ] } );
			assert.strictEqual( flag( r.location, 'msg' ), 'approved', 'approve ' + r.location );
			const pay = { action: 'supermall_settlement', do: 'pay', statement: String( s.id ), paid_on: today, method, reference: `JRNY-${ RUN }-${ s.id }`, _wpnonce: P.nonces[ `supermall_settlement_pay_${ s.id }` ] };
			r = await req( P, 'POST', POST, { ...pay, amount: ( ( s.net_cents - 1 ) / 100 ).toFixed( 2 ) } );
			assert.notStrictEqual( flag( r.location, 'msg' ), 'paid', 'one centavo short accepted' );
			r = await req( P, 'POST', POST, { ...pay, amount: ( s.net_cents / 100 ).toFixed( 2 ) } );
			assert.strictEqual( flag( r.location, 'msg' ), 'paid', 'pay ' + r.location );
		}
		for ( const [ s, addr ] of [ [ sA, SUP_A_EMAIL ], [ sB, SUP_B_EMAIL ] ] ) {
			const now = stmt( s.supplier_id, W1.week );
			assert.deepStrictEqual( [ now.status, now.paid_cents ], [ 'paid', s.net_cents ] );
			const m = to( mailsSince( mark ), addr ).filter( ( x ) => /is paid/.test( x.subject ) );
			assert.strictEqual( m.length, 1, 'paid emails to ' + s.supplier_id );
			assert( ( m[ 0 ].subject + m[ 0 ].message ).includes( peso( s.net_cents ) ), 'amount in email' );
		}
	} );
	await check( 'supplier Earnings: own paid statement with the exact amounts; the other supplier\'s reads as not found', async () => {
		const own = await req( A, 'GET', `/dashboard/earnings/?statement=${ sA.id }` );
		assert( own.text.includes( peso( sA.total_cents ) ) && own.text.includes( peso( sA.net_cents ) ) && /Paid/.test( own.text ), 'own statement' );
		const other = await req( A, 'GET', `/dashboard/earnings/?statement=${ sB.id }` );
		assert( other.text.includes( 'Statement not found.' ), 'other supplier\'s statement' );
	} );
	await check( 'phone: supplier Returns panel, statement list and statement: no sideways scrolling', async () => {
		for ( const [ url, name ] of [ [ `/dashboard/orders/?order_id=${ J.alpha }`, 'journey-supplier-returns' ], [ '/dashboard/earnings/', 'journey-statements' ], [ `/dashboard/earnings/?statement=${ sA.id }`, 'journey-statement' ] ] ) {
			const wide = await phoneOverflow( A, url, name );
			assert( wide <= 1, `${ name } scrolls sideways by ${ wide }px` );
		}
	} );
	await check( 'refund after payout (beta\'s item): −' + peso( expectB ) + ' on beta\'s next statement; the paid one is unchanged; alpha untouched', async () => {
		assert( Number( refund( J.order, b.item, 1 ) ) > 0, 'refund' );
		assert( build( NOW2 ), 'build busy' );
		const paid = stmt( 3, W1.week );
		assert.deepStrictEqual( [ paid.status, paid.total_cents, paid.net_cents ], [ 'paid', sB.total_cents, sB.net_cents ], 'paid statement changed' );
		const next = stmt( 3, W2.week );
		assert( next, 'no next statement for beta' );
		const ded = lines( next.id ).filter( ( l ) => l.order_id === J.beta );
		assert.deepStrictEqual( ded.map( ( l ) => [ l.kind, l.qty, l.amount_cents ] ), [ [ 'deduction', 1, -expectB ] ], 'deduction' );
		assert.strictEqual( next.total_cents, -expectB, 'next statement total' );
		const nextA = stmt( 2, W2.week );
		assert( ! nextA || ! lines( nextA.id ).some( ( l ) => l.order_id === J.alpha ), 'alpha charged for beta\'s refund' );
	} );

	// ---------------------------------------------------------------- every email of the journey
	await check( 'emails: customers never see a supplier; suppliers never see the customer\'s email, payment or retail prices, nor each other', async () => {
		const mails = mailsSince( START );
		// Retail prices (what the customer paid) are never shown to suppliers: line totals and order totals.
		const retail = [ ...new Set( [ J, K ].flatMap( ( o ) => o.map.map( ( l ) => peso( Math.round( l.retail * 100 ) * l.qty ) ).concat( [ peso( Math.round( Number( lastLine( wpEval( `echo wc_get_order(${ o.order })->get_total();` ) ) ) * 100 ) ) ] ) ) ) ];
		const cust = to( mails, CUSTOMER_EMAIL );
		assert( cust.length >= 8, 'customer emails: ' + cust.length );
		for ( const m of cust ) {
			for ( const leak of SUPPLIER_NAMES.concat( [ SUP_A_EMAIL, SUP_B_EMAIL ] ) ) {
				assert( ! ( m.subject + m.message ).includes( leak ), `customer email "${ m.subject }" shows ${ leak }` );
			}
		}
		for ( const [ addr, other ] of [ [ SUP_A_EMAIL, [ 'Beta Test Supplier', SUP_B_EMAIL ] ], [ SUP_B_EMAIL, [ 'Alpha Test Supplier', SUP_A_EMAIL ] ] ] ) {
			const sup = to( mails, addr );
			assert( sup.length >= 2, 'supplier emails to ' + addr + ': ' + sup.length );
			for ( const m of sup ) {
				const contact = /New customer order|order is now complete/.test( m.subject ) ? [] : DELIVERY_CONTACT;
				for ( const leak of CUSTOMER_PRIVATE.concat( contact, retail, other ) ) {
					assert( ! ( m.subject + m.message ).includes( leak ), `supplier email "${ m.subject }" shows ${ leak }` );
				}
			}
		}
	} );

	wpEval( `${ S }Settlements::set_rate(${ OLD_RATE });` );
	if ( browser ) {
		await browser.close();
	}
	const failed = results.filter( ( r ) => r[ 0 ] !== 'PASS' );
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	console.log( failed.length ? `JOURNEY E2E: FAIL (${ failed.length } of ${ results.length })` : `JOURNEY E2E: PASS (${ results.length } checks)` );
	process.exit( failed.length ? 1 : 0 );
} )();
