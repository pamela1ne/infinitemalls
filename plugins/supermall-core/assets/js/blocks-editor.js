/* Editor registration for Supermall server-rendered blocks (preview via ServerSideRender). */
( function ( blocks, element, ServerSideRender ) {
	'use strict';
	var el = element.createElement;
	[
		[ 'supermall/category-menu', 'Category menu' ],
		[ 'supermall/category-bar', 'Category bar' ],
		[ 'supermall/category-grid', 'Category tiles' ],
		[ 'supermall/sale-countdown', 'Flash sale countdown' ],
		[ 'supermall/bottom-nav', 'Mobile bottom navigation' ],
		[ 'supermall/recently-viewed', 'Recently viewed products' ],
		[ 'supermall/key-facts', 'Product key facts' ],
	].forEach( function ( def ) {
		blocks.registerBlockType( def[ 0 ], {
			apiVersion: 3,
			title: def[ 1 ],
			category: 'widgets',
			edit: function () {
				return el( ServerSideRender, { block: def[ 0 ] } );
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.serverSideRender );
