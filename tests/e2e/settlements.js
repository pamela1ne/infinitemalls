/**
 * Phase 7 step 5 end-to-end checks against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 * Weekly supplier statements: items delivered and past the 7-day return window go on the week's statement at cost ×
 * quantity; open requests, missing costs and the return window hold items back; building twice adds nothing; the
 * admin adjusts, approves and records the payout (amount must equal the net); a paid statement is locked; a refund
 * after payment becomes a deduction next week; a negative week carries; withholding; CSV; suppliers see and download
 * only their own statements; COD amount on the packing slip; the store's own products are left out (nothing to pay).
 *
 * Each run uses its own past weeks (a run counter in a local option), so earlier runs never get in the way.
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
async function send( who, method, p, body ) {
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
	const buf = Buffer.from( await r.arrayBuffer() );
	return { status: r.status, text: buf.toString( 'utf8' ), type: r.headers.get( 'content-type' ) || '', location: r.headers.get( 'location' ) || '' };
}
const req = ( who, method, p, form ) => send( who, method, p, form ? new URLSearchParams( form ) : undefined );
const sh = ( cmd ) => execSync( cmd, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const mailFiles = () => sh( "docker exec supermall-wordpress-1 sh -c 'ls wp-content/uploads/mail-capture 2>/dev/null | sort'" ).split( '\n' ).filter( Boolean );
const readMail = ( f ) => JSON.parse( sh( `docker exec supermall-wordpress-1 cat wp-content/uploads/mail-capture/${ f }` ) );
const newMail = ( before, to ) => mailFiles().filter( ( f ) => ! before.includes( f ) ).map( readMail ).filter( ( m ) => [].concat( m.to ).join( ',' ) === to );
const flag = ( loc, key ) => new URL( loc, BASE ).searchParams.get( key );
const S = '\\Supermall\\Settlements\\';
const PAGE = '/wp-admin/admin.php?page=supermall-settlements';
const POST = '/wp-admin/admin-post.php';

function newOrder( customer ) {
	const O = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php' ) ) );
	assert( O.order && O.alpha && O.beta, 'test order not split' );
	wpEval( `$o = wc_get_order(${ O.order }); $o->set_customer_id(${ customer }); $o->save();` );
	// The beta test product has no supplier cost; record one on its line as checkout would.
	wpEval( `foreach (wc_get_order(${ O.beta })->get_items() as $it) { if ("" === (string) $it->get_meta("_supermall_unit_cost")) { $it->update_meta_data("_supermall_unit_cost", "450.00"); $it->save(); } }` );
	// Customer-order line => supplier part line, and back.
	O.map = json( `$out = []; foreach ([${ O.alpha },${ O.beta }] as $p) { foreach (wc_get_order($p)->get_items() as $id => $it) { $out[] = [ "part" => $p, "part_item" => $id, "item" => (int) $it->get_meta("_dokan_parent_order_item_id"), "qty" => $it->get_quantity(), "unit" => (string) $it->get_meta("_supermall_unit_cost"), "name" => $it->get_name() ]; } } echo wp_json_encode($out);` );
	O.line = ( part ) => O.map.find( ( l ) => l.part === part );
	return O;
}
const deliverAt = ( part, ts ) => wpEval( `$p = wc_get_order(${ part }); $p->update_status("completed"); $p = wc_get_order(${ part }); $p->set_date_completed(${ ts }); $p->save();` );
const refund = ( order, item, qty ) => lastLine( wpEval( `wp_set_current_user(1); $o = wc_get_order(${ order }); $it = $o->get_item(${ item }); $t = round($it->get_total() / $it->get_quantity() * ${ qty }, 2); $r = wc_create_refund([ "order_id" => ${ order }, "amount" => $t, "line_items" => [ ${ item } => [ "qty" => ${ qty }, "refund_total" => $t, "refund_tax" => [] ] ], "reason" => "e2e", "refund_payment" => false, "restock_items" => false ]); echo is_wp_error($r) ? "ERR " . $r->get_error_message() : $r->get_id();` ) );
const build = ( now ) => json( `echo wp_json_encode(${ S }Settlements::build(${ now }));` );
const stmt = ( supplier, week ) => json( `global $wpdb; $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}supermall_statements WHERE supplier_id = %d AND week_start = %s", ${ supplier }, "${ week }"), ARRAY_A); echo wp_json_encode($r ? array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $r) : null);` );
const stmtById = ( id ) => json( `echo wp_json_encode(${ S }StatementStore::find(${ id }));` );
const lines = ( id ) => json( `echo wp_json_encode(${ S }StatementStore::lines(${ id }));` );
const cents = ( unit ) => Math.round( Number( unit ) * 100 );
const peso = ( c ) => ( c < 0 ? '−' : '' ) + '₱' + ( Math.abs( c ) / 100 ).toLocaleString( 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
const metaOf = ( id, key ) => json( `echo wp_json_encode((string) wc_get_order(${ id })->get_meta("${ key }"));` );
const audits = ( id, action ) => Number( wpEval( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}supermall_audit WHERE object_type = %s AND object_id = %d AND action = %s", "statement", ${ id }, "${ action }" ) );` ) );

( async () => {
	const CUST = Number( wp( 'user get e2e-customer --field=ID' ) );
	const ADMIN_EMAIL = wp( 'option get admin_email' );
	const SUP_A_EMAIL = wp( 'user get 2 --field=user_email' );
	const CUST_EMAIL = wp( `user get ${ CUST } --field=user_email` );

	// This run's weeks: three consecutive past weeks, never used by an earlier run.
	const RUN = Number( wpEval( '$n = (int) get_option("supermall_e2e_settle_run", 0) + 1; update_option("supermall_e2e_settle_run", $n, false); echo $n;' ) );
	const back = 10 + 3 * RUN;
	const NOW1 = Number( wpEval( `echo ${ S }SettlementRules::week_start(time(), wp_timezone())->modify("-${ back * 7 } days")->modify("+2 days")->setTime(10, 0)->getTimestamp();` ) );
	const NOW2 = NOW1 + 7 * 86400;
	const NOW3 = NOW1 + 14 * 86400;
	const closed = ( now ) => json( `echo wp_json_encode(${ S }SettlementRules::last_closed_week(${ now }, wp_timezone()));` );
	const W1 = closed( NOW1 );
	const W2 = closed( NOW2 );
	const W3 = closed( NOW3 );
	const DELIVERED = W1.end - 8 * 86400; // Return window ended inside week 1.
	const LATE = W1.end - 3 * 86400; // Return window ends in week 2.

	const O1 = newOrder( CUST );
	const O2 = newOrder( CUST );
	const O3 = newOrder( CUST );
	const O4 = newOrder( CUST );
	deliverAt( O1.alpha, DELIVERED );
	deliverAt( O1.beta, DELIVERED );
	deliverAt( O2.alpha, DELIVERED );
	deliverAt( O3.alpha, DELIVERED );
	deliverAt( O4.alpha, LATE );
	// O2: an open return request on the alpha item. O3: no cost recorded on the alpha item.
	wpEval( `$o = wc_get_order(${ O2.order }); \\Supermall\\Orders\\CancelRequests::save($o, [ [ "id" => 1, "type" => "return", "items" => [ ${ O2.line( O2.alpha ).item } => 1 ], "reason" => "damaged", "note" => "e2e", "status" => "requested", "created_at" => time(), "by" => ${ CUST }, "photos" => [] ] ]);` );
	wpEval( `$it = wc_get_order(${ O3.alpha })->get_item(${ O3.line( O3.alpha ).part_item }); $it->delete_meta_data("_supermall_unit_cost"); $it->save();` );

	const a1 = O1.line( O1.alpha );
	const b1 = O1.line( O1.beta );
	let r1;
	let sA1;
	let sB1;
	await check( 'build: delivered items past the 7-day window go on the week\'s statement at cost × quantity; held items are listed with their reason', async () => {
		r1 = build( NOW1 );
		assert.strictEqual( r1.week, W1.week );
		sA1 = stmt( 2, W1.week );
		sB1 = stmt( 3, W1.week );
		assert( sA1 && sB1, 'statements not created' );
		const la = lines( sA1.id );
		const sale = la.find( ( l ) => l.line_key === 'sale:' + a1.part_item );
		assert( sale, 'delivered alpha item missing' );
		assert.strictEqual( sale.qty, a1.qty );
		assert.strictEqual( sale.unit_cents, cents( a1.unit ) );
		assert.strictEqual( sale.amount_cents, a1.qty * cents( a1.unit ) );
		assert( lines( sB1.id ).some( ( l ) => l.line_key === 'sale:' + b1.part_item && l.amount_cents === b1.qty * cents( b1.unit ) ), 'delivered beta item missing' );
		for ( const [ o, why ] of [ [ O2, 'open request' ], [ O3, 'no cost' ], [ O4, 'return window' ] ] ) {
			assert( ! la.some( ( l ) => l.order_id === o.alpha ), `item with ${ why } was put on the statement` );
		}
		assert( r1.holds.some( ( h ) => h.order === O2.alpha && h.reason === 'request' ), 'open request not listed as a hold' );
		assert( r1.holds.some( ( h ) => h.order === O3.alpha && h.reason === 'cost' ), 'missing cost not listed as a hold' );
		assert( ! r1.holds.some( ( h ) => h.order === O4.alpha ), 'return window listed as a hold' );
		assert.strictEqual( sA1.net_cents, la.reduce( ( t, l ) => t + l.amount_cents, 0 ), 'net is not the sum of the lines' );
		assert.strictEqual( metaOf( O1.alpha, '_supermall_settled' ), '1' );
		assert.strictEqual( metaOf( O2.alpha, '_supermall_settled' ), '' );
		assert.strictEqual( sA1.status, 'open' );
	} );

	await check( 'build again: nothing is added twice; a line can never go on a second statement (database rule)', async () => {
		const before = lines( sA1.id ).length;
		build( NOW1 );
		assert.strictEqual( lines( sA1.id ).length, before );
		const again = wpEval( `echo ${ S }StatementStore::add_line(${ S }StatementStore::find(${ sB1.id }), [ "kind" => "sale", "line_key" => "sale:${ a1.part_item }", "order_id" => ${ O1.alpha }, "item_id" => ${ a1.part_item }, "qty" => 1, "unit_cents" => 1, "amount_cents" => 1 ]) ? "added" : "refused";` );
		assert.strictEqual( lastLine( again ), 'refused' );
		const twice = Number( wpEval( `global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}supermall_statement_lines WHERE line_key = \\"sale:${ a1.part_item }\\"");` ) );
		assert.strictEqual( twice, 1 );
	} );

	const ADM = session( 1, [ `supermall_settlement_adjust_${ sA1.id }`, `supermall_settlement_approve_${ sA1.id }`, `supermall_settlement_pay_${ sA1.id }`, `supermall_settlement_reopen_${ sA1.id }`, `supermall_settlement_approve_${ sB1.id }`, `supermall_settlement_pay_${ sB1.id }`, 'supermall_settlement_rate_0', 'supermall_settlement_build_0', `supermall_settlement_csv_week_${ W1.week }`, `supermall_settlement_csv_statement_${ sA1.id }` ] );
	const SUPA = session( 2, [ `supermall_settlement_adjust_${ sA1.id }`, `supermall_statement_csv_${ sA1.id }`, `supermall_statement_csv_${ sB1.id }`, `supermall_settlement_csv_week_${ W1.week }` ] );
	const SUPB = session( 3, [ `supermall_statement_csv_${ sA1.id }` ] );
	const act = ( who, task, id, extra = {}, nonce ) => req( who, 'POST', POST, { action: 'supermall_settlement', do: task, statement: String( id ), _wpnonce: nonce ?? who.nonces[ `supermall_settlement_${ task }_${ id }` ] ?? 'x', ...extra } );

	await check( 'admin page: admins only; overview lists the held items; the statement shows its lines', async () => {
		const page = await req( ADM, 'GET', PAGE );
		assert.strictEqual( page.status, 200 );
		assert( page.text.includes( 'Supplier settlements' ) );
		assert( page.text.includes( 'Cancellation or return request open' ) && page.text.includes( 'No cost recorded at checkout' ), 'holds not listed' );
		const one = await req( ADM, 'GET', `${ PAGE }&statement=${ sA1.id }` );
		assert( one.text.includes( a1.name ) && one.text.includes( peso( sA1.net_cents ) ), 'statement lines or net missing' );
		for ( const who of [ SUPA, GUEST ] ) {
			const r = await req( who, 'GET', `${ PAGE }&statement=${ sA1.id }` );
			assert( ! r.text.includes( 'Supplier settlements' ), 'page shown to a non-admin' );
		}
		const forged = await act( SUPA, 'adjust', sA1.id, { amount: '999', reason: 'supplier' } );
		assert.strictEqual( forged.status, 403, 'supplier could post an adjustment' );
		const bad = await act( ADM, 'adjust', sA1.id, { amount: '999', reason: 'x' }, 'wrong' );
		assert.notStrictEqual( bad.status, 302, 'bad nonce accepted' );
		assert.strictEqual( stmtById( sA1.id ).net_cents, sA1.net_cents );
	} );

	await check( 'adjustments: amount and reason required; added to the open statement and logged', async () => {
		let r = await act( ADM, 'adjust', sA1.id, { amount: 'abc', reason: '' } );
		assert.deepStrictEqual( flag( r.location, 'msg' ).split( ',' ).sort(), [ 'amount', 'reason' ] );
		r = await act( ADM, 'adjust', sA1.id, { amount: '-50.00', reason: 'Courier claim e2e' } );
		assert.strictEqual( flag( r.location, 'msg' ), 'adjusted' );
		r = await act( ADM, 'adjust', sA1.id, { amount: '10', reason: '=HYPERLINK("http://evil.test")' } );
		assert.strictEqual( flag( r.location, 'msg' ), 'adjusted' );
		const now = stmtById( sA1.id );
		assert.strictEqual( now.adjustments_cents, -4000 );
		assert.strictEqual( now.net_cents, sA1.net_cents - 4000 );
		assert.strictEqual( audits( sA1.id, 'statement_adjusted' ), 2 );
		sA1 = now;
	} );

	await check( 'approve: amounts frozen; no more lines or adjustments', async () => {
		const r = await act( ADM, 'approve', sA1.id );
		assert.strictEqual( flag( r.location, 'msg' ), 'approved' );
		const now = stmtById( sA1.id );
		assert.strictEqual( now.status, 'approved' );
		assert.strictEqual( now.net_cents, sA1.net_cents );
		const adj = await act( ADM, 'adjust', sA1.id, { amount: '5', reason: 'late' } );
		assert.strictEqual( flag( adj.location, 'msg' ), 'not_open' );
		const add = wpEval( `echo ${ S }StatementStore::add_line(${ S }StatementStore::find(${ sA1.id }), [ "kind" => "adjustment", "line_key" => "adj:e2e:${ RUN }", "amount_cents" => 1 ]) ? "added" : "refused";` );
		assert.strictEqual( lastLine( add ), 'refused' );
	} );

	await check( 'payout: date, method, reference and the exact net required; then locked; supplier emailed without customer data', async () => {
		const today = wpEval( 'echo wp_date("Y-m-d");' );
		const ok = { paid_on: today, method: 'gcash', reference: `GC-E2E-${ RUN }`, amount: ( sA1.net_cents / 100 ).toFixed( 2 ) };
		let r = await act( ADM, 'pay', sA1.id, { ...ok, amount: ( ( sA1.net_cents + 1 ) / 100 ).toFixed( 2 ) } );
		assert.strictEqual( flag( r.location, 'msg' ), 'amount' );
		r = await act( ADM, 'pay', sA1.id, { ...ok, paid_on: '2999-01-01', method: 'paypal', reference: '' } );
		assert.deepStrictEqual( flag( r.location, 'msg' ).split( ',' ).sort(), [ 'date', 'method', 'reference' ] );
		assert.strictEqual( stmtById( sA1.id ).status, 'approved' );
		const before = mailFiles();
		r = await act( ADM, 'pay', sA1.id, ok );
		assert.strictEqual( flag( r.location, 'msg' ), 'paid' );
		const paid = stmtById( sA1.id );
		assert.strictEqual( paid.status, 'paid' );
		assert.strictEqual( paid.paid_cents, sA1.net_cents );
		assert.strictEqual( paid.paid_reference, ok.reference );
		assert.strictEqual( audits( sA1.id, 'statement_paid' ), 1 );
		const mail = newMail( before, SUP_A_EMAIL );
		assert.strictEqual( mail.length, 1, 'supplier not emailed once' );
		const body = mail[ 0 ].subject + ' ' + mail[ 0 ].message;
		assert( body.includes( peso( sA1.net_cents ) ) && body.includes( ok.reference ), 'amount or reference missing from the email' );
		for ( const leak of [ CUST_EMAIL, 'ship-tester@example.test', 'Ship Tester', '09171234567', 'Sampaguita' ] ) {
			assert( ! body.includes( leak ), 'customer data in the supplier email: ' + leak );
		}
		r = await act( ADM, 'pay', sA1.id, ok );
		assert.strictEqual( flag( r.location, 'msg' ), 'not_approved' );
		r = await act( ADM, 'reopen', sA1.id );
		assert.strictEqual( flag( r.location, 'msg' ), 'not_approved' );
		assert.strictEqual( audits( sA1.id, 'statement_paid' ), 1 );
	} );

	await check( 'CSV: week and statement totals match; formulas neutralised; no customer data; admins only', async () => {
		const week = await req( ADM, 'GET', `${ POST }?action=supermall_settlement_csv&week=${ W1.week }&_wpnonce=${ ADM.nonces[ 'supermall_settlement_csv_week_' + W1.week ] }` );
		assert.strictEqual( week.status, 200 );
		assert( /text\/csv/.test( week.type ) );
		const row = week.text.split( '\n' ).find( ( l ) => l.startsWith( `${ W1.week },2,` ) );
		assert( row && row.includes( ',' + ( sA1.net_cents / 100 ).toFixed( 2 ) + ',' ), 'net missing from the week CSV' );
		assert( ! /@/.test( week.text ), 'email address in the CSV' );
		const one = await req( ADM, 'GET', `${ POST }?action=supermall_settlement_csv&statement=${ sA1.id }&_wpnonce=${ ADM.nonces[ 'supermall_settlement_csv_statement_' + sA1.id ] }` );
		assert.strictEqual( one.status, 200 );
		assert( one.text.includes( '"\'=HYPERLINK(""http://evil.test"")"' ), 'formula not neutralised' );
		assert( ! /(^|,)=HYPERLINK/m.test( one.text ) );
		for ( const leak of [ CUST_EMAIL, 'Ship Tester', '09171234567' ] ) {
			assert( ! one.text.includes( leak ), 'customer data in the CSV: ' + leak );
		}
		const nonce = await req( ADM, 'GET', `${ POST }?action=supermall_settlement_csv&week=${ W1.week }` );
		assert.notStrictEqual( nonce.status, 200, 'CSV without a nonce' );
		const sup = await req( SUPA, 'GET', `${ POST }?action=supermall_settlement_csv&week=${ W1.week }&_wpnonce=${ SUPA.nonces[ 'supermall_settlement_csv_week_' + W1.week ] }` );
		assert.strictEqual( sup.status, 403, 'supplier downloaded the admin CSV' );
	} );

	await check( 'supplier: own statements only (list, detail, CSV); another supplier\'s reads as not found', async () => {
		const label = wpEval( `echo ${ S }SettlementAdmin::week_label("${ W1.week }");` );
		// Newest first, 12 a page: earlier runs used later weeks, so this run's statement can be on a later page.
		const newer = Number( wpEval( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}supermall_statements WHERE supplier_id = %d AND week_start > %s", ${ sA1.supplier_id }, "${ W1.week }" ) );` ) );
		const spage = Math.floor( newer / 12 ) + 1;
		const list = await req( SUPA, 'GET', '/dashboard/earnings/' + ( spage > 1 ? '?spage=' + spage : '' ) );
		assert( list.text.includes( 'Statements' ) && list.text.includes( label ), 'statement not listed (page ' + spage + ')' );
		assert( spage === 1 || list.text.includes( 'Statement pages' ), 'statement pages missing' );
		assert( list.text.includes( 'Paid on' ), 'paid status not shown' );
		for ( const card of [ 'Being prepared', 'Waiting for the return window', 'Ready for the next statement', 'Paid in' ] ) {
			assert( list.text.includes( card ), 'card missing: ' + card );
		}
		const own = await req( SUPA, 'GET', `/dashboard/earnings/?statement=${ sA1.id }` );
		assert( own.text.includes( a1.name ) && own.text.includes( 'Courier claim e2e' ) && own.text.includes( peso( sA1.net_cents ) ), 'own statement not shown' );
		const theirs = await req( SUPA, 'GET', `/dashboard/earnings/?statement=${ sB1.id }` );
		assert( theirs.text.includes( 'Statement not found.' ), 'another supplier\'s statement shown' );
		assert( ! theirs.text.includes( b1.name ), 'another supplier\'s item shown' );
		const rev = await req( SUPB, 'GET', `/dashboard/earnings/?statement=${ sA1.id }` );
		assert( rev.text.includes( 'Statement not found.' ) && ! rev.text.includes( 'Courier claim e2e' ) );
		const csv = await req( SUPA, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ sA1.id }&_wpnonce=${ SUPA.nonces[ 'supermall_statement_csv_' + sA1.id ] }` );
		assert.strictEqual( csv.status, 200 );
		assert( /text\/csv/.test( csv.type ) && csv.text.includes( ( sA1.net_cents / 100 ).toFixed( 2 ) ) );
		const steal = await req( SUPA, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ sB1.id }&_wpnonce=${ SUPA.nonces[ 'supermall_statement_csv_' + sB1.id ] }` );
		assert.strictEqual( steal.status, 404, 'another supplier\'s CSV downloaded' );
		const reuse = await req( SUPB, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ sA1.id }&_wpnonce=${ SUPB.nonces[ 'supermall_statement_csv_' + sA1.id ] }` );
		assert.strictEqual( reuse.status, 404 );
		const guest = await req( GUEST, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ sA1.id }&_wpnonce=${ SUPA.nonces[ 'supermall_statement_csv_' + sA1.id ] }` );
		assert.strictEqual( guest.status, 403 );
	} );

	let sA2;
	await check( 'refund after payout: a deduction on next week\'s statement; the paid statement does not change; items whose window ended join', async () => {
		assert( Number( refund( O1.order, a1.item, 1 ) ) > 0, 'refund failed' );
		assert.strictEqual( metaOf( O1.alpha, '_supermall_settle_recheck' ), '1', 'part not flagged for a deduction check' );
		build( NOW2 );
		sA2 = stmt( 2, W2.week );
		const la = lines( sA2.id );
		const ded = la.filter( ( l ) => l.kind === 'deduction' && l.item_id === a1.part_item );
		assert.strictEqual( ded.length, 1, 'deduction missing' );
		assert.strictEqual( ded[ 0 ].line_key, `ded:${ a1.part_item }:1` );
		assert.strictEqual( ded[ 0 ].amount_cents, -cents( a1.unit ) );
		assert( la.some( ( l ) => l.line_key === 'sale:' + O4.line( O4.alpha ).part_item ), 'item whose window ended in week 2 missing' );
		const paid = stmtById( sA1.id );
		assert.strictEqual( paid.status, 'paid' );
		assert.strictEqual( paid.net_cents, sA1.net_cents );
		assert.strictEqual( lines( sA1.id ).length, sA1.line_count );
		assert.strictEqual( metaOf( O1.alpha, '_supermall_settle_recheck' ), '' );
		build( NOW2 );
		assert.strictEqual( lines( sA2.id ).filter( ( l ) => l.kind === 'deduction' ).length, 1, 'deduction added twice' );
	} );

	await check( 'negative week: nothing to pay, closed, carried to the next statement once', async () => {
		let r = await act( ADM, 'approve', sB1.id );
		assert.strictEqual( flag( r.location, 'msg' ), 'approved' );
		r = await act( ADM, 'pay', sB1.id, { paid_on: wpEval( 'echo wp_date("Y-m-d");' ), method: 'bank', reference: `BANK-E2E-${ RUN }`, amount: ( stmtById( sB1.id ).net_cents / 100 ).toFixed( 2 ) } );
		assert.strictEqual( flag( r.location, 'msg' ), 'paid' );
		assert( Number( refund( O1.order, b1.item, b1.qty ) ) > 0, 'refund failed' );
		build( NOW2 );
		const sB2 = stmt( 3, W2.week );
		assert( sB2 && sB2.net_cents < 0, 'week 2 not negative' );
		assert.strictEqual( sB2.net_cents, -b1.qty * cents( b1.unit ) );
		const ap = session( 1, [ `supermall_settlement_approve_${ sB2.id }`, `supermall_settlement_pay_${ sB2.id }` ] );
		r = await act( ap, 'approve', sB2.id );
		assert.strictEqual( flag( r.location, 'msg' ), 'approved' );
		assert.strictEqual( stmtById( sB2.id ).status, 'closed' );
		r = await act( ap, 'pay', sB2.id, { paid_on: wpEval( 'echo wp_date("Y-m-d");' ), method: 'bank', reference: 'X', amount: '0' } );
		assert.strictEqual( flag( r.location, 'msg' ).split( ',' )[ 0 ], 'not_approved' );
		build( NOW3 );
		build( NOW3 );
		const sB3 = stmt( 3, W3.week );
		const carry = lines( sB3.id ).filter( ( l ) => l.kind === 'carry' );
		assert.strictEqual( carry.length, 1, 'carried not exactly once' );
		assert.strictEqual( carry[ 0 ].line_key, 'carry:' + sB2.id );
		assert.strictEqual( carry[ 0 ].amount_cents, sB2.net_cents );
	} );

	await check( 'withholding: rate 0–15%, half-up to the centavo on open statements; payout must equal the net', async () => {
		try {
			let r = await act( ADM, 'rate', 0, { rate: '20' } );
			assert.strictEqual( flag( r.location, 'msg' ), 'bad_rate' );
			r = await act( ADM, 'rate', 0, { rate: '1' } );
			assert.strictEqual( flag( r.location, 'msg' ), 'rate' );
			const s = stmtById( sA2.id );
			const expected = s.total_cents > 0 ? Math.floor( ( s.total_cents * 100 * 2 + 10000 ) / 20000 ) : 0;
			assert.strictEqual( s.withholding_bp, 100 );
			assert.strictEqual( s.withholding_cents, expected );
			assert.strictEqual( s.net_cents, s.total_cents - expected );
			assert.strictEqual( stmtById( sA1.id ).withholding_cents, 0, 'paid statement changed' );
		} finally {
			await act( ADM, 'rate', 0, { rate: '0' } );
			wpEval( 'update_option("supermall_settlement_withholding_bp", 0, false); foreach (\\Supermall\\Settlements\\StatementStore::with_status("open") as $s) { \\Supermall\\Settlements\\StatementStore::refresh((int) $s["id"]); }' );
		}
		assert.strictEqual( stmtById( sA2.id ).withholding_cents, 0 );
	} );

	await check( 'Build now button and weekly job: builds the last closed week; job scheduled; admin emailed the statements to pay', async () => {
		const r = await act( ADM, 'build', 0 );
		assert( [ 'built', 'busy' ].includes( flag( r.location, 'msg' ) ), 'build button failed' );
		wpEval( 'delete_transient("supermall_settlement_scheduled");' );
		await req( ADM, 'GET', PAGE );
		assert.strictEqual( lastLine( wpEval( 'echo as_has_scheduled_action("supermall_settlements_build", [], "supermall") ? "yes" : "no";' ) ), 'yes' );
		const before = mailFiles();
		wpEval( `${ S }Settlements::send_ready("${ W2.week }");` );
		const mail = newMail( before, ADMIN_EMAIL );
		assert.strictEqual( mail.length, 1, 'admin not emailed' );
		assert( /supplier statements? for the week of/i.test( mail[ 0 ].subject ), 'subject: ' + mail[ 0 ].subject );
	} );

	await check( 'COD: the packing slip shows the amount to collect for that parcel, or "ask the store" when it cannot be worked out', async () => {
		const O5 = newOrder( CUST );
		const S5 = session( 2 );
		const slip = () => req( S5, 'GET', `/dashboard/orders/?order_id=${ O5.alpha }&supermall_slip=1` );
		const part = Math.round( Number( wpEval( `echo wc_get_order(${ O5.alpha })->get_total();` ) ) * 100 );
		let r = await slip();
		assert( r.text.includes( 'Amount to collect: ' + peso( part ) ), 'amount to collect missing' );
		wpEval( `$o = wc_get_order(${ O5.order }); $o->set_total($o->get_total() + 100); $o->save();` );
		r = await slip();
		assert( r.text.includes( 'Ask the store for the amount to collect' ) && ! r.text.includes( 'Amount to collect:' ), 'mismatched amounts still printed' );
		wpEval( `$o = wc_get_order(${ O5.order }); $o->set_payment_method("paymongo"); $o->save();` );
		r = await slip();
		assert( ! r.text.includes( 'Cash on delivery' ), 'COD box on a prepaid order' );
	} );

	await check( 'store\'s own products (no supplier): left out as "nothing to pay", never on hold or on a statement, even with a cost', async () => {
		const st = json( `
			wp_set_current_user(1);
			$pid = get_posts( [ "post_type" => "product", "author" => 1, "post_status" => "publish", "numberposts" => 1, "fields" => "ids", "tax_query" => [ [ "taxonomy" => "product_type", "field" => "slug", "terms" => "simple" ] ] ] )[0];
			$o = wc_create_order(); $o->add_product( wc_get_product( $pid ), 1 );
			foreach ( $o->get_items() as $it ) { $it->update_meta_data( "_supermall_unit_cost", "100.00" ); $it->save(); }
			$o->set_payment_method( "cod" ); $o->calculate_totals(); $o->save();
			dokan()->order->maybe_split_orders( $o->get_id() );
			wc_get_order( $o->get_id() )->update_status( "completed" );
			$o = wc_get_order( $o->get_id() ); $o->set_date_completed( ${ W3.end - 8 * 86400 } ); $o->save();
			echo wp_json_encode( [ "order" => $o->get_id(), "seller" => (int) $o->get_meta( "_dokan_vendor_id" ) ] );
		` );
		assert.strictEqual( st.seller, 1, 'test order not the store\'s own: ' + JSON.stringify( st ) );
		const r = build( NOW3 );
		assert( r.store >= 1, 'not counted as the store\'s own: ' + JSON.stringify( r ) );
		assert( ! r.holds.some( ( h ) => h.order === st.order ), 'listed on hold' );
		assert.strictEqual( metaOf( st.order, '_supermall_settled' ), 'store' );
		assert.strictEqual( stmt( 1, W3.week ), null, 'statement made out to the store account' );
		const page = await req( ADM, 'GET', PAGE );
		assert( /store(&#039;|'|\u2019)s own products/.test( page.text ), 'overview does not say so' );
	} );

	const failed = results.filter( ( r ) => r[ 0 ] !== 'PASS' );
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	console.log( failed.length ? `SETTLEMENTS E2E: FAIL (${ failed.length } of ${ results.length })` : `SETTLEMENTS E2E: PASS (${ results.length } checks)` );
	process.exit( failed.length ? 1 : 0 );
} )();
