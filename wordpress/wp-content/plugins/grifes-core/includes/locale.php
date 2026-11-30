<?php
/**
 * Brazilian price display (R$ 2.590,00).
 *
 * Display only: filters the *read* value of WooCommerce's formatting options, so classic templates,
 * WooCommerce Blocks (cart/checkout) and the Store API all format prices the Brazilian way.
 * Nothing is written: the stored settings and the numeric product prices stay exactly as they are,
 * and deactivating the plugin restores the previous format.
 *
 * Disable with: define( 'GRIFES_CORE_BRL_FORMAT', false );
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'GRIFES_CORE_BRL_FORMAT' ) && ! GRIFES_CORE_BRL_FORMAT ) {
	return;
}

/** Only for stores selling in BRL. Reads the raw option to avoid recursion through filters. */
function grifes_core_is_brl(): bool {
	static $brl = null;
	if ( null === $brl ) {
		$brl = 'BRL' === get_option( 'woocommerce_currency' );
	}
	return $brl;
}

$grifes_brl_options = array(
	'woocommerce_price_thousand_sep' => '.',
	'woocommerce_price_decimal_sep'  => ',',
	'woocommerce_price_num_decimals' => '2',
	'woocommerce_currency_pos'       => 'left_space',
);
foreach ( $grifes_brl_options as $grifes_option => $grifes_value ) {
	add_filter(
		'option_' . $grifes_option,
		static function ( $stored ) use ( $grifes_value ) {
			return ( ! is_admin() || wp_doing_ajax() ) && grifes_core_is_brl() ? $grifes_value : $stored;
		}
	);
}
unset( $grifes_brl_options, $grifes_option, $grifes_value );
