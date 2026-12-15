/**
 * Phase 8 step 1 end-to-end checks against the LOCAL Docker store (never the live site), with Yoast SEO active.
 * Run with: bash tests/e2e/run.sh (it passes SM_WP in).
 * Every public page: one title, one description where one can be made, one canonical, one robots tag, valid
 * structured data with one breadcrumb set and no person; products: store as seller, price, "product" share tags,
 * description from the short description, photo alt text (WooCommerce's fallback); filter/sort/search URLs noindex; private pages noindex
 * and in no sitemap; no author sitemap; robots.txt; and a supplier-leak scan of every page, sitemap and data block.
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
async function get( p ) {
	const url = p.startsWith( 'http' ) ? p : BASE + p;
	for ( let i = 0; ; i++ ) {
		try {
			const r = await fetch( url, { redirect: 'manual', headers: { Connection: 'close' }, signal: AbortSignal.timeout( 60000 ) } );
			return { status: r.status, text: await r.text(), location: r.headers.get( 'location' ) || '' };
		} catch ( e ) {
			if ( i >= 2 ) {
				throw new Error( `GET ${ url }: ${ e.message }` );
			}
		}
	}
}
const decode = ( s ) => s.replace( /&#8211;/g, '–' ).replace( /&#8217;/g, '’' ).replace( /&amp;/g, '&' ).replace( /&quot;/g, '"' ).replace( /&#039;/g, "'" );

/** Head tags of a page. */
function head( html ) {
	const h = html.split( '</head>' )[ 0 ];
	const all = ( re ) => [ ...h.matchAll( re ) ].map( ( m ) => decode( m[ 1 ] ) );
	const ld = [];
	for ( const m of html.matchAll( /<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g ) ) {
		const data = JSON.parse( m[ 1 ] ); // Throws on invalid JSON-LD.
		ld.push( ...( data[ '@graph' ] || [ data ] ) );
	}
	return {
		titles: all( /<title>([^<]*)<\/title>/g ),
		descs: all( /<meta name="description" content="([^"]*)"/g ),
		robots: all( /<meta name=['"]robots['"] content=['"]([^'"]*)['"]/g ),
		canons: all( /<link rel="canonical" href="([^"]*)"/g ),
		meta: ( prop ) => all( new RegExp( `<meta (?:property|name)="${ prop }" content="([^"]*)"`, 'g' ) ),
		ld,
		raw: html,
	};
}
const types = ( ld ) => ld.flatMap( ( p ) => [].concat( p[ '@type' ] ) );
const count = ( arr, v ) => arr.filter( ( x ) => x === v ).length;

( async () => {
	const seed = JSON.parse( lastLine( wp( 'eval-file /seed/seo-setup.php' ) ) );
	const sized = lastLine( wp( `eval 'echo get_permalink( (int) get_posts( array( "post_type" => "product", "post_status" => "publish", "numberposts" => 1, "fields" => "ids", "tax_query" => array( array( "taxonomy" => "product_type", "field" => "slug", "terms" => "variable" ) ) ) )[0] );'` ) );
	const post = lastLine( wp( `eval '$p = get_posts( array( "post_type" => "post", "post_status" => "publish", "numberposts" => 1, "fields" => "ids" ) ); echo $p ? get_permalink( $p[0] ) : "";'` ) );
	const scanned = []; // [ label, text ] for the leak scan.

	const pages = {
		home: '/',
		shop: '/shop/',
		category: seed.category,
		product: seed.product,
		sized: sized,
		page: '/sample-page/',
	};
	if ( post ) {
		pages.post = post;
	}
	const got = {};
	for ( const [ key, url ] of Object.entries( pages ) ) {
		const r = await get( url );
		got[ key ] = head( r.text );
		got[ key ].status = r.status;
		scanned.push( [ key, r.text ] );
	}

	await check( 'public pages: 200, one title, one canonical, one robots tag (index), valid structured data with one breadcrumb set and no person', async () => {
		for ( const [ key, h ] of Object.entries( got ) ) {
			assert.strictEqual( h.status, 200, key );
			assert.strictEqual( h.titles.length, 1, key + ' titles' );
			assert.ok( ! /[–|-]\s*$/.test( h.titles[ 0 ] ), key + ' title ends in a separator: ' + h.titles[ 0 ] );
			assert.strictEqual( h.canons.length, 1, key + ' canonicals' );
			assert.strictEqual( h.robots.length, 1, key + ' robots tags' );
			assert.ok( /^index, follow/.test( h.robots[ 0 ] ), key + ' robots: ' + h.robots[ 0 ] );
			assert.ok( h.descs.length <= 1, key + ' descriptions' );
			assert.strictEqual( count( types( h.ld ), 'BreadcrumbList' ), 1, key + ' breadcrumb sets: ' + types( h.ld ) );
			assert.strictEqual( count( types( h.ld ), 'Person' ), 0, key + ' Person in structured data' );
			assert.ok( ! JSON.stringify( h.ld ).includes( '/schema/person/' ), key + ' person reference' );
			assert.ok( ! /"author"\s*:/.test( JSON.stringify( h.ld ) ), key + ' author in structured data' );
		}
	} );

	await check( 'titles use "Name – site"; home, category and product have a description', async () => {
		assert.strictEqual( got.product.titles[ 0 ], `${ seed.name } – ${ seed.site }` );
		assert.strictEqual( got.home.titles[ 0 ], `${ seed.site } – Everyday goods delivered across the Philippines` );
		assert.strictEqual( got.home.descs[ 0 ], 'Everyday goods delivered across the Philippines' );
		assert.strictEqual( got.category.titles[ 0 ], `SEO Test Category – ${ seed.site }` );
		assert.strictEqual( got.category.descs[ 0 ], 'Feeds for laying hens, from starter to layer mash.' );
		assert.strictEqual( got.product.descs.length, 1 );
	} );

	await check( 'product description comes from the short description: plain text, no shortcode, ≤155 characters, cut at a word', async () => {
		const d = got.product.descs[ 0 ];
		assert.ok( d.startsWith( 'Complete layer mash for hens from 18 weeks: calcium' ), d );
		assert.ok( d.length <= 155, String( d.length ) );
		assert.ok( d.endsWith( '…' ) && ! /\s…$/.test( d ), d );
		assert.ok( ! /[<>[\]]/.test( d ), 'markup or shortcode left: ' + d );
	} );

	await check( 'product: one Product with the store as seller, price in PHP; shared as "product" with price and stock', async () => {
		const products = got.product.ld.filter( ( p ) => [].concat( p[ '@type' ] ).includes( 'Product' ) );
		assert.strictEqual( products.length, 1 );
		const offer = [].concat( products[ 0 ].offers )[ 0 ];
		assert.strictEqual( offer.seller[ '@type' ], 'Organization' );
		assert.strictEqual( decode( offer.seller.name ), seed.site );
		assert.strictEqual( offer.priceCurrency, 'PHP' );
		assert.strictEqual( got.product.meta( 'og:type' )[ 0 ], 'product' );
		assert.deepStrictEqual( got.product.meta( 'product:price:amount' ), [ seed.price ] );
		assert.deepStrictEqual( got.product.meta( 'product:price:currency' ), [ 'PHP' ] );
		assert.deepStrictEqual( got.product.meta( 'product:availability' ), [ 'in stock' ] );
		assert.strictEqual( got.sized.meta( 'og:type' )[ 0 ], 'product' );
	} );

	await check( 'product photo without alt text shows the product name as alt (WooCommerce\'s own fallback), on the product and category pages', async () => {
		const imgs = [ ...( got.product.raw + got.category.raw ).matchAll( /<img [^>]*seo-test-photo[^>]*>/g ) ].map( ( m ) => m[ 0 ] );
		assert.ok( /<img [^>]*seo-test-photo/.test( got.category.raw ), 'photo not shown on the category page' );
		assert.ok( imgs.length >= 1, 'photo not shown' );
		for ( const img of imgs ) {
			assert.ok( img.includes( `alt="${ seed.name }"` ), img.slice( 0, 160 ) );
		}
	} );

	await check( 'no "Written by" share label and no author in share tags', async () => {
		for ( const [ key, h ] of Object.entries( got ) ) {
			assert.ok( ! h.raw.includes( 'Written by' ), key );
			assert.strictEqual( h.meta( 'author' ).length, 0, key + ' meta author' );
			assert.strictEqual( h.meta( 'article:author' ).length, 0, key + ' article:author' );
		}
	} );

	await check( 'filter, price, rating and sort URLs (shop and category) and search: noindex, follow; canonical to the plain listing', async () => {
		const cat = new URL( seed.category ).pathname;
		const urls = [
			[ '/shop/?filter_size=small', '/shop/' ],
			[ '/shop/?filter_stock_status=instock', '/shop/' ],
			[ '/shop/?min_price=100&max_price=900', '/shop/' ],
			[ '/shop/?rating_filter=4', '/shop/' ],
			[ '/shop/?orderby=price-desc', '/shop/' ],
			[ cat + '?orderby=popularity', cat ],
			[ cat + '?filter_brand=x&query_type_brand=or', cat ],
			[ '/?s=feed&post_type=product', null ],
		];
		for ( const [ u, canon ] of urls ) {
			const r = await get( u );
			const h = head( r.text );
			scanned.push( [ u, r.text ] );
			assert.strictEqual( h.robots.length, 1, u );
			assert.ok( /noindex/.test( h.robots[ 0 ] ) && /(^|, )follow/.test( h.robots[ 0 ] ), u + ' robots: ' + h.robots[ 0 ] );
			if ( canon ) {
				assert.deepStrictEqual( h.canons, [ BASE + canon ], u );
			}
		}
	} );

	await check( 'private pages (cart, account, supplier pages): noindex or redirect, never indexable', async () => {
		for ( const u of seed.private ) {
			const r = await get( u );
			if ( r.status >= 300 && r.status < 400 ) {
				continue; // Guests are sent to sign in (dashboard, my-orders) or to the cart (empty checkout).
			}
			if ( r.status === 404 ) {
				continue; // Closed (Store List).
			}
			const h = head( r.text );
			assert.strictEqual( h.robots.length, 1, u );
			assert.ok( /noindex/.test( h.robots[ 0 ] ), u + ' robots: ' + h.robots[ 0 ] );
		}
	} );

	const sitemaps = [];
	await check( 'sitemaps: WordPress sitemap moved to Yoast\'s; no author sitemap; product sitemap lists the product; no private page anywhere', async () => {
		const core = await get( '/wp-sitemap.xml' );
		assert.strictEqual( core.status, 301 );
		assert.ok( core.location.endsWith( '/sitemap_index.xml' ), core.location );
		const index = await get( '/sitemap_index.xml' );
		assert.strictEqual( index.status, 200 );
		scanned.push( [ 'sitemap_index', index.text ] );
		const children = [ ...index.text.matchAll( /<loc>([^<]+)<\/loc>/g ) ].map( ( m ) => m[ 1 ] );
		assert.ok( children.length >= 3, 'sitemaps: ' + children.length );
		assert.ok( ! children.some( ( c ) => /author/.test( c ) ), 'author sitemap listed' );
		assert.strictEqual( ( await get( '/author-sitemap.xml' ) ).status, 404 );
		for ( const c of children ) {
			const r = await get( c );
			assert.strictEqual( r.status, 200, c );
			sitemaps.push( r.text );
			scanned.push( [ c, r.text ] );
		}
		const locs = sitemaps.flatMap( ( t ) => [ ...t.matchAll( /<loc>([^<]+)<\/loc>/g ) ].map( ( m ) => m[ 1 ] ) );
		assert.ok( locs.includes( seed.product ), 'product missing from sitemaps' );
		for ( const p of seed.private ) {
			assert.ok( ! locs.includes( p ), 'private page in sitemap: ' + p );
		}
		assert.ok( ! locs.some( ( l ) => /\/(author|store)\//.test( l ) || /[?&]author=/.test( l ) ), 'author or store URL in sitemap' );
	} );

	await check( 'robots.txt: Yoast sitemap, WooCommerce add-to-cart rule kept, nothing blocks the catalogue', async () => {
		const r = await get( '/robots.txt' );
		scanned.push( [ 'robots.txt', r.text ] );
		assert.ok( r.text.includes( `Sitemap: ${ BASE }/sitemap_index.xml` ), r.text );
		assert.ok( r.text.includes( 'Disallow: /*?add-to-cart=' ) );
		assert.ok( ! /Disallow:\s*\/(product|shop|product-category)?\s*$/m.test( r.text ), 'catalogue blocked' );
	} );

	await check( 'AEO/GEO robots.txt: every AI crawler named once with exactly the rules of all crawlers; none blocked from the site', async () => {
		const r = await get( '/robots.txt' );
		const txt = r.text;
		const begin = txt.indexOf( '# BEGIN infinitemalls AI crawlers' );
		const end = txt.indexOf( '# END infinitemalls AI crawlers' );
		assert.ok( begin >= 0 && end > begin, 'AI crawler block missing' );
		const block = txt.slice( begin, end );
		for ( const bot of [ 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Claude-SearchBot', 'GPTBot', 'ClaudeBot', 'Google-Extended', 'CCBot' ] ) {
			assert.strictEqual( ( txt.match( new RegExp( `^User-agent: ${ bot }$`, 'gim' ) ) || [] ).length, 1, bot );
		}
		const rules = ( t ) => t.split( '\n' ).filter( ( l ) => /^(Allow|Disallow):\s*\S/.test( l ) );
		const starRules = [ ...new Set( txt.split( /\n(?=User-agent:)/ ).filter( ( g ) => /^User-agent: \*$/m.test( g ) && ! g.includes( '# BEGIN infinitemalls' ) ).flatMap( rules ) ) ];
		assert.deepStrictEqual( rules( block ), starRules );
		assert.ok( ! /^Disallow:\s*\/\s*$/m.test( block ), 'whole site blocked for AI crawlers' );
	} );

	await check( 'AEO/GEO llms.txt: served as text, lists the Shop, no private page, plain-text descriptions', async () => {
		const r = await get( '/llms.txt' );
		scanned.push( [ 'llms.txt', r.text ] );
		assert.strictEqual( r.status, 200 );
		assert.ok( r.text.includes( '](' + BASE + '/shop/)' ), 'Shop missing' );
		for ( const p of seed.private ) {
			assert.ok( ! r.text.includes( '](' + p + ')' ), 'private page listed: ' + p );
		}
		assert.ok( ! /\\<|<p>|\[gallery/.test( r.text ), 'HTML or shortcode in llms.txt' );
		assert.ok( ! /\/(author|store)\//.test( r.text ), 'author or store URL' );
	} );

	await check( 'AEO/GEO product data: brand and the page\'s attributes as properties; store still the seller', async () => {
		const p = got.product.ld.find( ( x ) => [].concat( x[ '@type' ] ).includes( 'Product' ) );
		assert.deepStrictEqual( p.brand, { '@type': 'Brand', name: seed.brand } );
		const props = Object.fromEntries( ( p.additionalProperty || [] ).map( ( x ) => [ x.name, x.value ] ) );
		assert.deepStrictEqual( props, seed.props );
		for ( const [ k, v ] of Object.entries( seed.props ) ) {
			assert.ok( new RegExp( `${ k }[\\s\\S]{0,400}${ v }` ).test( got.product.raw.replace( /<[^>]+>/g, ' ' ) ), `"${ k }: ${ v }" not visible on the page` );
		}
		assert.strictEqual( decode( [].concat( p.offers )[ 0 ].seller.name ), seed.site );
	} );

	await check( 'AEO/GEO Key facts on the product page: brand, attributes, price per kg from the real price, stock, delivery; in the HTML (no script)', async () => {
		const m = got.product.raw.match( /<section class="sm-facts"[\s\S]*?<\/section>/ );
		assert.ok( m, 'Key facts missing' );
		const facts = Object.fromEntries( [ ...m[ 0 ].matchAll( /<dt>([^<]*)<\/dt><dd>([\s\S]*?)<\/dd>/g ) ].map( ( x ) => [ decode( x[ 1 ] ), decode( x[ 2 ].replace( /<[^>]+>/g, '' ) ) ] ) );
		assert.strictEqual( facts.Brand, seed.brand );
		assert.strictEqual( facts[ 'Bag Size' ], seed.props[ 'Bag Size' ] );
		assert.strictEqual( facts[ 'Price per kg' ], '₱' + ( Number( seed.price ) / 25 ).toFixed( 2 ) );
		assert.strictEqual( facts.Availability, 'In stock' );
		assert.ok( /^Anywhere in the Philippines/.test( facts.Delivery ), facts.Delivery );
		assert.ok( ! ( 'Returns' in facts ), 'returns line shown while the returns page is a draft' );
		const sized = got.sized.raw.match( /<section class="sm-facts"[\s\S]*?<\/section>/ );
		assert.ok( sized && ! sized[ 0 ].includes( 'Price per kg' ), 'price per kg on a product with sizes' );
	} );

	await check( 'supplier-leak scan: no supplier login, name, email or store name in any page, sitemap, data block or robots.txt', async () => {
		assert.ok( seed.leaks.length >= 4, 'no supplier identifiers to scan for' );
		for ( const [ label, text ] of scanned ) {
			const low = decode( text ).toLowerCase();
			for ( const id of seed.leaks ) {
				assert.ok( ! low.includes( id.toLowerCase() ), `"${ id }" found in ${ label }` );
			}
		}
	} );

	let failed = 0;
	for ( const [ status, name, why ] of results ) {
		console.log( `${ status }  ${ name }${ why ? '  →  ' + why : '' }` );
		failed += status === 'FAIL' ? 1 : 0;
	}
	console.log( `\nSEO: ${ results.length - failed }/${ results.length } passed` );
	process.exit( failed ? 1 : 0 );
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
