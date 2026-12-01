/**
 * Grifes Core – CEP address autofill (classic checkout + cart shipping calculator).
 * Typing an 8-digit CEP fills street, neighbourhood, city and state from ViaCEP; see includes/cep.php.
 */
( function ( $ ) {
	'use strict';
	var cfg = window.grifesCep;
	if ( ! cfg || ! $ ) {
		return;
	}
	// Field groups: billing / shipping (checkout) and the cart shipping calculator.
	var GROUPS = [ 'billing', 'shipping', 'calc_shipping' ].map( function ( p ) {
		return {
			postcode: p + '_postcode',
			street: p + '_address_1',
			neighborhood: p + '_neighborhood',
			city: p + '_city',
			state: p + '_state',
			number: p + '_number',
			country: p + '_country'
		};
	} );
	var byPostcode = {};
	GROUPS.forEach( function ( g ) { byPostcode[ g.postcode ] = g; } );
	var last = {}; // postcode field id -> last CEP looked up
	var cache = {};
	var filled = {}; // field id -> value this script put there

	// A CEP that is not found must not leave the previous CEP's street/neighbourhood/city behind.
	function clearPrevious( g ) {
		[ g.street, g.neighborhood, g.city ].forEach( function ( id ) {
			var f = el( id );
			if ( f && filled[ id ] && f.value === filled[ id ] ) {
				$( f ).val( '' ).trigger( 'change' );
			}
			delete filled[ id ];
		} );
	}

	function el( id ) { return document.getElementById( id ); }

	function message( input, text, kind ) {
		var wrap = input.closest( '.form-row' ) || input.parentNode;
		var box = wrap.querySelector( '.gl-cep-msg' );
		if ( ! box ) {
			box = document.createElement( 'span' );
			box.className = 'gl-cep-msg';
			box.setAttribute( 'role', 'status' );
			box.setAttribute( 'aria-live', 'polite' );
			box.id = input.id + '-cep-msg';
			wrap.appendChild( box );
			input.setAttribute( 'aria-describedby', ( ( input.getAttribute( 'aria-describedby' ) || '' ) + ' ' + box.id ).trim() );
		}
		box.textContent = text || '';
		box.className = 'gl-cep-msg' + ( kind ? ' is-' + kind : '' );
		wrap.classList.toggle( 'gl-cep-invalid', 'error' === kind );
	}

	function setValue( id, value ) {
		var f = el( id );
		if ( ! f || ! value ) {
			return false;
		}
		filled[ id ] = value;
		if ( f.value !== value ) {
			// jQuery trigger keeps selectWoo (state select) and WooCommerce listeners in sync.
			$( f ).val( value ).trigger( 'change' );
			var row = f.closest( '.form-row' );
			if ( row ) {
				row.classList.remove( 'gl-cep-filled' );
				void row.offsetWidth; // restart the highlight animation
				row.classList.add( 'gl-cep-filled' );
			}
		}
		return true;
	}

	function fill( g, d ) {
		clearPrevious( g ); // e.g. a city-wide CEP after a street CEP: don't keep the old street
		setValue( g.state, d.uf );
		setValue( g.city, d.localidade );
		var hasStreet = setValue( g.street, d.logradouro );
		setValue( g.neighborhood, d.bairro );
		var input = el( g.postcode );
		message( input, hasStreet || ! el( g.street ) ? cfg.msg.found : cfg.msg.foundCity, 'ok' );
		// Move on to the next field the customer must type, unless they already left the CEP field.
		if ( document.activeElement === input ) {
			var next = hasStreet ? el( g.number ) : el( g.street );
			if ( next ) {
				next.focus();
			}
		}
		if ( 'calc_shipping_postcode' !== g.postcode ) {
			$( document.body ).trigger( 'update_checkout' );
		}
	}

	function lookup( g, cep ) {
		var input = el( g.postcode );
		last[ g.postcode ] = cep;
		if ( cache[ cep ] ) {
			fill( g, cache[ cep ] );
			return;
		}
		message( input, cfg.msg.loading, 'busy' );
		var ctrl = window.AbortController ? new AbortController() : null;
		var timer = setTimeout( function () { if ( ctrl ) { ctrl.abort(); } }, 7000 );
		fetch( cfg.endpoint.replace( '%s', cep ), { signal: ctrl ? ctrl.signal : undefined, credentials: 'omit' } )
			.then( function ( r ) {
				if ( 400 === r.status ) {
					return { erro: true };
				}
				if ( ! r.ok ) {
					throw new Error( 'http ' + r.status );
				}
				return r.json();
			} )
			.then( function ( d ) {
				if ( last[ g.postcode ] !== cep ) {
					return; // the customer already typed another CEP
				}
				if ( ! d || d.erro || ! d.uf ) {
					clearPrevious( g );
					message( input, cfg.msg.notFound, 'error' );
					return;
				}
				cache[ cep ] = d;
				fill( g, d );
			} )
			.catch( function () {
				if ( last[ g.postcode ] === cep ) {
					message( input, cfg.msg.offline, 'error' );
					last[ g.postcode ] = ''; // allow a retry
				}
			} )
			.finally( function () { clearTimeout( timer ); } );
	}

	function isBrazil( g ) {
		var c = el( g.country );
		return ! c || ! c.value || 'BR' === c.value;
	}

	function onInput( e ) {
		var g = byPostcode[ e.target.id ];
		if ( ! g || ! isBrazil( g ) ) {
			return;
		}
		var cep = e.target.value.replace( /\D/g, '' );
		if ( 8 === cep.length ) {
			if ( cep !== last[ g.postcode ] ) {
				lookup( g, cep );
			}
		} else {
			last[ g.postcode ] = '';
			if ( 'blur' === e.type || 'focusout' === e.type ) {
				message( e.target, cep.length ? cfg.msg.short : '', cep.length ? 'error' : '' );
			} else {
				message( e.target, '', '' );
			}
		}
	}

	// Delegated: the cart shipping calculator and checkout fields are re-rendered by WooCommerce via AJAX.
	document.addEventListener( 'input', onInput );
	document.addEventListener( 'change', onInput );
	document.addEventListener( 'focusout', onInput );
}( window.jQuery ) );
