<?php
/**
 * Brazilian CEP address autofill and validation for the classic cart and checkout.
 *
 * Brazilian Market on WooCommerce 4.x removed its own address lookup, and its fields (número, bairro, CPF) only
 * exist in the classic checkout. When the customer types an 8-digit CEP, assets/js/cep.js looks it up from the
 * customer's browser (only the CEP is sent) and fills street, neighbourhood, city and state, then moves the
 * cursor to "Número". Nothing is stored server-side except, in the WooCommerce session, the CEPs found unknown.
 *
 * Lookup chain (no single point of failure):
 *   1. ViaCEP.  2. BrasilAPI (independent; aggregates Correios and others) when ViaCEP fails OR says "unknown".
 *   3. Both unavailable -> manual address entry. The CEP is then validated here, offline, against the official
 *      Correios CEP ranges per state (grifes_core_cep_uf), and the order still needs an EnvioEcom quote for that CEP.
 *
 * | Case                                                 | Result                                                   |
 * |------------------------------------------------------|----------------------------------------------------------|
 * | not 8 digits / outside every state's CEP range       | blocked (browser + server); EnvioEcom not asked           |
 * | ViaCEP "unknown" and BrasilAPI not found/unavailable | blocked (browser + server); EnvioEcom not asked           |
 * | ViaCEP "unknown" but BrasilAPI finds it              | address filled from BrasilAPI                             |
 * | ViaCEP down, BrasilAPI finds it                      | address filled from BrasilAPI                             |
 * | both down / BrasilAPI unsure                         | manual entry; state must match the CEP range              |
 * | any accepted CEP                                     | order only with a shipping rate calculated for the        |
 * |                                                      | address posted at submit (WooCommerce core rule)          |
 *
 * Filters: grifes_core_cep_autofill (false = no script), grifes_core_cep_block_unknown (false = don't block CEPs
 * reported unknown), grifes_core_cep_check_state (false = no state/CEP-range check).
 *
 * @package GrifesCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Official Correios CEP ranges (first 5 digits) per state.
 *
 * @return array<int, array{0:int,1:int,2:string}> [from, to, UF]
 */
function grifes_core_cep_ranges(): array {
	return array(
		array( 1000, 19999, 'SP' ),
		array( 20000, 28999, 'RJ' ),
		array( 29000, 29999, 'ES' ),
		array( 30000, 39999, 'MG' ),
		array( 40000, 48999, 'BA' ),
		array( 49000, 49999, 'SE' ),
		array( 50000, 56999, 'PE' ),
		array( 57000, 57999, 'AL' ),
		array( 58000, 58999, 'PB' ),
		array( 59000, 59999, 'RN' ),
		array( 60000, 63999, 'CE' ),
		array( 64000, 64999, 'PI' ),
		array( 65000, 65999, 'MA' ),
		array( 66000, 68899, 'PA' ),
		array( 68900, 68999, 'AP' ),
		array( 69000, 69299, 'AM' ),
		array( 69300, 69399, 'RR' ),
		array( 69400, 69899, 'AM' ),
		array( 69900, 69999, 'AC' ),
		array( 70000, 72799, 'DF' ),
		array( 72800, 72999, 'GO' ),
		array( 73000, 73699, 'DF' ),
		array( 73700, 76799, 'GO' ),
		array( 76800, 76999, 'RO' ),
		array( 77000, 77999, 'TO' ),
		array( 78000, 78899, 'MT' ),
		array( 79000, 79999, 'MS' ),
		array( 80000, 87999, 'PR' ),
		array( 88000, 89999, 'SC' ),
		array( 90000, 99999, 'RS' ),
	);
}

