/**
 * Phase 7 end-to-end checks against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 * Step 1 (shipping): "Shipped" status; a supplier sends their part of an order in parcels (courier + tracking),
 * corrects tracking until delivered, prints a packing slip without prices, then marks it delivered; a main-order
 * status change never overwrites a supplier's progress (step 0 finding F2); the other supplier and customers
 * cannot do any of it; the admin order screen shows the parcels; phone layout.
 * Step 2 (customer tracking): the customer's order page shows one "Delivery" section for the whole order (progress,
 * "Parcel 1 of 2", courier, tracking number) without suppliers or sub-orders; an email per parcel; the completed
 * email says "delivered".
 * Step 3 (status sync, fulfilment): the customer's order follows its parts (Shipped, back to Processing, Completed,
 * also with a cancelled part); WooCommerce → Fulfilment lists parts waiting / on the way / with problems, late after
 * 2 days; the admin sets a delivery problem (customer emailed, shown to customer and supplier); suppliers and
 * customers cannot use the page or the action.
 */
const { chromium, devices } = require( 'playwright' );
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );
const path = require( 'path' );

const BASE = process.env.SM_BASE || 'http://localhost:8080';
if ( ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( BASE ) ) {
	throw new Error( 'Refusing to run against a non-local site: ' + BASE );
}
const WP = process.env.SM_WP;
assert( WP, 'run via tests/e2e/run.sh' );
const SHOTS = process.env.SM_SHOTS || '';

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
const status = ( id ) => wpEval( `echo wc_get_order(${ id })->get_status();` );
const parcels = ( id ) => JSON.parse( wpEval( `echo wp_json_encode( wc_get_order(${ id })->get_meta("_supermall_parcels") ?: [] );` ) );
const audits = ( id, action ) => Number( wpEval( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}supermall_audit WHERE object_id = %d AND action = %s", ${ id }, "${ action }" ) );` ) );
const sh = ( cmd ) => execSync( cmd, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const mailFiles = () => sh( "docker exec supermall-wordpress-1 sh -c 'ls wp-content/uploads/mail-capture 2>/dev/null | sort'" ).split( '\n' ).filter( Boolean );
const readMail = ( f ) => JSON.parse( sh( `docker exec supermall-wordpress-1 cat wp-content/uploads/mail-capture/${ f }` ) );
const newMail = ( before, to ) => mailFiles().filter( ( f ) => ! before.includes( f ) ).map( readMail ).filter( ( m ) => [].concat( m.to ).join( ',' ) === to );
const CUSTOMER_EMAIL = 'ship-tester@example.test';
const SUPPLIER_LEAKS = [ 'Alpha Test Supplier', 'Beta Test Supplier', 'test-supplier', 'Sold by', 'Ref.' ];
const flag = ( loc, key ) => new URL( loc, BASE ).searchParams.get( key );

( async () => {
	const O = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php' ) ) );
	assert( O.order && O.alpha && O.beta, 'test order not split: ' + JSON.stringify( O ) );
	const A = session( 2, [ 'supermall_parcel_' + O.alpha, 'supermall_parcel_' + O.beta, 'supermall_complete_order_' + O.alpha ] );
	const B = session( 3, [ 'supermall_parcel_' + O.alpha, 'supermall_parcel_' + O.beta ] );
	const C = session( Number( wp( 'user get e2e-customer --field=ID' ) ) );
	const ADMIN = session( 1, [ 'supermall_parcel_problem_' + O.alpha ] );
	const FUL = '/wp-admin/admin.php?page=supermall-fulfilment';
	const setProblem = ( who, index, problem, part = O.alpha ) => req( who, 'POST', '/wp-admin/admin-post.php', {
		action: 'supermall_parcel_problem', part: String( part ), parcel: String( index ), problem, tab: 'shipped', _wpnonce: who.nonces[ 'supermall_parcel_problem_' + part ] || 'x',
	} );
	const rowsFor = ( html, number ) => ( html.match( /<tr>[\s\S]*?<\/tr>/g ) || [] ).filter( ( r ) => r.includes( `#${ number }</strong>` ) );
	wpEval( `$o = wc_get_order(${ O.order }); $o->set_customer_id(${ Number( wp( 'user get e2e-customer --field=ID' ) ) }); $o->save();` );
	const custView = `/my-account/view-order/${ O.order }/`;
	const delivery = async () => {
		const r = await req( C, 'GET', custView );
		assert.strictEqual( r.status, 200, 'customer order page ' + r.status );
		const m = /<section class="supermall-tracking"[\s\S]*?<\/section>/.exec( r.text );
		assert( m, 'no Delivery section' );
		for ( const leak of SUPPLIER_LEAKS.concat( [ `#${ O.alpha }`, `#${ O.beta }`, `view-order/${ O.alpha }`, `view-order/${ O.beta }` ] ) ) {
			assert( ! r.text.includes( leak ), 'customer page shows ' + leak );
		}
		return m[ 0 ];
	};
	const noLeak = ( mail ) => {
		for ( const leak of SUPPLIER_LEAKS.concat( [ `#${ O.alpha }`, `#${ O.beta }` ] ) ) {
			assert( ! mail.message.includes( leak ), 'email shows ' + leak );
		}
	};
	const view = `/dashboard/orders/?order_id=${ O.alpha }`;
	const ship = ( who, nonceFor, fields ) => req( who, 'POST', view, {
		supermall_parcel_order: String( O.alpha ), _supermall_parcel_nonce: who.nonces[ 'supermall_parcel_' + nonceFor ], supermall_parcel_index: '', ...fields,
	} );

	await check( 'status "Shipped" is registered, listed after Processing and counted as paid', async () => {
		const r = JSON.parse( wpEval( 'echo wp_json_encode( [ array_keys( wc_get_order_statuses() ), wc_get_is_paid_statuses() ] );' ) );
		const keys = r[ 0 ];
		assert.strictEqual( keys[ keys.indexOf( 'wc-processing' ) + 1 ], 'wc-shipped', 'not after Processing' );
		assert( r[ 1 ].includes( 'shipped' ), 'not a paid status' );
	} );

	await check( 'supplier sees the shipping panel; no "delivered" before shipping', async () => {
		const r = await req( A, 'GET', view );
		assert( /Send the order/.test( r.text ) && /Print packing slip/.test( r.text ), 'panel missing' );
		assert( ! /Mark as delivered/.test( r.text ), 'delivered offered before shipping' );
		assert( /J&amp;T Express|J&T Express/.test( r.text ) && /Ninja Van/.test( r.text ) && /Flash Express/.test( r.text ) && /LBC/.test( r.text ), 'courier list' );
	} );

	await check( 'bad parcel details are refused with a plain message and nothing saved', async () => {
		for ( const [ fields, problem, text ] of [
			[ { courier: 'jnt', tracking: 'abc' }, 'tracking', 'check the tracking number' ],
			[ { courier: '', tracking: 'JT12345678' }, 'courier', 'choose the courier' ],
			[ { courier: 'dhl', tracking: 'JT12345678' }, 'courier', 'choose the courier' ],
			[ { courier: 'other', courier_other: '', tracking: 'JT12345678' }, 'courier_name', 'name (2 to 40' ],
			[ { courier: 'jnt', tracking: '<script>1234567' }, 'tracking', 'check the tracking number' ],
		] ) {
			const r = await ship( A, O.alpha, fields );
			assert.strictEqual( flag( r.location, 'supermall_parcel_error' ), problem, JSON.stringify( fields ) );
			const page = await req( A, 'GET', new URL( r.location ).pathname + new URL( r.location ).search );
			assert( page.text.includes( text ), 'message missing for ' + problem );
		}
		assert.deepStrictEqual( parcels( O.alpha ), [] );
		assert.strictEqual( status( O.alpha ), 'processing' );
	} );

	await check( 'customer, before anything is sent: "Being prepared", no parcels', async () => {
		const d = await delivery();
		assert( /Being prepared/.test( d ), 'progress' );
		assert( ! /supermall-tracking__parcel/.test( d ), 'parcels listed' );
	} );

	let mailBefore = mailFiles();
	await check( 'first parcel (more to follow): saved, logged, order still To prepare ("partly shipped")', async () => {
		const logs = audits( O.alpha, 'parcel_added' );
		const r = await ship( A, O.alpha, { courier: 'jnt', tracking: ' jt 1234 5678 ' } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'parcel' );
		const p = parcels( O.alpha );
		assert.strictEqual( p.length, 1 );
		assert.strictEqual( p[ 0 ].tracking, 'JT12345678' );
		assert.strictEqual( status( O.alpha ), 'processing' );
		assert.strictEqual( audits( O.alpha, 'parcel_added' ), logs + 1, 'not logged' );
		assert( /Parcel 1 sent by the supplier: J&T Express, JT12345678/.test( wpEval( `echo implode("|", array_map(fn($n)=>$n->content, wc_get_order_notes(["order_id"=>${ O.alpha }])));` ) ), 'no order note' );
		const dup = await ship( A, O.alpha, { courier: 'lbc', tracking: 'jt12345678' } );
		assert.strictEqual( flag( dup.location, 'supermall_parcel_error' ), 'duplicate' );
	} );

	await check( 'customer gets one "parcel on its way" email: order number, courier, tracking, more to follow; no supplier', async () => {
		const mails = newMail( mailBefore, CUSTOMER_EMAIL );
		assert.strictEqual( mails.length, 1, mails.length + ' customer emails' );
		const m = mails[ 0 ];
		assert( m.subject.includes( `order #${ O.number } is on its way` ), 'subject: ' + m.subject );
		for ( const want of [ 'J&amp;T Express', 'JT12345678', 'Parcel 1', 'more than one parcel', `#${ O.number }` ] ) {
			assert( m.message.includes( want ), 'email missing ' + want );
		}
		assert( ! m.message.includes( 'Parcel 1 of' ), 'says "of" while more follow' );
		noLeak( m );
		const all = mailFiles().filter( ( f ) => ! mailBefore.includes( f ) ).map( readMail ).filter( ( x ) => /is on its way/.test( x.subject ) );
		assert.strictEqual( all.length, 1, 'parcel email sent to others too' );
	} );

	await check( 'customer order page: "Partly shipped", Parcel 1 with courier and tracking; no supplier or sub-order', async () => {
		const d = await delivery();
		assert( /Partly shipped/.test( d ), 'progress' );
		assert( /Parcel 1</.test( d ) && d.includes( 'J&amp;T Express' ) && d.includes( 'JT12345678' ) && /On the way/.test( d ), 'parcel 1' );
	} );

	await check( 'last parcel ("other" courier): order becomes Shipped; listed under Shipped, not To prepare', async () => {
		const r = await ship( A, O.alpha, { courier: 'other', courier_other: 'Lalamove', tracking: 'LM-998877', last_parcel: '1' } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'shipped' );
		assert.strictEqual( status( O.alpha ), 'shipped' );
		assert.strictEqual( parcels( O.alpha ).length, 2 );
		const shipped = await req( A, 'GET', '/dashboard/orders/?order_status=wc-shipped' );
		assert( shipped.text.includes( `order_id=${ O.alpha }` ), 'not under Shipped' );
		const prep = await req( A, 'GET', '/dashboard/orders/?order_status=wc-processing' );
		assert( ! prep.text.includes( `order_id=${ O.alpha }` ), 'still under To prepare' );
		const page = await req( A, 'GET', view );
		assert( /Mark as delivered/.test( page.text ) && /Lalamove/.test( page.text ) && /LM-998877/.test( page.text ), 'view after shipping' );
		assert( ! /Send another parcel/.test( page.text ), 'still offers a new parcel' );
		const more = await ship( A, O.alpha, { courier: 'lbc', tracking: 'LBC5555555' } );
		assert.strictEqual( flag( more.location, 'supermall_parcel_error' ), 'status', 'new parcel accepted after shipping' );
	} );

	await check( 'the other supplier\'s part and the customer\'s order are untouched', async () => {
		assert.strictEqual( status( O.beta ), 'processing' );
		assert.deepStrictEqual( parcels( O.beta ), [] );
		assert.strictEqual( status( O.order ), 'processing' );
	} );

	await check( 'main-order status changes do not overwrite a supplier\'s shipping progress (Dokan F2)', async () => {
		wpEval( `wc_get_order(${ O.order })->update_status("shipped");` );
		assert.strictEqual( status( O.beta ), 'processing', 'main "shipped" copied to the part not yet sent' );
		wpEval( `wc_get_order(${ O.order })->update_status("processing");` );
		assert.strictEqual( status( O.alpha ), 'shipped', 'main back to processing undid a shipped part' );
		assert.strictEqual( status( O.beta ), 'processing' );
	} );

	await check( 'Fulfilment page: beta\'s part waiting, alpha\'s on the way, with customer order number and supplier', async () => {
		const w = await req( ADMIN, 'GET', FUL + `&tab=waiting&order=${ O.order }` );
		assert.strictEqual( w.status, 200 );
		const wr = rowsFor( w.text, O.number );
		assert.strictEqual( wr.length, 1, 'waiting rows ' + wr.length );
		assert( wr[ 0 ].includes( `part #${ O.beta }` ) && /Beta/.test( wr[ 0 ] ) && /None sent yet/.test( wr[ 0 ] ), 'waiting row' );
		const s = await req( ADMIN, 'GET', FUL + `&tab=shipped&order=${ O.order }` );
		const sr = rowsFor( s.text, O.number );
		assert.strictEqual( sr.length, 1, 'shipped rows ' + sr.length );
		assert( sr[ 0 ].includes( `part #${ O.alpha }` ) && sr[ 0 ].includes( 'LM-998877' ), 'shipped row' );
		assert( ! /sm-late/.test( wr[ 0 ] + sr[ 0 ] ), 'new order shown late' );
	} );

	await check( 'Fulfilment: suppliers and customers cannot open the page or set a problem', async () => {
		for ( const who of [ A, B, C ] ) {
			const page = await req( who, 'GET', FUL );
			assert( ! page.text.includes( `#${ O.number }</strong>` ), 'page shown to a non-admin' );
			const r = await setProblem( who, 0, 'returned' );
			assert( ! /done=set/.test( r.location ), 'problem set by a non-admin' );
		}
		assert( parcels( O.alpha ).every( ( p ) => ! p.problem ), 'parcel changed' );
		const bad = await setProblem( ADMIN, 0, 'lost' );
		assert( /done=refused/.test( bad.location ), 'unknown problem: ' + bad.location );
		const none = await setProblem( ADMIN, 9, 'returned' );
		assert( /done=refused/.test( none.location ), 'unknown parcel: ' + none.location );
	} );

	await check( 'admin sets "failed delivery attempt": logged, customer emailed in plain words, shown to customer and supplier', async () => {
		mailBefore = mailFiles();
		const logs = audits( O.alpha, 'parcel_problem' );
		const r = await setProblem( ADMIN, 0, 'failed_attempt' );
		assert( /done=set/.test( r.location ), r.location );
		assert.strictEqual( parcels( O.alpha )[ 0 ].problem, 'failed_attempt' );
		assert.strictEqual( audits( O.alpha, 'parcel_problem' ), logs + 1 );
		const mails = newMail( mailBefore, CUSTOMER_EMAIL );
		assert.strictEqual( mails.length, 1, mails.length + ' customer emails' );
		assert( mails[ 0 ].subject.includes( `delivery update on your` ) && mails[ 0 ].subject.includes( `#${ O.number }` ), 'subject ' + mails[ 0 ].subject );
		for ( const want of [ 'Failed delivery attempt', 'try again', parcels( O.alpha )[ 0 ].tracking ] ) {
			assert( mails[ 0 ].message.includes( want ), 'email missing ' + want );
		}
		noLeak( mails[ 0 ] );
		const d = await delivery();
		assert( /Delivery attempt failed/.test( d ) && /try again/.test( d ), 'customer page' );
		const sup = await req( A, 'GET', view );
		assert( /Failed delivery attempt/.test( sup.text ), 'supplier view' );
		const p = await req( ADMIN, 'GET', FUL + `&tab=problems&order=${ O.order }` );
		assert.strictEqual( rowsFor( p.text, O.number ).length, 1, 'not on Delivery problems' );
	} );

	await check( 'returned to sender, then cleared: clearing sends no email; Problems tab empties when all cleared', async () => {
		mailBefore = mailFiles();
		assert( /done=set/.test( ( await setProblem( ADMIN, 1, 'returned' ) ).location ) );
		const m = newMail( mailBefore, CUSTOMER_EMAIL );
		assert( m.length === 1 && /returning it to us/.test( m[ 0 ].message ), 'returned email' );
		assert( /Returned to sender/.test( await delivery() ), 'customer page' );
		mailBefore = mailFiles();
		assert( /done=cleared/.test( ( await setProblem( ADMIN, 1, '' ) ).location ) );
		assert( /done=same/.test( ( await setProblem( ADMIN, 1, '' ) ).location ) );
		assert( /done=cleared/.test( ( await setProblem( ADMIN, 0, '' ) ).location ) );
		assert.strictEqual( newMail( mailBefore, CUSTOMER_EMAIL ).length, 0, 'email on clear' );
		const p = await req( ADMIN, 'GET', FUL + `&tab=problems&order=${ O.order }` );
		assert.strictEqual( rowsFor( p.text, O.number ).length, 0, 'still on Delivery problems' );
		assert( ! /Delivery attempt failed|Returned to sender/.test( await delivery() ), 'customer still sees a problem' );
	} );

	await check( 'tracking can be corrected while shipped; correction logged', async () => {
		const logs = audits( O.alpha, 'parcel_changed' );
		const r = await ship( A, O.alpha, { supermall_parcel_index: '0', courier: 'ninjavan', tracking: 'NVPH0001234' } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'fixed' );
		const p = parcels( O.alpha );
		assert.strictEqual( p[ 0 ].courier, 'ninjavan' );
		assert.strictEqual( p[ 0 ].tracking, 'NVPH0001234' );
		assert.strictEqual( p.length, 2 );
		assert.strictEqual( audits( O.alpha, 'parcel_changed' ), logs + 1 );
		const bad = await ship( A, O.alpha, { supermall_parcel_index: '7', courier: 'lbc', tracking: 'LBC1234567' } );
		assert.strictEqual( flag( bad.location, 'supermall_parcel_error' ), 'no_parcel' );
	} );

	await check( 'packing slip: customer order number, delivery contact, items and quantities; no prices, email or supplier', async () => {
		const r = await req( A, 'GET', `${ view }&supermall_slip=1` );
		assert.strictEqual( r.status, 200 );
		for ( const want of [ `Order #${ O.number }`, 'Ship Tester', '09171234567', '12 Sampaguita St', 'Makati', 'Please call before delivery.', 'Packing slip' ] ) {
			assert( r.text.includes( want ), 'missing ' + want );
		}
		assert( />\s*2\s*</.test( r.text ), 'quantity 2 missing' );
		// Since step 5 (decision S1) a COD slip has one box with the amount to collect for this parcel; nothing else
		// on the slip shows a price.
		const cod = /<div class="box cod">[\s\S]*?<\/div>/.exec( r.text );
		assert( cod && /Amount to collect: ₱[\d,]+\.\d\d/.test( cod[ 0 ] ), 'COD amount to collect missing' );
		const rest = r.text.replace( cod[ 0 ], '' );
		for ( const leak of [ '₱', '&#8369;', 'ship-tester@example.test', 'Cash on delivery', 'test-supplier', 'Your cost', 'Your amount' ] ) {
			assert( ! rest.toLowerCase().includes( leak.toLowerCase() ), 'slip shows ' + leak );
		}
		assert( ! /<script(?![^>]*>\s*<\/script>)/i.test( r.text.replace( /onclick="window.print\(\)"/, '' ) ), 'scripts on the slip' );
	} );

	await check( 'other supplier and customer: no parcel, correction, slip or delivered on alpha\'s part', async () => {
		const before = JSON.stringify( parcels( O.alpha ) );
		const posts = [
			await ship( B, O.alpha, { courier: 'lbc', tracking: 'LBC7777777' } ),
			await ship( B, O.alpha, { supermall_parcel_index: '0', courier: 'lbc', tracking: 'LBC7777777' } ),
		];
		for ( const r of posts ) {
			assert.strictEqual( r.status, 403, 'other supplier answered ' + r.status );
		}
		const slip = await req( B, 'GET', `${ view }&supermall_slip=1` );
		assert.strictEqual( slip.status, 403, 'other supplier slip ' + slip.status );
		assert( ! slip.text.includes( 'Ship Tester' ) );
		const cus = await req( C, 'GET', `${ view }&supermall_slip=1` );
		assert( ! cus.text.includes( '12 Sampaguita St' ), 'customer opened the supplier slip' );
		const cusPost = await ship( C, O.alpha, { courier: 'lbc', tracking: 'LBC7777777' } );
		assert.notStrictEqual( flag( cusPost.location, 'supermall_done' ), 'parcel', 'customer added a parcel' );
		assert.strictEqual( JSON.stringify( parcels( O.alpha ) ), before, 'parcels changed' );
		assert.strictEqual( status( O.alpha ), 'shipped' );
	} );

	await check( 'admin order screen shows the parcels of every supplier part', async () => {
		const r = await req( ADMIN, 'GET', `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ O.order }` );
		assert( /id="supermall-parcels"/.test( r.text ), 'no Parcels box' );
		assert( r.text.includes( 'NVPH0001234' ) && r.text.includes( 'LM-998877' ), 'parcels not shown' );
		assert( /No parcels yet/.test( r.text ), 'beta part not shown' );
	} );

	await check( 'earnings: a shipped order counts as "Being prepared" (card renamed in step 5)', async () => {
		const r = await req( A, 'GET', '/dashboard/earnings/' );
		assert( /Being prepared/.test( r.text ), 'label' );
		assert( ! /Not yet delivered/.test( r.text ), 'old label' );
	} );

	if ( SHOTS ) {
		const b = await chromium.launch();
		const ctx = await b.newContext( { ...devices[ 'iPhone 13' ] } );
		const cookies = A.cookie.split( '; ' ).map( ( c ) => {
			const [ n, v ] = c.split( /=(.*)/s );
			return { name: n, value: v, url: BASE };
		} );
		await ctx.addCookies( cookies );
		const p = await ctx.newPage();
		await check( 'phone: shipped order view has no sideways scrolling', async () => {
			await p.goto( BASE + view );
			await p.screenshot( { path: path.join( SHOTS, 'ship-order-phone.png' ), fullPage: true } );
			const wide = await p.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
			assert( wide <= 1, 'scrolls sideways by ' + wide );
		} );
		await p.goto( BASE + view + '&supermall_slip=1' );
		await p.screenshot( { path: path.join( SHOTS, 'packing-slip-phone.png' ), fullPage: true } );
		const cctx = await b.newContext( { ...devices[ 'iPhone 13' ] } );
		await cctx.addCookies( C.cookie.split( '; ' ).map( ( c ) => {
			const [ n, v ] = c.split( /=(.*)/s );
			return { name: n, value: v, url: BASE };
		} ) );
		const cp = await cctx.newPage();
		await check( 'phone: customer order page with parcels has no sideways scrolling', async () => {
			await cp.goto( BASE + custView );
			await cp.locator( '.supermall-tracking' ).screenshot( { path: path.join( SHOTS, 'customer-tracking-phone.png' ) } );
			await cp.screenshot( { path: path.join( SHOTS, 'customer-order-phone.png' ), fullPage: true } );
			const wide = await cp.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
			assert( wide <= 1, 'scrolls sideways by ' + wide );
		} );
		await b.close();
	}

	await check( 'supplier marks the shipped order delivered; tracking then locked', async () => {
		const page = await req( A, 'GET', view );
		const nonce = ( /name="_supermall_nonce" value="([^"]+)"/.exec( page.text ) || [] )[ 1 ];
		assert( nonce, 'no delivered form' );
		const r = await req( A, 'POST', view, { supermall_complete_order: String( O.alpha ), _supermall_nonce: nonce } );
		assert.strictEqual( r.status, 302 );
		assert.strictEqual( status( O.alpha ), 'completed' );
		const fix = await ship( A, O.alpha, { supermall_parcel_index: '0', courier: 'lbc', tracking: 'LBC1234567' } );
		assert.strictEqual( flag( fix.location, 'supermall_parcel_error' ), 'status', 'correction accepted after delivery' );
		assert.strictEqual( parcels( O.alpha )[ 0 ].tracking, 'NVPH0001234' );
		assert.strictEqual( status( O.order ), 'processing', 'main order completed while beta\'s part is not delivered' );
	} );

	await check( 'last part sent: email says "Parcel 3 of 3", last parcel; page "Shipped", all parcels numbered "of 3"', async () => {
		const B2 = session( 3, [ 'supermall_parcel_' + O.beta ] );
		mailBefore = mailFiles();
		const r = await req( B2, 'POST', `/dashboard/orders/?order_id=${ O.beta }`, {
			supermall_parcel_order: String( O.beta ), _supermall_parcel_nonce: B2.nonces[ 'supermall_parcel_' + O.beta ], supermall_parcel_index: '', courier: 'flash', tracking: 'TH0123456789', last_parcel: '1',
		} );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'shipped' );
		const mails = newMail( mailBefore, CUSTOMER_EMAIL );
		assert.strictEqual( mails.length, 1, mails.length + ' customer emails' );
		for ( const want of [ 'Parcel 3 of 3', 'Flash Express', 'TH0123456789', 'last parcel' ] ) {
			assert( mails[ 0 ].message.includes( want ), 'email missing ' + want );
		}
		noLeak( mails[ 0 ] );
		const d = await delivery();
		assert( /Shipped</.test( d ) && /Everything is on its way/.test( d ), 'progress' );
		assert.strictEqual( status( O.order ), 'shipped', 'customer order did not follow its parts' );
		const list = await req( C, 'GET', '/my-account/orders/' );
		assert( new RegExp( `#${ O.number }[\\s\\S]{0,800}Shipped` ).test( list.text ), 'My Account order list status' );
		for ( const want of [ 'Parcel 1 of 3', 'Parcel 2 of 3', 'Parcel 3 of 3', 'NVPH0001234', 'LM-998877', 'Lalamove', 'TH0123456789' ] ) {
			assert( d.includes( want ), 'page missing ' + want );
		}
		assert( /Delivered/.test( d ), 'delivered parcels not marked' );
	} );

	await check( 'a part sent back to "being prepared" takes the customer order back to Processing, and forward again', async () => {
		wpEval( `wc_get_order(${ O.beta })->update_status("processing");` );
		assert.strictEqual( status( O.order ), 'processing' );
		assert.strictEqual( status( O.alpha ), 'completed', 'delivered part changed' );
		wpEval( `wc_get_order(${ O.beta })->update_status("shipped");` );
		assert.strictEqual( status( O.order ), 'shipped' );
		assert( audits( O.order, 'status_synced' ) >= 3, 'sync not logged' );
	} );

	await check( 'everything delivered: order completed, "Delivered" on the page, completed email says delivered', async () => {
		const page = await req( B, 'GET', `/dashboard/orders/?order_id=${ O.beta }` );
		const nonce = ( /name="_supermall_nonce" value="([^"]+)"/.exec( page.text ) || [] )[ 1 ];
		assert( nonce, 'no delivered form for beta' );
		mailBefore = mailFiles();
		const r = await req( B, 'POST', `/dashboard/orders/?order_id=${ O.beta }`, { supermall_complete_order: String( O.beta ), _supermall_nonce: nonce } );
		assert.strictEqual( r.status, 302 );
		assert.strictEqual( status( O.order ), 'completed', 'main order not completed' );
		const d = await delivery();
		assert( /Everything has been delivered/.test( d ), 'progress' );
		const mails = newMail( mailBefore, CUSTOMER_EMAIL );
		assert.strictEqual( mails.length, 1, mails.length + ' customer emails' );
		const m = mails[ 0 ];
		assert( m.subject.includes( `order #${ O.number } has been delivered` ), 'subject: ' + m.subject );
		assert( m.message.includes( 'Your order has been delivered' ), 'heading/body' );
		assert( ! /on its way|finished processing/i.test( m.subject + m.message ), 'old wording' );
		noLeak( m );
	} );

	await check( 'completed email: the owner\'s own subject and heading (WooCommerce → Settings → Emails) are kept', async () => {
		const out = wpEval( `update_option("woocommerce_customer_completed_order_settings", ["enabled"=>"yes","subject"=>"Owner subject {order_number}","heading"=>"Owner heading"]); $e = WC()->mailer()->get_emails()["WC_Email_Customer_Completed_Order"]; $e->init_settings(); $e->object = wc_get_order(${ O.order }); $e->placeholders["{order_number}"] = $e->object->get_order_number(); echo $e->get_subject() . "|" . $e->get_heading(); delete_option("woocommerce_customer_completed_order_settings");` );
		assert.strictEqual( out, `Owner subject ${ O.number }|Owner heading` );
	} );

	await check( 'second order: late after 2 days on Fulfilment; with one part cancelled, delivering the other completes the order', async () => {
		const O2 = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php' ) ) );
		const ago = Math.floor( Date.now() / 1000 ) - 3 * 86400;
		wpEval( `foreach ([${ O2.order },${ O2.alpha },${ O2.beta }] as $i) { $o = wc_get_order($i); $o->set_date_paid(${ ago }); $o->save(); }` );
		const w = await req( ADMIN, 'GET', FUL + `&tab=waiting&order=${ O2.alpha }` );
		const rows = rowsFor( w.text, O2.number );
		assert.strictEqual( rows.length, 2, 'rows ' + rows.length );
		assert( rows.every( ( r ) => /sm-late/.test( r ) && />3 </.test( r ) ), 'not shown late / 3 days' );
		mailBefore = mailFiles();
		wpEval( `wc_get_order(${ O2.beta })->update_status("cancelled");` );
		assert.strictEqual( status( O2.order ), 'processing' );
		wpEval( `wc_get_order(${ O2.alpha })->update_status("shipped");` );
		assert.strictEqual( status( O2.order ), 'shipped' );
		wpEval( `wc_get_order(${ O2.alpha })->update_status("completed");` );
		assert.strictEqual( status( O2.order ), 'completed', 'Dokan alone would leave it open' );
		assert.strictEqual( status( O2.beta ), 'cancelled', 'cancelled part changed' );
		const done = newMail( mailBefore, CUSTOMER_EMAIL ).filter( ( m ) => /has been delivered/.test( m.subject ) );
		assert.strictEqual( done.length, 1, done.length + ' delivered emails' );
	} );

	const failed = results.filter( ( r ) => r[ 0 ] !== 'PASS' );
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	console.log( failed.length ? `PHASE 7 E2E: FAIL (${ failed.length } of ${ results.length })` : `PHASE 7 E2E: PASS (${ results.length } checks)` );
	process.exit( failed.length ? 1 : 0 );
} )();
