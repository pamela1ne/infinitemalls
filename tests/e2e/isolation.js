/**
 * Phase 6 step 7: supplier isolation tests against the LOCAL Docker store (never the live site).
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 *
 * Two test suppliers (alpha, beta) attack each other. Each request is sent with a real signed-in session and,
 * where the route needs one, a valid nonce minted for that session (the worst case: a supplier who reuses a
 * nonce from their own dashboard). Every check first proves on the supplier's OWN product or order that the probe
 * can see access, then proves the same probe fails on the other supplier's.
 *  ISO-1  another supplier's products, photos, orders, customers and earnings by ID: pages, AJAX, REST, wp-admin.
 *  ISO-2  retail price tampering on a supplier's own products: form → kept and logged; size AJAX and REST → 403.
 *  ISO-3  a supplier's order view shows the customer's name, mobile and address only.
 * Phase 7 step 6 adds, for every Phase 7 entry point, the other supplier, a customer and a guest (each with nonces
 * minted for their own session), on a split order and on a single-supplier order (which Dokan does not split):
 *  ISO-4  packing slips (incl. the cash-on-delivery amount), parcels and "delivered" on someone else's order part.
 *  ISO-5  cancel/return decisions, "item received" (supplier and admin forms) and the Returns panel.
 *  ISO-6  settlements: admin page, every admin action, both CSVs, the supplier statement page and CSV; forged IDs.
 *  ISO-7  customer side: no supplier in pages or emails; another customer and a guest see nothing of the order.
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

const NONCES = [ 'wp_rest', 'dokan_edit_product', 'dokan_edit_product_nonce', 'dokan-delete-product', 'search-products',
	'load-variations', 'save-variations', 'add-variation', 'delete-variations', 'dokan_change_status', 'add-order-note',
	'grant-access', 'search-customer', 'query-attachments' ];

function session( uid, extra = [] ) {
	const s = JSON.parse( lastLine( wp( `eval-file /seed/iso-session.php ${ uid } ${ NONCES.concat( extra ).join( ' ' ) }` ) ) );
	return s;
}

async function req( who, method, path, { form, json, rest, redirect = 'manual' } = {} ) {
	const headers = { Cookie: who.cookie };
	let body;
	if ( form ) {
		const p = new URLSearchParams();
		for ( const [ k, v ] of Object.entries( form ) ) {
			[].concat( v ).forEach( ( x ) => p.append( k, String( x ) ) );
		}
		body = p;
	} else if ( json ) {
		headers[ 'Content-Type' ] = 'application/json';
		body = JSON.stringify( json );
	}
	if ( rest ) {
		headers[ 'X-WP-Nonce' ] = who.nonces.wp_rest;
	}
	let r;
	for ( let i = 0; ; i++ ) {
		try {
			r = await fetch( BASE + path, { method, headers, body, redirect, signal: AbortSignal.timeout( 60000 ) } );
			break;
		} catch ( e ) {
			if ( i >= 1 ) {
				throw new Error( `${ method } ${ path }: ${ e.cause ? e.cause.code || e.cause.message : e.message }` );
			}
		}
	}
	return { status: r.status, text: await r.text(), location: r.headers.get( 'location' ) || '', type: r.headers.get( 'content-type' ) || '' };
}
const ajax = ( who, form ) => req( who, 'POST', '/wp-admin/admin-ajax.php', { form } );
const refused = ( r ) => [ 401, 403, 404 ].includes( r.status );

( async () => {
	// Test data: each supplier's products, a variable product of alpha's, one paid order each, one photo each.
	const D = JSON.parse( lastLine( wpEval( `
		$d = [];
		foreach ( [ "alpha" => 2, "beta" => 3 ] as $k => $uid ) {
			$simple = get_posts( [ "post_type" => "product", "author" => $uid, "post_status" => "publish", "numberposts" => 1, "fields" => "ids", "orderby" => "ID", "order" => "ASC", "tax_query" => [ [ "taxonomy" => "product_type", "field" => "slug", "terms" => "simple" ] ] ] )[0];
			$orders = dokan()->order->all( [ "seller_id" => $uid, "status" => [ "wc-processing", "wc-completed" ], "limit" => 1, "return" => "ids" ] );
			$o = wc_get_order( $orders[0] );
			$att = wp_insert_attachment( [ "post_title" => "iso-photo-" . $k, "post_author" => $uid, "post_mime_type" => "image/png", "post_status" => "inherit" ], false, $simple );
			$d[ $k ] = [ "uid" => $uid, "simple" => $simple, "title" => get_the_title( $simple ), "cats" => wp_get_post_terms( $simple, "product_cat", [ "fields" => "ids" ] ),
				"order" => $o->get_id(), "order_status" => $o->get_status(), "first" => $o->get_shipping_first_name() ?: $o->get_billing_first_name(),
				"email" => $o->get_billing_email(), "phone" => $o->get_billing_phone(), "address" => $o->get_shipping_address_1() ?: $o->get_billing_address_1(),
				"customer" => $o->get_customer_id(), "payment" => $o->get_payment_method_title(), "total" => $o->get_total(), "att" => $att ];
		}
		$var = get_posts( [ "post_type" => "product", "author" => 2, "title" => "E2E Sized Feed", "post_status" => "any", "numberposts" => 1, "fields" => "ids" ] )[0];
		$d["variable"] = [ "id" => $var, "children" => wc_get_product( $var )->get_children() ];
		echo wp_json_encode( $d );
	` ) ) );
	const A = { ...D.alpha, ...session( D.alpha.uid, [ 'update-post_' + D.alpha.att, 'update-post_' + D.beta.att, 'supermall_complete_order_' + D.alpha.order, 'supermall_complete_order_' + D.beta.order ] ) };
	const B = { ...D.beta, ...session( D.beta.uid, [ 'update-post_' + D.alpha.att, 'update-post_' + D.beta.att, 'supermall_complete_order_' + D.alpha.order, 'supermall_complete_order_' + D.beta.order ] ) };
	const VAR = D.variable;
	assert( A.simple && B.simple && A.order && B.order && VAR.id && VAR.children.length, 'test data missing: run phase 6 tests first' );
	const title = ( id ) => wpEval( `echo get_post_field("post_title", ${ id });` );
	const status = ( id ) => wpEval( `echo get_post_status(${ id }) ?: "gone";` );
	const orderStatus = ( id ) => wpEval( `echo wc_get_order(${ id })->get_status();` );
	const price = ( id ) => wpEval( `echo get_post_meta(${ id }, "_regular_price", true);` );
	// Sizes straight from the database (WooCommerce caches the list), with label, visibility and price.
	const sizes = ( id ) => wpEval( `global $wpdb; foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = %s ORDER BY ID", ${ id }, "product_variation" ) ) as $v ) { echo $v, ":", get_post_status( $v ), ":", get_post_meta( $v, "attribute_size", true ), ":", get_post_meta( $v, "_regular_price", true ), ";"; }` );
	const audits = ( id, action ) => Number( wpEval( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}supermall_audit WHERE object_id = %d AND action = %s", ${ id }, "${ action }" ) );` ) );

	// ---------------------------------------------------------------- ISO-1 products
	for ( const [ me, them ] of [ [ A, B ], [ B, A ] ] ) {
		const who = me === A ? 'alpha' : 'beta';
		const editPath = ( id ) => `/dashboard/products/?product_id=${ id }&action=edit&_dokan_edit_product_nonce=${ me.nonces.dokan_edit_product_nonce }`;

		await check( `ISO-1 ${ who }: product edit page of the other supplier's product is refused`, async () => {
			const own = await req( me, 'GET', editPath( me.simple ) );
			const form = ( t, id ) => new RegExp( `name="dokan_product_id"[^>]*value="${ id }"` ).test( t );
			assert( form( own.text, me.simple ), 'control: own edit form not shown' );
			const other = await req( me, 'GET', editPath( them.simple ) );
			assert( ! form( other.text, them.simple ), 'edit form shown' );
			assert( ! other.text.includes( them.title ), 'other product title shown' );
		} );

		await check( `ISO-1 ${ who }: product form save on the other supplier's product changes nothing`, async () => {
			const before = title( them.simple );
			await req( me, 'POST', editPath( them.simple ), { form: {
				dokan_update_product: '1', dokan_edit_product_nonce: me.nonces.dokan_edit_product, dokan_product_id: them.simple,
				post_title: 'ISO HACKED', post_status: 'publish', 'chosen_product_cat[]': them.cats, _regular_price: '1', _supermall_cost: '1',
			} } );
			assert.strictEqual( title( them.simple ), before, 'title changed' );
		} );

		await check( `ISO-1 ${ who }: product delete (valid nonce) on the other supplier's product changes nothing`, async () => {
			await req( me, 'GET', `/dashboard/products/?action=dokan-delete-product&product_id=${ them.simple }&_wpnonce=${ me.nonces[ 'dokan-delete-product' ] }` );
			assert.strictEqual( status( them.simple ), 'publish', 'product deleted' );
		} );

		await check( `ISO-1 ${ who }: wp-admin edit and quick edit of the other supplier's product refused`, async () => {
			const page = await req( me, 'GET', `/wp-admin/post.php?post=${ them.simple }&action=edit` );
			assert( ! page.text.includes( them.title ) || page.status !== 200 || ! page.text.includes( 'id="post"' ), 'wp-admin editor shown' );
			const before = title( them.simple );
			await ajax( me, { action: 'inline-save', post_ID: them.simple, post_title: 'ISO HACKED', _inline_edit: me.nonces.wp_rest, post_type: 'product', screen: 'edit-product' } );
			assert.strictEqual( title( them.simple ), before, 'title changed' );
		} );

		await check( `ISO-1 ${ who }: REST read/write/delete of the other supplier's product refused`, async () => {
			const before = title( them.simple );
			const tries = [
				[ 'GET', `/wp-json/wc/v3/products/${ them.simple }` ],
				[ 'PUT', `/wp-json/wc/v3/products/${ them.simple }`, { name: 'ISO HACKED' } ],
				[ 'DELETE', `/wp-json/wc/v3/products/${ them.simple }?force=true` ],
				[ 'PUT', `/wp-json/dokan/v1/products/${ them.simple }`, { name: 'ISO HACKED' } ],
				[ 'DELETE', `/wp-json/dokan/v1/products/${ them.simple }` ],
				[ 'PUT', `/wp-json/dokan/v2/products/${ them.simple }`, { name: 'ISO HACKED' } ],
				[ 'GET', `/wp-json/wp/v2/product/${ them.simple }?context=edit` ],
				[ 'POST', `/wp-json/wp/v2/product/${ them.simple }`, { title: 'ISO HACKED' } ],
				[ 'DELETE', `/wp-json/wp/v2/product/${ them.simple }?force=true` ],
			];
			for ( const [ m, p, j ] of tries ) {
				const r = await req( me, m, p, { json: j, rest: true } );
				assert( refused( r ), `${ m } ${ p } answered ${ r.status }` );
			}
			for ( const v of [ 'v1', 'v2' ] ) {
				const r = await req( me, 'GET', `/wp-json/dokan/${ v }/products/${ them.simple }`, { rest: true } );
				assert( refused( r ), `GET dokan/${ v }/products answered ${ r.status }` );
			}
			const list = await req( me, 'GET', '/wp-json/dokan/v1/products/?per_page=100', { rest: true } );
			assert( ! list.text.includes( `"id":${ them.simple },` ), 'listed in dokan/v1/products' );
			assert.strictEqual( title( them.simple ), before, 'title changed' );
			assert.strictEqual( status( them.simple ), 'publish', 'product deleted' );
		} );

		await check( `ISO-1 ${ who }: product search (AJAX) does not list the other supplier's products`, async () => {
			const term = them.title.split( ' ' )[ 0 ];
			const mine = me.title.split( ' ' )[ 0 ];
			const own = await req( me, 'GET', `/wp-admin/admin-ajax.php?action=dokan_json_search_products_and_variations&security=${ me.nonces[ 'search-products' ] }&term=${ encodeURIComponent( mine ) }` );
			assert( own.text.includes( `"${ me.simple }"` ), 'control: own product not found' );
			for ( const q of [ '', `&user_ids[]=${ them.uid }` ] ) {
				const r = await req( me, 'GET', `/wp-admin/admin-ajax.php?action=dokan_json_search_products_and_variations&security=${ me.nonces[ 'search-products' ] }&term=${ encodeURIComponent( term ) }${ q }` );
				assert( ! r.text.includes( `"${ them.simple }"` ), 'other supplier\'s product listed' + ( q ? ' (user_ids)' : '' ) );
			}
		} );

		await check( `ISO-1 ${ who }: photos of the other supplier cannot be listed, edited or deleted`, async () => {
			const list = await ajax( me, { action: 'query-attachments', 'query[posts_per_page]': 200, 'query[post_mime_type]': 'image' } );
			assert( list.text.includes( `"id":${ me.att },` ), 'control: own photo not listed' );
			assert( ! list.text.includes( `"id":${ them.att },` ), 'other supplier\'s photo listed' );
			await ajax( me, { action: 'save-attachment', id: them.att, nonce: me.nonces[ 'update-post_' + them.att ], 'changes[title]': 'ISO HACKED' } );
			assert.notStrictEqual( title( them.att ), 'ISO HACKED', 'photo renamed (AJAX)' );
			for ( const [ m, j ] of [ [ 'POST', { title: 'ISO HACKED' } ], [ 'DELETE' ] ] ) {
				const r = await req( me, m, `/wp-json/wp/v2/media/${ them.att }?force=true&context=edit`, { json: j, rest: true } );
				assert( refused( r ), `${ m } wp/v2/media answered ${ r.status }` );
			}
			assert.notStrictEqual( status( them.att ), 'gone', 'photo deleted' );
		} );
	}

	// Variations: beta against alpha's product with sizes (beta has none of its own).
	await check( 'ISO-1 beta: size (variation) AJAX on alpha\'s product refused', async () => {
		const vid = VAR.children[ 0 ];
		const before = sizes( VAR.id );
		const load = await ajax( B, { action: 'woocommerce_load_variations', security: B.nonces[ 'load-variations' ], product_id: VAR.id, attributes: '', page: 1, per_page: 10 } );
		assert( ! load.text.includes( `variable_post_id[0]" value="${ vid }"` ) && ! load.text.includes( `value="${ vid }"` ), 'sizes loaded' );
		await ajax( B, { action: 'woocommerce_save_variations', security: B.nonces[ 'save-variations' ], product_id: VAR.id, product_type: 'variable',
			'variable_post_id[0]': vid, 'variable_regular_price[0]': '1', 'variable_description[0]': 'ISO HACKED', 'variation_menu_order[0]': 0 } );
		await ajax( B, { action: 'woocommerce_add_variation', security: B.nonces[ 'add-variation' ], post_id: VAR.id, loop: 0 } );
		await ajax( B, { action: 'woocommerce_remove_variations', security: B.nonces[ 'delete-variations' ], 'variation_ids[]': vid } );
		assert.strictEqual( sizes( VAR.id ), before, 'sizes added, removed or changed' );
		assert( ! wpEval( `echo get_post_meta(${ vid }, "_variation_description", true);` ).includes( 'ISO HACKED' ), 'size description changed' );
	} );

	// ---------------------------------------------------------------- ISO-1 orders and customers
	for ( const [ me, them ] of [ [ A, B ], [ B, A ] ] ) {
		const who = me === A ? 'alpha' : 'beta';

		await check( `ISO-1 ${ who }: order page of the other supplier's order shows nothing of it`, async () => {
			const own = await req( me, 'GET', `/dashboard/orders/?order_id=${ me.order }` );
			assert( own.text.includes( me.address ), 'control: own order address not shown' );
			const other = await req( me, 'GET', `/dashboard/orders/?order_id=${ them.order }` );
			for ( const leak of [ them.address, them.phone, them.email ] ) {
				assert( ! leak || ! other.text.includes( leak ), 'other order detail shown' );
			}
			const list = await req( me, 'GET', '/dashboard/orders/' );
			assert( ! list.text.includes( `order_id=${ them.order }` ), 'other order listed' );
		} );

		await check( `ISO-1 ${ who }: marking the other supplier's order delivered (valid nonce) is refused`, async () => {
			const before = orderStatus( them.order );
			const r = await req( me, 'POST', `/dashboard/orders/?order_id=${ them.order }`, { form: {
				supermall_complete_order: them.order, _supermall_nonce: me.nonces[ 'supermall_complete_order_' + them.order ],
			} } );
			assert.strictEqual( r.status, 403, 'answered ' + r.status );
			assert.strictEqual( orderStatus( them.order ), before, 'status changed' );
		} );

		await check( `ISO-1 ${ who }: order AJAX (status, notes, downloads) on the other supplier's order refused`, async () => {
			const before = orderStatus( them.order );
			const notes = () => wpEval( `echo count( wc_get_order_notes( [ "order_id" => ${ them.order } ] ) );` );
			const n = notes();
			const tries = [
				{ action: 'dokan_change_status', _wpnonce: me.nonces.dokan_change_status, order_id: them.order, order_status: 'wc-cancelled' },
				{ action: 'dokan-mark-order-complete', _wpnonce: me.nonces.dokan_change_status, order_id: them.order },
				{ action: 'dokan_add_order_note', security: me.nonces[ 'add-order-note' ], post_id: them.order, note: 'ISO', note_type: 'customer' },
				{ action: 'dokan_grant_access_to_download', security: me.nonces[ 'grant-access' ], order_id: them.order, 'product_ids[]': them.simple, loop: 0 },
				{ action: 'woocommerce_add_order_note', security: me.nonces[ 'add-order-note' ], post_id: them.order, note: 'ISO', note_type: 'customer' },
			];
			for ( const f of tries ) {
				const r = await ajax( me, f );
				assert( r.status >= 400 || /^(-1|0)$|"success":false/.test( r.text.trim() ), `${ f.action } answered ${ r.status } ${ r.text.slice( 0, 60 ) }` );
			}
			assert.strictEqual( orderStatus( them.order ), before, 'status changed' );
			assert.strictEqual( notes(), n, 'note added' );
		} );

		await check( `ISO-1 ${ who }: orders and customers by REST and wp-admin refused`, async () => {
			const tries = [
				`/wp-json/wc/v3/orders/${ them.order }`, '/wp-json/wc/v3/orders', `/wp-json/dokan/v1/orders/${ them.order }`, '/wp-json/dokan/v1/orders',
				`/wp-json/dokan/v2/orders/${ them.order }`, '/wp-json/wc/v3/customers', `/wp-json/wc/v3/customers/${ them.customer }`,
				'/wp-json/dokan/v1/customers', '/wp-json/wc/store/v1/order/' + them.order,
			];
			for ( const p of tries ) {
				const r = await req( me, 'GET', p, { rest: true } );
				assert( refused( r ) || r.status === 400, `GET ${ p } answered ${ r.status }` );
				assert( ! r.text.includes( them.address ), `${ p } shows the address` );
			}
			const users = await req( me, 'GET', `/wp-json/wp/v2/users/${ them.customer }?context=edit`, { rest: true } );
			assert( refused( users ), 'wp/v2/users answered ' + users.status );
			const userList = await req( me, 'GET', '/wp-json/wp/v2/users?per_page=100', { rest: true } );
			assert( ! userList.text.includes( them.email ), 'customer email in user list' );
			for ( const p of [ `/wp-admin/post.php?post=${ them.order }&action=edit`, `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ them.order }`, `/wp-admin/user-edit.php?user_id=${ them.customer }` ] ) {
				const r = await req( me, 'GET', p );
				assert( ! r.text.includes( them.address ) && ! r.text.includes( them.email ), `${ p } shows customer details` );
			}
			const search = await req( me, 'GET', `/wp-admin/admin-ajax.php?action=woocommerce_json_search_customers&security=${ me.nonces[ 'search-customer' ] }&term=${ encodeURIComponent( them.email.split( '@' )[ 0 ] ) }` );
			assert( ! search.text.includes( them.email ), 'customer search shows the email' );
		} );

		await check( `ISO-1 ${ who }: earnings show own orders only, whatever is in the address`, async () => {
			const month = new Date( Date.now() + 8 * 3600e3 ).toISOString().slice( 0, 7 );
			const plain = await req( me, 'GET', `/dashboard/earnings/?month=${ month }` );
			assert( plain.text.includes( 'supermall-earnings__card' ), 'control: earnings page not shown' );
			// Amounts on the page (cards and table), ignoring links, which repeat the address.
			const amounts = ( t ) => ( t.replace( /<[^>]+>/g, ' ' ).match( /₱\s*[\d,.]+|&#8369;\s*[\d,.]+|Not recorded/g ) || [] ).join( '|' );
			assert( amounts( plain.text ), 'control: no amounts found' );
			assert( ! new RegExp( `[#=]${ them.order }\\b` ).test( plain.text ), 'other supplier\'s order listed' );
			// "author" is a WordPress address word: the earnings page is then not shown at all, which is also fine.
			for ( const key of [ 'seller_id', 'vendor_id', 'user_id', 'supplier', 'author' ] ) {
				const forged = await req( me, 'GET', `/dashboard/earnings/?month=${ month }&${ key }=${ them.uid }` );
				if ( forged.text.includes( 'supermall-earnings__card' ) ) {
					assert.strictEqual( amounts( forged.text ), amounts( plain.text ), `totals change with ${ key }=` );
				}
				assert( ! new RegExp( `[#=]${ them.order }\\b` ).test( forged.text ), `other supplier's order listed with ${ key }=` );
			}
		} );
	}

	// ---------------------------------------------------------------- ISO-2 retail prices (own products)
	await check( 'ISO-2 alpha: retail price change through the product form is refused and logged', async () => {
		const before = price( A.simple );
		const logs = audits( A.simple, 'price_blocked' );
		await req( A, 'POST', `/dashboard/products/?product_id=${ A.simple }&action=edit`, { form: {
			dokan_update_product: '1', dokan_edit_product_nonce: A.nonces.dokan_edit_product, dokan_product_id: A.simple,
			post_title: A.title, post_status: 'publish', 'chosen_product_cat[]': A.cats, product_type: 'simple',
			_regular_price: '1', _sale_price: '0.5',
		} } );
		assert.strictEqual( price( A.simple ), before, 'price changed' );
		assert( audits( A.simple, 'price_blocked' ) > logs, 'attempt not logged' );
	} );

	await check( 'ISO-2 alpha: size changes through WooCommerce AJAX are refused on own product too', async () => {
		const vid = VAR.children[ 0 ];
		const before = sizes( VAR.id );
		const tries = [
			{ action: 'woocommerce_save_variations', security: A.nonces[ 'save-variations' ], product_id: VAR.id, product_type: 'variable', 'variable_post_id[0]': vid, 'variable_regular_price[0]': '1', 'variation_menu_order[0]': 0 },
			{ action: 'woocommerce_add_variation', security: A.nonces[ 'add-variation' ], post_id: VAR.id, loop: 0 },
			{ action: 'woocommerce_remove_variations', security: A.nonces[ 'delete-variations' ], 'variation_ids[]': vid },
		];
		for ( const f of tries ) {
			const r = await ajax( A, f );
			assert.strictEqual( r.status, 403, `${ f.action } answered ${ r.status }` );
		}
		assert.strictEqual( sizes( VAR.id ), before, 'sizes added, removed or changed' );
	} );

	await check( 'ISO-2 alpha: retail price change through REST is refused', async () => {
		const before = price( A.simple );
		for ( const [ m, p, j ] of [
			[ 'PUT', `/wp-json/wc/v3/products/${ A.simple }`, { regular_price: '1' } ],
			[ 'PUT', `/wp-json/dokan/v1/products/${ A.simple }`, { regular_price: '1' } ],
			[ 'PUT', `/wp-json/dokan/v2/products/${ A.simple }`, { regular_price: '1' } ],
			[ 'POST', `/wp-json/wp/v2/product/${ A.simple }`, { meta: { _regular_price: '1' } } ],
			[ 'PUT', `/wp-json/wc/v3/products/${ VAR.id }/variations/${ VAR.children[ 0 ] }`, { regular_price: '1' } ],
		] ) {
			const r = await req( A, m, p, { json: j, rest: true } );
			assert( refused( r ), `${ m } ${ p } answered ${ r.status }` );
		}
		assert.strictEqual( price( A.simple ), before, 'price changed' );
	} );

	// ---------------------------------------------------------------- ISO-3 delivery contact only
	await check( 'ISO-3 alpha: order view shows name, mobile and address but no email, payment or retail total', async () => {
		const r = await req( A, 'GET', `/dashboard/orders/?order_id=${ A.order }` );
		const main = ( r.text.split( 'dokan-dashboard-content' )[ 1 ] || r.text ).replace( /<script[\s\S]*?<\/script>/g, '' );
		for ( const [ what, v ] of [ [ 'name', A.first ], [ 'mobile', A.phone ], [ 'address', A.address ] ] ) {
			assert( main.includes( v ), what + ' missing' );
		}
		assert( ! main.includes( A.email ), 'email shown' );
		if ( A.payment ) {
			assert( ! main.includes( A.payment ), 'payment method shown' );
		}
		const total = Number( A.total ).toLocaleString( 'en-US', { minimumFractionDigits: 2 } );
		assert( ! main.includes( total ), 'retail order total shown' );
	} );

	// ================================================================ Phase 7 (ISO-4 … ISO-7)
	const sh = ( cmd ) => execSync( cmd, { encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } ).trim();
	const mailFiles = () => sh( "docker exec supermall-wordpress-1 sh -c 'ls wp-content/uploads/mail-capture 2>/dev/null | sort'" ).split( '\n' ).filter( Boolean );
	const readMail = ( f ) => JSON.parse( sh( `docker exec supermall-wordpress-1 cat wp-content/uploads/mail-capture/${ f }` ) );
	const json = ( php ) => JSON.parse( lastLine( wpEval( php ) ) );
	const meta = ( id, key ) => json( `echo wp_json_encode( wc_get_order(${ id })->get_meta("${ key }") );` );
	const LEAKS = [ 'Alpha Test Supplier', 'Beta Test Supplier', 'test-supplier', 'Sold by' ];
	const GUEST = { cookie: '', nonces: {} };
	// "Denied": an error status, or a redirect that is not the action's own success page. State is always re-read too.
	const denied = ( r ) => [ 400, 401, 403, 404 ].includes( r.status ) || ( r.status === 302 && ! /(supermall_done|done|msg)=/.test( r.location ) );
	const mailsBefore = mailFiles();
	const CUST = Number( wp( 'user get e2e-customer --field=ID' ) );
	const OTHER = Number( wp( 'user get e2e-other-customer --field=ID 2>/dev/null || true' ) || wp( 'user create e2e-other-customer e2e-other@example.test --role=customer --porcelain' ) );
	const CUST_EMAIL = wp( `user get ${ CUST } --field=user_email` );
	const O = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php' ) ) );
	const U = JSON.parse( lastLine( wp( 'eval-file /seed/phase7-order.php 165 0' ) ) );
	assert( O.alpha && O.beta && U.alpha === U.order, 'phase 7 test orders: ' + JSON.stringify( [ O, U ] ) );
	wpEval( `foreach ([${ O.order },${ U.order }] as $id) { $o = wc_get_order($id); $o->set_customer_id(${ CUST }); $o->set_billing_email("${ CUST_EMAIL }"); $o->save(); }` );
	const itemOf = ( order, product ) => Number( lastLine( wpEval( `foreach (wc_get_order(${ order })->get_items() as $id => $it) { if ((int) $it->get_product_id() === ${ product }) { echo $id; break; } }` ) ) );
	const oItem = itemOf( O.order, 165 );
	const uItem = itemOf( U.order, 165 );
	const ids = [ O.order, O.alpha, O.beta, U.order ];
	const N = [ 'supermall_parcel_', 'supermall_complete_order_', 'supermall_return_received_', 'supermall_request_decide_', 'supermall_request_' ].flatMap( ( a ) => ids.map( ( i ) => a + i ) );
	const SA = { ...A, ...session( 2, N ) };
	const SB = { ...B, ...session( 3, N ) };
	const C = session( CUST, N );
	const X = session( OTHER, N );
	const ADM = session( 1, N );
	const attackers = ( owner ) => [ [ owner === 2 ? 'beta' : 'alpha', owner === 2 ? SB : SA ], [ 'customer', C ], [ 'guest', GUEST ] ];
	const slip = ( who, id ) => req( who, 'GET', `/dashboard/orders/?order_id=${ id }&supermall_slip=1` );
	const money = ( v ) => '₱' + Number( v ).toLocaleString( 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
	const totals = json( `$o = []; foreach ([${ O.order },${ O.alpha },${ O.beta },${ U.order }] as $id) { $o[$id] = wc_get_order($id)->get_total(); } echo wp_json_encode($o);` );

	// ---------------------------------------------------------------- ISO-4 slips, parcels, delivered
	await check( 'ISO-4 own packing slip works (split part and single-supplier order); COD amount is that part\'s only', async () => {
		const a = await slip( SA, O.alpha );
		assert( a.status === 200 && /Packing slip/.test( a.text ) && /Sampaguita/.test( a.text ), 'own slip ' + a.status );
		const amounts = a.text.match( /₱[\d,]+\.\d\d/g ) || [];
		assert.deepStrictEqual( amounts, [ money( totals[ O.alpha ] ) ], 'alpha slip amounts' );
		const u = await slip( SA, U.order );
		assert( u.status === 200 && ( u.text.match( /₱[\d,]+\.\d\d/g ) || [] ).join() === money( totals[ U.order ] ), 'unsplit slip' );
	} );
	for ( const [ part, owner, label ] of [ [ O.alpha, 2, 'split part' ], [ U.order, 2, 'single-supplier order' ], [ O.beta, 3, 'split part' ] ] ) {
		for ( const [ who, s ] of attackers( owner ) ) {
			await check( `ISO-4 ${ who }: no slip, parcel or "delivered" on someone else's ${ label }`, async () => {
				const r = await slip( s, part );
				assert( r.status !== 200 || ! /Packing slip/.test( r.text ), 'slip shown' );
				assert( ! /Sampaguita/.test( r.text ), 'address shown' );
				const p = await req( s, 'POST', `/dashboard/orders/?order_id=${ part }`, { form: { supermall_parcel_order: part, _supermall_parcel_nonce: s.nonces[ 'supermall_parcel_' + part ] || 'x', courier: 'jnt', tracking: 'ISO4TRACK01', last_parcel: '1' } } );
				assert( ! /supermall_done=parcel/.test( p.location ), 'parcel accepted' );
				const c = await req( s, 'POST', `/dashboard/orders/?order_id=${ part }`, { form: { supermall_complete_order: part, _supermall_nonce: s.nonces[ 'supermall_complete_order_' + part ] || 'x' } } );
				assert( ! /supermall_done=1/.test( c.location ), 'delivered accepted' );
				assert.deepStrictEqual( meta( part, '_supermall_parcels' ) || [], [], 'parcels changed' );
				assert.strictEqual( lastLine( wpEval( `echo wc_get_order(${ part })->get_status();` ) ), 'processing', 'status changed' );
			} );
		}
	}

	// ---------------------------------------------------------------- ISO-5 requests and returns
	wpEval( `foreach ([${ O.alpha },${ U.order }] as $id) { $p = wc_get_order($id); $p->update_status("completed"); $p = wc_get_order($id); $p->set_date_completed(time() - 86400); $p->save(); }` );
	const askReturn = ( who, order, item ) => req( who, 'POST', `/my-account/view-order/${ order }/`, { form: { supermall_request_order: order, _supermall_request_nonce: who.nonces[ 'supermall_request_' + order ] || 'x', supermall_request_type: 'return', [ `cancel_qty[${ item }]` ]: 1, cancel_reason: 'missing_item', cancel_note: 'ISO-5 missing' } } );
	const decide = ( who, order ) => req( who, 'POST', '/wp-admin/admin-post.php', { form: { action: 'supermall_request_decision', order, request: 1, decision: 'approve', answer: '', back: '1', _wpnonce: who.nonces[ 'supermall_request_decide_' + order ] || 'x' } } );
	const adminReceived = ( who, order ) => req( who, 'POST', '/wp-admin/admin-post.php', { form: { action: 'supermall_return_received', order, request: 1, _wpnonce: who.nonces[ 'supermall_return_received_' + order ] || 'x' } } );
	const supplierReceived = ( who, part ) => req( who, 'POST', `/dashboard/orders/?order_id=${ part }`, { form: { supermall_return_part: part, supermall_return_received: 1, _supermall_return_nonce: who.nonces[ 'supermall_return_received_' + part ] || 'x' } } );
	const reqStatus = ( order ) => ( meta( order, '_supermall_requests' ) || [] ).map( ( q ) => q.status ).join();
	await check( 'ISO-5 only the customer can ask; a supplier, another customer and a guest cannot', async () => {
		for ( const [ order, item ] of [ [ O.order, oItem ], [ U.order, uItem ] ] ) {
			for ( const s of [ SA, SB, X, GUEST ] ) {
				await askReturn( s, order, item );
			}
			assert.strictEqual( reqStatus( order ), '', 'request saved by someone else on ' + order );
			const r = await askReturn( C, order, item );
			assert( /supermall_request=sent/.test( r.location ), 'customer request ' + r.location );
			assert.strictEqual( reqStatus( order ), 'requested' );
		}
	} );
	await check( 'ISO-5 suppliers (even the order\'s own), customers and guests cannot decide a request', async () => {
		for ( const order of [ O.order, U.order ] ) {
			for ( const s of [ SA, SB, C, GUEST ] ) {
				const r = await decide( s, order );
				assert( denied( r ), `decision accepted (${ r.status } ${ r.location })` );
			}
			assert.strictEqual( reqStatus( order ), 'requested' );
			assert( /done=request_approved/.test( ( await decide( ADM, order ) ).location ), 'admin decision' );
		}
	} );
	await check( 'ISO-5 Returns panel only for the part\'s own supplier; nothing on the customer order for anyone', async () => {
		assert( /id="supermall-returns"/.test( ( await req( SA, 'GET', `/dashboard/orders/?order_id=${ O.alpha }` ) ).text ), 'own split part' );
		assert( /id="supermall-returns"/.test( ( await req( SA, 'GET', `/dashboard/orders/?order_id=${ U.order }` ) ).text ), 'own unsplit order' );
		for ( const [ s, id ] of [ [ SB, O.alpha ], [ SB, U.order ], [ SB, O.order ], [ SA, O.order ], [ C, O.alpha ], [ GUEST, U.order ] ] ) {
			const r = await req( s, 'GET', `/dashboard/orders/?order_id=${ id }` );
			assert( ! /supermall-returns|ISO-5 missing/.test( r.text ), `returns shown to ${ s === SB ? 'beta' : s === SA ? 'alpha' : 'customer/guest' } on ${ id }` );
		}
	} );
	await check( 'ISO-5 "item received": other supplier, customer and guest refused; the supplier cannot use the admin form', async () => {
		for ( const [ part, order ] of [ [ O.alpha, O.order ], [ U.order, U.order ] ] ) {
			for ( const s of [ SB, C, GUEST ] ) {
				await supplierReceived( s, part );
				const r = await adminReceived( s, order );
				assert( denied( r ), 'admin form accepted ' + r.status );
			}
			// For a single-supplier order the supplier's nonce action equals the admin form's: the capability check must hold.
			assert( denied( await adminReceived( SA, order ) ), 'supplier used the admin form' );
			assert.strictEqual( reqStatus( order ), 'approved', 'changed on ' + order );
			assert( /supermall_done=return_received/.test( ( await supplierReceived( SA, part ) ).location ), 'own supplier' );
		}
	} );

	// ---------------------------------------------------------------- ISO-6 settlements
	const ST = json( `
		$run = (int) get_option( "supermall_e2e_iso_run", 0 ) + 1; update_option( "supermall_e2e_iso_run", $run, false );
		$week = gmdate( "Y-m-d", strtotime( "2015-01-05 +" . ( 7 * $run ) . " days" ) );
		$out = [ "week" => $week ];
		foreach ( [ "a" => 2, "b" => 3 ] as $k => $uid ) {
			$s = \\Supermall\\Settlements\\StatementStore::for_week( $uid, $week );
			\\Supermall\\Settlements\\StatementStore::add_line( $s, [ "kind" => "adjustment", "line_key" => "iso6:" . $s["id"], "order_id" => 0, "item_id" => 0, "qty" => 0, "unit_cents" => 0, "amount_cents" => 12345, "note" => "ISO6-SECRET-" . strtoupper( $k ) ] );
			\\Supermall\\Settlements\\StatementStore::refresh( (int) $s["id"] );
			$out[ $k ] = (int) $s["id"];
		}
		echo wp_json_encode( $out );
	` );
	const STATE = () => lastLine( wpEval( `global $wpdb; echo wp_json_encode( [ $wpdb->get_results( $wpdb->prepare( "SELECT id, status, total_cents, net_cents, line_count, withholding_bp FROM {$wpdb->prefix}supermall_statements WHERE id IN (%d, %d) ORDER BY id", ${ ST.a }, ${ ST.b } ) ), get_option( "supermall_settlement_withholding_bp" ), get_option( "supermall_settlement_last_build" ) ] );` ) );
	const before6 = STATE();
	const S6 = {};
	for ( const [ k, uid ] of [ [ 'a', 2 ], [ 'b', 3 ], [ 'c', CUST ] ] ) {
		const acts = [ 'build_0', 'rate_0', ...[ 'approve', 'reopen', 'adjust', 'pay' ].flatMap( ( t ) => [ `${ t }_${ ST.a }`, `${ t }_${ ST.b }` ] ) ].map( ( a ) => 'supermall_settlement_' + a );
		S6[ k ] = session( uid, acts.concat( [ `supermall_settlement_csv_week_${ ST.week }`, `supermall_settlement_csv_statement_${ ST.a }`, `supermall_settlement_csv_statement_${ ST.b }`, `supermall_statement_csv_${ ST.a }`, `supermall_statement_csv_${ ST.b }` ] ) );
	}
	S6.g = GUEST;
	const SECRET = /ISO6-SECRET/;
	for ( const [ who, s ] of [ [ 'alpha', S6.a ], [ 'beta', S6.b ], [ 'customer', S6.c ], [ 'guest', S6.g ] ] ) {
		await check( `ISO-6 ${ who }: settlements admin page, every admin action and both admin CSVs refused`, async () => {
			for ( const q of [ '', `&week=${ ST.week }`, `&statement=${ ST.a }`, `&statement=${ ST.b }` ] ) {
				const r = await req( s, 'GET', '/wp-admin/admin.php?page=supermall-settlements' + q );
				assert( r.status !== 200 || ! /<h1[^>]*>\s*Supplier settlements/.test( r.text ), 'admin page shown' );
				assert( ! SECRET.test( r.text ), 'statement shown' );
			}
			for ( const [ task, id, extra ] of [ [ 'build', 0, {} ], [ 'rate', 0, { rate: '15' } ], ...[ ST.a, ST.b ].flatMap( ( id ) => [ [ 'approve', id, {} ], [ 'reopen', id, {} ], [ 'adjust', id, { amount: '999', reason: 'iso' } ], [ 'pay', id, { paid_on: '2015-02-02', method: 'gcash', reference: 'ISO', amount: '123.45' } ] ] ) ] ) {
				const r = await req( s, 'POST', '/wp-admin/admin-post.php', { form: { action: 'supermall_settlement', do: task, statement: id, _wpnonce: s.nonces[ `supermall_settlement_${ task }_${ id }` ] || 'x', ...extra } } );
				assert( denied( r ), `${ task } ${ id } accepted (${ r.status } ${ r.location })` );
			}
			for ( const q of [ `week=${ ST.week }&_wpnonce=${ s.nonces[ 'supermall_settlement_csv_week_' + ST.week ] || 'x' }`, `statement=${ ST.a }&_wpnonce=${ s.nonces[ 'supermall_settlement_csv_statement_' + ST.a ] || 'x' }` ] ) {
				const r = await req( s, 'GET', '/wp-admin/admin-post.php?action=supermall_settlement_csv&' + q );
				assert( ! SECRET.test( r.text ) && ! /text\/csv/.test( r.type || '' ), 'admin CSV served' );
			}
			assert.strictEqual( STATE(), before6, 'settlement data changed' );
		} );
	}
	await check( 'ISO-6 supplier statement page and CSV: own only; other supplier, customer, guest and forged IDs see nothing', async () => {
		const own = await req( S6.a, 'GET', `/dashboard/earnings/?statement=${ ST.a }` );
		assert( /ISO6-SECRET-A/.test( own.text ) && ! /ISO6-SECRET-B/.test( own.text ), 'own statement' );
		const csv = await req( S6.a, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ ST.a }&_wpnonce=${ S6.a.nonces[ 'supermall_statement_csv_' + ST.a ] }` );
		assert( /ISO6-SECRET-A/.test( csv.text ), 'own CSV' );
		for ( const [ s, id ] of [ [ S6.b, ST.a ], [ S6.a, ST.b ], [ S6.c, ST.a ], [ S6.g, ST.a ] ] ) {
			const page = await req( s, 'GET', `/dashboard/earnings/?statement=${ id }` );
			const file = await req( s, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ id }&_wpnonce=${ s.nonces[ 'supermall_statement_csv_' + id ] || 'x' }` );
			assert( ! SECRET.test( page.text ) && ! SECRET.test( file.text ), 'statement ' + id + ' leaked' );
		}
		for ( const bad of [ '0', '-1', '999999999', `${ ST.a }abc`, '1e3', '%27%20OR%201%3D1' ] ) {
			const page = await req( S6.b, 'GET', `/dashboard/earnings/?statement=${ bad }` );
			const file = await req( S6.b, 'GET', `/dashboard/earnings/?supermall_statement_csv=${ bad }&_wpnonce=${ S6.b.nonces[ 'supermall_statement_csv_' + ST.a ] }` );
			assert( page.status < 500 && file.status < 500 && ! SECRET.test( page.text + file.text ), 'forged id ' + bad );
		}
	} );
	wpEval( `global $wpdb; foreach ([${ ST.a },${ ST.b }] as $id) { $wpdb->delete( $wpdb->prefix . "supermall_statement_lines", [ "statement_id" => $id ] ); $wpdb->delete( $wpdb->prefix . "supermall_statements", [ "id" => $id ] ); }` );

	// ---------------------------------------------------------------- ISO-7 customer side
	await check( 'ISO-7 customer order pages show no supplier or part number', async () => {
		for ( const order of [ O.order, U.order ] ) {
			const r = await req( C, 'GET', `/my-account/view-order/${ order }/` );
			assert( r.status === 200 && /Sampaguita/.test( r.text ), 'own order page' );
			for ( const leak of LEAKS.concat( [ `#${ O.alpha }`, `#${ O.beta }`, `view-order/${ O.alpha }`, `view-order/${ O.beta }` ] ) ) {
				assert( ! r.text.includes( leak ), `"${ leak }" on order ${ order }` );
			}
		}
	} );
	await check( 'ISO-7 another customer and a guest see nothing of the order (page, parcels, requests)', async () => {
		for ( const s of [ X, GUEST ] ) {
			for ( const id of [ O.order, O.alpha, U.order ] ) {
				const r = await req( s, 'GET', `/my-account/view-order/${ id }/` );
				assert( ! /Sampaguita|ISO-5 missing|Ship Tester/.test( r.text ), 'order shown to ' + ( s === X ? 'other customer' : 'guest' ) );
			}
		}
	} );
	await check( 'ISO-7 emails to the customer during these tests name no supplier', async () => {
		const mails = mailFiles().filter( ( f ) => ! mailsBefore.includes( f ) ).map( readMail ).filter( ( m ) => [].concat( m.to ).join( ',' ) === CUST_EMAIL );
		assert( mails.length >= 4, 'expected request emails, got ' + mails.length );
		for ( const m of mails ) {
			for ( const leak of LEAKS ) {
				assert( ! ( m.subject + m.message ).includes( leak ), `"${ leak }" in "${ m.subject }"` );
			}
		}
	} );

	// Clean up the test photos.
	wpEval( `wp_delete_attachment(${ A.att }, true); wp_delete_attachment(${ B.att }, true);` );

	const failed = results.filter( ( r ) => r[ 0 ] !== 'PASS' );
	for ( const r of results ) {
		console.log( r.join( '  ' ) );
	}
	console.log( failed.length ? `ISOLATION FAIL (${ failed.length } of ${ results.length })` : `ISOLATION PASS (${ results.length })` );
	process.exit( failed.length ? 1 : 0 );
} )();
