<?php
/**
 * Brazilian CEP address autofill for the classic cart and checkout.
 *
 * Brazilian Market on WooCommerce 4.x removed its own address lookup, and its fields (número, bairro, CPF) only
 * exist in the classic checkout. When the customer types an 8-digit CEP, assets/js/cep.js asks ViaCEP
 * (public, free; the request goes from the customer's browser, only the CEP is sent) and fills street,
 * neighbourhood, city and state, then moves the cursor to "Número". Nothing is stored server-side; if ViaCEP is
 * unavailable the customer simply types the address. Disable with:
 *   add_filter( 'grifes_core_cep_autofill', '__return_false' );
 *
 * @package GrifesCore
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! function_exists( 'is_checkout' ) || ! apply_filters( 'grifes_core_cep_autofill', true ) ) {
			return;
		}
		$on_checkout = is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' );
		if ( ! $on_checkout && ! is_cart() ) {
			return;
		}
		$file = GRIFES_CORE_DIR . 'assets/js/cep.js';
		wp_enqueue_script(
			'grifes-core-cep',
			plugins_url( 'assets/js/cep.js', GRIFES_CORE_DIR . 'grifes-core.php' ),
			array( 'jquery' ),
			GRIFES_CORE_VERSION . '.' . filemtime( $file ),
			array( 'in_footer' => true, 'strategy' => 'defer' )
		);
		wp_localize_script(
			'grifes-core-cep',
			'grifesCep',
			array(
				'endpoint' => 'https://viacep.com.br/ws/%s/json/',
				'msg'      => array(
					'loading'  => __( 'Buscando endereço…', 'grifes-core' ),
					'found'    => __( 'Endereço preenchido. Confira e informe o número.', 'grifes-core' ),
					'foundCity' => __( 'Cidade preenchida. Informe a rua e o bairro.', 'grifes-core' ),
					'notFound' => __( 'CEP não encontrado. Confira o número e informe um CEP válido para calcular o frete.', 'grifes-core' ),
					'short'    => __( 'CEP incompleto: o CEP deve ter 8 números.', 'grifes-core' ),
					'offline'  => __( 'Não foi possível consultar o CEP agora. Preencha o endereço manualmente.', 'grifes-core' ),
				),
			)
		);
	}
);

/*
 * Invalid CEPs on the server side.
 * - Incomplete (not 8 digits, Brazil): EnvioEcom already returns no quote; WooCommerce rejects the format on submit.
 * - Unknown: cep.js posts the CEPs ViaCEP does not know in "grifes_cep_invalid". They are kept in the customer's
 *   WooCommerce session, marked on the shipping package (so cached quotes for that address are not reused),
 *   EnvioEcom is skipped for them (no stale or meaningless quote, no API call) and the checkout is rejected
 *   with a PT-BR message. Other shipping methods (pickup, flat rate) are not affected.
 * ViaCEP can lag behind brand-new CEPs; to let such orders through, use:
 *   add_filter( 'grifes_core_cep_block_unknown', '__return_false' );
 */

/** Sanitises the posted list: unique 8-digit CEPs, at most 20. */
function grifes_core_cep_parse_invalid( $raw ): array {
	$out = array();
	foreach ( explode( ',', (string) $raw ) as $cep ) {
		$cep = preg_replace( '/\D/', '', $cep );
		if ( 8 === strlen( $cep ) ) {
			$out[ $cep ] = true;
		}
		if ( count( $out ) >= 20 ) {
			break;
		}
	}
	return array_keys( $out );
}

function grifes_core_cep_remember( $raw ): void {
	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'grifes_cep_invalid', grifes_core_cep_parse_invalid( $raw ) );
	}
}

