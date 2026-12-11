/**
 * Registers PayMongo Hosted Checkout in the WooCommerce Checkout block. The order is placed through the
 * Store API; the PayMongo plugin's process_payment() returns its hosted checkout URL and the block
 * checkout redirects there.
 */
( function () {
	const wc = window.wc || {};
	if ( ! wc.wcBlocksRegistry || ! wc.wcSettings || ! window.wp || ! window.wp.element ) {
		return;
	}
	const el = window.wp.element.createElement;
	const decode = ( window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities ) || ( ( s ) => s );
	const __ = ( window.wp.i18n && window.wp.i18n.__ ) || ( ( s ) => s );
	const data = wc.wcSettings.getPaymentMethodData( 'paymongo_hcp', {} ) || {};
	const title = decode( data.title || '' ) || __( 'Card, GCash, Maya and more', 'supermall-core' );
	const description = decode( data.description || '' );
	const note = __( 'After you place your order you will go to PayMongo’s secure page to pay. We never see or store your card details.', 'supermall-core' );

	const Content = () =>
		el( 'div', { className: 'supermall-paymongo' }, description ? el( 'p', null, description ) : null, el( 'p', null, note ) );

	wc.wcBlocksRegistry.registerPaymentMethod( {
		name: 'paymongo_hcp',
		label: el( 'span', null, title ),
		ariaLabel: title,
		content: el( Content ),
		edit: el( Content ),
		canMakePayment: () => true,
		placeOrderButtonLabel: __( 'Continue to payment', 'supermall-core' ),
		supports: { features: Array.isArray( data.supports ) ? data.supports : [ 'products' ] },
	} );
}() );
