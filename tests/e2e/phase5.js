/**
 * Phase 5 end-to-end checks against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh  (it prepares the store and passes the product IDs).
 * Covers: unified store (no supplier text), cart free-delivery note, delivery regions and fees,
 * PH address checks, Cash on Delivery limit (also on the server), one delivery line and one
 * customer email for a two-supplier order.
 */
const { chromium, devices } = require( 'playwright' );
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );

const BASE = process.env.SM_BASE || 'http://localhost:8080';
if ( ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( BASE ) ) {
	throw new Error( 'Refusing to run against a non-local site: ' + BASE );
}
const IDS = JSON.parse( process.env.SM_PRODUCTS || '{}' );
const A = IDS[ 'test-supplier-alpha' ];
const B = IDS[ 'test-supplier-beta' ];
assert( A && B, 'SM_PRODUCTS must list both test suppliers (run via tests/e2e/run.sh)' );
const LEAK = /Alpha Test Supplier|Beta Test Supplier|test-supplier|vendor|Sub Orders|Sold by|seller/i;
const WP = process.env.SM_WP; // WP-CLI command prefix, set by run.sh
const results = [];

async function check( name, fn ) {
	try {
		await fn();
		results.push( [ 'PASS', name ] );
	} catch ( e ) {
		results.push( [ 'FAIL', name, e.message.split( '\n' )[ 0 ] ] );
	}
}
const peso = ( n ) => '₱' + n.toLocaleString( 'en-PH', { minimumFractionDigits: 2 } );

async function cartPage( b, items, opts = { viewport: { width: 1280, height: 1000 } } ) {
	const ctx = await b.newContext( opts );
	const p = await ctx.newPage();
	p.errs = [];
	p.on( 'pageerror', ( e ) => p.errs.push( e.message ) );
	for ( const [ id, q ] of items ) {
		await p.goto( `${ BASE }/?add-to-cart=${ id }&quantity=${ q }` );
	}
	await p.goto( BASE + '/cart/' );
	await p.waitForSelector( '.wc-block-cart', { timeout: 30000 } );
	await p.waitForTimeout( 2000 );
	return p;
}
async function note( p ) {
	const n = await p.$( '.supermall-delivery-note:not([hidden])' );
	return n ? ( await n.innerText() ).trim() : '';
}
async function checkout( p, { state = 'Metro Manila', city = 'Quezon City', phone = '09171234567', email } = {} ) {
	await p.goto( BASE + '/checkout/' );
	await p.waitForSelector( '#email', { timeout: 30000 } );
	await p.waitForTimeout( 1500 );
	await p.fill( '#email', email || `e2e-${ Date.now() }@example.test` );
	await p.fill( '#shipping-first_name', 'Juan' );
	await p.fill( '#shipping-last_name', 'Dela Cruz' );
	await p.fill( '#shipping-address_1', '1 Rizal St' );
	await p.fill( '#shipping-city', city );
	await p.selectOption( '#shipping-state', { label: state } );
	await p.fill( '#shipping-postcode', '1100' );
	await p.fill( '#shipping-phone', phone );
	await p.fill( '#shipping-supermall-barangay', 'Poblacion' );
	await p.waitForTimeout( 3500 );
	return {
		rates: ( await p.$$eval( '.wc-block-components-shipping-rates-control', ( els ) => els.map( ( e ) => e.innerText.replace( /\s+/g, ' ' ) ) ) ).join( ' ' ),
		payments: await p.$$eval( 'input[name="radio-control-wc-payment-method-options"]', ( els ) => els.map( ( e ) => e.value ) ),
	};
}

