/* Supermall cookie banner. Choices are stored by WP Consent API (wp_set_consent); tracker scripts printed as
 * <script type="text/plain" data-sm-consent="…" data-sm-src="…"> are started only once their category is allowed.
 * No dependencies besides WP Consent API. */
( function () {
	'use strict';

	var banner = document.querySelector( '[data-sm-consent-banner]' );
	if ( ! banner || typeof window.wp_set_consent !== 'function' || typeof window.wp_has_consent !== 'function' ) {
		return; // Without WP Consent API nothing optional ever starts.
	}
	window.wp_consent_type = 'optin';

	var cats = ( banner.getAttribute( 'data-categories' ) || '' ).split( ',' ).filter( Boolean );
	var choices = banner.querySelector( '#sm-consent-choices' );
	var settingsBtn = banner.querySelector( '[data-sm-consent-action="settings"]' );
	var saveBtn = banner.querySelector( '[data-sm-consent-action="save"]' );
	var started = {};

	function stored( cat ) {
		return typeof window.consent_api_get_cookie === 'function' && window.consent_api ?
			window.consent_api_get_cookie( window.consent_api.cookie_prefix + '_' + cat ) : '';
	}

	function chosen() {
		return cats.every( function ( cat ) {
			return stored( cat ) !== '';
		} );
	}

	function start( cat ) {
		if ( started[ cat ] ) {
			return;
		}
		started[ cat ] = true;
		document.querySelectorAll( 'script[type="text/plain"][data-sm-consent="' + cat + '"]' ).forEach( function ( old ) {
			var s = document.createElement( 'script' );
			Array.prototype.forEach.call( old.attributes, function ( a ) {
				if ( a.name !== 'type' && a.name !== 'data-sm-src' && a.name !== 'data-sm-consent' ) {
					s.setAttribute( a.name, a.value );
				}
			} );
			s.async = true;
			s.src = old.getAttribute( 'data-sm-src' );
			old.parentNode.replaceChild( s, old );
		} );
	}

	function clearTrackerCookies() {
		var host = window.location.hostname;
		var domains = [ '', host, '.' + host, '.' + host.split( '.' ).slice( -2 ).join( '.' ) ];
		document.cookie.split( ';' ).forEach( function ( c ) {
			var name = c.split( '=' )[ 0 ].trim();
			if ( /^(_ga|_gid|_gat|_gcl|_fbp|_fbc|_clck|_clsk|sbjs_)/.test( name ) ) {
				domains.forEach( function ( d ) {
					document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + ( d ? '; domain=' + d : '' );
				} );
			}
		} );
	}

	function show( withChoices ) {
		banner.hidden = false;
		document.documentElement.classList.add( 'sm-consent-open' );
		if ( withChoices ) {
			openChoices();
		}
	}

	function hide() {
		banner.hidden = true;
		document.documentElement.classList.remove( 'sm-consent-open' );
	}

	function openChoices() {
		choices.hidden = false;
		saveBtn.hidden = false;
		settingsBtn.hidden = true;
		settingsBtn.setAttribute( 'aria-expanded', 'true' );
		choices.querySelectorAll( '[data-sm-cat]' ).forEach( function ( box ) {
			box.checked = window.wp_has_consent( box.getAttribute( 'data-sm-cat' ) );
		} );
		var first = choices.querySelector( '[data-sm-cat]' );
		if ( first ) {
			first.focus();
		}
	}

	function apply( values ) {
		var withdrawn = false;
		cats.forEach( function ( cat ) {
			var allow = !! values[ cat ];
			if ( ! allow && started[ cat ] ) {
				withdrawn = true;
			}
			window.wp_set_consent( cat, allow ? 'allow' : 'deny' );
			if ( allow ) {
				start( cat );
			}
		} );
		hide();
		if ( withdrawn ) {
			// Scripts already running cannot be unloaded: remove their cookies and reload without them.
			clearTrackerCookies();
			window.location.reload();
		}
	}

	banner.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-sm-consent-action]' );
		if ( ! btn ) {
			return;
		}
		var action = btn.getAttribute( 'data-sm-consent-action' );
		var values = {};
		if ( action === 'settings' ) {
			openChoices();
			return;
		}
		cats.forEach( function ( cat ) {
			if ( action === 'accept' ) {
				values[ cat ] = true;
			} else if ( action === 'save' ) {
				var box = choices.querySelector( '[data-sm-cat="' + cat + '"]' );
				values[ cat ] = !! ( box && box.checked );
			}
		} );
		apply( values );
	} );

	banner.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && chosen() ) {
			hide();
		}
	} );

	document.querySelectorAll( '[data-sm-consent-open]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			show( true );
		} );
	} );

	cats.forEach( function ( cat ) {
		if ( window.wp_has_consent( cat ) ) {
			start( cat );
		}
	} );
	if ( ! chosen() ) {
		show( false );
	}
	// Plugins listening for the consent type (WooCommerce order attribution) are registered by now.
	document.addEventListener( 'DOMContentLoaded', function () {
		document.dispatchEvent( new Event( 'wp_consent_type_defined' ) );
	} );
}() );
