/**
 * Phase 8 step 2 end-to-end checks against the LOCAL Docker store (never the live site): cookie consent and analytics.
 * Run with: bash tests/e2e/run.sh (it activates WP Consent API and Google Analytics for WooCommerce, runs
 * docker/seed/consent-setup.php and passes SM_WP and SM_CONSENT in).
 * The browser blocks and records every request that leaves localhost, so nothing reaches Google; the tests read
 * what would have been sent from the page's dataLayer.
 */
const { chromium, devices } = require( 'playwright' );
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );

const BASE = process.env.SM_BASE || 'http://localhost:8080';
if ( ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( BASE ) ) {
	throw new Error( 'Refusing to run against a non-local site: ' + BASE );
}
const WP = process.env.SM_WP;
const CFG = JSON.parse( process.env.SM_CONSENT || '{}' );
assert( WP && CFG.product, 'run via tests/e2e/run.sh' );

const wp = ( args ) => execSync( `${ WP } ${ args }`, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const wpEval = ( php ) => wp( `eval '${ php.replace( /'/g, "'\\''" ) }'` ).split( '\n' ).pop();
const results = [];
async function check( name, fn ) {
	try {
		await fn();
		results.push( [ 'PASS', name ] );
	} catch ( e ) {
		results.push( [ 'FAIL', name, e.message.split( '\n' ).slice( 0, 6 ).join( ' | ' ) ] );
	}
}

const TRACKING_COOKIE = /^(_ga|_gid|_gat|_gcl|_fbp|_fbc|_clck|_clsk|sbjs_)/;
const PAGES = [ '/', '/shop/', new URL( CFG.category ).pathname, new URL( CFG.url ).pathname, '/cart/', '/checkout/', '/my-account/' ];

/** A browser context that blocks and records every request leaving localhost. */
async function visitor( b, opts = {} ) {
	const ctx = await b.newContext( { viewport: { width: 1280, height: 900 }, ...opts } );
	ctx.outside = [];
	await ctx.route( '**/*', ( r ) => {
		const u = r.request().url();
		if ( u.startsWith( BASE ) || u.startsWith( 'data:' ) || u.startsWith( 'blob:' ) ) {
			return r.continue();
		}
		ctx.outside.push( u );
		return r.abort();
	} );
	const p = await ctx.newPage();
	p.errs = [];
	p.on( 'pageerror', ( e ) => p.errs.push( e.message ) );
	return { ctx, p };
}
async function go( p, path ) {
	await p.goto( BASE + path, { waitUntil: 'load', timeout: 60000 } );
	await p.waitForTimeout( 1200 );
}
const cookieNames = async ( ctx ) => ( await ctx.cookies() ).map( ( c ) => c.name );
const tracking = async ( ctx ) => ( await cookieNames( ctx ) ).filter( ( n ) => TRACKING_COOKIE.test( n ) );
const dataLayer = ( p ) => p.evaluate( () => JSON.stringify( ( window.dataLayer || [] ).map( ( a ) => Array.from( a ) ) ) ).then( JSON.parse );
const google = ( ctx ) => ctx.outside.filter( ( u ) => /google|doubleclick/.test( u ) );
const consentCalls = ( dl, kind ) => dl.filter( ( a ) => a[ 0 ] === 'consent' && a[ 1 ] === kind ).map( ( a ) => a[ 2 ] );
const events = ( dl, name ) => dl.filter( ( a ) => a[ 0 ] === 'event' && a[ 1 ] === name ).map( ( a ) => a[ 2 ] || {} );

async function fillCheckout( p, email ) {
	await go( p, '/checkout/' );
	await p.waitForSelector( '#email', { timeout: 30000 } );
	await p.fill( '#email', email );
	await p.fill( '#shipping-first_name', 'Consenta' );
	await p.fill( '#shipping-last_name', 'Rivera' );
	await p.fill( '#shipping-address_1', '7 Mabini St' );
	await p.fill( '#shipping-city', 'Quezon City' );
	await p.selectOption( '#shipping-state', { label: 'Metro Manila' } );
	await p.fill( '#shipping-postcode', '1100' );
	await p.fill( '#shipping-phone', '09175550123' );
	await p.fill( '#shipping-supermall-barangay', 'Poblacion' );
	await p.waitForTimeout( 3500 );
	await p.check( 'input[name="radio-control-wc-payment-method-options"][value="cod"]' );
	await p.waitForTimeout( 800 );
}
async function placeOrder( p ) {
	await p.click( '.wc-block-components-checkout-place-order-button' );
	await p.waitForURL( /order-received/, { timeout: 60000 } );
	await p.waitForTimeout( 1500 );
	return parseInt( p.url().match( /order-received\/(\d+)/ )[ 1 ], 10 );
}
const orderMeta = ( id ) => JSON.parse( wpEval( `$o = wc_get_order( ${ id } ); $m = array(); foreach ( $o->get_meta_data() as $d ) { $m[ $d->key ] = $d->value; } echo wp_json_encode( array( "total" => $o->get_total(), "number" => $o->get_order_number(), "meta" => $m ) );` ) );

( async () => {
	const b = await chromium.launch();

	await check( 'no choice yet: banner shown; on every page nothing from Google loads and no tracking cookie is set', async () => {
		const { ctx, p } = await visitor( b );
		for ( const path of PAGES ) {
			await go( p, path );
			assert( await p.isVisible( '#sm-consent' ), 'banner not shown on ' + path );
		}
		assert.deepStrictEqual( ctx.outside, [], 'outside requests: ' + ctx.outside.join( ' ' ) );
		assert.deepStrictEqual( await tracking( ctx ), [] );
		assert( ! ( await cookieNames( ctx ) ).some( ( n ) => n.startsWith( 'wp_consent_' ) ), 'a choice was stored without asking' );
		await go( p, new URL( CFG.url ).pathname );
		const html = await p.content();
		assert.match( html, /<script type="text\/plain" data-sm-consent="statistics"[^>]*data-sm-src="https:\/\/www\.googletagmanager\.com\/gtag\/js\?id=G-TEST000000"/ );
		assert.doesNotMatch( html, /<script[^>]* src="https:\/\/www\.googletagmanager/ );
		const dl = await dataLayer( p );
		const defaults = consentCalls( dl, 'default' );
		assert.strictEqual( defaults.length, 1 );
		assert.deepStrictEqual( defaults[ 0 ], { wait_for_update: 500, analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' } );
		assert.strictEqual( wpEval( 'echo get_option( "woocommerce_google_analytics_settings" )["ga_support_display_advertising"];' ), 'no', 'advertising features not forced off' );
		assert.deepStrictEqual( p.errs, [] );
		await ctx.close();
	} );

	await check( 'banner: plain text, Privacy Policy link when published, only the "Analytics" choice, boxes unticked, no supplier', async () => {
		const { ctx, p } = await visitor( b );
		await go( p, '/' );
		const text = await p.innerText( '#sm-consent' );
		assert.match( text, /Cookies on / );
		assert.match( text, /Nothing optional is used until you choose/ );
		for ( const leak of CFG.leaks ) {
			assert( ! text.includes( leak ), 'supplier in banner: ' + leak );
		}
		assert.strictEqual( await p.$$eval( '#sm-consent a[href]', ( a ) => a.length ), CFG.privacy ? 1 : 0 );
		await p.click( '[data-sm-consent-action="settings"]' );
		assert.deepStrictEqual( await p.$$eval( '[data-sm-cat]', ( els ) => els.map( ( e ) => [ e.dataset.smCat, e.checked ] ) ), [ [ 'statistics', false ] ] );
		assert.strictEqual( await p.evaluate( () => document.activeElement && document.activeElement.dataset.smCat ), 'statistics', 'focus not moved to the first choice' );
		assert.strictEqual( await p.getAttribute( '[data-sm-consent-action="settings"]', 'aria-expanded' ), 'true' );
		await ctx.close();
	} );

	await check( 'keyboard only: Tab reaches the buttons and Enter on "Reject" saves the choice', async () => {
		const { ctx, p } = await visitor( b );
		await go( p, '/' );
		await p.focus( '[data-sm-consent-action="reject"]' );
		const focusable = await p.$$eval( '#sm-consent button:not([hidden])', ( els ) => els.map( ( e ) => e.tabIndex >= 0 ) );
		assert( focusable.every( Boolean ) && focusable.length === 3, 'buttons not all focusable' );
		await p.keyboard.press( 'Enter' );
		await p.waitForTimeout( 500 );
		assert( ! ( await p.isVisible( '#sm-consent' ) ) );
		assert( ( await ctx.cookies() ).some( ( c ) => c.name === 'wp_consent_statistics' && c.value === 'deny' ) );
		await ctx.close();
	} );

	await check( 'phone: banner fits the screen, buttons at least 44 px, no sideways scrolling', async () => {
		const { ctx, p } = await visitor( b, { ...devices[ 'iPhone 13' ] } );
		await go( p, new URL( CFG.url ).pathname );
		const box = await p.$eval( '#sm-consent', ( e ) => {
			const r = e.getBoundingClientRect();
			return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, vw: window.innerWidth, vh: window.innerHeight };
		} );
		assert( box.top >= 0 && box.bottom <= box.vh && box.left >= 0 && box.right <= box.vw, 'banner off screen ' + JSON.stringify( box ) );
		const heights = await p.$$eval( '#sm-consent button:not([hidden])', ( els ) => els.map( ( e ) => e.getBoundingClientRect().height ) );
		assert( heights.every( ( h ) => h >= 44 ), 'small buttons ' + heights );
		assert.strictEqual( await p.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ), 0 );
		await ctx.close();
	} );

	await check( '"Reject": same as no choice on every page (no Google, no tracking cookie), banner stays closed, "Cookie settings" reopens it', async () => {
		const { ctx, p } = await visitor( b );
		await go( p, '/' );
		await p.click( '[data-sm-consent-action="reject"]' );
		for ( const path of PAGES ) {
			await go( p, path );
			assert( ! ( await p.isVisible( '#sm-consent' ) ), 'banner shown again on ' + path );
		}
		assert.deepStrictEqual( ctx.outside, [] );
		assert.deepStrictEqual( await tracking( ctx ), [] );
		const dl = await dataLayer( p );
		assert( consentCalls( dl, 'update' ).every( ( u ) => u.analytics_storage !== 'granted' ), 'consent granted after Reject' );
		await p.click( '[data-sm-consent-open]' );
		assert( await p.isVisible( '#sm-consent-choices' ) );
		await ctx.close();
	} );

	let acceptedOrder = 0;
	const acceptEmail = `consent-yes-${ Date.now() }@example.test`;
	await check( '"Accept": Google tag starts, consent "granted", order attribution starts; next pages start it straight away', async () => {
		const { ctx, p } = await visitor( b );
		await go( p, new URL( CFG.url ).pathname );
		await p.click( '[data-sm-consent-action="accept"]' );
		await p.waitForTimeout( 1500 );
		assert.strictEqual( google( ctx ).filter( ( u ) => u.includes( 'gtag/js?id=G-TEST000000' ) ).length, 1, 'Google tag not started once' );
		const dl = await dataLayer( p );
		assert( consentCalls( dl, 'update' ).some( ( u ) => u.analytics_storage === 'granted' ), 'no consent update' );
		assert( ( await tracking( ctx ) ).some( ( n ) => n.startsWith( 'sbjs_' ) ), 'order attribution not started' );
		assert( ! ( await p.isVisible( '#sm-consent' ) ) );
		const before = google( ctx ).length;
		await go( p, '/shop/' );
		assert( google( ctx ).length > before, 'Google tag not started on the next page' );
		assert( ! ( await p.isVisible( '#sm-consent' ) ) );
		ctx.consented = p;
		module.exports.acceptCtx = ctx;
	} );

	await check( 'events after "Accept": view_item, add_to_cart, begin_checkout, purchase = order total in PHP; no customer details, supplier or cost', async () => {
		const ctx = module.exports.acceptCtx;
		assert( ctx, 'previous check failed' );
		const p = ctx.consented;
		await go( p, new URL( CFG.url ).pathname );
		let dl = await dataLayer( p );
		const view = events( dl, 'view_item' );
		assert.strictEqual( view.length, 1, 'view_item' );
		assert.strictEqual( String( view[ 0 ].items[ 0 ].item_id ), String( CFG.product ) );
		await p.click( 'form.cart button[type="submit"], .single_add_to_cart_button' );
		await p.waitForTimeout( 3000 );
		dl = await dataLayer( p );
		const all = [ ...dl ];
		assert( events( dl, 'add_to_cart' ).length >= 1, 'add_to_cart' );
		await fillCheckout( p, acceptEmail );
		dl = await dataLayer( p );
		all.push( ...dl );
		assert( events( dl, 'begin_checkout' ).length >= 1, 'begin_checkout' );
		acceptedOrder = await placeOrder( p );
		dl = await dataLayer( p );
		all.push( ...dl );
		const purchase = events( dl, 'purchase' );
		assert.strictEqual( purchase.length, 1, 'purchase' );
		const order = orderMeta( acceptedOrder );
		assert.strictEqual( Math.round( Number( purchase[ 0 ].value ) * 100 ), Math.round( Number( order.total ) * 100 ), 'purchase value ≠ order total' );
		assert.strictEqual( purchase[ 0 ].currency, 'PHP' );
		assert.strictEqual( String( purchase[ 0 ].transaction_id ), String( order.number ) );
		const sent = JSON.stringify( all );
		for ( const secret of [ acceptEmail, 'Consenta', 'Rivera', 'Mabini', '09175550123', '9175550123', 'Poblacion', CFG.cost, ...CFG.leaks ] ) {
			assert( ! sent.includes( secret ), 'tracking data contains: ' + secret );
		}
		assert( order.meta._wc_order_attribution_source_type, 'order attribution not saved with consent' );
		assert.deepStrictEqual( p.errs.filter( ( e ) => ! /gtag|googletagmanager/.test( e ) ), [] );
	} );

	await check( '"Cookie settings" → untick Analytics → Save: tracking cookies removed, page reloads, nothing from Google afterwards', async () => {
		const ctx = module.exports.acceptCtx;
		assert( ctx, 'previous check failed' );
		const p = ctx.consented;
		await go( p, '/shop/' );
		await p.click( '[data-sm-consent-open]' );
		assert.strictEqual( await p.isChecked( '[data-sm-cat="statistics"]' ), true, 'current choice not shown' );
		await p.uncheck( '[data-sm-cat="statistics"]' );
		await Promise.all( [ p.waitForNavigation( { timeout: 30000 } ), p.click( '[data-sm-consent-action="save"]' ) ] );
		await p.waitForTimeout( 1500 );
		assert.deepStrictEqual( await tracking( ctx ), [], 'tracking cookies left' );
		const before = ctx.outside.length;
		await go( p, new URL( CFG.url ).pathname );
		await go( p, '/' );
		assert.strictEqual( ctx.outside.length, before, 'requests after withdrawal: ' + ctx.outside.slice( before ).join( ' ' ) );
		assert( ( await ctx.cookies() ).some( ( c ) => c.name === 'wp_consent_statistics' && c.value === 'deny' ) );
		await ctx.close();
	} );

	await check( 'checkout works after "Reject": order placed, nothing from Google, no order attribution saved', async () => {
		const { ctx, p } = await visitor( b );
		await go( p, '/' );
		await p.click( '[data-sm-consent-action="reject"]' );
		await go( p, `/?add-to-cart=${ CFG.product }&quantity=1` );
		await fillCheckout( p, `consent-no-${ Date.now() }@example.test` );
		const id = await placeOrder( p );
		assert.deepStrictEqual( ctx.outside, [] );
		assert.deepStrictEqual( await tracking( ctx ), [] );
		const meta = orderMeta( id ).meta;
		assert( ! Object.keys( meta ).some( ( k ) => k.startsWith( '_wc_order_attribution_' ) ), 'attribution saved without consent: ' + Object.keys( meta ).filter( ( k ) => k.startsWith( '_wc_order' ) ) );
		await ctx.close();
	} );

	await check( 'without a GA4 ID and without order attribution nothing needs consent: no banner, no consent script', async () => {
		const ga = wpEval( 'echo wp_json_encode( get_option( "woocommerce_google_analytics_settings" ) );' );
		try {
			wpEval( '$s = get_option( "woocommerce_google_analytics_settings" ); $s["ga_id"] = ""; update_option( "woocommerce_google_analytics_settings", $s ); update_option( "woocommerce_feature_order_attribution_enabled", "no" );' );
			const r = await fetch( BASE + new URL( CFG.url ).pathname );
			const html = await r.text();
			assert.doesNotMatch( html, /data-sm-consent-banner|supermall-consent-js|googletagmanager/ );
		} finally {
			wpEval( `update_option( "woocommerce_google_analytics_settings", json_decode( ${ JSON.stringify( ga ) }, true ) ); update_option( "woocommerce_feature_order_attribution_enabled", "yes" );` );
		}
		const back = await ( await fetch( BASE + new URL( CFG.url ).pathname ) ).text();
		assert.match( back, /data-sm-consent-banner/, 'settings not restored' );
	} );

	await b.close();
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	const failed = results.filter( ( r ) => r[ 0 ] === 'FAIL' ).length;
	console.log( `CONSENT E2E: ${ failed ? 'FAIL (' + failed + ' of ' + results.length + ')' : 'PASS (' + results.length + ' checks)' }` );
	process.exit( failed ? 1 : 0 );
} )();
