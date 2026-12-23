/**
 * Turnstile for WooCommerce express payments (Apple Pay, Google Pay, Link).
 *
 * WooPayments and Stripe place express orders with their own wp.apiFetch request to the Store API,
 * without the checkout form or its widget. This adds a Turnstile token to that request, from a widget
 * rendered when the shopper clicks an express button, so the token is usually ready before they pay.
 *
 * "Payment Plugins" for PayPal and Stripe send their product, cart and mini cart orders to their own
 * cart/checkout route, which runs the classic checkout, so there the token is added as a form field.
 */
( function ( w, d ) {
	if ( w.cfturnstileExpress || ! w.wp || ! w.wp.apiFetch ) {
		return;
	}
	w.cfturnstileExpress = 1;

	var vars = w.cfturnstileExpressVars || {};
	var NS = 'simple-cloudflare-turnstile';
	// The checkout, and the pay-for-order page's checkout/{order id}, which runs the same check
	var CHECKOUT = /^\/wc\/store(\/v1)?\/checkout(\/\d+)?\/?(\?.*)?$/;
	// Payment Plugins for PayPal / Stripe: ?wc-ajax=wc_ppcp_frontend_request&path=/wc-ppcp/v1/cart/checkout
	var CART_CHECKOUT = /\/wc-(ppcp|stripe)\/v\d+\/cart\/checkout\/?(&|$)/;
	var FIELD = 'cf-turnstile-response';
	var widget = null;

	// Load the Turnstile API unless the page has it, and wait up to 10 seconds for it.
	function api() {
		if ( ! w.turnstile && ! d.querySelector( 'script[src*="turnstile/v0/api.js"]' ) ) {
			var s = d.createElement( 'script' );
			s.src = vars.api;
			s.setAttribute( 'data-cfasync', 'false' );
			d.head.appendChild( s );
		}
		return new Promise( function ( resolve ) {
			var tries = 0;
			( function wait() {
				if ( ( w.turnstile && w.turnstile.render ) || ++tries > 100 ) {
					return resolve();
				}
				setTimeout( wait, 100 );
			} )();
		} );
	}

	function remove( item ) {
		if ( widget === item ) {
			widget = null;
		}
		try { w.turnstile.remove( item.box ); } catch ( e ) {}
		item.box.remove();
	}

	// Render a widget (shown only if Cloudflare needs a click), shared until its token is used or expires.
	function start() {
		if ( widget ) {
			return widget;
		}
		var item = widget = { box: d.createElement( 'div' ) };
		item.box.className = 'cfturnstile-express';
		item.box.style.cssText = 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483647;';
		item.promise = api().then( function () {
			return new Promise( function ( resolve ) {
				try {
					d.body.appendChild( item.box );
					w.turnstile.render( item.box, {
						sitekey: vars.sitekey,
						action: 'woocommerce-checkout',
						language: vars.language || 'auto',
						theme: vars.theme || 'auto',
						appearance: 'interaction-only',
						'refresh-expired': 'manual',
						callback: resolve,
						'expired-callback': function () { remove( item ); }
					} );
				} catch ( e ) {
					resolve( '' );
				}
			} );
		} );
		return item;
	}

	// The buttons are cross-origin iframes, so a click on one only shows here as focus leaving the window.
	w.addEventListener( 'blur', function () {
		var el = d.activeElement;
		if ( el && el.closest && el.closest( '#wcpay-express-checkout-element, #wc-stripe-express-checkout-element, .wc-block-components-express-payment' ) ) {
			start();
		}
	} );

	// Add a token to an order sent without one, waiting at most 30 seconds for it. Orders that
	// already carry a token (the checkout form's own, once its widget is solved) are left alone.
	w.wp.apiFetch.use( function ( options, next ) {
		var data = options.data;
		var ext = data && data.extensions;
		var cart = CART_CHECKOUT.test( String( options.url || '' ).replace( /%2F/gi, '/' ) );
		var store = ! options.url && CHECKOUT.test( options.path || '' ) && options.path.indexOf( '__experimental_calc_totals' ) === -1;
		if ( String( options.method ).toUpperCase() !== 'POST' || ! ( cart || store ) || ! data || typeof data !== 'object'
			|| ( cart ? data[ FIELD ] : ext && ext[ NS ] && ext[ NS ].token ) ) {
			return next( options );
		}
		var item = start();
		var timeout = new Promise( function ( resolve ) { setTimeout( resolve, 30000, '' ); } );
		return Promise.race( [ item.promise, timeout ] ).then( function ( token ) {
			remove( item );
			if ( cart ) {
				var fields = Object.assign( {}, data );
				fields[ FIELD ] = token || '';
				return next( Object.assign( {}, options, { data: fields } ) );
			}
			var extensions = Object.assign( {}, ext );
			extensions[ NS ] = Object.assign( {}, ext && ext[ NS ], { token: token || '' } );
			return next( Object.assign( {}, options, { data: Object.assign( {}, data, { extensions: extensions } ) } ) );
		} );
	} );
} )( window, document );
