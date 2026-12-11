/**
 * Supplier product form (Phase 6 step 3): the retail price and sale are set by the store, so their fields are
 * read-only here. This is a convenience only; the server keeps the stored prices whatever is posted.
 */
( function () {
	function lock() {
		[ '_regular_price', '_sale_price', '_sale_price_dates_from', '_sale_price_dates_to' ].forEach( function ( name ) {
			document.querySelectorAll( 'input[name="' + name + '"]' ).forEach( function ( input ) {
				input.readOnly = true;
				input.setAttribute( 'aria-readonly', 'true' );
				input.tabIndex = -1;
				input.classList.add( 'supermall-locked' );
			} );
		} );
		// Products with sizes are priced per size (shown in the cost table); Dokan Lite's single price row is empty.
		if ( document.querySelector( '.supermall-cost--sized' ) ) {
			document.querySelectorAll( '.show_if_simple' ).forEach( function ( el ) {
				el.hidden = true;
				el.style.display = 'none';
			} );
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', lock );
	} else {
		lock();
	}
} )();
