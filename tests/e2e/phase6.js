/**
 * Phase 6 end-to-end checks against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh  (it sets local test passwords and passes them in).
 * Step 1 (supplier accounts): suppliers sign in with an emailed code; customers don't; suppliers lost the
 * blog/category/comment/order-admin capabilities but their dashboard still works (product save, photo upload,
 * order status); an admin-created supplier gets the same rules.
 * Step 2 (dashboard): menu Overview/Products/Orders on classic pages, overview without money, payouts and settings
 * refused (pages, AJAX, REST), phone layout and menu.
 * Step 3 (products): retail price, sale and product type cannot be changed by a supplier through any route (form,
 * REST, AJAX); a supplier's cost waits for admin approval and the old cost applies until then; sizes get a cost each;
 * new products wait for review and cannot be bought; no cost or price changes on another supplier's products.
 * Step 4 (orders): own paid orders only, cost recorded at checkout, delivery contact without email, no retail
 * prices or payment details (pages and emails); export, customer search, Dokan status/notes AJAX and REST refused.
 */
const { chromium, devices } = require( 'playwright' );
const { execSync } = require( 'child_process' );
const assert = require( 'assert' );

const BASE = process.env.SM_BASE || 'http://localhost:8080';
if ( ! /^http:\/\/(localhost|127\.0\.0\.1)/.test( BASE ) ) {
	throw new Error( 'Refusing to run against a non-local site: ' + BASE );
}
const WP = process.env.SM_WP;
const SIZED = JSON.parse( process.env.SM_SIZED || '{}' );
const SUP = { login: 'test-supplier-alpha', pass: process.env.SM_SUP_PASS };
const CUS = { login: process.env.SM_CUS_LOGIN, pass: process.env.SM_CUS_PASS };
assert( WP && SUP.pass && CUS.login && CUS.pass && SIZED.variable, 'run via tests/e2e/run.sh' );
const results = [];

