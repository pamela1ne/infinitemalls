/**
 * Phase 8 step 3 end-to-end checks against the LOCAL Docker store (never the live site): marketing emails (MailPoet).
 * Run with: bash tests/e2e/run.sh (it activates MailPoet, runs docker/seed/marketing-setup.php, which points MailPoet
 * at the local Mailpit catcher, and passes SM_WP and SM_MARKETING in).
 * Emails are read from Mailpit's API (http://localhost:8025). Nothing leaves this machine.
 */
const { chromium } = require( 'playwright' );
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );

const BASE = process.env.SM_BASE || 'http://localhost:8080';
const MAILPIT = process.env.SM_MAILPIT || 'http://localhost:8025';
if ( ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( BASE ) || ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( MAILPIT ) ) {
	throw new Error( 'Refusing to run against a non-local site: ' + BASE );
}
const WP = process.env.SM_WP;
const CFG = JSON.parse( process.env.SM_MARKETING || '{}' );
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

const RUN = Date.now();
const sq = ( s ) => s.replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' );
/** MailPoet's record for an address: { status, segments: {name: status} } or null. */
const subscriber = ( email ) => JSON.parse( wpEval( `global $wpdb; $p = $wpdb->prefix; $s = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, confirmed_at, confirmed_ip, subscribed_ip FROM {$p}mailpoet_subscribers WHERE email = %s", "${ sq( email ) }" ), ARRAY_A ); if ( ! $s ) { echo "null"; return; } $s["segments"] = $wpdb->get_results( $wpdb->prepare( "SELECT g.name, ss.status FROM {$p}mailpoet_subscriber_segment ss JOIN {$p}mailpoet_segments g ON g.id = ss.segment_id WHERE ss.subscriber_id = %d", $s["id"] ), OBJECT_K ); echo wp_json_encode( $s );` ) );
const setting = ( key ) => wpEval( `echo wp_json_encode( \\MailPoet\\Settings\\SettingsController::getInstance()->get( "${ key }" ) );` );

/** Mailpit: messages to an address, newest first, with text and HTML. */
async function mailsTo( email ) {
	const list = await ( await fetch( `${ MAILPIT }/api/v1/search?query=${ encodeURIComponent( 'to:"' + email + '"' ) }` ) ).json();
	const out = [];
	for ( const m of list.messages || [] ) {
		const full = await ( await fetch( `${ MAILPIT }/api/v1/message/${ m.ID }` ) ).json();
		out.push( { subject: full.Subject, text: full.Text || '', html: full.HTML || '', from: ( full.From || {} ).Address } );
	}
	return out;
}
const settle = ( ms = 2500 ) => new Promise( ( r ) => setTimeout( r, ms ) );
function noLeaks( mail ) {
	const body = mail.subject + '\n' + mail.text + '\n' + mail.html;
	for ( const leak of CFG.leaks ) {
		assert( ! body.includes( leak ), `supplier data "${ leak }" in email "${ mail.subject }"` );
	}
}

/** Blocks every request that leaves localhost. */
async function localOnly( ctx ) {
	await ctx.route( '**/*', ( r ) => ( r.request().url().startsWith( BASE ) || /^(data|blob):/.test( r.request().url() ) ? r.continue() : r.abort() ) );
}

