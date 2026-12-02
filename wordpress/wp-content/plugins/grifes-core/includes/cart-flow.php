<?php
/**
 * Mobile purchase flow: optional direct redirect to the cart after "Adicionar à sacola" on phones.
 *
 * OFF by default (needs the owner's approval). When enabled, a product added from the product page on a phone
 * (wp_is_mobile) goes straight to the cart instead of reloading the product page with a notice. Desktop keeps
 * WooCommerce's behaviour (notice with "Ir para a sacola"). The store-wide WooCommerce setting
 * "Redirecionar para o carrinho após adicionar" is not touched.
 * Enable with:  add_filter( 'grifes_core_mobile_cart_redirect', '__return_true' );
 *
 * @package GrifesCore
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'woocommerce_add_to_cart_redirect',
	static function ( $url ) {
		if ( ! apply_filters( 'grifes_core_mobile_cart_redirect', false ) || ! wp_is_mobile() || wp_doing_ajax() ) {
			return $url;
		}
		return function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : $url;
	},
	20
);
// When redirected, the "added" notice is shown ON the cart: drop its "go to cart" button (it would link to itself).
add_filter(
	'wc_add_to_cart_message_html',
	static function ( $message ) {
		if ( ! apply_filters( 'grifes_core_mobile_cart_redirect', false ) || ! wp_is_mobile() || wp_doing_ajax() ) {
			return $message;
		}
		return trim( preg_replace( '#<a[^>]*\bwc-forward\b[^>]*>.*?</a>#s', '', (string) $message ) );
	},
	30
);
