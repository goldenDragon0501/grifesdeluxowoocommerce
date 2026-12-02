/**
 * Grifes Core – CEP address autofill and validation (classic checkout + cart shipping calculator).
 * Typing an 8-digit CEP fills street, neighbourhood, city and state from ViaCEP; see includes/cep.php.
 *
 * Invalid CEPs (incomplete, or unknown to ViaCEP):
 *  - autofilled street/neighbourhood/city/state are cleared (values the customer typed are kept);
 *  - the checkout is refreshed so the old shipping quotes and their cost leave the total
 *    (the server drops EnvioEcom quotes for CEPs posted in the hidden field "grifes_cep_invalid");
 *  - a PT-BR message is shown and the checkout / calculator form cannot be submitted.
 * Only the newest lookup per field may write: older ViaCEP responses are aborted and ignored.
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
	var states = {};  // postcode field id -> { cep, status, seq, ctrl }
	var cache = {};   // CEP -> ViaCEP data
	var unknown = {}; // CEPs ViaCEP does not know (sent to the server)
	var filled = {};  // field id -> value this script put there
	var refreshTimer = null;

	function el( id ) { return document.getElementById( id ); }
	function digits( v ) { return String( v || '' ).replace( /\D/g, '' ); }
	function st( g ) {
		return states[ g.postcode ] || ( states[ g.postcode ] = { cep: '', status: 'initial', seq: 0, ctrl: null } );
	}
	function isBlocking( status ) { return 'short' === status || 'notfound' === status; }

	// Clears only what this script filled and the customer did not change since.
	function clearPrevious( g ) {
		[ g.street, g.neighborhood, g.city, g.state ].forEach( function ( id ) {
			var f = el( id );
			if ( f && Object.prototype.hasOwnProperty.call( filled, id ) && f.value === filled[ id ] ) {
				$( f ).val( '' ).trigger( 'change' );
			}
			delete filled[ id ];
		} );
	}

	function message( input, text, kind ) {
		if ( ! input ) {
			return;
		}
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
		input.setAttribute( 'aria-invalid', 'error' === kind ? 'true' : 'false' );
	}

	// Hidden field read by includes/cep.php (update_order_review, checkout submit, cart calculator).
	function syncHidden() {
		var value = Object.keys( unknown ).join( ',' );
		document.querySelectorAll( 'form.checkout, form.woocommerce-shipping-calculator' ).forEach( function ( form ) {
			var h = form.querySelector( 'input[name="grifes_cep_invalid"]' );
			if ( ! h ) {
				h = document.createElement( 'input' );
				h.type = 'hidden';
				h.name = 'grifes_cep_invalid';
				form.appendChild( h );
			}
			h.value = value;
		} );
	}

	// Asks WooCommerce to recalculate shipping + totals (checkout only; the cart calculator has its own button).
	function refreshTotals( g ) {
		if ( 'calc_shipping_postcode' === g.postcode || ! document.querySelector( 'form.checkout' ) ) {
			return;
		}
		syncHidden();
		clearTimeout( refreshTimer );
		refreshTimer = setTimeout( function () { $( document.body ).trigger( 'update_checkout' ); }, 250 );
	}

	function setStatus( g, status ) {
		var s = st( g );
		var prev = s.status;
		s.status = status;
		if ( 'notfound' === status && s.cep ) {
			unknown[ s.cep ] = true;
		}
		syncHidden();
		if ( 'ok' !== status && 'busy' !== status ) {
			clearPrevious( g ); // the old CEP's address must not stay with a new / invalid CEP
			if ( prev !== status ) {
				refreshTotals( g ); // drop the old quotes from the total (or quote the manually typed CEP)
			}
		}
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
		var input = el( g.postcode );
		clearPrevious( g ); // e.g. a city-wide CEP after a street CEP: don't keep the old street
		setStatus( g, 'ok' );
		setValue( g.state, d.uf );
		setValue( g.city, d.localidade );
		var hasStreet = setValue( g.street, d.logradouro );
		setValue( g.neighborhood, d.bairro );
		message( input, hasStreet || ! el( g.street ) ? cfg.msg.found : cfg.msg.foundCity, 'ok' );
		// Move on to the next field the customer must type, unless they already left the CEP field.
		if ( input && document.activeElement === input ) {
			var next = hasStreet ? el( g.number ) : el( g.street );
			if ( next ) {
				next.focus();
			}
		}
		if ( 'calc_shipping_postcode' !== g.postcode ) {
			clearTimeout( refreshTimer );
			$( document.body ).trigger( 'update_checkout' );
		}
	}

	function notFound( g ) {
		setStatus( g, 'notfound' );
		message( el( g.postcode ), cfg.msg.notFound, 'error' );
	}

	function cancelPending( s ) {
		s.seq++;
		if ( s.ctrl ) {
			s.ctrl.abort();
			s.ctrl = null;
		}
	}

	function lookup( g, cep ) {
		var s = st( g );
		var input = el( g.postcode );
		cancelPending( s );
		s.cep = cep;
		if ( cache[ cep ] ) {
			fill( g, cache[ cep ] );
			return;
		}
		if ( unknown[ cep ] ) {
			notFound( g );
			return;
		}
		var my = s.seq;
		setStatus( g, 'busy' );
		message( input, cfg.msg.loading, 'busy' );
		var ctrl = window.AbortController ? new AbortController() : null;
		s.ctrl = ctrl;
		var timer = setTimeout( function () { if ( ctrl ) { ctrl.abort(); } }, 7000 );
		// Only the newest request for this field, for the CEP still in the field, may write.
		var current = function () {
			var f = el( g.postcode );
			return my === s.seq && f && digits( f.value ) === cep;
		};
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
				if ( ! d || d.erro || ! d.uf ) {
					unknown[ cep ] = true;
					if ( current() ) {
						notFound( g );
					}
					return;
				}
				cache[ cep ] = d;
				if ( current() ) {
					fill( g, d );
				}
			} )
			.catch( function () {
				if ( current() ) {
					// ViaCEP unreachable: not the customer's fault – let them type the address; shipping is quoted by CEP.
					setStatus( g, 'offline' );
					message( el( g.postcode ), cfg.msg.offline, 'error' );
				}
			} )
			.finally( function () {
				clearTimeout( timer );
				if ( s.ctrl === ctrl ) {
					s.ctrl = null;
				}
			} );
	}

	function isBrazil( g ) {
		var c = el( g.country );
		return ! c || ! c.value || 'BR' === c.value;
	}

	function onInput( e ) {
		var g = byPostcode[ e.target && e.target.id ];
		if ( ! g || ! isBrazil( g ) ) {
			return;
		}
		var s = st( g );
		var cep = digits( e.target.value );
		var leaving = 'focusout' === e.type || 'blur' === e.type;
		if ( 8 === cep.length ) {
			if ( 'initial' === s.status && 'input' !== e.type ) {
				s.cep = cep; // pre-filled (saved) address: only real typing triggers a lookup that rewrites it
				return;
			}
			var retry = 'offline' === s.status && 'input' === e.type;
			if ( cep !== s.cep || retry || 'short' === s.status || 'empty' === s.status ) {
				lookup( g, cep );
			}
			return;
		}
		// Incomplete or empty: any pending lookup is stale.
		var changed = cep !== s.cep;
		cancelPending( s );
		s.cep = cep;
		setStatus( g, cep.length ? 'short' : 'empty' );
		if ( leaving && cep.length ) {
			message( e.target, cfg.msg.short, 'error' );
		} else if ( changed || ! cep.length ) {
			// No nagging while the customer is still typing; a repeated event with the same value (input masks
			// re-fire "change") must not wipe the message shown on blur.
			message( e.target, '', '' );
		}
	}

	// Which CEP fields a form submission depends on.
	function groupsFor( form ) {
		if ( form.classList.contains( 'woocommerce-shipping-calculator' ) ) {
			return [ byPostcode.calc_shipping_postcode ];
		}
		if ( form.classList.contains( 'checkout' ) ) {
			var list = [ byPostcode.billing_postcode ];
			var other = el( 'ship-to-different-address-checkbox' );
			if ( other && other.checked ) {
				list.push( byPostcode.shipping_postcode );
			}
			return list;
		}
		return [];
	}

	// Capture phase: runs before WooCommerce's own submit handlers, so a blocked submit never reaches them.
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( ! form || ! form.classList ) {
			return;
		}
		var groups = groupsFor( form );
		for ( var i = 0; i < groups.length; i++ ) {
			var g = groups[ i ];
			var input = el( g.postcode );
			if ( ! input || ! isBrazil( g ) ) {
				continue;
			}
			var cep = digits( input.value );
			var problem = '';
			if ( cep.length && 8 !== cep.length ) {
				problem = cfg.msg.short;
			} else if ( 8 === cep.length && unknown[ cep ] ) {
				problem = cfg.msg.notFound;
			}
			if ( problem ) {
				e.preventDefault();
				e.stopPropagation();
				e.stopImmediatePropagation();
				message( input, problem, 'error' );
				input.scrollIntoView( { block: 'center', behavior: 'smooth' } );
				input.focus( { preventScroll: true } );
				return;
			}
		}
		syncHidden();
	}, true );

	// Delegated: the cart shipping calculator and checkout fields are re-rendered by WooCommerce via AJAX.
	document.addEventListener( 'input', onInput );
	document.addEventListener( 'change', onInput );
	document.addEventListener( 'focusout', onInput );
}( window.jQuery ) );
