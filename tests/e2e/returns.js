/**
 * Phase 7 step 4b end-to-end checks against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 * A signed-in customer asks to return items of a supplier part delivered in the last 7 days (fault reasons only,
 * details, up to 3 photos). Photos are re-saved without metadata, stored under random names and shown only to admins
 * and the item's supplier. The admin approves (item comes back, or not) or refuses; the supplier (or admin) marks the
 * item received; the refund closes the request. Other customers, suppliers and guests cannot act; late requests and
 * items refunded meanwhile are refused; photos go when the order is deleted.
 */
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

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
	return { status: r.status, text: buf.toString( 'latin1' ), buf, type: r.headers.get( 'content-type' ) || '', location: r.headers.get( 'location' ) || '' };
}
const req = ( who, method, p, form ) => send( who, method, p, form ? new URLSearchParams( form ) : undefined );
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
const MARK = 'SECRET-GPS-14.5995N-120.9842E';

// Test pictures: a JPEG carrying a fake location in its metadata, a PNG, a text file named .jpg, a 3 MB "photo".
const FIX = fs.mkdtempSync( path.join( os.tmpdir(), 'sm-returns-' ) );
execSync( `python3 -I -c "
import sys
from PIL import Image
d = sys.argv[1]
Image.new('RGB', (2400, 1200), (200, 60, 40)).save(d + '/gps.jpg', 'JPEG', exif=b'Exif\\x00\\x00MM\\x00*\\x00\\x00\\x00\\x08${ MARK }')
Image.new('RGB', (300, 200), (20, 120, 200)).save(d + '/item.png', 'PNG')
" "${ FIX }"` );
fs.writeFileSync( path.join( FIX, 'fake.jpg' ), '<?php echo "not a picture"; ?>' );
fs.writeFileSync( path.join( FIX, 'big.jpg' ), Buffer.concat( [ fs.readFileSync( path.join( FIX, 'gps.jpg' ) ), Buffer.alloc( 3 * 1024 * 1024 ) ] ) );
const file = ( name, type ) => new Blob( [ fs.readFileSync( path.join( FIX, name ) ) ], { type } );

