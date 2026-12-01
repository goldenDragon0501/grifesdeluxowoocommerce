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
					'notFound' => __( 'CEP não encontrado. Confira o número ou preencha o endereço manualmente.', 'grifes-core' ),
					'short'    => __( 'O CEP deve ter 8 números.', 'grifes-core' ),
					'offline'  => __( 'Não foi possível consultar o CEP agora. Preencha o endereço manualmente.', 'grifes-core' ),
				),
			)
		);
	}
);