async function check( name, fn ) {
	try {
		await fn();
		results.push( [ 'PASS', name ] );
	} catch ( e ) {
		results.push( [ 'FAIL', name, e.message.split( '\n' )[ 0 ] ] );
	}
}
const wp = ( args ) => execSync( `${ WP } ${ args }`, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
const wpEval = ( php ) => wp( `eval '${ php.replace( /'/g, "'\\''" ) }'` );
const sh = ( cmd ) => execSync( cmd, { encoding: 'utf8' } ).trim();
const mailFiles = () => sh( "docker exec supermall-wordpress-1 sh -c 'ls wp-content/uploads/mail-capture 2>/dev/null | sort'" ).split( '\n' ).filter( Boolean );
const readMail = ( f ) => JSON.parse( sh( `docker exec supermall-wordpress-1 cat wp-content/uploads/mail-capture/${ f }` ) );

async function signIn( p, who ) {
	await p.goto( BASE + '/my-account/' );
	await p.fill( '#username', who.login );
	await p.fill( '#password', who.pass );
	await Promise.all( [ p.waitForLoadState( 'domcontentloaded' ), p.click( 'button[name="login"]' ) ] );
	await p.waitForTimeout( 1000 );
}
// Two Factor submits the form by itself once the whole code is typed.
async function enterCode( p, code ) {
	await Promise.all( [ p.waitForNavigation( { timeout: 30000 } ), p.fill( '#authcode', code ) ] );
	await p.waitForLoadState( 'domcontentloaded' );
}
async function codeFrom( before, login ) {
	for ( let i = 0; i < 10; i++ ) {
		const fresh = mailFiles().filter( ( f ) => ! before.includes( f ) );
		for ( const f of fresh.reverse() ) {
			const m = readMail( f );
			const to = [].concat( m.to ).join( ',' );
			const code = /\b(\d{6,8})\b/.exec( m.message );
			if ( to.includes( login ) && code ) {
				return code[ 1 ];
			}
		}
		await new Promise( ( r ) => setTimeout( r, 500 ) );
	}
	throw new Error( 'no sign-in code email for ' + login );
}
async function restAs( p, method, path, body ) {
	return p.evaluate( async ( [ m, u, b ] ) => {
		const nonce = await ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		const r = await fetch( u, { method: m, headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: b ? JSON.stringify( b ) : undefined } );
		return r.status;
	}, [ method, path, body ] );
}

( async () => {
	const b = await chromium.launch();
	const sup = await ( await b.newContext() ).newPage();

	await check( 'supplier sign-in asks for an emailed code; wrong code refused', async () => {
		const before = mailFiles();
		await signIn( sup, SUP );
		assert( /verification code has been sent/i.test( await sup.content() ), 'no code prompt after password' );
		assert( ! ( await sup.context().cookies() ).some( ( c ) => c.name.startsWith( 'wordpress_logged_in' ) ), 'signed in before the code' );
		sup.code = await codeFrom( before, 'test-supplier-alpha' );
		await enterCode( sup, '00000000' );
		assert( /invalid|incorrect/i.test( await sup.content() ), 'wrong code not refused' );
		assert( ! ( await sup.context().cookies() ).some( ( c ) => c.name.startsWith( 'wordpress_logged_in' ) ), 'signed in with a wrong code' );
	} );

	await check( 'supplier signs in with the right code and reaches the dashboard', async () => {
		await sup.waitForTimeout( 4000 ); // Two Factor slows down repeated attempts.
		await enterCode( sup, sup.code );
		assert( ( await sup.context().cookies() ).some( ( c ) => c.name.startsWith( 'wordpress_logged_in' ) ), 'not signed in after the right code' );
		await sup.goto( BASE + '/dashboard/' );
		assert( await sup.$( '.dokan-dashboard-wrap' ), 'dashboard not shown' );
	} );

	await check( 'supplier cannot post, manage categories, read comment emails or open wp-admin', async () => {
		assert.strictEqual( await restAs( sup, 'POST', '/wp-json/wp/v2/posts', { title: 'e2e', status: 'draft' } ), 403 );
		assert.strictEqual( await restAs( sup, 'POST', '/wp-json/wp/v2/product_cat', { name: 'e2e' } ), 403 );
		assert.strictEqual( await restAs( sup, 'GET', '/wp-json/wp/v2/comments?context=edit' ), 403 );
		for ( const path of [ '/wp-admin/', '/wp-admin/edit.php', '/wp-admin/edit-comments.php' ] ) {
			const r = await sup.goto( BASE + path );
			assert( r.status() === 403 || ! new URL( sup.url() ).pathname.startsWith( '/wp-admin' ), 'wp-admin opened: ' + path );
		}
	} );

	const productId = wpEval( 'echo get_posts(["post_type"=>"product","author"=>get_user_by("login","test-supplier-alpha")->ID,"post_status"=>"publish","numberposts"=>1,"fields"=>"ids","tax_query"=>[["taxonomy"=>"product_type","field"=>"slug","terms"=>"simple"]]])[0];' );

	await check( 'supplier can still save their product and upload a photo', async () => {
		await sup.goto( BASE + '/dashboard/products/' );
		const edit = await sup.$eval( `a[href*="product_id=${ productId }"][href*="action=edit"]`, ( a ) => a.href );
		await sup.goto( edit );
		await sup.waitForSelector( 'input[name="dokan_update_product"]', { state: 'attached', timeout: 30000 } );
		// Dokan shows its own "Save Product" button and hides the form's submit input.
		await Promise.all( [ sup.waitForNavigation( { timeout: 30000 } ), sup.locator( ':is(button, input, a):visible:has-text("Save Product"), input[value="Save Product"]:visible' ).first().click() ] );
		assert( /saved successfully|has been saved/i.test( await sup.content() ), 'no save confirmation' );
		await sup.goto( edit );
		const up = await sup.evaluate( async ( pid ) => {
			const png = Uint8Array.from( atob( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ), ( c ) => c.charCodeAt( 0 ) );
			const f = new FormData();
			f.append( 'async-upload', new Blob( [ png ], { type: 'image/png' } ), 'e2e-supplier-photo.png' );
			f.append( 'action', 'upload-attachment' );
			f.append( 'post_id', pid );
			f.append( '_wpnonce', window._wpPluploadSettings.defaults.multipart_params._wpnonce );
			return ( await fetch( '/wp-admin/async-upload.php', { method: 'POST', body: f } ) ).json();
		}, productId );
		assert( up.success, 'upload refused: ' + JSON.stringify( up ).slice( 0, 120 ) );
		wp( `post delete ${ up.data.id } --force` );
	} );

	await check( 'supplier marks their own shipped order delivered; not another supplier\'s; Dokan status, notes and export refused', async () => {
		const own = wpEval( 'echo wc_get_orders(["limit"=>1,"status"=>"processing","meta_key"=>"_dokan_vendor_id","meta_value"=>get_user_by("login","test-supplier-alpha")->ID,"parent_exclude"=>[0],"return"=>"ids"])[0] ?? "";' );
		const other = wpEval( 'echo wc_get_orders(["limit"=>1,"status"=>"processing","meta_key"=>"_dokan_vendor_id","meta_value"=>get_user_by("login","test-supplier-beta")->ID,"parent_exclude"=>[0],"return"=>"ids"])[0] ?? "";' );
		assert( own && other, 'needs a processing order for each test supplier (run the Phase 5 suite first)' );
		const otherBefore = wpEval( `echo wc_get_order(${ other })->get_status();` );
		for ( const action of [ 'dokan_change_status', 'dokan-mark-order-complete', 'dokan_add_order_note', 'dokan_json_search_vendor_customers', 'dokan_add_shipping_tracking_info' ] ) {
			// The refusal must come from the supplier rule (its message), not from a missing Dokan nonce ("-1").
			const r = await sup.evaluate( async ( [ a, id ] ) => {
				const res = await fetch( '/wp-admin/admin-ajax.php', { method: 'POST', body: new URLSearchParams( { action: a, order_id: id, order_status: 'wc-refunded', note: 'x', note_type: 'customer', post_id: id } ) } );
				return [ res.status, await res.text() ];
			}, [ action, own ] );
			assert( r[ 0 ] === 403 && /not allowed/.test( r[ 1 ] ), 'ajax ' + action + ' answered ' + r.join( ' ' ).slice( 0, 60 ) );
		}
		// Phase 7: "Mark as delivered" is offered once the order is shipped (shipping itself is tested in phase7.js).
		await sup.goto( BASE + '/dashboard/orders/?order_id=' + own );
		assert( ! ( await sup.$( 'button:has-text("Mark as delivered")' ) ), 'delivered offered before shipping' );
		wpEval( `wc_get_order(${ own })->update_status("shipped");` );
		await sup.goto( BASE + '/dashboard/orders/?order_id=' + own );
		await Promise.all( [ sup.waitForNavigation( { timeout: 30000 } ), sup.click( 'button:has-text("Mark as delivered")' ) ] );
		assert( /Marked as delivered/.test( await sup.content() ), 'no confirmation' );
		assert.strictEqual( wpEval( `echo wc_get_order(${ own })->get_status();` ), 'completed' );
		wpEval( `wc_get_order(${ own })->update_status("processing");` );
		await sup.goto( BASE + '/dashboard/orders/?order_id=' + other );
		assert( /This order is not available/.test( await sup.content() ), 'another supplier\'s order opened' );
		assert( ! ( await sup.$( 'button:has-text("Mark as delivered")' ) ), 'action offered on another supplier\'s order' );
		wpEval( `wc_get_order(${ own })->update_status("shipped");` ); // so the own order page carries a delivered nonce
		const nonce = await sup.evaluate( async ( id ) => {
			const html = await ( await fetch( '/dashboard/orders/?order_id=' + id ) ).text();
			return ( /name="_supermall_nonce" value="([^"]+)"/.exec( html ) || [] )[ 1 ];
		}, own );
		// A valid nonce for the own order must not work for another order.
		const st = await sup.evaluate( async ( [ id, n ] ) => ( await fetch( '/dashboard/orders/', { method: 'POST', body: new URLSearchParams( { supermall_complete_order: id, _supermall_nonce: n } ) } ) ).status, [ other, nonce ] );
		assert( nonce, 'control: no nonce on the own shipped order' );
		wpEval( `wc_get_order(${ own })->update_status("processing");` );
		assert.strictEqual( st, 403, 'complete another supplier\'s order' );
		assert.strictEqual( wpEval( `echo wc_get_order(${ other })->get_status();` ), otherBefore );
		assert.strictEqual( wpEval( `echo wc_get_order(${ own })->get_status();` ), 'processing' );
	} );

	await check( 'dashboard menu: Overview, Products, Orders, Earnings; each link opens its page with no refused requests', async () => {
		await sup.goto( BASE + '/dashboard/' );
		const links = await sup.$$eval( '.dokan-dashboard-menu > li:not(.dokan-common-links) > a', ( as ) => as.map( ( a ) => [ a.innerText.replace( /\s*\(\d+\)/, '' ).trim(), a.href ] ) );
		assert.deepStrictEqual( links.map( ( l ) => l[ 0 ] ), [ 'Overview', 'Products', 'Orders', 'Earnings' ] );
		const refused = [];
		const onResp = ( r ) => {
			if ( /\/wp-json\/|admin-ajax\.php/.test( r.url() ) && r.status() >= 400 ) {
				refused.push( r.status() + ' ' + r.url().replace( BASE, '' ) );
			}
		};
		sup.on( 'response', onResp );
		for ( const [ name, href ] of links ) {
			await sup.goto( href );
			await sup.waitForTimeout( 2500 );
			assert.strictEqual( new URL( sup.url() ).pathname, new URL( href ).pathname, name + ' link bounced to ' + sup.url() );
			assert( ! /could not load your dashboard/i.test( await sup.content() ), name + ' shows a load error' );
		}
		sup.off( 'response', onResp );
		assert.deepStrictEqual( refused, [], 'refused requests: ' + refused.join( ', ' ) );
	} );

	await check( 'overview shows counts, no money; payouts and settings pages, AJAX and REST refused', async () => {
		await sup.goto( BASE + '/dashboard/' );
		const text = await sup.innerText( '.dokan-dashboard-content' );
		assert( /Orders to prepare/.test( text ) && /Out of stock/.test( text ), 'overview cards missing' );
		assert.doesNotMatch( text, /₱|Balance|sales|Commission|Earning/i );
		for ( const path of [ '/dashboard/withdraw/', '/dashboard/settings/store/', '/dashboard/settings/payment/', '/dashboard/new/', '/dashboard/reverse-withdrawal/' ] ) {
			await sup.goto( BASE + path );
			assert.strictEqual( new URL( sup.url() ).pathname, '/dashboard/', path + ' opened' );
		}
		for ( const [ m, path ] of [ [ 'GET', '/wp-json/dokan/v1/withdraw' ], [ 'POST', '/wp-json/dokan/v1/withdraw' ], [ 'GET', '/wp-json/dokan/v2/withdraw/balance' ], [ 'GET', '/wp-json/dokan/v1/settings' ], [ 'PUT', '/wp-json/dokan/v1/stores/' + wpEval( 'echo get_user_by("login","test-supplier-alpha")->ID;' ) ] ] ) {
			assert.strictEqual( await restAs( sup, m, path, m === 'GET' ? undefined : { store_name: 'e2e' } ), 403, m + ' ' + path );
		}
		for ( const action of [ 'dokan_settings', 'dokan_handle_withdraw_request', 'custom-header-crop' ] ) {
			const st = await sup.evaluate( async ( a ) => ( await fetch( '/wp-admin/admin-ajax.php', { method: 'POST', body: new URLSearchParams( { action: a } ) } ) ).status, action );
			assert.strictEqual( st, 403, 'ajax ' + action );
		}
	} );

	await check( 'dashboard on a phone: menu opens, no sideways scrolling', async () => {
		const ctx = await b.newContext( { ...devices[ 'Pixel 7' ], storageState: await sup.context().storageState() } );
		const p = await ctx.newPage();
		for ( const path of [ '/dashboard/', '/dashboard/products/', '/dashboard/orders/' ] ) {
			await p.goto( BASE + path );
			await p.waitForTimeout( 1500 );
			assert( ( await p.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ) ) <= 1, 'sideways scroll on ' + path );
		}
		const visible = () => p.$$eval( '.dokan-dashboard-menu > li > a', ( as ) => as.filter( ( a ) => a.getBoundingClientRect().height > 0 ).length );
		assert.strictEqual( await visible(), 0, 'menu open before tapping' );
		await p.click( '#mobile-menu-icon' );
		await p.waitForTimeout( 500 );
		assert( ( await visible() ) >= 3, 'menu did not open' );
		await ctx.close();
	} );

	// ---- Step 3: supplier products ----
	const meta = ( id, key ) => wpEval( `echo get_post_meta(${ id }, "${ key }", true);` );
	const auditSince = ( start, id, action ) => Number( wpEval( `global $wpdb; echo $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}supermall_audit WHERE id > %d AND object_id = %d AND action = %s", ${ start }, ${ id }, "${ action }"));` ) );
	const auditStart = Number( wpEval( 'global $wpdb; echo (int) $wpdb->get_var("SELECT MAX(id) FROM {$wpdb->prefix}supermall_audit");' ) );
	const productType = ( id ) => wpEval( `echo WC_Product_Factory::get_product_type(${ id });` );
	const saveForm = ( p ) => Promise.all( [ p.waitForNavigation( { timeout: 30000 } ), p.locator( ':is(button, input, a):visible:has-text("Save Product"), input[value="Save Product"]:visible' ).first().click() ] );
	async function openEdit( p, id ) {
		await p.goto( BASE + '/dashboard/products/' );
		const href = await p.$eval( `a[href*="product_id=${ id }"][href*="action=edit"]`, ( a ) => a.href );
		await p.goto( href );
		await p.waitForSelector( 'input[name="dokan_update_product"]', { state: 'attached', timeout: 30000 } );
		return href;
	}
	async function adminPage() {
		const p = await ( await b.newContext() ).newPage();
		const cookie = wp( 'eval-file /seed/test-session.php 1' );
		await p.context().addCookies( cookie.split( '; ' ).map( ( kv ) => ( { name: kv.split( '=' )[ 0 ], value: kv.slice( kv.indexOf( '=' ) + 1 ), url: BASE } ) ) );
		return p;
	}
	// Known starting point: approved cost 700, nothing waiting.
	wpEval( `update_post_meta(${ productId }, "_supermall_cost", "700.00"); delete_post_meta(${ productId }, "_supermall_cost_pending"); delete_post_meta(${ productId }, "_supermall_cost_pending_at");` );
	for ( const v of SIZED.variations ) {
		wpEval( `delete_post_meta(${ v }, "_supermall_cost"); delete_post_meta(${ v }, "_supermall_cost_pending");` );
	}
	const retailBefore = [ meta( productId, '_regular_price' ), meta( productId, '_sale_price' ), meta( productId, '_price' ) ];

	await check( 'product form: retail price locked, tampered price and type kept; cost waits for approval (old cost applies)', async () => {
		await openEdit( sup, productId );
		const locked = await sup.$eval( 'input[name="_regular_price"]', ( i ) => i.readOnly );
		const earnShown = await sup.isVisible( '.vendor-earning' );
		// Tamper as a hostile browser would: unlock the fields and post other values.
		await sup.evaluate( () => {
			const set = ( n, v ) => document.querySelectorAll( `[name="${ n }"]` ).forEach( ( i ) => { i.readOnly = false; i.value = v; } );
			set( '_regular_price', '1' );
			set( '_sale_price', '0.5' );
			set( 'product_type', 'external' );
		} );
		if ( await sup.$( '#supermall_cost' ) ) {
			await sup.fill( '#supermall_cost', '777.50' );
		}
		await saveForm( sup );
		assert( /saved successfully|has been saved/i.test( await sup.content() ), 'no save confirmation' );
		// Server-side results first, so the check proves the server, not only the read-only fields.
		assert.deepStrictEqual( [ meta( productId, '_regular_price' ), meta( productId, '_sale_price' ), meta( productId, '_price' ) ], retailBefore, 'retail price changed' );
		assert.strictEqual( productType( productId ), 'simple' );
		assert( locked, 'retail price field is editable' );
		assert( ! earnShown, 'Dokan "You Earn" still shown' );
		assert( /set by the store/i.test( await sup.innerText( '.supermall-cost' ) ), 'no "set by the store" note' );
		assert.strictEqual( meta( productId, '_supermall_cost_pending' ), '777.50' );
		assert.strictEqual( meta( productId, '_supermall_cost' ), '700.00', 'cost applied before approval' );
		assert( auditSince( auditStart, productId, 'price_blocked' ) >= 2, 'price attempts not logged' );
		assert.strictEqual( auditSince( auditStart, productId, 'cost_proposed' ), 1 );
		assert( /Waiting for approval: ₱777\.50/.test( await sup.innerText( '.supermall-cost' ) ), 'waiting cost not shown to supplier' );
	} );

	await check( 'product with sizes: a cost per size waits for approval; sizes, type and prices untouched; no cost for other products\' sizes', async () => {
		const foreign = wpEval( 'echo get_posts(["post_type"=>"product_variation","author"=>1,"post_status"=>"any","numberposts"=>1,"fields"=>"ids"])[0] ?? 0;' );
		const prices = SIZED.variations.map( ( v ) => meta( v, '_regular_price' ) );
		await openEdit( sup, SIZED.variable );
		assert.strictEqual( await sup.locator( 'input[name^="supermall_cost_var["]' ).count(), 2, 'no cost field per size' );
		await sup.fill( `input[name="supermall_cost_var[${ SIZED.variations[ 0 ] }]"]`, '600' );
		await sup.evaluate( ( f ) => {
			const i = document.createElement( 'input' );
			i.type = 'hidden';
			i.name = `supermall_cost_var[${ f }]`;
			i.value = '1';
			document.querySelector( '.supermall-cost' ).appendChild( i );
			document.querySelectorAll( '[name="_regular_price"]' ).forEach( ( x ) => { x.readOnly = false; x.value = '1'; } );
		}, foreign );
		await saveForm( sup );
		assert.strictEqual( productType( SIZED.variable ), 'variable' );
		assert.strictEqual( Number( wpEval( `echo count(wc_get_product(${ SIZED.variable })->get_children());` ) ), 2, 'sizes lost' );
		assert.deepStrictEqual( SIZED.variations.map( ( v ) => meta( v, '_regular_price' ) ), prices );
		assert.strictEqual( meta( SIZED.variations[ 0 ], '_supermall_cost_pending' ), '600.00' );
		assert.strictEqual( meta( SIZED.variations[ 1 ], '_supermall_cost_pending' ), '' );
		if ( Number( foreign ) ) {
			assert.strictEqual( meta( foreign, '_supermall_cost_pending' ), '', 'cost set on another product\'s size' );
		}
	} );

	await check( 'supplier REST and AJAX product writes refused (WooCommerce, WordPress, Dokan, new-product popup)', async () => {
		for ( const [ m, path ] of [ [ 'PUT', `/wp-json/wc/v3/products/${ productId }` ], [ 'GET', '/wp-json/wc/v3/products' ], [ 'POST', `/wp-json/wp/v2/product/${ productId }` ], [ 'PUT', `/wp-json/dokan/v1/products/${ productId }` ], [ 'PUT', `/wp-json/dokan/v1/products/${ SIZED.variable }` ], [ 'POST', '/wp-json/dokan/v1/products' ] ] ) {
			assert.strictEqual( await restAs( sup, m, path, m === 'GET' ? undefined : { regular_price: '1', type: 'simple', status: 'publish', meta_data: [ { key: '_supermall_cost', value: '1' } ] } ), 403, m + ' ' + path );
		}
		const st = await sup.evaluate( async () => ( await fetch( '/wp-admin/admin-ajax.php', { method: 'POST', body: new URLSearchParams( { action: 'dokan_create_new_product', postdata: 'post_title=x&_regular_price=1' } ) } ) ).status );
		assert.strictEqual( st, 403, 'popup AJAX' );
		assert.deepStrictEqual( [ meta( productId, '_regular_price' ), meta( productId, '_price' ) ], [ retailBefore[ 0 ], retailBefore[ 2 ] ] );
		assert.strictEqual( meta( productId, '_supermall_cost' ), '700.00' );
	} );

	await check( 'another supplier\'s product: form save with a price and cost is refused', async () => {
		const other = wpEval( 'echo get_posts(["post_type"=>"product","author"=>get_user_by("login","test-supplier-beta")->ID,"post_status"=>"any","numberposts"=>1,"fields"=>"ids"])[0];' );
		const before = [ meta( other, '_regular_price' ), meta( other, '_supermall_cost_pending' ), wpEval( `echo get_the_title(${ other });` ) ];
		await openEdit( sup, productId );
		await sup.evaluate( async ( id ) => {
			const f = new FormData( document.querySelector( 'form.dokan-product-edit-form, form#post, form[method="post"]' ) );
			f.set( 'dokan_product_id', id );
			f.set( 'post_title', 'e2e hijack' );
			f.set( '_regular_price', '1' );
			f.set( 'supermall_cost', '1' );
			f.set( 'dokan_update_product', '1' );
			await fetch( location.href, { method: 'POST', body: f } );
		}, other );
		assert.deepStrictEqual( [ meta( other, '_regular_price' ), meta( other, '_supermall_cost_pending' ), wpEval( `echo get_the_title(${ other });` ) ], before );
	} );

	await check( 'new product from a supplier waits for review, has no price and cannot be bought', async () => {
		await sup.goto( BASE + '/dashboard/products/' );
		const addHref = await sup.$eval( 'a.dokan-btn-theme[href*="new-product"], a.dokan-btn-theme[href*="product_id=0"], a.dokan-add-new-product', ( a ) => a.href );
		await sup.goto( addHref );
		await sup.waitForSelector( 'input[name="dokan_update_product"]', { state: 'attached', timeout: 30000 } );
		const cat = wpEval( 'echo get_option("default_product_cat");' );
		const title = 'E2E Proposal ' + Date.now();
		await sup.fill( 'input[name="post_title"]', title );
		await sup.evaluate( ( c ) => {
			document.querySelectorAll( '[name="_regular_price"]' ).forEach( ( x ) => { x.readOnly = false; x.value = '999'; } );
			const form = document.querySelector( 'input[name="dokan_update_product"]' ).form;
			for ( const [ n, v ] of [ [ 'chosen_product_cat[]', c ], [ 'post_status', 'publish' ] ] ) {
				const i = document.createElement( 'input' );
				i.type = 'hidden';
				i.name = n;
				i.value = v;
				form.appendChild( i );
			}
		}, cat );
		await sup.fill( '#supermall_cost', '300' );
		await saveForm( sup );
		const id = wpEval( `echo get_posts(["post_type"=>"product","title"=>"${ title }","post_status"=>"any","numberposts"=>1,"fields"=>"ids"])[0] ?? "";` );
		assert( id, 'proposal not saved: ' + ( await sup.innerText( '.dokan-alert-danger, .dokan-error' ).catch( () => 'no error shown' ) ) );
		try {
			assert.strictEqual( wpEval( `echo get_post_status(${ id });` ), 'pending' );
			assert.deepStrictEqual( [ meta( id, '_regular_price' ), meta( id, '_price' ) ], [ '', '' ] );
			assert.strictEqual( meta( id, '_supermall_cost_pending' ), '300.00' );
			assert.strictEqual( wpEval( `$p = wc_get_product(${ id }); echo $p->is_purchasable() ? "buyable" : "no", $p->is_visible() ? " visible" : " hidden";` ), 'no hidden' );
			const anon = await ( await b.newContext() ).newPage();
			const r = await anon.goto( BASE + '/?p=' + id );
			assert.strictEqual( r.status(), 404, 'proposal page open to visitors' );
			await anon.goto( BASE + '/?add-to-cart=' + id );
			const cart = await anon.evaluate( async () => ( await ( await fetch( '/wp-json/wc/store/v1/cart' ) ).json() ).items_count );
			assert.strictEqual( cart, 0, 'proposal added to a cart' );
			await anon.context().close();
		} finally {
			wp( `post delete ${ id } --force` );
		}
	} );

	await check( 'admin sees cost and margin, approves the waiting cost; only then it applies; reject drops a waiting size cost', async () => {
		const admin = await adminPage();
		await admin.goto( BASE + '/wp-admin/edit.php?post_type=product' );
		assert( await admin.$( 'th#supermall_cost' ), 'no Cost column in products list' );
		await admin.goto( BASE + `/wp-admin/post.php?post=${ productId }&action=edit` );
		assert( /Margin −?₱/.test( await admin.innerText( '.supermall-admin-cost' ) ), 'no margin shown' );
		await admin.selectOption( `#supermall_cost_${ productId }_act`, 'approve' );
		await Promise.all( [ admin.waitForNavigation( { timeout: 60000 } ), admin.click( '#publish' ) ] );
		assert.strictEqual( meta( productId, '_supermall_cost' ), '777.50' );
		assert.strictEqual( meta( productId, '_supermall_cost_pending' ), '' );
		assert.strictEqual( auditSince( auditStart, productId, 'cost_approved' ), 1 );
		assert.deepStrictEqual( [ meta( productId, '_regular_price' ), meta( productId, '_sale_price' ), meta( productId, '_price' ) ], retailBefore, 'admin save changed retail price' );
		wpEval( `Supermall\\Admin\\ProductCost::apply(${ SIZED.variations[ 0 ] }, "reject", "");` );
		assert.strictEqual( meta( SIZED.variations[ 0 ], '_supermall_cost_pending' ), '' );
		assert.strictEqual( meta( SIZED.variations[ 0 ], '_supermall_cost' ), '' );
		assert.strictEqual( auditSince( auditStart, Number( SIZED.variations[ 0 ] ), 'cost_rejected' ), 1 );
		await admin.context().close();
	} );

	await check( 'product form on a phone: no sideways scrolling', async () => {
		const ctx = await b.newContext( { ...devices[ 'Pixel 7' ], storageState: await sup.context().storageState() } );
		const p = await ctx.newPage();
		for ( const id of [ productId, SIZED.variable ] ) {
			await openEdit( p, id );
			await p.waitForTimeout( 1000 );
			assert( ( await p.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ) ) <= 1, 'sideways scroll on product ' + id );
		}
		await ctx.close();
	} );

	// ---- Step 4: supplier orders ----
	const alphaId = wpEval( 'echo get_user_by("login","test-supplier-alpha")->ID;' );
	const ownOrder = wpEval( `echo wc_get_orders(["limit"=>1,"status"=>"processing","meta_key"=>"_dokan_vendor_id","meta_value"=>${ alphaId },"parent_exclude"=>[0],"return"=>"ids"])[0] ?? "";` );

	await check( 'orders list: own paid orders only; no retail totals, customer email, export, search or unpaid orders', async () => {
		// An unpaid order (waiting for payment) for this supplier must not be listed or open.
		const unpaid = wpEval( `$o = wc_create_order(["status"=>"pending"]); $o->add_product(wc_get_product(${ productId }), 1); $o->set_billing_email("unpaid@example.test"); $o->update_meta_data("_dokan_vendor_id", ${ alphaId }); $o->calculate_totals(); $o->save(); if (function_exists("dokan_sync_insert_order")) { dokan_sync_insert_order($o->get_id()); } echo $o->get_id();` );
		try {
			for ( const path of [ '/wp-json/dokan/v1/orders', `/wp-json/dokan/v2/orders/${ ownOrder }`, '/wp-json/dokan/v1/customers/search?search=a', '/wp-json/dokan/v1/vendor-dashboard/sales', '/wp-json/dokan/v1/orders/summary' ] ) {
				assert.strictEqual( await restAs( sup, 'GET', path ), 403, 'GET ' + path );
			}
			await sup.goto( BASE + '/dashboard/orders/' );
			const text = await sup.innerText( '.dokan-dashboard-content' );
			assert.doesNotMatch( text, /@|Order Total|Earning|Export|Search|Commission|Payment/i );
			assert( ! ( await sup.$( `a[href*="order_id=${ unpaid }"]` ) ), 'unpaid order listed' );
			assert( /To prepare/.test( text ) && /Your amount/.test( text ), 'supplier list not shown' );
			await sup.goto( BASE + '/dashboard/orders/?order_id=' + unpaid );
			assert( /This order is not available/.test( await sup.content() ), 'unpaid order opened' );
			const exp = await sup.evaluate( async () => ( await fetch( '/dashboard/orders/', { method: 'POST', body: new URLSearchParams( { dokan_vendor_order_export_nonce: 'x', dokan_vendor_order_export_all: '1' } ) } ) ).status );
			assert.strictEqual( exp, 403, 'export not refused' );
		} finally {
			wpEval( `wc_get_order(${ unpaid })->delete(true);` );
		}
	} );

	await check( 'order view: items, quantity and cost recorded at checkout; name, mobile, address; no email, retail price or payment', async () => {
		const o = JSON.parse( wpEval( `$o = wc_get_order(${ ownOrder }); $i = current($o->get_items()); echo json_encode(["email"=>$o->get_billing_email(),"phone"=>$o->get_billing_phone(),"name"=>$o->get_shipping_first_name(),"cost"=>$i->get_meta("_supermall_unit_cost"),"retail"=>wc_format_decimal($i->get_subtotal()/$i->get_quantity(),2),"pay"=>$o->get_payment_method_title(),"released"=>$o->get_meta("_supermall_released_at")]);` ) );
		assert( o.cost, 'no cost recorded on the supplier\'s order line' );
		assert( o.released, 'order not marked released' );
		// A later cost change must not change this order.
		wpEval( `update_post_meta(${ productId }, "_supermall_cost", "1.00");` );
		try {
			await sup.goto( BASE + '/dashboard/orders/?order_id=' + ownOrder );
			const all = await sup.innerText( '.dokan-dashboard-content' );
			assert( ! all.includes( o.email ), 'customer email shown' );
			assert( ! all.includes( o.pay ), 'payment method shown' );
			const text = await sup.innerText( '.supermall-order' );
			assert( text.includes( '₱' + Number( o.cost ).toLocaleString( 'en-US', { minimumFractionDigits: 2 } ) ), 'recorded cost not shown: ' + o.cost );
			assert( text.includes( o.name ) && text.includes( o.phone ), 'name or mobile missing' );
			assert( ! /@/.test( text ), 'an email address shown' );
			assert( ! text.includes( '₱' + Number( o.retail ).toLocaleString( 'en-US', { minimumFractionDigits: 2 } ) ) || o.retail === o.cost, 'retail price shown' );
		} finally {
			wpEval( `update_post_meta(${ productId }, "_supermall_cost", "700.00");` );
		}
	} );

	await check( 'supplier order email: items, cost and delivery contact; no customer email, retail prices or totals', async () => {
		const to = wpEval( 'echo get_user_by("login","test-supplier-alpha")->user_email;' );
		const sub = wpEval( `$o = wc_get_orders(["limit"=>1,"status"=>"processing","meta_key"=>"_dokan_vendor_id","meta_value"=>${ alphaId },"parent_exclude"=>[0]])[0]; echo json_encode(["id"=>$o->get_order_number(),"email"=>$o->get_billing_email()]);` );
		const order = JSON.parse( sub );
		const before = mailFiles();
		wpEval( `foreach (WC()->mailer()->get_emails() as $e) { if ("dokan_vendor_new_order" === $e->id) { $e->trigger(${ order.id }); } }` );
		const fresh = mailFiles().filter( ( f ) => ! before.includes( f ) ).map( readMail ).filter( ( m ) => [].concat( m.to ).join( ',' ).includes( to ) );
		assert.strictEqual( fresh.length, 1, 'expected one supplier email' );
		const body = fresh[ 0 ].message;
		assert( ! body.includes( order.email ), 'customer email in supplier email' );
		assert.doesNotMatch( body, /Subtotal|Payment method|Total:|Cash on delivery/i );
		assert( /Deliver to/.test( body ) && /Your amount/.test( body ), 'supplier template not used' );
	} );

	await check( 'orders on a phone: no sideways scrolling', async () => {
		const ctx = await b.newContext( { ...devices[ 'Pixel 7' ], storageState: await sup.context().storageState() } );
		const p = await ctx.newPage();
		for ( const path of [ '/dashboard/orders/', '/dashboard/orders/?order_id=' + ownOrder ] ) {
			await p.goto( BASE + path );
			await p.waitForTimeout( 1000 );
			assert( ( await p.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ) ) <= 1, 'sideways scroll on ' + path );
		}
		await ctx.close();
	} );

	// ---- Step 5: supplier earnings ----
	const betaId = wpEval( 'echo get_user_by("login","test-supplier-beta")->ID;' );
	const betaProduct = wpEval( `echo get_posts(["post_type"=>"product","author"=>${ betaId },"post_status"=>"publish","numberposts"=>1,"fields"=>"ids"])[0];` );
	// A paid order for one supplier, with a recorded unit cost (as checkout records it).
	const makeOrder = ( vendor, product, qty, cost ) => wpEval( `$o = wc_create_order(["status"=>"pending"]); $o->add_product(wc_get_product(${ product }), ${ qty }); $o->set_billing_email("earn@example.test"); $o->set_billing_first_name("Earn"); $o->update_meta_data("_dokan_vendor_id", ${ vendor }); $o->calculate_totals(); $o->save(); $i = current($o->get_items()); $i->update_meta_data("_supermall_unit_cost", "${ cost }"); $i->save(); if (function_exists("dokan_sync_insert_order")) { dokan_sync_insert_order($o->get_id()); } $o->update_status("processing"); echo $o->get_id();` );
	const money = ( t ) => ( /₱([\d,]+\.\d\d)/.exec( t ) ? Number( /₱([\d,]+\.\d\d)/.exec( t )[ 1 ].replace( /,/g, '' ) ) : 0 );
	const cards = async () => {
		await sup.goto( BASE + '/dashboard/earnings/' );
		const v = await sup.$$eval( '.supermall-earnings__value', ( els ) => els.map( ( e ) => e.innerText ) );
		// Cards since Phase 7 step 5: being prepared · waiting for the return window · ready for the next statement · paid this month.
		return { preparing: money( v[ 0 ] ), month: money( v[ 1 ] ), all: money( v[ 1 ] ) };
	};

	await check( 'earnings: cost × quantity; being prepared, then waiting for the return window; refunds deducted; no retail amounts', async () => {
		const made = [];
		try {
			const base = await cards();
			const own = makeOrder( alphaId, productId, 3, '700.00' );
			made.push( own );
			const other = makeOrder( betaId, betaProduct, 2, '555.00' );
			made.push( other );
			wpEval( `wc_get_order(${ other })->update_status("completed");` );
			let now = await cards();
			assert.strictEqual( Math.round( ( now.preparing - base.preparing ) * 100 ), 210000, 'being prepared did not rise by ₱2,100.00' );
			assert.strictEqual( now.month, base.month, 'another supplier\'s delivered order counted' );

			wpEval( `wc_get_order(${ own })->update_status("completed");` );
			now = await cards();
			assert.strictEqual( now.preparing, base.preparing, 'delivered order still counted as being prepared' );
			assert.strictEqual( Math.round( ( now.month - base.month ) * 100 ), 210000, 'waiting for the return window did not rise by ₱2,100.00' );

			const page = await sup.innerText( '.supermall-earnings' );
			const retail = JSON.parse( wpEval( `$o = wc_get_order(${ own }); echo json_encode([wc_format_decimal($o->get_total(),2), wc_format_decimal($o->get_subtotal(),2)]);` ) );
			for ( const r of retail ) {
				assert( ! page.includes( Number( r ).toLocaleString( 'en-US', { minimumFractionDigits: 2 } ) ), 'retail amount shown: ' + r );
			}
			assert.doesNotMatch( page, /@|Commission|Balance|Withdraw|Total sales/i );

			// The month view lists the order with its amount and not the other supplier's order.
			await sup.goto( BASE + '/dashboard/earnings/?month=' + wpEval( 'echo wp_date("Y-m");' ) );
			const month = await sup.innerText( '.supermall-earnings' );
			const ownNo = wpEval( `echo wc_get_order(${ own })->get_order_number();` );
			assert( month.includes( '#' + ownNo ), 'order missing from month view' );
			assert( await sup.$( `a[href*="order_id=${ own }"]` ), 'no link to the order' );
			assert( ! ( await sup.$( `a[href*="order_id=${ other }"]` ) ), 'other supplier\'s order listed' );
			assert( /₱2,100\.00/.test( month ), 'order amount ₱2,100.00 not shown' );

			// Refund one of the three: the amount drops by one unit cost.
			wpEval( `$o = wc_get_order(${ own }); $id = key($o->get_items()); $item = current($o->get_items()); wc_create_refund(["order_id"=>${ own }, "amount"=>wc_format_decimal($item->get_total()/3,2), "line_items"=>[$id=>["qty"=>1, "refund_total"=>wc_format_decimal($item->get_total()/3,2)]]]);` );
			now = await cards();
			assert.strictEqual( Math.round( ( now.month - base.month ) * 100 ), 140000, 'refund not deducted (expected +₱1,400.00)' );

			// A refunded order earns nothing.
			wpEval( `wc_get_order(${ own })->update_status("refunded");` );
			now = await cards();
			assert.strictEqual( now.month, base.month, 'refunded order still counted' );
		} finally {
			for ( const id of made ) {
				wpEval( `$o = wc_get_order(${ id }); if ($o) { foreach ($o->get_refunds() as $r) { $r->delete(true); } $o->delete(true); }` );
			}
		}
	} );

	await check( 'earnings: unknown month and page values are ignored; nothing from the address is shown', async () => {
		for ( const q of [ '?month=%3Cscript%3Ealert(1)%3C/script%3E', '?month=2026-13', '?month=1999-01&pagenum=-5', '?pagenum=abc' ] ) {
			const r = await sup.goto( BASE + '/dashboard/earnings/' + q );
			assert.strictEqual( r.status(), 200, q );
			const html = await sup.content();
			assert( ! /<script>alert/.test( html ), 'address echoed: ' + q );
			assert( await sup.$( '.supermall-earnings__cards' ), 'page not shown for ' + q );
		}
		await sup.goto( BASE + '/dashboard/earnings/?month=1999-01' );
		assert( /Delivered by month/.test( await sup.innerText( '.supermall-earnings' ) ), 'invalid month not ignored' );
	} );

	await check( 'earnings on a phone: no sideways scrolling', async () => {
		const ctx = await b.newContext( { ...devices[ 'Pixel 7' ], storageState: await sup.context().storageState() } );
		const p = await ctx.newPage();
		const month = wpEval( 'echo wp_date("Y-m");' );
		for ( const path of [ '/dashboard/earnings/', '/dashboard/earnings/?month=' + month ] ) {
			await p.goto( BASE + path );
			await p.waitForTimeout( 1000 );
			assert( ( await p.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ) ) <= 1, 'sideways scroll on ' + path );
		}
		await ctx.close();
	} );

	// ---- Step 6: admin tools ----
	const REVIEW = BASE + '/wp-admin/admin.php?page=supermall-supplier-review';
	const setPending = ( id, value ) => wpEval( `update_post_meta(${ id }, "_supermall_cost_pending", "${ value }"); update_post_meta(${ id }, "_supermall_cost_pending_at", (string) time());` );

	await check( 'supplier review: approve and reject a waiting cost from the list; suppliers and forged requests refused; change log shows it', async () => {
		const admin = await adminPage();
		try {
			// Refused: a supplier posting the decision, and an admin post without a valid nonce.
			setPending( productId, '650.00' );
			await sup.evaluate( async ( id ) => ( await fetch( '/wp-admin/admin-post.php', { method: 'POST', body: new URLSearchParams( { action: 'supermall_cost_review', object_id: String( id ), decision: 'approve', _wpnonce: 'x' } ) } ) ).status, productId );
			assert.strictEqual( meta( productId, '_supermall_cost' ), '700.00', 'supplier approved their own cost' );
			await admin.goto( REVIEW );
			const forged = await admin.evaluate( async ( id ) => ( await fetch( '/wp-admin/admin-post.php', { method: 'POST', body: new URLSearchParams( { action: 'supermall_cost_review', object_id: String( id ), decision: 'approve', _wpnonce: 'x' } ) } ) ).status, productId );
			assert.strictEqual( forged, 403, 'request without a valid nonce not refused' );
			assert.strictEqual( meta( productId, '_supermall_cost' ), '700.00', 'forged request approved the cost' );
			const supView = await sup.goto( REVIEW );
			assert( ! /Supplier review/.test( await sup.content() ) || supView.status() >= 400, 'supplier opened the review page' );

			// Approve from the list.
			await admin.goto( REVIEW );
			const row = admin.locator( 'tr', { has: admin.locator( `form input[name="object_id"][value="${ productId }"]` ) } );
			assert( /₱650\.00/.test( await row.innerText() ) && /₱700\.00/.test( await row.innerText() ), 'waiting cost row missing' );
			await row.locator( 'button', { hasText: 'Approve' } ).click();
			await admin.waitForLoadState();
			assert( await admin.locator( '.sm-review .notice', { hasText: 'Cost approved' } ).count(), 'no confirmation' );
			assert.strictEqual( meta( productId, '_supermall_cost' ), '650.00', 'cost not approved' );
			assert.strictEqual( meta( productId, '_supermall_cost_pending' ), '', 'waiting cost left behind' );

			// Reject from the list.
			setPending( productId, '600.00' );
			await admin.goto( REVIEW );
			await admin.locator( 'tr', { has: admin.locator( `form input[name="object_id"][value="${ productId }"]` ) } ).locator( 'button', { hasText: 'Reject' } ).click();
			await admin.waitForLoadState();
			assert.strictEqual( meta( productId, '_supermall_cost' ), '650.00', 'reject changed the approved cost' );
			assert.strictEqual( meta( productId, '_supermall_cost_pending' ), '', 'rejected cost still waiting' );

			// Change log lists both, newest first, with who did it.
			await admin.goto( REVIEW + '&tab=log&item=' + productId );
			const log = await admin.innerText( '.sm-review table' );
			const lines = log.split( '\n' ).filter( ( l ) => /Cost (approved|rejected)/.test( l ) );
			assert( /Cost rejected/.test( lines[ 0 ] ) && /600\.00/.test( lines[ 0 ] ), 'reject not logged first: ' + lines[ 0 ] );
			assert( lines.some( ( l ) => /Cost approved/.test( l ) && /700\.00/.test( l ) && /650\.00/.test( l ) ), 'approval not logged' );
			assert( /admin/i.test( lines[ 0 ] ), 'who is missing' );
		} finally {
			wpEval( `update_post_meta(${ productId }, "_supermall_cost", "700.00"); delete_post_meta(${ productId }, "_supermall_cost_pending"); delete_post_meta(${ productId }, "_supermall_cost_pending_at");` );
			await admin.context().close();
		}
	} );

	await check( 'supplier review: margins list (missing cost first), "selling below cost" and supplier filters', async () => {
		const admin = await adminPage();
		const price = meta( productId, '_price' );
		try {
			await admin.goto( REVIEW + '&tab=margins' );
			const rows = await admin.$$eval( '.sm-review table tbody tr', ( trs ) => trs.map( ( tr ) => tr.innerText ) );
			assert( rows.length > 0, 'no rows' );
			const firstWithCost = rows.findIndex( ( r ) => ! /Cost missing/.test( r ) );
			assert( rows.slice( firstWithCost ).every( ( r ) => ! /Cost missing/.test( r ) ), 'missing costs not listed first' );
			// A cost above the retail price shows under "Selling below cost".
			wpEval( `update_post_meta(${ productId }, "_supermall_cost", "${ Number( price ) + 50 }.00");` );
			await admin.goto( REVIEW + '&tab=margins&show=negative' );
			const neg = await admin.innerText( '.sm-review table' );
			assert( /Margin −₱50\.00/.test( neg ), 'below-cost product not flagged: ' + neg.slice( 0, 300 ) );
			// Supplier filter: only that supplier's products.
			await admin.goto( REVIEW + '&tab=margins&supplier=' + betaId );
			const beta = await admin.$$eval( '.sm-review table tbody tr td:nth-child(2)', ( tds ) => tds.map( ( td ) => td.innerText.trim() ) );
			assert( beta.length > 0 && beta.every( ( n ) => n === beta[ 0 ] ), 'supplier filter mixed suppliers' );
			assert( ! ( await admin.$( `a[href*="post=${ productId }&"]` ) ), 'other supplier\'s product in filtered list' );
			// Unknown values fall back safely.
			const r = await admin.goto( REVIEW + '&tab=margins&show=%3Cb%3Esmxss%3C/b%3E&supplier=999999&paged=-3' );
			assert.strictEqual( r.status(), 200 );
			assert( ! /<b>smxss/i.test( await admin.content() ) && ! ( await admin.innerText( '.sm-review' ) ).includes( 'smxss' ), 'filter echoed' );
			assert( await admin.$( '.sm-review table' ), 'list not shown for unknown filter values' );
		} finally {
			wpEval( `update_post_meta(${ productId }, "_supermall_cost", "700.00");` );
			await admin.context().close();
		}
	} );

	await check( 'import: Supplier and Supplier cost columns assign the supplier (sizes follow) and set costs, logged; unknown supplier and bad cost refused; export has both', async () => {
		try {
			const r = JSON.parse( wp( '--user=1 eval-file /seed/import-test.php run' ).split( '\n' ).pop() );
			assert.strictEqual( r.info.S.author, r.alpha, 'simple product not assigned to alpha' );
			assert.strictEqual( r.info.S.cost, '120.00' );
			assert.strictEqual( r.info.V.author, r.beta, 'sized product not assigned to beta' );
			assert( r.info.V1.author === r.beta && r.info.V2.author === r.beta, 'sizes did not follow their product' );
			assert.strictEqual( r.info.V1.cost, '150.00' );
			assert.strictEqual( r.info.V2.cost, '' );
			assert.strictEqual( r.info.BAD.id, 0, 'row with unknown supplier imported' );
			assert.strictEqual( r.info.BADCOST.id, 0, 'row with bad cost imported' );
			assert.strictEqual( r.failed.length, 2 );
			assert( /No supplier has the username/.test( r.failed[ 0 ] ) && /not a plain amount/.test( r.failed[ 1 ] ), 'unclear messages: ' + r.failed );
			const actions = r.audit.map( ( a ) => `${ a.object_id }:${ a.action }:${ a.new_value }:${ a.note }` );
			for ( const want of [ `${ r.info.S.id }:supplier_set:${ r.alpha }`, `${ r.info.S.id }:cost_set:120.00:import`, `${ r.info.V.id }:supplier_set:${ r.beta }`, `${ r.info.V1.id }:cost_set:150.00:import` ] ) {
				assert( actions.some( ( a ) => a.startsWith( want ) ), 'not logged: ' + want );
			}
			assert.deepStrictEqual( [ r.info.S.export_s, r.info.S.export_c, r.info.V.export_s, r.info.V1.export_s, r.info.V1.export_c ], [ 'test-supplier-alpha', '120.00', 'test-supplier-beta', '', '150.00' ] );
			assert.deepStrictEqual( r.columns, [ 'supermall_supplier', 'supermall_cost' ] );
		} finally {
			wp( '--user=1 eval-file /seed/import-test.php cleanup' );
		}
	} );

	await check( 'customer signs in without a code', async () => {
		const p = await ( await b.newContext() ).newPage();
		await signIn( p, CUS );
		assert( ! /verification code/i.test( await p.content() ), 'customer asked for a code' );
		assert( ( await p.context().cookies() ).some( ( c ) => c.name.startsWith( 'wordpress_logged_in' ) ), 'customer not signed in' );
	} );

	await check( 'admin-created supplier gets the same rules; Dokan Vendors list shows suppliers', async () => {
		const login = 'e2e-supplier-' + Date.now();
		const admin = await ( await b.newContext() ).newPage();
		const cookie = wp( 'eval-file /seed/test-session.php 1' );
		await admin.context().addCookies( cookie.split( '; ' ).map( ( kv ) => ( { name: kv.split( '=' )[ 0 ], value: kv.slice( kv.indexOf( '=' ) + 1 ), url: BASE } ) ) );
		await admin.goto( BASE + '/wp-admin/admin.php?page=dokan#/vendors' );
		const made = await admin.evaluate( async ( l ) => {
			const nonce = await ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
			const r = await fetch( '/wp-json/dokan/v1/stores', { method: 'POST', headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { store_name: 'E2E Supplier', user_login: l, email: l + '@example.test', user_pass: crypto.randomUUID() } ) } );
			return [ r.status, ( await r.json() ).id ];
		}, login );
		const [ status, uid ] = made;
		assert( status >= 200 && status < 300 && uid, 'admin could not create supplier: ' + JSON.stringify( made ) );
		try {
			const rules = wpEval( `$u = get_userdata(${ uid }); echo implode(",", $u->roles), "|", user_can($u,"edit_posts")?1:0, user_can($u,"moderate_comments")?1:0, user_can($u,"edit_shop_orders")?1:0, user_can($u,"dokandar")?1:0, user_can($u,"edit_products")?1:0, "|", implode(",", Two_Factor_Core::get_enabled_providers_for_user($u));` );
			assert.strictEqual( rules, 'seller|00011|Two_Factor_Email' );
			await admin.reload();
			await admin.waitForSelector( 'text=E2E Supplier', { timeout: 30000 } );
			assert( await admin.$( 'text=Alpha Test Supplier' ), 'test supplier missing from Vendors list' );
		} finally {
			wp( `user delete ${ uid } --yes` );
		}
	} );

	await b.close();
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	const failed = results.filter( ( r ) => r[ 0 ] === 'FAIL' ).length;
	console.log( `PHASE 6 E2E: ${ failed ? 'FAIL' : 'PASS' } (${ results.length } checks)` );
	process.exit( failed ? 1 : 0 );
} )();