( async () => {
	const b = await chromium.launch();

	await check( 'cart note: amount still needed, then free delivery', async () => {
		const p = await cartPage( b, [ [ A.id, 1 ] ] );
		assert.strictEqual( await note( p ), `Add ${ peso( 1500 - A.price ) } more to your cart for free delivery.` );
		const qty = Math.ceil( 1500 / A.price );
		await p.fill( '.wc-block-cart-item__quantity input', String( qty ) );
		await p.keyboard.press( 'Tab' );
		await p.waitForTimeout( 3500 );
		assert.strictEqual( await note( p ), 'Your order gets free delivery.' );
		assert.deepStrictEqual( p.errs, [] );
	} );

	await check( 'cart on phone: no sideways scrolling, note shown', async () => {
		const p = await cartPage( b, [ [ A.id, 1 ] ], { ...devices[ 'iPhone 13' ] } );
		assert.strictEqual( await p.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ), 0 );
		assert.ok( ( await note( p ) ).startsWith( 'Add ' ) );
	} );

	await check( 'NCR under ₱1,500: Standard delivery ₱100 only', async () => {
		const r = await checkout( await cartPage( b, [ [ A.id, 1 ] ] ) );
		assert.match( r.rates, /Standard delivery ₱100\.00/ );
		assert.doesNotMatch( r.rates, /Free delivery/ );
	} );

	await check( 'NCR from ₱1,500: Free delivery only', async () => {
		const r = await checkout( await cartPage( b, [ [ A.id, Math.ceil( 1500 / A.price ) ] ] ) );
		assert.match( r.rates, /Free delivery/ );
		assert.doesNotMatch( r.rates, /Standard delivery/ );
	} );

	await check( 'Visayas (Cebu): ₱200; Mindanao (fee not set): no options', async () => {
		assert.match( ( await checkout( await cartPage( b, [ [ A.id, 1 ] ] ), { state: 'Cebu', city: 'Cebu City' } ) ).rates, /₱200\.00/ );
		assert.match( ( await checkout( await cartPage( b, [ [ A.id, 1 ] ] ), { state: 'Davao del Sur', city: 'Davao City' } ) ).rates, /No shipping options/ );
	} );

	await check( 'landline number refused, no order', async () => {
		const p = await cartPage( b, [ [ A.id, 1 ] ] );
		await checkout( p, { phone: '0287654321' } );
		await p.click( '.wc-block-components-checkout-place-order-button' );
		await p.waitForTimeout( 5000 );
		assert.doesNotMatch( p.url(), /order-received/ );
	} );

	await check( 'Cash on Delivery up to ₱5,000 only (page and server)', async () => {
		const under = Math.floor( 5000 / B.price );
		assert.ok( ( await checkout( await cartPage( b, [ [ B.id, under ] ] ) ) ).payments.includes( 'cod' ) );
		const p = await cartPage( b, [ [ B.id, under + 1 ] ] );
		const r = await checkout( p );
		assert.ok( ! r.payments.includes( 'cod' ) );
		assert.match( await note( p ), /Cash on delivery is available for orders up to ₱5,000/ );
		const status = await p.evaluate( async () => {
			const nonce = ( window.wcBlocksMiddlewareConfig || {} ).storeApiNonce;
			const a = { first_name: 'Juan', last_name: 'Dela Cruz', address_1: '1 St', address_2: '', city: 'Quezon City', state: '00', postcode: '1100', country: 'PH', company: '', phone: '09171234567', 'supermall/barangay': 'Poblacion' };
			const res = await fetch( '/wp-json/wc/store/v1/checkout', { method: 'POST', headers: { 'Content-Type': 'application/json', Nonce: nonce }, body: JSON.stringify( { billing_address: { ...a, email: 'cap@example.test' }, shipping_address: a, payment_method: 'cod' } ) } );
			return res.status;
		} );
		assert.strictEqual( status, 400 );
	} );

	let orderId = 0;
	const email = `e2e-two-${ Date.now() }@example.test`;
	await check( 'two-supplier order: no supplier text, one delivery line', async () => {
		const p = await cartPage( b, [ [ A.id, 4 ], [ B.id, 2 ] ] );
		assert.doesNotMatch( await p.innerText( 'main' ), LEAK );
		const r = await checkout( p, { email } );
		assert.doesNotMatch( await p.innerText( 'main' ), LEAK );
		assert.strictEqual( ( r.rates.match( /Free delivery/g ) || [] ).length > 0, true );
		// Pick Cash on Delivery: locally PayMongo has dummy keys and may be listed first.
		await p.check( 'input[name="radio-control-wc-payment-method-options"][value="cod"]' );
		await p.waitForTimeout( 1000 );
		await p.click( '.wc-block-components-checkout-place-order-button' );
		await p.waitForURL( /order-received/, { timeout: 60000 } );
		assert.doesNotMatch( await p.innerText( 'main' ), LEAK );
		orderId = parseInt( p.url().match( /order-received\/(\d+)/ )[ 1 ], 10 );
	} );
	await b.close();

	if ( WP && orderId ) {
		await check( 'order record: one delivery line, split into supplier sub-orders', async () => {
			const out = execSync( `${ WP } eval '$o=wc_get_order(${ orderId }); echo count($o->get_shipping_methods())." ".count(dokan()->order->get_child_orders(${ orderId })?:[]);'` ).toString().trim().split( '\n' ).pop();
			assert.strictEqual( out, '1 2' );
		} );
		await check( 'customer gets one email for the order, no supplier text', async () => {
			const php = `$n=0;$leak=0;foreach(glob("/var/www/html/wp-content/uploads/mail-capture/*.json") as $f){$j=json_decode(file_get_contents($f),true);$to=is_array($j["to"])?implode(",",$j["to"]):$j["to"];if($to!=="${ email }")continue;$n++;if(preg_match("/Alpha Test Supplier|Beta Test Supplier|test-supplier|Sold by/i",$j["message"]))$leak++;}echo "$n $leak";`;
			const out = execSync( `docker exec supermall-wordpress-1 php -r '${ php }'` ).toString().trim();
			assert.strictEqual( out, '1 0', 'customer emails / with supplier text: ' + out );
		} );
	}

	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	const failed = results.filter( ( r ) => r[ 0 ] === 'FAIL' ).length;
	console.log( failed ? `PHASE 5 E2E: ${ failed } FAILED` : `PHASE 5 E2E: PASS (${ results.length } checks)` );
	process.exit( failed ? 1 : 0 );
} )();
