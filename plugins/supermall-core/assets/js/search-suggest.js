/* Supermall search suggestions: ARIA 1.2 combobox on the header search. No dependencies.
 * Results are built with DOM methods and textContent only (never innerHTML), so nothing from the server is parsed as HTML. */
( function () {
	'use strict';

	var config = window.smSuggest;
	if ( ! config || ! config.endpoint || ! window.fetch ) {
		return;
	}

	var MIN = 2;
	var DELAY = 180;

	function init( input, index ) {
		var form = input.form;
		if ( ! form ) {
			return;
		}
		var listId = 'sm-suggest-' + index;
		var list = document.createElement( 'div' );
		list.id = listId;
		list.className = 'sm-suggest';
		list.setAttribute( 'role', 'listbox' );
		list.setAttribute( 'aria-label', input.getAttribute( 'aria-label' ) || 'Search suggestions' );
		list.hidden = true;
		form.classList.add( 'sm-suggest-host' );
		form.appendChild( list );

		var status = document.createElement( 'div' );
		status.className = 'screen-reader-text';
		status.setAttribute( 'role', 'status' );
		form.appendChild( status );

		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-expanded', 'false' );
		input.setAttribute( 'aria-controls', listId );
		input.setAttribute( 'autocomplete', 'off' );

		var timer = null;
		var controller = null;
		var cache = new Map();
		var options = [];
		var active = -1;
		var lastTerm = '';

		function close() {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		}

		function setActive( i ) {
			if ( active > -1 && options[ active ] ) {
				options[ active ].classList.remove( 'is-active' );
				options[ active ].setAttribute( 'aria-selected', 'false' );
			}
			active = i;
			if ( i > -1 && options[ i ] ) {
				options[ i ].classList.add( 'is-active' );
				options[ i ].setAttribute( 'aria-selected', 'true' );
				input.setAttribute( 'aria-activedescendant', options[ i ].id );
				options[ i ].scrollIntoView( { block: 'nearest' } );
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		}

		function option( item, kind, n ) {
			var a = document.createElement( 'a' );
			a.id = listId + '-opt-' + n;
			a.className = 'sm-suggest__option sm-suggest__option--' + kind;
			a.setAttribute( 'role', 'option' );
			a.setAttribute( 'aria-selected', 'false' );
			a.tabIndex = -1;
			a.href = item.url;
			if ( 'product' === kind ) {
				var img = document.createElement( 'img' );
				img.src = item.image;
				img.alt = '';
				img.width = 44;
				img.height = 44;
				img.loading = 'lazy';
				a.appendChild( img );
			}
			var text = document.createElement( 'span' );
			text.className = 'sm-suggest__text';
			var name = document.createElement( 'span' );
			name.className = 'sm-suggest__name';
			name.textContent = item.name;
			text.appendChild( name );
			if ( item.price ) {
				var price = document.createElement( 'span' );
				price.className = 'sm-suggest__price';
				price.textContent = item.price;
				text.appendChild( price );
			}
			a.appendChild( text );
			a.addEventListener( 'mousedown', function ( e ) {
				e.preventDefault(); // Keep focus in the input until navigation.
			} );
			return a;
		}

		function group( label, items, kind ) {
			var g = document.createElement( 'div' );
			g.setAttribute( 'role', 'group' );
			var head = document.createElement( 'div' );
			head.className = 'sm-suggest__head';
			head.setAttribute( 'role', 'presentation' );
			head.id = listId + '-' + kind;
			head.textContent = label;
			g.setAttribute( 'aria-labelledby', head.id );
			g.appendChild( head );
			items.forEach( function ( item ) {
				var o = option( item, kind, options.length );
				options.push( o );
				g.appendChild( o );
			} );
			return g;
		}

		function render( data, term ) {
			if ( term !== input.value.trim() ) {
				return; // Stale response.
			}
			list.textContent = '';
			options = [];
			active = -1;
			var cats = ( data && data.categories ) || [];
			var prods = ( data && data.products ) || [];
			if ( cats.length ) {
				list.appendChild( group( config.labels.categories, cats, 'category' ) );
			}
			if ( prods.length ) {
				list.appendChild( group( config.labels.products, prods, 'product' ) );
			}
			if ( ! options.length ) {
				var none = document.createElement( 'div' );
				none.className = 'sm-suggest__none';
				none.textContent = config.labels.none;
				list.appendChild( none );
			}
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			status.textContent = options.length ? config.labels.count.replace( '%d', String( options.length ) ) : config.labels.none;
		}

		function search( term ) {
			if ( cache.has( term ) ) {
				render( cache.get( term ), term );
				return;
			}
			if ( controller ) {
				controller.abort();
			}
			controller = 'AbortController' in window ? new AbortController() : null;
			var url = config.endpoint + ( config.endpoint.indexOf( '?' ) > -1 ? '&' : '?' ) + 'q=' + encodeURIComponent( term );
			fetch( url, { credentials: 'omit', signal: controller ? controller.signal : undefined } )
				.then( function ( r ) {
					if ( ! r.ok ) {
						throw new Error( String( r.status ) );
					}
					return r.json();
				} )
				.then( function ( data ) {
					cache.set( term, data );
					render( data, term );
				} )
				.catch( function () {
					close(); // Network error, rate limit or abort: normal search still works.
				} );
		}

		input.addEventListener( 'input', function () {
			var term = input.value.trim();
			clearTimeout( timer );
			if ( term.length < MIN ) {
				lastTerm = '';
				close();
				return;
			}
			if ( term === lastTerm ) {
				return;
			}
			lastTerm = term;
			timer = setTimeout( function () {
				search( term );
			}, DELAY );
		} );

		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				if ( list.hidden || ! options.length ) {
					return;
				}
				e.preventDefault();
				var next = 'ArrowDown' === e.key ? active + 1 : active - 1;
				if ( next >= options.length ) {
					next = 0;
				}
				if ( next < -1 ) {
					next = options.length - 1;
				}
				setActive( next );
			} else if ( 'Enter' === e.key && active > -1 && ! list.hidden ) {
				e.preventDefault();
				window.location.assign( options[ active ].href );
			} else if ( 'Escape' === e.key && ! list.hidden ) {
				e.preventDefault();
				close();
			}
		} );

		input.addEventListener( 'blur', function () {
			setTimeout( close, 120 );
		} );
		input.addEventListener( 'focus', function () {
			if ( options.length && input.value.trim() === lastTerm && lastTerm.length >= MIN ) {
				list.hidden = false;
				input.setAttribute( 'aria-expanded', 'true' );
			}
		} );
	}

	function start() {
		document.querySelectorAll( '.sm-search input[type="search"]' ).forEach( init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
