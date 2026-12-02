<?php
/**
 * LOCAL ONLY - lets devtools/mobile-flow-test.ps1 -Redirect test grifes-core's optional mobile cart redirect
 * (grifes_core_mobile_cart_redirect) without enabling it for everyone: active only with the cookie gl_test_redirect=1.
 */
if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
add_filter( 'grifes_core_mobile_cart_redirect', static fn( $on ) => ( isset( $_COOKIE['gl_test_redirect'] ) && '1' === $_COOKIE['gl_test_redirect'] ) ? true : $on ); // phpcs:ignore
