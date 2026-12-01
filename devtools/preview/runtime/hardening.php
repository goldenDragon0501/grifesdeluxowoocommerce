<?php
/**
 * CLIENT PREVIEW – WordPress-level protections (loaded only when GRIFES_PREVIEW is defined).
 * Complements devtools/preview/router.php. Never part of the deployable theme/plugin.
 */
if ( ! defined( 'ABSPATH' ) || ! defined( 'GRIFES_PREVIEW' ) ) {
	return;
}

/* Orders and payments: completely off in the preview (no order with real data can be stored). */
add_filter( 'woocommerce_available_payment_gateways', '__return_empty_array', PHP_INT_MAX );
add_action(
	'woocommerce_before_checkout_process',
	static function () {
		throw new Exception( 'Esta é uma prévia para aprovação: pedidos e pagamentos estão desativados.' );
	},
	-1
);
add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		$route = strtolower( (string) $request->get_route() );
		if ( ! str_starts_with( $route, '/wc/store/' ) ) {
			return new WP_Error( 'preview_rest_disabled', 'Indisponível na prévia.', array( 'status' => 404 ) );
		}
		if ( preg_match( '#^/wc/store/(v\d+/)?checkout#', $route ) && 'GET' !== $request->get_method() ) {
			return new WP_Error( 'preview_checkout_disabled', 'Esta é uma prévia para aprovação: pedidos e pagamentos estão desativados.', array( 'status' => 403 ) );
		}
		return $result;
	},
	0,
	3
);
add_filter( 'woocommerce_no_available_payment_methods_message', static fn() => 'Esta é uma prévia para aprovação: pedidos e pagamentos estão desativados.' );
add_filter( 'woocommerce_order_button_html', static fn() => '<p class="gl-preview-note">Prévia para aprovação — a finalização de pedidos está desativada.</p>' );

/* Accounts: no login, registration or password reset in the preview. */
add_action( 'login_init', static function () { wp_die( 'Indisponível na prévia.', '', array( 'response' => 403 ) ); } );
add_action( 'admin_init', static function () { if ( ! wp_doing_ajax() ) { wp_die( 'Indisponível na prévia.', '', array( 'response' => 403 ) ); } } );
add_filter( 'authenticate', static fn() => new WP_Error( 'preview', 'Indisponível na prévia.' ), PHP_INT_MAX );
add_filter( 'allow_password_reset', '__return_false' );
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'wp_sitemaps_enabled', '__return_false' );
add_filter( 'show_admin_bar', '__return_false' );
remove_action( 'wp_head', 'rest_output_link_wp_head' );
remove_action( 'template_redirect', 'rest_output_link_header', 11 );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'feed_links', 2 );
remove_action( 'wp_head', 'feed_links_extra', 3 );

/* Search engines. */
add_filter( 'wp_robots', static fn( $r ) => array_merge( $r, array( 'noindex' => true, 'nofollow' => true, 'noarchive' => true ) ) );
add_filter( 'pre_option_blog_public', static fn() => '0' );

/* Client-facing concept switch: ?conceito=a|b|c (A Vitrine Dourada · B Editorial · C Galeria 3D). */
add_filter( 'grifes_luxe_home_ignored_params', static fn( $p ) => array_merge( $p, array( 'conceito' ) ) );
add_filter(
	'grifes_luxe_splash_concept',
	static function ( $concept ) {
		$map = array( 'a' => 'vitrine', 'b' => 'editorial', 'c' => 'galeria' );
		$c   = isset( $_GET['conceito'] ) ? sanitize_key( wp_unslash( $_GET['conceito'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $map[ $c ] ?? $concept;
	},
	20
);

/* Small "Prévia" badge with a way back to the concept selector. */
add_action(
	'wp_footer',
	static function () {
		?>
		<a class="gl-preview-badge" href="<?php echo esc_url( home_url( '/conceitos/' ) ); ?>" aria-label="Prévia para aprovação – voltar aos conceitos de abertura">
			<span>Prévia</span> Conceitos de abertura
		</a>
		<style>
			.gl-preview-badge{position:fixed;left:14px;bottom:14px;z-index:90;display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border-radius:999px;background:rgba(4,31,25,.92);border:1px solid rgba(197,160,89,.55);color:#E5CF9A!important;font:500 12px/1 "Jost",Arial,sans-serif;letter-spacing:.06em;text-decoration:none!important;box-shadow:0 8px 24px -10px rgba(0,0,0,.6)}
			.gl-preview-badge span{padding:3px 7px;border-radius:999px;background:#C5A059;color:#041F19;font-size:10px;letter-spacing:.14em;text-transform:uppercase}
			.gl-preview-badge:hover{background:#062D24}
			html.gl-intro .gl-preview-badge{display:none}
			.gl-preview-note{margin:12px 0 0;padding:12px 14px;border:1px dashed #C5A059;border-radius:6px;background:#FAF7EF;color:#062D24;font-size:14px}
		</style>
		<?php
	},
	50
);