/** State (UF) of an 8-digit CEP by range, or '' when the CEP is in no state's range (e.g. 00000-000). */
function grifes_core_cep_uf( string $cep ): string {
	$cep = preg_replace( '/\D/', '', $cep );
	if ( 8 !== strlen( $cep ) ) {
		return '';
	}
	$prefix = (int) substr( $cep, 0, 5 );
	foreach ( grifes_core_cep_ranges() as $r ) {
		if ( $prefix >= $r[0] && $prefix <= $r[1] ) {
			return $r[2];
		}
	}
	return '';
}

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
				'endpoint'     => 'https://viacep.com.br/ws/%s/json/',
				'fallback'     => 'https://brasilapi.com.br/api/cep/v2/%s',
				'ranges'       => grifes_core_cep_ranges(),
				'blockUnknown' => (bool) apply_filters( 'grifes_core_cep_block_unknown', true ),
				'checkState'   => (bool) apply_filters( 'grifes_core_cep_check_state', true ),
				'msg'          => array(
					'loading'   => __( 'Buscando endereço…', 'grifes-core' ),
					'found'     => __( 'Endereço preenchido. Confira e informe o número.', 'grifes-core' ),
					'foundCity' => __( 'Cidade preenchida. Informe a rua e o bairro.', 'grifes-core' ),
					'notFound'  => __( 'CEP não encontrado. Confira o número e informe um CEP válido para calcular o frete.', 'grifes-core' ),
					'invalid'   => __( 'CEP inválido. Confira o número e informe um CEP válido para calcular o frete.', 'grifes-core' ),
					'short'     => __( 'CEP incompleto: o CEP deve ter 8 números.', 'grifes-core' ),
					'offline'   => __( 'Não foi possível consultar o CEP agora. Preencha o endereço manualmente; o frete será calculado pelo CEP.', 'grifes-core' ),
					/* translators: %s: state code (UF) that matches the CEP */
					'state'     => __( 'O estado não corresponde ao CEP informado (CEP de %s). Confira o CEP e o estado.', 'grifes-core' ),
				),
			)
		);
	}
);

/*
 * Server side. Unknown CEPs posted by cep.js ("grifes_cep_invalid") are kept in the customer's WooCommerce session,
 * marked on the shipping package (part of WooCommerce's rate-cache hash, so earlier quotes are never reused for it),
 * EnvioEcom is skipped for invalid CEPs (no stale or meaningless quote, no API call) and the checkout is rejected
 * with a PT-BR message. Other shipping methods (pickup, flat rate) are not affected.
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

/** '' when the CEP is acceptable, otherwise 'short', 'invalid' (no state's range) or 'notfound'. Only Brazil. */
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
	if ( '' === grifes_core_cep_uf( $cep ) ) {
		return 'invalid';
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

/*
 * Order validation. Incomplete CEPs are already rejected by WooCommerce's postcode format check, and a delivery
 * order already needs a shipping rate calculated for the posted address (WC_Checkout::validate_checkout).
 * Added here: CEP outside every state's range, CEP reported unknown, and state not matching the CEP's range
 * (protects the manual-entry fallback used when the lookup services are unavailable).
 */
add_action(
	'woocommerce_after_checkout_validation',
	static function ( $data, $errors ) {
		$checks = array( 'billing' => __( 'CEP de cobrança', 'grifes-core' ) );
		if ( ! empty( $data['ship_to_different_address'] ) ) {
			$checks['shipping'] = __( 'CEP de entrega', 'grifes-core' );
		}
		$states = function_exists( 'WC' ) ? WC()->countries->get_states( 'BR' ) : array();
		foreach ( $checks as $type => $label ) {
			$postcode = $data[ $type . '_postcode' ] ?? '';
			$country  = $data[ $type . '_country' ] ?? '';
			$problem  = grifes_core_cep_problem( $postcode, $country );
			$field    = array( 'id' => $type . '_postcode' );
			if ( 'notfound' === $problem ) {
				/* translators: %s: field label */
				$errors->add( $type . '_postcode_validation', sprintf( __( '%s não encontrado. Confira o número e informe um CEP válido para calcular o frete.', 'grifes-core' ), '<strong>' . esc_html( $label ) . '</strong>' ), $field );
			} elseif ( 'invalid' === $problem ) {
				/* translators: %s: field label */
				$errors->add( $type . '_postcode_validation', sprintf( __( '%s inválido. Confira o número e informe um CEP válido para calcular o frete.', 'grifes-core' ), '<strong>' . esc_html( $label ) . '</strong>' ), $field );
			} elseif ( '' === $problem && 'BR' === $country && apply_filters( 'grifes_core_cep_check_state', true ) ) {
				$uf    = grifes_core_cep_uf( (string) $postcode );
				$state = (string) ( $data[ $type . '_state' ] ?? '' );
				if ( $uf && '' !== $state && $state !== $uf ) {
					$errors->add(
						$type . '_state_validation',
						sprintf(
							/* translators: 1: field label, 2: state name for the CEP */
							__( '<strong>%1$s</strong>: o estado não corresponde ao CEP (CEP de %2$s). Confira o CEP e o estado.', 'grifes-core' ),
							esc_html( $label ),
							esc_html( $states[ $uf ] ?? $uf )
						),
						array( 'id' => $type . '_state' )
					);
				}
			}
		}
	},
	10,
	2
);