function newOrder( customer ) {
	const O = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php' ) ) );
	assert( O.order && O.alpha && O.beta, 'test order not split' );
	wpEval( `$o = wc_get_order(${ O.order }); $o->set_customer_id(${ customer }); $o->save();` );
	O.lines = json( `$map = []; foreach ([${ O.alpha },${ O.beta }] as $p) { foreach (wc_get_order($p)->get_items() as $id => $it) { $map[(int) $it->get_meta("_dokan_parent_order_item_id")] = [ "part" => $p, "part_item" => $id ]; } } $out = []; foreach (wc_get_order(${ O.order })->get_items() as $id => $it) { $out[$id] = ($map[$id] ?? []) + [ "qty" => $it->get_quantity() ]; } echo wp_json_encode($out);` );
	O.item = ( part ) => Number( Object.keys( O.lines ).find( ( k ) => O.lines[ k ].part === part ) );
	return O;
}
// Supplier part delivered (Completed) N days ago.
const deliver = ( part, daysAgo = 0 ) => wpEval( `$p = wc_get_order(${ part }); $p->update_status("completed"); $p = wc_get_order(${ part }); $p->set_date_completed(time() - ${ daysAgo } * 86400); $p->save();` );
const refund = ( order, item, qty ) => lastLine( wpEval( `wp_set_current_user(1); $o = wc_get_order(${ order }); $it = $o->get_item(${ item }); $t = round($it->get_total() / $it->get_quantity() * ${ qty }, 2); $r = wc_create_refund([ "order_id" => ${ order }, "amount" => $t, "line_items" => [ ${ item } => [ "qty" => ${ qty }, "refund_total" => $t, "refund_tax" => [] ] ], "reason" => "e2e", "refund_payment" => false, "restock_items" => false ]); echo is_wp_error($r) ? "ERR " . $r->get_error_message() : $r->get_id();` ) );
const photoDir = () => wpEval( 'echo trailingslashit( wp_upload_dir( null, false )["basedir"] ) . "supermall-returns-" . get_option( "supermall_return_photos_dir" );' );
const photoFiles = () => {
	const dir = photoDir().replace( /^.*\/wp-content\//, 'wp-content/' );
	return sh( `docker exec supermall-wordpress-1 sh -c 'ls ${ dir } 2>/dev/null || true'` ).split( '\n' ).filter( ( f ) => /\.jpg$/.test( f ) );
};

( async () => {
	const CUST = Number( wp( 'user get e2e-customer --field=ID' ) );
	const OTHER = Number( wp( 'user get e2e-other-customer --field=ID 2>/dev/null || true' ) || wp( 'user create e2e-other-customer e2e-other@example.test --role=customer --porcelain' ) );
	const ADMIN_EMAIL = wp( 'option get admin_email' );
	const SUP_A_EMAIL = wp( 'user get 2 --field=user_email' );
	const SUP_B_EMAIL = wp( 'user get 3 --field=user_email' );

	const O = newOrder( CUST );
	deliver( O.alpha, 1 );
	const view = `/my-account/view-order/${ O.order }/`;
	const C = session( CUST, [ 'supermall_request_' + O.order ] );
	const X = session( OTHER, [ 'supermall_request_' + O.order ] );
	const A = session( 2, [ 'supermall_request_' + O.order, 'supermall_request_decide_' + O.order, 'supermall_return_received_' + O.alpha ] );
	const B = session( 3, [ 'supermall_return_received_' + O.beta ] );
	const ADMIN = session( 1, [ 'supermall_request_decide_' + O.order, 'supermall_return_received_' + O.order ] );
	const aItem = O.item( O.alpha );
	const bItem = O.item( O.beta );
	const askReturn = ( who, qty, reason, note, photos = [], order = O.order, nonce = who.nonces[ 'supermall_request_' + O.order ] ) => {
		const fd = new FormData();
		fd.append( 'supermall_request_order', String( order ) );
		fd.append( '_supermall_request_nonce', nonce || 'x' );
		fd.append( 'supermall_request_type', 'return' );
		for ( const [ k, v ] of Object.entries( qty ) ) {
			fd.append( `cancel_qty[${ k }]`, String( v ) );
		}
		fd.append( 'cancel_reason', reason );
		fd.append( 'cancel_note', note );
		for ( const [ name, type ] of photos ) {
			fd.append( 'return_photos[]', file( name, type ), name );
		}
		return send( who, 'POST', `/my-account/view-order/${ order }/`, fd );
	};
	const decide = ( who, request, decision, answer = '', back = true, order = O.order ) => req( who, 'POST', '/wp-admin/admin-post.php', {
		action: 'supermall_request_decision', order: String( order ), request: String( request ), decision, answer, ...( back ? { back: '1' } : {} ), _wpnonce: who.nonces[ 'supermall_request_decide_' + order ] || 'x',
	} );
	const requests = ( order = O.order ) => meta( order, '_supermall_requests' ) || [];
	const filesBefore = photoFiles().length;

	await check( 'customer page offers "Return items with a problem" for the delivered item only, with the deadline', async () => {
		const r = await req( C, 'GET', view );
		const sec = /<section class="supermall-requests"[\s\S]*?<\/section>/.exec( r.text );
		assert( sec, 'no section' );
		const form = /<form method="post" enctype="multipart\/form-data">[\s\S]*?<\/form>/.exec( sec[ 0 ] );
		assert( form, 'no return form' );
		assert( form[ 0 ].includes( `cancel_qty[${ aItem }]` ) && ! form[ 0 ].includes( `cancel_qty[${ bItem }]` ), 'wrong items' );
		assert( /You can ask for a return until/.test( form[ 0 ] ) && /Arrived damaged/.test( form[ 0 ] ) && ! /changed my mind/i.test( form[ 0 ] ), 'text/reasons' );
		for ( const leak of SUPPLIER_LEAKS ) {
			assert( ! sec[ 0 ].includes( leak ), 'shows ' + leak );
		}
		assert( sec[ 0 ].includes( `cancel_qty[${ bItem }]` ), 'beta (not sent) should still be cancellable' );
	} );
	await check( 'bad returns refused with a plain message; nothing saved and no photo kept', async () => {
		const jpg = [ 'gps.jpg', 'image/jpeg' ];
		for ( const [ qty, reason, note, photos, problem ] of [
			[ { [ aItem ]: 1 }, 'changed_mind', 'x', [], 'reason' ],
			[ { [ aItem ]: 1 }, 'damaged', '', [], 'details' ],
			[ { [ bItem ]: 1 }, 'damaged', 'Broken', [], 'return_qty' ],
			[ { [ aItem ]: 3 }, 'damaged', 'Broken', [], 'return_qty' ],
			[ { [ aItem ]: 1 }, 'damaged', 'Broken', [ jpg, jpg, jpg, jpg ], 'photo_count' ],
			[ { [ aItem ]: 1 }, 'damaged', 'Broken', [ jpg, [ 'fake.jpg', 'image/jpeg' ] ], 'photo_type' ],
			[ { [ aItem ]: 1 }, 'damaged', 'Broken', [ [ 'big.jpg', 'image/jpeg' ] ], 'photo_size' ],
		] ) {
			const r = await askReturn( C, qty, reason, note, photos );
			assert.strictEqual( flag( r.location, 'supermall_request_error' ), problem, `${ reason } ${ JSON.stringify( qty ) } ${ photos.length } → ${ r.status } ${ r.location }` );
		}
		assert.deepStrictEqual( requests(), [] );
		assert.strictEqual( photoFiles().length, filesBefore, 'photos kept from refused requests' );
		const page = await req( C, 'GET', view + '?supermall_request_error=photo_type' );
		assert( /Photos must be JPEG, PNG or WebP/.test( page.text ), 'message' );
	} );
	await check( 'another customer, a supplier and a guest cannot ask for a return', async () => {
		for ( const who of [ X, A, GUEST ] ) {
			const r = await askReturn( who, { [ aItem ]: 1 }, 'damaged', 'Broken' );
			assert.strictEqual( r.status, 403, 'status ' + r.status );
		}
		assert.deepStrictEqual( requests(), [] );
	} );
	let before = mailFiles();
	let photos = [];
	await check( 'return with 2 photos: saved, photos re-saved as JPEG without metadata, customer + admin emailed', async () => {
		const r = await askReturn( C, { [ aItem ]: 1 }, 'damaged', 'The bag was torn open', [ [ 'gps.jpg', 'image/jpeg' ], [ 'item.png', 'image/png' ] ] );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent', r.location );
		const list = requests();
		assert.strictEqual( list.length, 1 );
		assert.deepStrictEqual( [ list[ 0 ].type, list[ 0 ].status, list[ 0 ].items, list[ 0 ].reason ], [ 'return', 'requested', { [ aItem ]: 1 }, 'damaged' ] );
		photos = list[ 0 ].photos;
		assert.strictEqual( photos.length, 2 );
		assert( photos.every( ( p ) => /^[a-f0-9]{32}\.jpg$/.test( p ) ), 'names' );
		assert.strictEqual( photoFiles().length, filesBefore + 2 );
		const dir = photoDir().replace( /^.*\/wp-content\//, 'wp-content/' );
		for ( const p of photos ) {
			const bytes = execSync( `docker exec supermall-wordpress-1 cat ${ dir }/${ p }` );
			assert.strictEqual( bytes.slice( 0, 2 ).toString( 'hex' ), 'ffd8', 'not a JPEG' );
			assert( ! bytes.includes( MARK ) && ! bytes.includes( 'Exif' ), 'metadata kept' );
		}
		const dims = wpEval( `$s = getimagesize("${ photoDir() }/${ photos[ 0 ] }"); echo $s[0] . "x" . $s[1];` );
		assert.strictEqual( dims, '1600x800', 'not shrunk: ' + dims );
		assert.strictEqual( meta( O.order, '_supermall_open_request' ), '1' );
		assert.strictEqual( audits( O.order, 'request_made' ), 1 );
		const cm = newMail( before, CUSTOMER_EMAIL );
		assert.strictEqual( cm.length, 1, 'customer emails ' + cm.length );
		assert( /received your return request/.test( cm[ 0 ].subject ), cm[ 0 ].subject );
		const am = newMail( before, ADMIN_EMAIL );
		assert.strictEqual( am.length, 1, 'admin emails ' + am.length );
		assert( /New return request/.test( am[ 0 ].subject ) && /2 photos attached/.test( am[ 0 ].message ) && am[ 0 ].message.includes( 'The bag was torn open' ), 'admin email' );
		const page = await req( C, 'GET', view );
		assert( /Return request 1/.test( page.text ) && /2 photos sent/.test( page.text ) && /Waiting for review/.test( page.text ), 'customer page' );
		assert( ! /Send return request/.test( page.text ), 'second form while waiting' );
	} );
	await check( 'photos: admin and the item\'s supplier see them; the other supplier, the customer, other users and guests get 404', async () => {
		const url = ( p ) => `/?supermall_return_photo=${ p }&order=${ O.order }`;
		for ( const who of [ ADMIN, A ] ) {
			const r = await req( who, 'GET', url( photos[ 0 ] ) );
			assert( r.status === 200 && r.type === 'image/jpeg' && r.buf.slice( 0, 2 ).toString( 'hex' ) === 'ffd8', 'allowed viewer ' + r.status );
		}
		for ( const who of [ B, C, X, GUEST ] ) {
			assert.strictEqual( ( await req( who, 'GET', url( photos[ 0 ] ) ) ).status, 404 );
		}
		assert.strictEqual( ( await req( ADMIN, 'GET', `/?supermall_return_photo=../../wp-config.php&order=${ O.order }` ) ).status, 404 );
		assert.strictEqual( ( await req( ADMIN, 'GET', `/?supermall_return_photo=${ 'a'.repeat( 32 ) }.jpg&order=${ O.order }` ) ).status, 404 );
		const other = newOrder( CUST );
		assert.strictEqual( ( await req( ADMIN, 'GET', `/?supermall_return_photo=${ photos[ 0 ] }&order=${ other.order }` ) ).status, 404, 'photo found through another order' );
	} );
	await check( 'admin queue shows the return with photos and the "item comes back" choice; suppliers cannot decide', async () => {
		const r = await req( ADMIN, 'GET', FUL + `&tab=requests&order=${ O.order }` );
		const row = new RegExp( `<tr id="sm-request-${ O.order }-1">[\\s\\S]*?</tr>` ).exec( r.text );
		assert( row, 'row' );
		assert( /Return 1/.test( row[ 0 ] ) && /Arrived damaged/.test( row[ 0 ] ) && ( row[ 0 ].match( /supermall_return_photo=/g ) || [] ).length >= 2 && /name="back" value="1" checked/.test( row[ 0 ] ), 'row content' );
		const d = await decide( A, 1, 'approve' );
		assert( ! ( d.location || '' ).includes( 'request_approved' ), 'supplier decided' );
		assert.strictEqual( requests()[ 0 ].status, 'requested' );
	} );
	before = mailFiles();
	await check( 'approve (item comes back): customer told about the collection, the right supplier emailed, supplier sees photos and "Mark return received"', async () => {
		const r = await decide( ADMIN, 1, 'approve', '', true );
		assert.strictEqual( flag( r.location, 'done' ), 'request_approved' );
		const req1 = requests()[ 0 ];
		assert.deepStrictEqual( [ req1.status, req1.back ], [ 'approved', true ] );
		const cm = newMail( before, CUSTOMER_EMAIL );
		assert.strictEqual( cm.length, 1 );
		assert( /return for order/.test( cm[ 0 ].subject ) && /arrange the collection/.test( cm[ 0 ].message ) && /GCash, Maya or bank/.test( cm[ 0 ].message ), 'customer email (COD)' );
		for ( const leak of SUPPLIER_LEAKS.concat( [ `#${ O.alpha }` ] ) ) {
			assert( ! cm[ 0 ].message.includes( leak ), 'customer email shows ' + leak );
		}
		const sm = newMail( before, SUP_A_EMAIL );
		assert.strictEqual( sm.length, 1, 'supplier emails ' + sm.length );
		assert( /coming back/.test( sm[ 0 ].subject ) && ! sm[ 0 ].message.includes( CUSTOMER_EMAIL ) && ! sm[ 0 ].message.includes( 'supermall_return_photo' ), 'supplier email' );
		assert.strictEqual( newMail( before, SUP_B_EMAIL ).length, 0 );
		const v = await req( session( 2 ), 'GET', `/dashboard/orders/?order_id=${ O.alpha }` );
		assert( /id="supermall-returns"/.test( v.text ) && /Coming back to you/.test( v.text ) && /Mark return received/.test( v.text ) && /supermall_return_photo=/.test( v.text ), 'supplier view' );
		const vb = await req( session( 3 ), 'GET', `/dashboard/orders/?order_id=${ O.beta }` );
		assert( ! /supermall-returns/.test( vb.text ), 'other supplier sees the return' );
		const page = await req( C, 'GET', view );
		assert( /we will contact you to collect the item/.test( page.text ), 'customer state' );
	} );
	before = mailFiles();
	await check( 'only the item\'s supplier can mark it received; then customer and admin are emailed', async () => {
		const wrongPart = await req( B, 'POST', `/dashboard/orders/?order_id=${ O.beta }`, { supermall_return_part: String( O.beta ), supermall_return_received: '1', _supermall_return_nonce: B.nonces[ 'supermall_return_received_' + O.beta ] } );
		assert.strictEqual( flag( wrongPart.location, 'supermall_done' ), 'return_invalid', 'beta marked it: ' + wrongPart.location );
		const borrowed = await req( B, 'POST', `/dashboard/orders/?order_id=${ O.alpha }`, { supermall_return_part: String( O.alpha ), supermall_return_received: '1', _supermall_return_nonce: B.nonces[ 'supermall_return_received_' + O.beta ] } );
		assert.strictEqual( borrowed.status, 403 );
		const cust = await req( C, 'POST', `/dashboard/orders/?order_id=${ O.alpha }`, { supermall_return_part: String( O.alpha ), supermall_return_received: '1', _supermall_return_nonce: 'x' } );
		assert( requests()[ 0 ].status === 'approved', 'customer marked it ' + cust.status );
		const r = await req( A, 'POST', `/dashboard/orders/?order_id=${ O.alpha }`, { supermall_return_part: String( O.alpha ), supermall_return_received: '1', _supermall_return_nonce: A.nonces[ 'supermall_return_received_' + O.alpha ] } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'return_received' );
		assert.strictEqual( requests()[ 0 ].status, 'received' );
		assert.strictEqual( audits( O.order, 'return_received' ), 1 );
		const cm = newMail( before, CUSTOMER_EMAIL );
		assert( cm.length === 1 && /received your returned item/.test( cm[ 0 ].subject ), 'customer email' );
		const am = newMail( before, ADMIN_EMAIL );
		assert( am.length === 1 && /refund it/.test( am[ 0 ].subject ), 'admin email' );
		const again = await req( A, 'POST', `/dashboard/orders/?order_id=${ O.alpha }`, { supermall_return_part: String( O.alpha ), supermall_return_received: '1', _supermall_return_nonce: A.nonces[ 'supermall_return_received_' + O.alpha ] } );
		assert.strictEqual( flag( again.location, 'supermall_done' ), 'return_invalid', 'marked twice' );
		const q = await req( ADMIN, 'GET', FUL + `&tab=requests&order=${ O.order }` );
		assert( /Item received: refund it/.test( q.text ), 'admin state' );
	} );
	await check( 'refunding the item closes the return; supplier shows "(1 refunded)" and "Refunded to the customer"', async () => {
		assert( Number( refund( O.order, aItem, 1 ) ) > 0 );
		assert.strictEqual( requests()[ 0 ].status, 'refunded' );
		assert.strictEqual( meta( O.order, '_supermall_open_request' ), '' );
		const v = await req( session( 2 ), 'GET', `/dashboard/orders/?order_id=${ O.alpha }` );
		assert( /\(1 refunded\)/.test( v.text ) && /Refunded to the customer/.test( v.text ) && ! /Mark return received/.test( v.text ), 'supplier view' );
		const page = await req( C, 'GET', view );
		assert( /Returned and refunded/.test( page.text ), 'customer state' );
	} );
	before = mailFiles();
	await check( 'missing item approved without collection: no supplier email, ready to refund, refund closes it', async () => {
		const r = await askReturn( C, { [ aItem ]: 1 }, 'missing_item', 'Only one bag arrived' );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		const d = await decide( ADMIN, 2, 'approve', '', false );
		assert.strictEqual( flag( d.location, 'done' ), 'request_approved' );
		assert.deepStrictEqual( [ requests()[ 1 ].status, requests()[ 1 ].back ], [ 'approved', false ] );
		assert.strictEqual( newMail( before, SUP_A_EMAIL ).length, 0, 'supplier emailed' );
		const cm = newMail( before, CUSTOMER_EMAIL ).filter( ( m ) => /is approved/.test( m.subject ) );
		assert( cm.length === 1 && /do not need to send anything back/.test( cm[ 0 ].message ), 'customer email' );
		const q = await req( ADMIN, 'GET', FUL + `&tab=requests&order=${ O.order }` );
		assert( /Approved: refund it/.test( q.text ) && ! /Mark item received/.test( q.text ), 'admin state' );
		assert( Number( refund( O.order, aItem, 1 ) ) > 0 );
		assert.strictEqual( requests()[ 1 ].status, 'refunded' );
	} );

	// ---- Window, refunds meanwhile, admin "received", deleting the order ----
	const L = newOrder( CUST );
	deliver( L.alpha, 8 );
	await check( 'delivered 8 days ago: no return form and a forged request is refused', async () => {
		const CL = session( CUST, [ 'supermall_request_' + L.order ] );
		const page = await req( CL, 'GET', `/my-account/view-order/${ L.order }/` );
		assert( ! /Return items with a problem/.test( page.text ), 'form shown' );
		const r = await askReturn( CL, { [ L.item( L.alpha ) ]: 1 }, 'damaged', 'Late', [], L.order, CL.nonces[ 'supermall_request_' + L.order ] );
		assert.strictEqual( flag( r.location, 'supermall_request_error' ), 'return_qty' );
		assert.deepStrictEqual( requests( L.order ), [] );
	} );
	const M = newOrder( CUST );
	deliver( M.alpha, 2 );
	deliver( M.beta, 0 );
	await check( 'refunded before approval → "not possible any more"; admin can mark received; deleting the order deletes its photos', async () => {
		const CM = session( CUST, [ 'supermall_request_' + M.order ] );
		const AD = session( 1, [ 'supermall_request_decide_' + M.order, 'supermall_return_received_' + M.order ] );
		const ai = M.item( M.alpha );
		const bi = M.item( M.beta );
		let r = await askReturn( CM, { [ ai ]: 2 }, 'defective', 'Does not work', [ [ 'item.png', 'image/png' ] ], M.order, CM.nonces[ 'supermall_request_' + M.order ] );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		assert( Number( refund( M.order, ai, 1 ) ) > 0 );
		let d = await decide( AD, 1, 'approve', '', true, M.order );
		assert.strictEqual( flag( d.location, 'done' ), 'request_too_late' );
		d = await decide( AD, 1, 'refuse', 'We already refunded one bag; please ask again for the other.', true, M.order );
		assert.strictEqual( flag( d.location, 'done' ), 'request_refused' );
		r = await askReturn( CM, { [ bi ]: 1 }, 'wrong_item', 'Wrong flavour', [ [ 'gps.jpg', 'image/jpeg' ] ], M.order, CM.nonces[ 'supermall_request_' + M.order ] );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		d = await decide( AD, 2, 'approve', 'Courier will call you.', true, M.order );
		assert.strictEqual( flag( d.location, 'done' ), 'request_approved' );
		const rc = await req( AD, 'POST', '/wp-admin/admin-post.php', { action: 'supermall_return_received', order: String( M.order ), request: '2', _wpnonce: AD.nonces[ 'supermall_return_received_' + M.order ] } );
		assert.strictEqual( flag( rc.location, 'done' ), 'request_received' );
		assert.strictEqual( requests( M.order )[ 1 ].status, 'received' );
		const mine = requests( M.order ).flatMap( ( q ) => q.photos );
		assert.strictEqual( mine.length, 2 );
		const count = photoFiles().length;
		wpEval( `wp_set_current_user(1); foreach (wc_get_order(${ M.order })->get_refunds() as $x) { $x->delete(true); } foreach ([${ M.alpha },${ M.beta }] as $p) { wc_get_order($p)->delete(true); } wc_get_order(${ M.order })->delete(true);` );
		assert.strictEqual( photoFiles().length, count - 2, 'photos left after the order was deleted' );
	} );

	// ---- Single-supplier order: Dokan does not split it, so the order itself is the supplier's part ----
	const S = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php 165 0' ) ) );
	await check( 'single-supplier (unsplit) order: supplier sees the return and photo, marks it received; others refused', async () => {
		assert( S.order && S.alpha === S.order && ! S.beta, 'expected an unsplit order: ' + JSON.stringify( S ) );
		wpEval( `$o = wc_get_order(${ S.order }); $o->set_customer_id(${ CUST }); $o->save();` );
		deliver( S.order, 1 );
		const sItem = Number( Object.keys( json( `echo wp_json_encode( array_flip( array_keys( wc_get_order(${ S.order })->get_items() ) ) );` ) )[ 0 ] );
		const CS = session( CUST, [ 'supermall_request_' + S.order ] );
		const AS = session( 2, [ 'supermall_return_received_' + S.order ] );
		const BS = session( 3, [ 'supermall_return_received_' + S.order ] );
		const ADS = session( 1, [ 'supermall_request_decide_' + S.order ] );
		const mails = mailFiles();
		let r = await askReturn( CS, { [ sItem ]: 1 }, 'damaged', 'Torn bag', [ [ 'item.png', 'image/png' ] ], S.order, CS.nonces[ 'supermall_request_' + S.order ] );
		assert.strictEqual( flag( r.location, 'supermall_request' ), 'sent' );
		const d = await decide( ADS, 1, 'approve', '', true, S.order );
		assert.strictEqual( flag( d.location, 'done' ), 'request_approved' );
		const sm = newMail( mails, SUP_A_EMAIL );
		assert( sm.length === 1 && /coming back/.test( sm[ 0 ].subject ) && ! sm[ 0 ].message.includes( CUSTOMER_EMAIL ), 'supplier email' );
		const v = await req( AS, 'GET', `/dashboard/orders/?order_id=${ S.order }` );
		assert( /id="supermall-returns"/.test( v.text ) && /Coming back to you/.test( v.text ) && /Mark return received/.test( v.text ), 'supplier returns panel' );
		const photo = requests( S.order )[ 0 ].photos[ 0 ];
		const url = `/?supermall_return_photo=${ photo }&order=${ S.order }`;
		assert( v.text.includes( `supermall_return_photo=${ photo }` ), 'photo link' );
		assert.strictEqual( ( await req( AS, 'GET', url ) ).status, 200, 'supplier photo' );
		assert.strictEqual( ( await req( BS, 'GET', url ) ).status, 404, 'other supplier photo' );
		assert.strictEqual( ( await req( CS, 'GET', url ) ).status, 404, 'customer photo' );
		const vb = await req( BS, 'GET', `/dashboard/orders/?order_id=${ S.order }` );
		assert( ! /supermall-returns/.test( vb.text ), 'other supplier sees the return' );
		const wrong = await req( BS, 'POST', `/dashboard/orders/?order_id=${ S.order }`, { supermall_return_part: String( S.order ), supermall_return_received: '1', _supermall_return_nonce: BS.nonces[ 'supermall_return_received_' + S.order ] } );
		assert.strictEqual( wrong.status, 403, 'other supplier marked it' );
		assert.strictEqual( requests( S.order )[ 0 ].status, 'approved' );
		r = await req( AS, 'POST', `/dashboard/orders/?order_id=${ S.order }`, { supermall_return_part: String( S.order ), supermall_return_received: '1', _supermall_return_nonce: AS.nonces[ 'supermall_return_received_' + S.order ] } );
		assert.strictEqual( flag( r.location, 'supermall_done' ), 'return_received' );
		assert.strictEqual( requests( S.order )[ 0 ].status, 'received' );
	} );

	fs.rmSync( FIX, { recursive: true, force: true } );
	const failed = results.filter( ( r ) => r[ 0 ] !== 'PASS' );
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	console.log( failed.length ? `RETURNS E2E: FAIL (${ failed.length } of ${ results.length })` : `RETURNS E2E: PASS (${ results.length } checks)` );
	process.exit( failed.length ? 1 : 0 );
} )();