/** '' when the CEP is acceptable, otherwise 'short' or 'notfound'. Non-Brazilian addresses are never judged. */
function grifes_core_cep_problem( $postcode, $country ): string {
	if ( '' !== (string) $country && 'BR' !== $country ) {
		return '';
	}
	$cep = preg_replace( '/\D/', '', (string) $postcode );
	if ( '' === $cep ) {
		return ''; // WooCommerce's required-field check handles an empty CEP
	}
	if ( 8 !== strlen( $cep ) ) {
		return 'short';
	}
	if ( ! apply_filters( 'grifes_core_cep_block_unknown', true ) || ! function_exists( 'WC' ) || ! WC()->session ) {
		return '';
	}
	return in_array( $cep, (array) WC()->session->get( 'grifes_cep_invalid', array() ), true ) ? 'notfound' : '';
}

// Checkout refresh (update_order_review) - runs before shipping is recalculated.
add_action(
	'woocommerce_checkout_update_order_review',
	static function ( $post_data ) {
		parse_str( (string) $post_data, $posted );
		grifes_core_cep_remember( $posted['grifes_cep_invalid'] ?? '' );
	}
);
// Checkout submit - runs before the posted address is applied and validated.
add_action(
	'woocommerce_checkout_process',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		grifes_core_cep_remember( isset( $_POST['grifes_cep_invalid'] ) ? sanitize_text_field( wp_unslash( $_POST['grifes_cep_invalid'] ) ) : '' );
	}
);
// Cart "Calcular frete" - runs before the cart totals (and quotes) are calculated.
add_action(
	'woocommerce_calculated_shipping',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the calculator nonce.
		grifes_core_cep_remember( isset( $_POST['grifes_cep_invalid'] ) ? sanitize_text_field( wp_unslash( $_POST['grifes_cep_invalid'] ) ) : '' );
	}
);

// Mark packages with an invalid destination CEP (part of WooCommerce's package hash -> no reuse of old quotes).
add_filter(
	'woocommerce_cart_shipping_packages',
	static function ( $packages ) {
		foreach ( $packages as $i => $package ) {
			$dest    = $package['destination'] ?? array();
			$problem = grifes_core_cep_problem( $dest['postcode'] ?? '', $dest['country'] ?? '' );
			if ( $problem ) {
				$packages[ $i ]['grifes_cep_problem'] = $problem;
			}
		}
		return $packages;
	}
);
// Skip EnvioEcom for such packages (standard WC_Shipping_Method::is_available filter; EnvioEcom does not override it).
add_filter(
	'woocommerce_shipping_envioecom_is_available',
	static function ( $available, $package ) {
		return empty( $package['grifes_cep_problem'] ) ? $available : false;
	},
	10,
	2
);
// Safety net: never show an EnvioEcom quote for an invalid CEP, whatever path produced it.
add_filter(
	'woocommerce_package_rates',
	static function ( $rates, $package ) {
		if ( empty( $package['grifes_cep_problem'] ) ) {
			return $rates;
		}
		foreach ( $rates as $id => $rate ) {
			if ( 'envioecom' === $rate->get_method_id() ) {
				unset( $rates[ $id ] );
			}
		}
		return $rates;
	},
	100,
	2
);

// Reject the order when the shipping CEP is unknown (incomplete CEPs are already rejected by WooCommerce).
add_action(
	'woocommerce_after_checkout_validation',
	static function ( $data, $errors ) {
		$checks = array( 'billing' => __( 'CEP de cobrança', 'grifes-core' ) );
		if ( ! empty( $data['ship_to_different_address'] ) ) {
			$checks['shipping'] = __( 'CEP de entrega', 'grifes-core' );
		}
		foreach ( $checks as $type => $label ) {
			if ( 'notfound' === grifes_core_cep_problem( $data[ $type . '_postcode' ] ?? '', $data[ $type . '_country' ] ?? '' ) ) {
				$errors->add(
					$type . '_postcode_validation',
					sprintf(
						/* translators: %s: field label */
						__( '%s não encontrado. Confira o número e informe um CEP válido para calcular o frete.', 'grifes-core' ),
						'<strong>' . esc_html( $label ) . '</strong>'
					),
					array( 'id' => $type . '_postcode' )
				);
			}
		}
	},
	10,
	2
);
