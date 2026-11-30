<?php
/**
 * Plugin Name: Local Safety Guards (DEV ONLY)
 * Description: Blocks real payments, outgoing e-mail, WooCommerce webhooks and external HTTP on the local copy.
 *              Does nothing unless WP_ENVIRONMENT_TYPE is 'local'. Never changes stored settings, so the
 *              restored gateway, shipping and price configuration stays exactly as it came from the backup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return; // Inert anywhere that is not explicitly a local environment.
}

/* 1. E-mail: nothing leaves the machine. Only recipient + subject are logged (no bodies / customer data). */
add_filter(
	'pre_wp_mail',
	static function ( $null, $atts ) {
		$to = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		error_log( sprintf( '[local-safety] e-mail suppressed: to=%s subject="%s"', $to, $atts['subject'] ?? '' ) );
		return true; // Pretend success so flows continue.
	},
	PHP_INT_MAX,
	2
);

/* 2. Payments: only offline gateways may be offered at checkout (classic + block checkout).
 *    Mercado Pago / Rede etc. keep their saved settings but are never offered, so no charge can happen. */
const LOCAL_SAFE_GATEWAYS = array( 'bacs', 'cheque', 'cod' );
add_filter(
	'woocommerce_available_payment_gateways',
	static function ( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways; // Admin settings screens still list everything.
		}
		return array_intersect_key( (array) $gateways, array_flip( LOCAL_SAFE_GATEWAYS ) );
	},
	PHP_INT_MAX
);
add_action(
	'woocommerce_before_checkout_process',
	static function () {
		$method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $method && ! in_array( $method, LOCAL_SAFE_GATEWAYS, true ) ) {
			throw new Exception( 'LOCAL: online payment gateways are disabled in this environment.' );
		}
	},
	0
);

/* 3. WooCommerce webhooks never deliver. */
add_filter( 'woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX );

/* 4. WordPress HTTP API: block every non-local host (backs up WP_HTTP_BLOCK_EXTERNAL in wp-config).
 *    Raw cURL used by some payment SDKs is additionally black-holed by the proxy env set in start.ps1. */
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $pre;
		}
		$allowed = defined( 'WP_ACCESSIBLE_HOSTS' ) && WP_ACCESSIBLE_HOSTS ? array_map( 'trim', explode( ',', WP_ACCESSIBLE_HOSTS ) ) : array();
		foreach ( $allowed as $pattern ) {
			if ( $pattern && fnmatch( $pattern, $host ) ) {
				return $pre;
			}
		}
		return new WP_Error( 'local_http_blocked', 'LOCAL: outbound HTTP blocked to ' . $host );
	},
	-PHP_INT_MAX,
	3
);

/* 5. Visible reminder in the admin bar. */
add_action(
	'admin_bar_menu',
	static function ( $bar ) {
		$bar->add_node(
			array(
				'id'    => 'local-safety',
				'title' => 'LOCAL – pagamentos/e-mails/webhooks desativados',
				'meta'  => array( 'html' => '<style>#wp-admin-bar-local-safety>.ab-item{background:#b32d2e!important;color:#fff!important}</style>' ),
			)
		);
	},
	1
);
