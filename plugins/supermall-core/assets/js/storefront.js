/* Supermall storefront behaviours: category mega menu, sale countdown, bottom nav. No dependencies. */
( function () {
	'use strict';

	function initMenu() {
		var root = document.querySelector( '[data-sm-catmenu]' );
		if ( ! root ) {
			return;
		}
		var toggle = root.querySelector( '.sm-catmenu__toggle' );
		var panel = root.querySelector( '.sm-megamenu' );
		var opener = null;

		function open( from ) {
			opener = from || toggle;
			panel.hidden = false;
			toggle.setAttribute( 'aria-expanded', 'true' );
			document.documentElement.classList.add( 'sm-menu-open' );
			// Focus the first control that is actually visible (the close button is hidden on desktop).
			var first = Array.prototype.find.call( panel.querySelectorAll( 'a, button' ), function ( n ) {
				return null !== n.offsetParent;
			} );
			if ( first ) {
				first.focus();
			}
		}
		function close( restoreFocus ) {
			if ( panel.hidden ) {
				return;
			}
			panel.hidden = true;
			toggle.setAttribute( 'aria-expanded', 'false' );
			document.documentElement.classList.remove( 'sm-menu-open' );
			if ( restoreFocus && opener ) {
				opener.focus();
			}
		}

		toggle.addEventListener( 'click', function () {
			if ( panel.hidden ) {
				open( toggle );
			} else {
				close( true );
			}
		} );
		root.querySelector( '[data-sm-catmenu-close]' ).addEventListener( 'click', function () {
			close( true );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				close( true );
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! panel.hidden && ! root.contains( e.target ) && ! e.target.closest( '[data-sm-catmenu-open]' ) ) {
				close( false );
			}
		} );
		document.querySelectorAll( '[data-sm-catmenu-open]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				open( btn );
			} );
		} );
	}

	function initSearchFocus() {
		document.querySelectorAll( '[data-sm-search-focus]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var input = document.querySelector( '.sm-header .wp-block-search__input' );
				if ( input ) {
					window.scrollTo( { top: 0, behavior: 'smooth' } );
					input.focus( { preventScroll: true } );
				}
			} );
		} );
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function initCountdowns() {
		var nodes = document.querySelectorAll( '[data-sm-countdown]' );
		if ( ! nodes.length ) {
			return;
		}
		function tick() {
			var now = Date.now();
			nodes.forEach( function ( node ) {
				var end = Date.parse( node.getAttribute( 'data-sm-countdown' ) );
				var left = Math.max( 0, Math.floor( ( end - now ) / 1000 ) );
				var d = Math.floor( left / 86400 );
				var h = Math.floor( ( left % 86400 ) / 3600 );
				var m = Math.floor( ( left % 3600 ) / 60 );
				var s = left % 60;
				node.querySelector( 'time' ).textContent = ( d ? d + 'd ' : '' ) + pad( h ) + ':' + pad( m ) + ':' + pad( s );
				if ( 0 === left ) {
					node.classList.add( 'is-ended' );
				}
			} );
		}
		tick();
		window.setInterval( tick, 1000 );
	}

	function init() {
		initMenu();
		initSearchFocus();
		initCountdowns();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
