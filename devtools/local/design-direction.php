<?php
/**
 * LOCAL ONLY - design-direction prototypes for the owner's inspection (grifes-luxe 1.5.0).
 *   ?local-dir=r|a|b|c  (or royal|silk|arch|editorial) – remembered in a session cookie
 * Shows a small floating A/B/C switcher. Production uses the `grifes_luxe_design_direction` filter default.
 */
if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$grifes_dir_map = array( 'r' => 'royal', 'a' => 'silk', 'b' => 'arch', 'c' => 'editorial' );
$grifes_dir     = isset( $_GET['local-dir'] ) ? sanitize_key( wp_unslash( $_GET['local-dir'] ) ) : ( isset( $_COOKIE['gl_dir'] ) ? sanitize_key( wp_unslash( $_COOKIE['gl_dir'] ) ) : '' );
$grifes_dir     = $grifes_dir_map[ $grifes_dir ] ?? ( in_array( $grifes_dir, $grifes_dir_map, true ) ? $grifes_dir : '' );
if ( isset( $_GET['local-dir'] ) && $grifes_dir && ! headers_sent() ) {
	setcookie( 'gl_dir', $grifes_dir, 0, '/' );
}
// phpcs:enable
add_filter( 'grifes_luxe_home_ignored_params', static fn( $p ) => array_merge( $p, array( 'local-dir', 'local-noswitch' ) ) );
if ( $grifes_dir ) {
	add_filter( 'grifes_luxe_design_direction', static fn() => $grifes_dir, 99 );
}
add_action(
	'wp_footer',
	static function () {
		if ( ! function_exists( 'grifes_luxe_design_direction' ) || is_admin() || isset( $_GET['local-noswitch'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$cur = grifes_luxe_design_direction();
		$all = array( 'royal' => array( 'R', 'Royal Emerald' ), 'silk' => array( 'A', 'Emerald Silk' ), 'arch' => array( 'B', 'Golden Architecture' ), 'editorial' => array( 'C', 'Luxury Editorial' ) );
		echo '<nav id="gl-dir-switch" aria-label="Protótipo local: direção visual" style="position:fixed;left:12px;bottom:12px;z-index:9999;display:flex;gap:4px;padding:5px;border-radius:999px;background:rgba(3,26,21,.88);border:1px solid rgba(197,160,89,.6);box-shadow:0 10px 30px -10px #000;font:500 12px/1 Jost,sans-serif">';
		foreach ( $all as $k => $v ) {
			$on = $k === $cur;
			printf(
				'<a href="%s" title="%s" style="display:inline-flex;align-items:center;gap:6px;padding:8px 12px;border-radius:999px;text-decoration:none;color:%s;background:%s">%s<span style="opacity:.85">%s</span></a>',
				esc_url( add_query_arg( 'local-dir', $k ) ),
				esc_attr( $v[1] ),
				$on ? '#031A15' : '#E5CF9A',
				$on ? 'linear-gradient(135deg,#F3E3B8,#C5A059)' : 'transparent',
				esc_html( $v[0] ),
				esc_html( $v[1] )
			);
		}
		echo '</nav>';
	},
	99
);
