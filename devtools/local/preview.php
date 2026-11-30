<?php
/**
 * LOCAL ONLY: bypass WooCommerce "Coming soon" mode for previews/screenshots without changing the
 * store setting (production has coming-soon enabled; the DB value stays untouched).
 * Open any URL with ?local-preview=1 once; a session cookie keeps it on. ?local-preview=0 turns it off.
 */
if ( ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
add_filter(
	'woocommerce_coming_soon_exclude',
	static function ( $excluded ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['local-preview'] ) ) {
			$on = '1' === $_GET['local-preview'];
			setcookie( 'local-preview', $on ? '1' : '', $on ? 0 : time() - 3600, '/' );
			return $on ? true : $excluded;
		}
		return ( isset( $_COOKIE['local-preview'] ) && '1' === $_COOKIE['local-preview'] ) ? true : $excluded;
		// phpcs:enable
	}
);
