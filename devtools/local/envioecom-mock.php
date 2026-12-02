<?php
/**
 * LOCAL ONLY – simulated EnvioEcom shipping quotes, so cart/checkout shipping can be tested without calling the
 * real EnvioEcom service (local-safety blocks all outbound HTTP). Only POST /shipping/calculate is answered;
 * /orders, /tracking and /auth stay blocked. Rates are clearly labelled "(simulado)".
 * Cost rule (deterministic, for checking totals): PAC R$ 25,90 / SEDEX R$ 42,50 for CEPs 0xxxx–3xxxx (Sudeste),
 * otherwise PAC R$ 38,70 / SEDEX R$ 61,20. CEP 69999-999 gets no quote (simulates "no carrier serves this CEP").
 */
if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( ! defined( 'ENVIOECOM_API_BASE' ) || 0 !== strpos( $url, ENVIOECOM_API_BASE . '/shipping/calculate' ) ) {
			return $pre;
		}
		$body = json_decode( (string) ( $args['body'] ?? '' ), true );
		$cep  = preg_replace( '/\D/', '', (string) ( $body['destination_postcode'] ?? '' ) );
		$near = '' !== $cep && (int) $cep[0] <= 3;
		$rates = array(
			array( 'id' => 'mock-pac', 'label' => 'Correios PAC (simulado)', 'cost' => $near ? 25.90 : 38.70, 'delivery_days' => $near ? 5 : 8 ),
			array( 'id' => 'mock-sedex', 'label' => 'Correios SEDEX (simulado)', 'cost' => $near ? 42.50 : 61.20, 'delivery_days' => $near ? 2 : 4 ),
		);
		// Test CEP with no carrier service (valid range, AC): no quote, to test "no applicable shipping rate".
		if ( '69999999' === $cep ) {
			$rates = array();
		}
		error_log( '[local-envioecom-mock] quote for CEP ' . $cep . ' (' . count( (array) ( $body['items'] ?? array() ) ) . ' items)' );
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'rates' => $rates ) ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
