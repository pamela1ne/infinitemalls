/* Supermall "Recently viewed": product IDs in localStorage only; details fetched fresh from the WooCommerce Store API.
 * Rendering uses DOM methods and textContent only. No dependencies. */
( function () {
	'use strict';

	var KEY = 'sm_recently_viewed';
	var MAX_STORED = 12;
	var MAX_SHOWN = 8;

	function read() {
		try {
			var ids = JSON.parse( window.localStorage.getItem( KEY ) || '[]' );
			return Array.isArray( ids ) ? ids.filter( function ( id ) {
				return Number.isInteger( id ) && id > 0;
			} ) : [];
		} catch ( e ) {
			return []; // Storage blocked (private mode) or corrupted: behave as empty.
		}
	}

	function write( ids ) {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( ids ) );
		} catch ( e ) {
			// Ignore: the feature simply stays off.
		}
	}

	function remember( id ) {
		var ids = read().filter( function ( x ) {
			return x !== id;
		} );
		ids.unshift( id );
		write( ids.slice( 0, MAX_STORED ) );
	}

	function money( amount, p ) {
		var minor = typeof p.currency_minor_unit === 'number' ? p.currency_minor_unit : 2;
		var value = ( parseInt( amount, 10 ) || 0 ) / Math.pow( 10, minor );
		var parts = value.toFixed( minor ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, p.currency_thousand_separator || ',' );
		var number = parts.length > 1 ? parts[ 0 ] + ( p.currency_decimal_separator || '.' ) + parts[ 1 ] : parts[ 0 ];
		return ( p.currency_prefix || '' ) + number + ( p.currency_suffix || '' );
	}

	function priceText( product ) {
		var p = product.prices;
		if ( ! p || ! p.price ) {
			return '';
		}
		var range = p.price_range;
		if ( range && range.min_amount && range.max_amount && range.min_amount !== range.max_amount ) {
			return money( range.min_amount, p ) + ' – ' + money( range.max_amount, p );
		}
		return money( p.price, p );
	}

	function card( product, placeholder ) {
		var li = document.createElement( 'li' );
		var a = document.createElement( 'a' );
		a.className = 'sm-recent__card';
		a.href = product.permalink;
		var img = document.createElement( 'img' );
		var image = product.images && product.images[ 0 ];
		img.src = image ? image.thumbnail || image.src : placeholder;
		img.alt = '';
		img.width = 160;
		img.height = 160;
		img.loading = 'lazy';
		img.decoding = 'async';
		var name = document.createElement( 'span' );
		name.className = 'sm-recent__name';
		var tmp = document.createElement( 'textarea' );
		tmp.innerHTML = product.name; // Decode entities only: a textarea never parses markup or runs scripts.
		name.textContent = tmp.value;
		a.appendChild( img );
		a.appendChild( name );
		var price = priceText( product );
		if ( price ) {
			var pr = document.createElement( 'span' );
			pr.className = 'sm-recent__price';
			pr.textContent = price;
			a.appendChild( pr );
		}
		li.appendChild( a );
		return li;
	}

	function show( section ) {
		var current = parseInt( section.getAttribute( 'data-current' ), 10 ) || 0;
		var config = {};
		try {
			config = JSON.parse( section.getAttribute( 'data-config' ) || '{}' );
		} catch ( e ) {
			return;
		}
		var ids = read().filter( function ( id ) {
			return id !== current;
		} ).slice( 0, MAX_SHOWN );
		if ( ! ids.length || ! config.api || ! window.fetch ) {
			return;
		}
		var url = config.api + ( config.api.indexOf( '?' ) > -1 ? '&' : '?' ) + 'include=' + ids.join( ',' ) + '&per_page=' + ids.length;
		fetch( url, { credentials: 'omit' } )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( String( r.status ) );
				}
				return r.json();
			} )
			.then( function ( products ) {
				if ( ! Array.isArray( products ) || ! products.length ) {
					return;
				}
				var byId = {};
				products.forEach( function ( p ) {
					byId[ p.id ] = p;
				} );
				var list = section.querySelector( '.sm-recent__list' );
				list.textContent = '';
				ids.forEach( function ( id ) {
					if ( byId[ id ] ) {
						list.appendChild( card( byId[ id ], config.placeholder ) );
					}
				} );
				// Forget products that no longer exist or are hidden.
				write( read().filter( function ( id ) {
					return id === current || byId[ id ] || ids.indexOf( id ) === -1;
				} ) );
				section.hidden = ! list.children.length;
			} )
			.catch( function () {
				// Leave the section hidden.
			} );
	}

	function start() {
		var sections = document.querySelectorAll( '[data-sm-recent]' );
		if ( ! sections.length ) {
			return;
		}
		var current = parseInt( sections[ 0 ].getAttribute( 'data-current' ), 10 ) || 0;
		sections.forEach( function ( section ) {
			show( section );
			var clear = section.querySelector( '.sm-recent__clear' );
			clear.addEventListener( 'click', function () {
				write( [] );
				section.hidden = true;
			} );
		} );
		if ( current > 0 ) {
			remember( current ); // After showing, so the current product is not listed on its own page.
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