/** A visitor who already answered the cookie banner ("Reject"), so it does not cover the page. */
async function visitor( b, cookies = [] ) {
	const ctx = await b.newContext( { viewport: { width: 1280, height: 900 } } );
	await ctx.addCookies( [ { name: 'wp_consent_statistics', value: 'deny', url: BASE }, ...cookies ] );
	await localOnly( ctx );
	const p = await ctx.newPage();
	p.errs = [];
	p.on( 'pageerror', ( e ) => p.errs.push( e.message ) );
	return { ctx, p };
}
async function go( p, path ) {
	await p.goto( BASE + path, { waitUntil: 'load', timeout: 60000 } );
	await p.waitForTimeout( 800 );
}
async function guestOrder( b, email, optIn ) {
	const { ctx, p } = await visitor( b );
	await go( p, new URL( CFG.url ).pathname );
	await p.click( '.single_add_to_cart_button' );
	await p.waitForTimeout( 1500 );
	await go( p, '/checkout/' );
	await p.waitForSelector( '#email', { timeout: 30000 } );
	await p.fill( '#email', email );
	await p.fill( '#shipping-first_name', 'Mara' );
	await p.fill( '#shipping-last_name', 'Santos' );
	await p.fill( '#shipping-address_1', '12 Rizal Ave' );
	await p.fill( '#shipping-city', 'Quezon City' );
	await p.selectOption( '#shipping-state', { label: 'Metro Manila' } );
	await p.fill( '#shipping-postcode', '1100' );
	await p.fill( '#shipping-phone', '09175550123' );
	await p.fill( '#shipping-supermall-barangay', 'Poblacion' );
	await p.waitForTimeout( 3500 );
	const box = p.getByLabel( CFG.optin );
	assert.strictEqual( await box.isChecked(), false, 'checkout opt-in box ticked by default' );
	if ( optIn ) {
		await box.check();
	}
	await p.check( 'input[name="radio-control-wc-payment-method-options"][value="cod"]' );
	await p.waitForTimeout( 800 );
	await p.click( '.wc-block-components-checkout-place-order-button' );
	await p.waitForURL( /order-received/, { timeout: 60000 } );
	await ctx.close();
}
async function register( b, email, optIn ) {
	const { ctx, p } = await visitor( b );
	await go( p, '/my-account/' );
	await p.fill( '#reg_email', email );
	if ( await p.isVisible( '#reg_password' ) ) {
		await p.fill( '#reg_password', 'Local-Test-Pass-' + RUN + '!' );
	}
	assert.strictEqual( await p.isChecked( '#mailpoet_subscribe_on_register' ), false, 'registration opt-in box ticked by default' );
	if ( optIn ) {
		await p.check( '#mailpoet_subscribe_on_register' );
	}
	await p.click( 'form.woocommerce-form-register button[type="submit"]' );
	await p.waitForLoadState( 'load' );
	await p.waitForTimeout( 1000 );
	await ctx.close();
}

