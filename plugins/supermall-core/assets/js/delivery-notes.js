/**
 * Cart: "Add ₱X more for free delivery." Checkout: Cash on Delivery limit note.
 * Reads the live cart from WooCommerce's block data store ("wc/store/cart"), so the note follows quantity
 * and coupon changes without a page reload. Placed outside the cart/checkout block (not inside React's DOM).
 */
( function () {
	const cfg = window.supermallDelivery;
	const data = window.wp && window.wp.data;
	if ( ! cfg || ! data ) {
		return;
	}
	const blockSelector = cfg.page === 'cart' ? '.wp-block-woocommerce-cart' : '.wp-block-woocommerce-checkout';

	function money( minor, t ) {
		const unit = parseInt( t.currency_minor_unit, 10 ) || 0;
		const value = minor / Math.pow( 10, unit );
		const num = value.toLocaleString( 'en-PH', { minimumFractionDigits: unit, maximumFractionDigits: unit } );
		return ( t.currency_prefix || '' ) + num + ( t.currency_suffix || '' );
	}

	function noteFor( t, count ) {
		if ( ! count ) {
			return null;
		}
		const unit = Math.pow( 10, parseInt( t.currency_minor_unit, 10 ) || 0 );
		if ( cfg.page === 'cart' && cfg.freeMin ) {
			let sub = parseInt( t.total_items, 10 ) - parseInt( t.total_discount, 10 );
			if ( cfg.incTax ) {
				sub += parseInt( t.total_items_tax, 10 ) - parseInt( t.total_discount_tax, 10 );
			}
			const need = Math.round( cfg.freeMin * unit ) - sub;
			return need > 0
				? { cls: 'is-progress', text: cfg.text.addMore.replace( '%s', money( need, t ) ) }
				: { cls: 'is-done', text: cfg.text.reached };
		}
		if ( cfg.page === 'checkout' && cfg.codMax && parseInt( t.total_price, 10 ) > Math.round( cfg.codMax * unit ) ) {
			const max = money( Math.round( cfg.codMax * unit ), t ).replace( /\.00$/, '' );
			return { cls: 'is-info', text: cfg.text.codOver.replace( '%s', max ) };
		}
		return null;
	}

	let el = null;
	let last = '';
	function render() {
		const store = data.select( 'wc/store/cart' );
		if ( ! store ) {
			return;
		}
		const block = document.querySelector( blockSelector );
		if ( ! block ) {
			return;
		}
		const items = store.getCartData().items || [];
		const note = noteFor( store.getCartTotals(), items.length );
		const key = note ? note.cls + note.text : '';
		if ( key === last ) {
			return;
		}
		last = key;
		if ( ! note ) {
			if ( el ) {
				el.hidden = true;
			}
			return;
		}
		if ( ! el ) {
			el = document.createElement( 'p' );
			el.setAttribute( 'role', 'status' );
			block.parentNode.insertBefore( el, block );
		}
		el.className = 'supermall-delivery-note ' + note.cls;
		el.textContent = note.text;
		el.hidden = false;
	}

	data.subscribe( render, 'wc/store/cart' );
	document.addEventListener( 'DOMContentLoaded', render );
	render();
}() );
