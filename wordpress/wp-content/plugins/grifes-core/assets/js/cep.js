/**
 * Grifes Core – CEP address autofill and validation (classic checkout + cart shipping calculator).
 * Typing an 8-digit CEP fills street, neighbourhood, city and state (ViaCEP, BrasilAPI as independent fallback);
 * see includes/cep.php for the full decision table.
 *
 * Statuses per CEP field: short | invalid (no state's range) | notfound (blocked) | busy | ok | manual (lookup
 * services unavailable: the customer types the address; state must match the CEP range on submit).
 *
 * Invalid CEPs (incomplete, outside every range, or reported unknown):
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
		return states[ g.postcode ] || ( states[ g.postcode ] = { cep: '', status: 'initial', seq: 0, ctrls: [] } );
	}
	// State (UF) for a CEP by the official Correios ranges shared by includes/cep.php; '' = no state's range.
	function cepUf( cep ) {
		if ( 8 !== cep.length ) {
			return '';
		}
		var p = parseInt( cep.slice( 0, 5 ), 10 );
		for ( var i = 0; i < ( cfg.ranges || [] ).length; i++ ) {
			if ( p >= cfg.ranges[ i ][ 0 ] && p <= cfg.ranges[ i ][ 1 ] ) {
				return cfg.ranges[ i ][ 2 ];
			}
		}
		return '';
	}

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
		( s.ctrls || [] ).forEach( function ( c ) { c.abort(); } );
		s.ctrls = [];
	}

	/*
	 * One lookup service call. Resolves { kind: 'ok', data } or { kind: 'notfound' } (an explicit "unknown" answer);
	 * rejects on timeout, network or server failure (= service unavailable).
	 */
	function ask( s, url, ms, parse ) {
		var ctrl = window.AbortController ? new AbortController() : null;
		if ( ctrl ) {
			s.ctrls.push( ctrl );
		}
		var timer = setTimeout( function () { if ( ctrl ) { ctrl.abort(); } }, ms );
		return fetch( url, { signal: ctrl ? ctrl.signal : undefined, credentials: 'omit' } )
			.then( function ( r ) {
				return r.json().catch( function () { return null; } ).then( function ( body ) { return parse( r.status, body ); } );
			} )
			.finally( function () { clearTimeout( timer ); } );
	}
	function askViaCep( s, cep ) {
		return ask( s, cfg.endpoint.replace( '%s', cep ), 5000, function ( status, d ) {
			if ( 400 === status || ( 200 === status && d && d.erro ) ) {
				return { kind: 'notfound' };
			}
			if ( 200 === status && d && d.uf ) {
				return { kind: 'ok', data: d };
			}
			throw new Error( 'viacep ' + status );
		} );
	}
	function askBrasilApi( s, cep ) {
		return ask( s, cfg.fallback.replace( '%s', cep ), 6000, function ( status, d ) {
			if ( 404 === status ) {
				return { kind: 'notfound' };
			}
			if ( 200 === status && d && d.state ) {
				return { kind: 'ok', data: { uf: d.state, localidade: d.city, logradouro: d.street, bairro: d.neighborhood } };
			}
			throw new Error( 'brasilapi ' + status );
		} );
	}

	/*
	 * ViaCEP, then BrasilAPI (independent) when ViaCEP fails or says unknown:
	 *   ViaCEP unknown + BrasilAPI not found / unavailable -> 'notfound' (blocked)
	 *   ViaCEP unavailable + BrasilAPI not found / unavailable -> 'manual' (customer types the address;
	 *     the server validates the CEP range and the state, and the order needs an EnvioEcom quote).
	 */
	function resolveCep( s, cep ) {
		var second = function ( onMiss ) {
			return askBrasilApi( s, cep ).then(
				function ( b ) { return 'ok' === b.kind ? b : { kind: onMiss }; },
				function () { return { kind: onMiss }; }
			);
		};
		return askViaCep( s, cep ).then(
			function ( v ) { return 'ok' === v.kind ? v : second( 'notfound' ); },
			function () { return second( 'manual' ); }
		);
	}

	function lookup( g, cep ) {
		var s = st( g );
		var input = el( g.postcode );
		cancelPending( s );
		s.cep = cep;
		if ( ! cepUf( cep ) ) {
			setStatus( g, 'invalid' ); // e.g. 00000-000: no state uses this range – no lookup needed
			message( input, cfg.msg.invalid, 'error' );
			return;
		}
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
		// Only the newest lookup for this field, for the CEP still in the field, may write.
		var current = function () {
			var f = el( g.postcode );
			return my === s.seq && f && digits( f.value ) === cep;
		};
		resolveCep( s, cep ).then( function ( r ) {
			if ( 'ok' === r.kind ) {
				cache[ cep ] = r.data;
			} else if ( 'notfound' === r.kind && cfg.blockUnknown ) {
				unknown[ cep ] = true;
			}
			if ( ! current() ) {
				return;
			}
			if ( 'ok' === r.kind ) {
				fill( g, r.data );
			} else if ( 'notfound' === r.kind && cfg.blockUnknown ) {
				notFound( g );
			} else {
				// Lookup services unavailable (or unknown CEPs allowed): manual entry, shipping quoted by CEP.
				setStatus( g, 'manual' );
				message( el( g.postcode ), cfg.msg.offline, '' ); // neutral note, not an error
			}
		} );
	}

	function isBrazil( g ) {
		var c = el( g.country );
		return ! c || ! c.value || 'BR' === c.value;
	}

	// The customer corrected the state: drop the "state does not match the CEP" message. Bound through jQuery
	// because selectWoo/select2 (the state dropdown) reports changes as jQuery events only.
	$( document.body ).on( 'change', 'select[id$="_state"], input[id$="_state"]', function () {
		var row = this.closest( '.form-row' );
		if ( row && row.querySelector( '.gl-cep-msg.is-error' ) ) {
			message( this, '', '' );
		}
	} );

	// An address already in the form when the page loads (saved account / session address) belongs to the CEP
	// shown with it: treat it like autofilled data, so it is cleared – unless edited – once the CEP changes.
	function adoptPrefilled() {
		GROUPS.forEach( function ( g ) {
			var pc = el( g.postcode );
			if ( ! pc || 8 !== digits( pc.value ).length ) {
				return;
			}
			[ g.street, g.neighborhood, g.city, g.state ].forEach( function ( id ) {
				var f = el( id );
				if ( f && f.value && ! Object.prototype.hasOwnProperty.call( filled, id ) ) {
					filled[ id ] = f.value;
				}
			} );
		} );
	}
	/*
	 * Start-up scan. The script is deferred, so on a slow phone the customer can type the CEP (or the browser can
	 * autofill it) BEFORE these listeners exist; those keystrokes are never seen again. So on start every CEP field
	 * is evaluated once:
	 *   - value differs from what the server rendered (typed early / browser autofill) -> handled like typing;
	 *   - value is the server-rendered (saved) CEP but the street is still empty -> look it up to fill the gaps;
	 *   - saved CEP with a saved address -> adopted as is (see adoptPrefilled), nothing rewritten.
	 */
	function startupScan() {
		GROUPS.forEach( function ( g ) {
			var pc = el( g.postcode );
			if ( ! pc || ! isBrazil( g ) ) {
				return;
			}
			var cep = digits( pc.value );
			var typedEarly = pc.value !== pc.defaultValue;
			var street = el( g.street );
			if ( typedEarly ) {
				onInput( { type: 'input', target: pc } );
				if ( cep.length && 8 !== cep.length && document.activeElement !== pc ) {
					onInput( { type: 'focusout', target: pc } ); // already left the field: show the "incomplete" note
				}
			} else if ( 8 === cep.length && street && ! street.value ) {
				onInput( { type: 'input', target: pc } );
			}
		} );
	}
	function start() {
		adoptPrefilled();
		startupScan();
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

	function onInput( e ) {
		var id = e.target && e.target.id;
		var g = byPostcode[ id ];
		if ( ! g || ! isBrazil( g ) ) {
			return;
		}
		var s = st( g );
		var cep = digits( e.target.value );
		var leaving = 'focusout' === e.type || 'blur' === e.type;
		if ( 8 === cep.length ) {
			if ( 'initial' === s.status && 'input' !== e.type && e.target.value === e.target.defaultValue ) {
				s.cep = cep; // the saved CEP the page loaded with: tabbing through must not rewrite the saved address
				return;
			}
			// (A CEP that differs from the loaded one - typed, or browser autofill that only fires "change", as
			// mobile Safari can - is looked up.)
			var retry = 'manual' === s.status && 'input' === e.type;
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
			var uf = cepUf( cep );
			var stateEl = el( g.state );
			var problem = '';
			var target = input;
			if ( cep.length && 8 !== cep.length ) {
				problem = cfg.msg.short;
			} else if ( 8 === cep.length && ! uf ) {
				problem = cfg.msg.invalid;
			} else if ( 8 === cep.length && unknown[ cep ] ) {
				problem = cfg.msg.notFound;
			} else if ( cfg.checkState && uf && stateEl && stateEl.value && stateEl.value !== uf ) {
				// Mainly for the manual-entry fallback: the state must belong to the CEP (the server checks it too).
				problem = cfg.msg.state.replace( '%s', uf );
				target = stateEl;
			}
			if ( problem ) {
				e.preventDefault();
				e.stopPropagation();
				e.stopImmediatePropagation();
				message( target, problem, 'error' );
				( target.closest( '.form-row' ) || target ).scrollIntoView( { block: 'center', behavior: 'smooth' } );
				target.focus( { preventScroll: true } );
				return;
			}
		}
		syncHidden();
	}, true );

	/*
	 * WooCommerce core (address-i18n.js) re-sorts the address rows when the checkout starts:
	 * rows.detach().appendTo( wrapper ). A CEP field the customer is ALREADY typing in loses focus (on a phone the
	 * keyboard closes and the next digits are lost). If a CEP field loses focus during start-up without the customer
	 * touching anything, give it the focus back with the cursor at the end.
	 */
	var bootUntil = Date.now() + 6000;
	var lastPointer = 0;
	[ 'pointerdown', 'touchstart', 'mousedown' ].forEach( function ( ev ) {
		document.addEventListener( ev, function () { lastPointer = Date.now(); }, { capture: true, passive: true } );
	} );
	var lostField = null; // CEP field that lost focus to the start-up re-sort, until it has the focus again
	function nobodyFocused() {
		var a = document.activeElement;
		return ! a || a === document.body || a === document.documentElement;
	}
	function restoreFocus() {
		var f = lostField && el( lostField.id );
		if ( f && f.isConnected && nobodyFocused() ) {
			f.focus( { preventScroll: true } );
			try { var n = f.value.length; f.setSelectionRange( n, n ); } catch ( x ) { /* type=tel etc. */ }
		}
		if ( ! f || document.activeElement === f ) {
			lostField = null;
		}
	}
	document.addEventListener( 'focusout', function ( e ) {
		var t = e.target;
		if ( ! t || ! byPostcode[ t.id ] || e.relatedTarget || Date.now() > bootUntil || Date.now() - lastPointer < 400 ) {
			return;
		}
		lostField = t;
		// Microtask: runs right after WooCommerce has re-inserted the rows (same task), before the next keystroke.
		Promise.resolve().then( restoreFocus );
		setTimeout( restoreFocus, 0 ); // fallback
	}, true );
	// A digit typed in the instant the field had no focus is put into the field instead of being lost.
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! lostField || ! nobodyFocused() || ! /^\d$/.test( e.key ) ) {
			return;
		}
		var f = el( lostField.id );
		if ( ! f ) {
			return;
		}
		e.preventDefault();
		f.value = f.value + e.key;
		f.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		restoreFocus();
	}, true );

	// Delegated: the cart shipping calculator and checkout fields are re-rendered by WooCommerce via AJAX.
	document.addEventListener( 'input', onInput );
	document.addEventListener( 'change', onInput );
	document.addEventListener( 'focusout', onInput );
}( window.jQuery ) );