( async () => {
	const b = await chromium.launch();

	await check( 'settings: as agreed (tracking partial, confirmation on, old customers off, WooCommerce emails untouched); back-in-stock needs a confirmation click', async () => {
		assert.deepStrictEqual( CFG.drift, [] );
		assert.strictEqual( wpEval( 'echo get_option( "woocommerce_customer_stock_notifications_require_double_opt_in" );' ), 'yes' );
		wp( 'option update woocommerce_customer_stock_notifications_require_double_opt_in no' );
		assert.strictEqual( wpEval( 'echo get_option( "woocommerce_customer_stock_notifications_require_double_opt_in" );' ), 'yes', 'setting it to "no" took effect' );
		wp( 'option delete woocommerce_customer_stock_notifications_require_double_opt_in' );
	} );

	await check( 'guest checkout without ticking: box unticked, not subscribed, no email from MailPoet', async () => {
		const email = `mk-no-${ RUN }@example.test`;
		await guestOrder( b, email, false );
		await settle();
		const s = subscriber( email );
		assert( ! s || s.status === 'unsubscribed', 'status ' + JSON.stringify( s ) );
		assert.deepStrictEqual( ( await mailsTo( email ) ).map( ( m ) => m.subject ), [] );
	} );

	await check( 'guest checkout with the box ticked: one confirmation email (no supplier data); the link confirms; date and IP kept', async () => {
		const email = `mk-yes-${ RUN }@example.test`;
		await guestOrder( b, email, true );
		await settle();
		let s = subscriber( email );
		assert.strictEqual( s && s.status, 'unconfirmed', 'status ' + JSON.stringify( s ) );
		const mails = await mailsTo( email );
		assert.strictEqual( mails.length, 1, 'emails: ' + mails.map( ( m ) => m.subject ).join( ' / ' ) );
		noLeaks( mails[ 0 ] );
		const link = ( mails[ 0 ].html.match( /href="([^"]*mailpoet_router[^"]*action=confirm[^"]*)"/ ) || [] )[ 1 ];
		assert( link, 'no confirmation link' );
		const { ctx, p } = await visitor( b );
		await p.goto( link.replace( /&amp;/g, '&' ), { waitUntil: 'load' } );
		await ctx.close();
		s = subscriber( email );
		assert.strictEqual( s.status, 'subscribed' );
		assert( s.confirmed_at && s.confirmed_ip, 'confirmation date/IP not kept' );
	} );

	await check( 'registration: box unticked; without ticking no MailPoet email and unsubscribed; ticking sends one confirmation email', async () => {
		const no = `mk-reg-no-${ RUN }@example.test`;
		const yes = `mk-reg-yes-${ RUN }@example.test`;
		await register( b, no, false );
		await register( b, yes, true );
		await settle();
		const sNo = subscriber( no );
		assert( sNo && sNo.status === 'unsubscribed', 'not ticked: ' + JSON.stringify( sNo ) );
		assert.strictEqual( ( await mailsTo( no ) ).filter( ( m ) => /confirm/i.test( m.subject + m.text ) ).length, 0, 'confirmation email sent without the box' );
		const sYes = subscriber( yes );
		assert.strictEqual( sYes && sYes.status, 'unconfirmed', 'ticked: ' + JSON.stringify( sYes ) );
		assert.strictEqual( ( await mailsTo( yes ) ).filter( ( m ) => /confirm/i.test( m.subject + m.text ) ).length, 1 );
	} );

	await check( 'an account made by an admin (customer or supplier) gets no MailPoet email and is unsubscribed', async () => {
		const cust = `mk-admin-made-${ RUN }@example.test`;
		const sup = `mk-supplier-${ RUN }@example.test`;
		wp( `user create mk-admin-made-${ RUN } ${ cust } --role=customer --porcelain` );
		wp( `user create mk-supplier-${ RUN } ${ sup } --role=seller --porcelain` );
		await settle();
		for ( const email of [ cust, sup ] ) {
			const s = subscriber( email );
			assert( s && s.status === 'unsubscribed', email + ': ' + JSON.stringify( s ) );
			assert.deepStrictEqual( ( await mailsTo( email ) ).map( ( m ) => m.subject ), [] );
		}
	} );

	await check( 'suppliers and admins stay unsubscribed: subscribing through the API, a role change, and the daily check', async () => {
		const sup = CFG.supplier_email;
		wpEval( `global $wpdb; $wpdb->update( $wpdb->prefix . "mailpoet_subscribers", array( "status" => "unsubscribed" ), array( "email" => "${ sq( sup ) }" ) );` );
		const out = wpEval( `$api = \\MailPoet\\API\\API::MP( "v1" ); try { $api->subscribeToList( "${ sq( sup ) }", ${ CFG.list_id }, array( "send_confirmation_email" => false, "skip_subscriber_notification" => true ) ); echo "ok"; } catch ( \\Throwable $e ) { echo get_class( $e ) . ": " . $e->getMessage(); }` );
		let s = subscriber( sup );
		assert.strictEqual( s.status, 'unsubscribed', 'after API subscribe (' + out + '): ' + JSON.stringify( s ) );

		const email = `mk-promoted-${ RUN }@example.test`;
		const uid = wp( `user create mk-promoted-${ RUN } ${ email } --role=customer --porcelain` );
		wpEval( `global $wpdb; $wpdb->update( $wpdb->prefix . "mailpoet_subscribers", array( "status" => "subscribed" ), array( "email" => "${ sq( email ) }" ) );` );
		assert.strictEqual( subscriber( email ).status, 'subscribed' );
		wp( `user set-role ${ uid } shop_manager` );
		assert.strictEqual( subscriber( email ).status, 'unsubscribed', 'role change did not unsubscribe' );

		wpEval( `global $wpdb; $wpdb->update( $wpdb->prefix . "mailpoet_subscribers", array( "status" => "subscribed" ), array( "email" => "${ sq( sup ) }" ) );` );
		const n = wpEval( 'echo \\Supermall\\Marketing\\MailPoetRules::reconcile();' );
		assert.strictEqual( subscriber( sup ).status, 'unsubscribed', 'daily check did not unsubscribe' );
		assert( parseInt( n, 10 ) >= 1, 'daily check count ' + n );
		assert.strictEqual( wpEval( 'echo as_has_scheduled_action( "supermall_mailpoet_staff_check", array(), "supermall" ) ? "yes" : "no";' ), 'yes', 'daily check not scheduled' );
	} );

	await check( 'automations: an email straight after an order or cart event (free "abandoned cart", "first purchase") cannot be activated', async () => {
		const res = JSON.parse( wpEval( `use MailPoet\\DI\\ContainerWrapper as C; $out = array(); foreach ( array( "abandoned-cart", "first-purchase" ) as $slug ) { $a = C::getInstance()->get( MailPoet\\Automation\\Engine\\Builder\\CreateAutomationFromTemplateController::class )->createAutomation( $slug ); try { C::getInstance()->get( MailPoet\\Automation\\Engine\\Builder\\UpdateAutomationController::class )->updateAutomation( $a->getId(), array( "status" => "active" ) ); $out[ $slug ] = "activated"; } catch ( \\Throwable $e ) { $out[ $slug ] = wp_json_encode( method_exists( $e, "getErrors" ) ? $e->getErrors() : $e->getMessage() ); } C::getInstance()->get( MailPoet\\Automation\\Engine\\Builder\\UpdateAutomationController::class )->updateAutomation( $a->getId(), array( "status" => "trash" ) ); C::getInstance()->get( MailPoet\\Automation\\Engine\\Builder\\DeleteAutomationController::class )->deleteAutomation( $a->getId() ); } echo wp_json_encode( $out );` ) );
		for ( const slug of [ 'abandoned-cart', 'first-purchase' ] ) {
			assert.match( res[ slug ], /supermall-marketing-needs-delay/, slug + ': ' + res[ slug ] );
		}
		assert.strictEqual( wpEval( 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mailpoet_automations WHERE status = \\"active\\"" );' ), String( CFG.active_automations ), 'active automations changed' );
	} );

	await check( 'a supplier cannot open MailPoet pages or call its API', async () => {
		const { ctx, p } = await visitor( b, CFG.supplier_cookies );
		const res = await p.goto( BASE + '/wp-admin/admin.php?page=mailpoet-homepage', { waitUntil: 'load' } );
		const html = await p.content();
		assert( ! /mailpoet_homepage_container|id="mailpoet_/.test( html ) || res.status() >= 400, 'MailPoet page opened for a supplier' );
		for ( const endpoint of [ [ 'subscribers', 'listing' ], [ 'settings', 'get' ], [ 'segments', 'listing' ] ] ) {
			const r = await p.request.post( BASE + '/wp-admin/admin-ajax.php', { form: { action: 'mailpoet', endpoint: endpoint[ 0 ], method: endpoint[ 1 ], api_version: 'v1', token: 'x' } } );
			const body = await r.text();
			assert( ! /@example\.(test|invalid)/.test( body ), endpoint.join( '.' ) + ' returned addresses' );
			assert( r.status() >= 400 || /error/i.test( body ), endpoint.join( '.' ) + ' answered ' + r.status() + ' ' + body.slice( 0, 120 ) );
		}
		const r = await p.request.get( BASE + '/wp-json/mailpoet/v1/automations' );
		assert( r.status() >= 400, 'automations REST answered ' + r.status() );
		await ctx.close();
	} );

	await check( 'MailPoet cookies: none at the agreed "partial" level; at "full" only after "Accept"', async () => {
		const login = CFG.customer_cookies;
		const visit = async ( consent ) => {
			const ctx = await b.newContext();
			await ctx.addCookies( [ { name: 'wp_consent_statistics', value: consent, url: BASE }, ...login ] );
			await localOnly( ctx );
			const p = await ctx.newPage();
			for ( const path of [ '/', new URL( CFG.url ).pathname, '/my-account/' ] ) {
				await go( p, path );
			}
			const names = ( await ctx.cookies() ).map( ( c ) => c.name ).filter( ( n ) => n.startsWith( 'mailpoet_' ) );
			await ctx.close();
			return names;
		};
		assert.deepStrictEqual( await visit( 'allow' ), [], 'cookies at partial level' );
		wpEval( '\\MailPoet\\Settings\\SettingsController::getInstance()->set( "tracking.level", "full" );' );
		try {
			assert.deepStrictEqual( await visit( 'deny' ), [], 'cookies at full level without consent' );
			assert( ( await visit( 'allow' ) ).length > 0, 'no MailPoet cookie at full level after Accept (the check would prove nothing)' );
		} finally {
			wpEval( '\\MailPoet\\Settings\\SettingsController::getInstance()->set( "tracking.level", "partial" );' );
		}
		assert.strictEqual( JSON.parse( setting( 'tracking.level' ) ), 'partial' );
	} );

	await b.close();
	for ( const r of results ) {
		console.log( r.join( ': ' ) );
	}
	const failed = results.filter( ( r ) => r[ 0 ] === 'FAIL' ).length;
	console.log( `\nMarketing E2E: ${ results.length - failed } passed, ${ failed } failed` );
	process.exit( failed ? 1 : 0 );
} )();
