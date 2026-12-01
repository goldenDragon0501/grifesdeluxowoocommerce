<?php
/**
 * LOCAL ONLY – checkout test driver for headless Chrome (which cannot type).
 *   /checkout/?local-preview=1&local-cep=01310100[&local-ship=1]   types the CEP into billing_postcode like a
 *       customer (input events), waits for the autofill + checkout refresh, optionally picks the 2nd shipping rate.
 *   /cart/?local-preview=1&local-cep=01310100[&local-calc=1]       same in the cart shipping calculator
 *       (local-calc=1 also presses "Atualizar").
 * Results (field values, messages, shipping rates, totals, payment methods) are written as JSON into
 * <pre id="local-test-result" hidden> for `chrome --dump-dom`. Never places an order.
 */
if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
add_action(
	'wp_footer',
	static function () {
		if ( empty( $_GET['local-cep'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$cep  = preg_replace( '/[^0-9,-]/', '', (string) wp_unslash( $_GET['local-cep'] ) ); // phpcs:ignore
		$ship = ! empty( $_GET['local-ship'] ); // phpcs:ignore
		$calc = ! empty( $_GET['local-calc'] ); // phpcs:ignore
		?>
<script>
( function () {
	var CEP = <?php echo wp_json_encode( $cep ); ?>, SHIP = <?php echo $ship ? 'true' : 'false'; ?>, CALC = <?php echo $calc ? 'true' : 'false'; ?>;
	function q( s ) { return document.querySelector( s ); }
	function busy() { return !! q( '.blockUI' ) || !! q( '.gl-cep-msg.is-busy' ) || ( window.jQuery && jQuery.active > 0 ); }
	function settle( cb, n ) { n = n || 0; setTimeout( function () { busy() && n < 60 ? settle( cb, n + 1 ) : setTimeout( cb, 600 ); }, 250 ); }
	function val( id ) { var e = document.getElementById( id ); return e ? e.value : null; }
	function text( s ) { var e = q( s ); return e ? e.textContent.replace( /\s+/g, ' ' ).trim() : null; }
	function all( s ) { return Array.prototype.map.call( document.querySelectorAll( s ), function ( e ) { return e.textContent.replace( /\s+/g, ' ' ).trim(); } ); }
	// CEP may be a comma-separated sequence typed one after another in the same page (e.g. valid, then invalid).
	function type( input, cep ) {
		input.focus();
		input.value = '';
		for ( var i = 0; i < cep.length; i++ ) {
			input.value += cep[ i ];
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}
		if ( cep.replace( /\D/g, '' ).length !== 8 ) {
			input.blur(); // customer leaves an incomplete CEP
		}
	}
	function typeAll( input, list, done ) {
		if ( ! list.length ) { done(); return; }
		var field = document.getElementById( input.id ) || input; // re-query: WooCommerce may re-render fields
		type( field, list[ 0 ] );
		settle( function () { typeAll( field, list.slice( 1 ), done ); } );
	}
	function report( stage ) {
		var p = q( '#local-test-result' ) || document.body.appendChild( Object.assign( document.createElement( 'pre' ), { id: 'local-test-result', hidden: true } ) );
		var pre = document.getElementById( 'billing_postcode' ) ? 'billing' : 'calc_shipping';
		p.textContent = JSON.stringify( {
			stage: stage, cep: CEP, page: location.pathname,
			fields: { postcode: val( pre + '_postcode' ), street: val( pre + '_address_1' ), number: val( pre + '_number' ), neighborhood: val( pre + '_neighborhood' ), city: val( pre + '_city' ), state: val( pre + '_state' ) },
			focused: document.activeElement ? document.activeElement.id : null,
			cepMessage: text( '.gl-cep-msg' ),
			shippingRates: all( '#shipping_method li' ),
			shippingChosen: ( q( '#shipping_method input:checked' ) || {} ).value || null,
			subtotal: text( '.cart-subtotal td' ),
			total: text( '.order-total td' ),
			paymentMethods: all( '.wc_payment_methods > li > label' ),
			notices: all( '.woocommerce-error li, .woocommerce-info, .woocommerce-message' )
		}, null, 1 );
	}
	window.addEventListener( 'load', function () {
		setTimeout( function () {
			var input = document.getElementById( 'billing_postcode' );
			if ( ! input ) {
				var btn = q( '.shipping-calculator-button' );
				if ( btn && ! document.getElementById( 'calc_shipping_postcode' ).offsetParent ) { btn.click(); }
				input = document.getElementById( 'calc_shipping_postcode' );
			}
			if ( ! input ) { report( 'no-postcode-field' ); return; }
			typeAll( input, CEP.split( ',' ), function () {
				if ( SHIP ) {
					var r = document.querySelectorAll( '#shipping_method input' );
					if ( r[ 1 ] ) { r[ 1 ].click(); settle( function () { report( 'shipping-picked' ); } ); return; }
				}
				if ( CALC ) {
					var b = q( 'button[name="calc_shipping"]' );
					if ( b ) { b.click(); settle( function () { report( 'calculated' ); } ); return; }
				}
				report( 'filled' );
			} );
		}, 900 );
	} );
}() );
</script>
		<?php
	},
	999
);
