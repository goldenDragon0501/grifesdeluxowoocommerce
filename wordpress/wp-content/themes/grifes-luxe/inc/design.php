<?php
/**
 * Fluid design layer (grifes-luxe 1.5.0, Package B revision): shared components + three art directions.
 *   silk      – A "Emerald Silk": flowing silk forms, gold light, restrained motion
 *   arch      – B "Golden Architecture": layered planes, arches, metallic depth
 *   editorial – C "Luxury Editorial": fashion typography, rich gradients, asymmetry
 * Chosen with the `grifes_luxe_design_direction` filter (default: silk until the owner selects).
 * Decoration only: inline SVG + CSS (transform/opacity animation), no images, no libraries.
 */

defined( 'ABSPATH' ) || exit;

/** Active art direction. */
function grifes_luxe_design_direction(): string {
	static $d = null;
	if ( null === $d ) {
		$d = (string) apply_filters( 'grifes_luxe_design_direction', 'silk' );
		$d = in_array( $d, array( 'silk', 'arch', 'editorial' ), true ) ? $d : 'silk';
	}
	return $d;
}

add_filter(
	'body_class',
	static function ( array $classes ): array {
		$classes[] = 'gl-dir-' . grifes_luxe_design_direction();
		return $classes;
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		$uri = get_stylesheet_directory_uri();
		$dir = get_stylesheet_directory();
		wp_enqueue_style( 'grifes-luxe-fluid', $uri . '/assets/css/fluid.css', array( 'grifes-luxe' ), GRIFES_LUXE_VERSION . '.' . filemtime( $dir . '/assets/css/fluid.css' ) );
		wp_enqueue_script( 'grifes-luxe-fluid', $uri . '/assets/js/fluid.js', array(), GRIFES_LUXE_VERSION . '.' . filemtime( $dir . '/assets/js/fluid.js' ), array( 'strategy' => 'defer', 'in_footer' => true ) );
	},
	102
);

/**
 * Layered decorative scene behind a banner (aria-hidden). Each layer has a depth used for pointer/scroll parallax.
 *
 * @param string $context 'head' (collection/page banner) or 'hero' (home carousel overlay).
 * @param string $word    Banner title, used as a typographic layer by the editorial direction.
 */
function grifes_luxe_stage( string $context = 'head', string $word = '' ): void {
	$d   = grifes_luxe_design_direction();
	$uid = 'gls' . wp_unique_id();
	$gold = '<linearGradient id="' . $uid . 'g" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#C5A059" stop-opacity="0"/><stop offset=".25" stop-color="#C5A059"/><stop offset=".5" stop-color="#F3E3B8"/><stop offset=".75" stop-color="#C5A059"/><stop offset="1" stop-color="#C5A059" stop-opacity="0"/></linearGradient>';
	$svg  = static function ( string $inner, string $defs = '' ) use ( $uid, $gold ): string {
		return '<svg viewBox="0 0 1200 240" preserveAspectRatio="xMidYMid slice" focusable="false"><defs>' . $gold . $defs . '</defs>' . $inner . '</svg>';
	};
	$layers = array();
	if ( 'arch' === $d ) {
		$defs     = '<linearGradient id="' . $uid . 'p" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1A5C48"/><stop offset="1" stop-color="#062D24"/></linearGradient>'
			. '<linearGradient id="' . $uid . 'q" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#104D3B"/><stop offset="1" stop-color="#031A15"/></linearGradient>';
		$layers[] = array( .25, $svg( '<g opacity=".55"><rect x="640" y="-40" width="260" height="320" fill="url(#' . $uid . 'q)" transform="skewX(-14)"/><rect x="900" y="-40" width="200" height="320" fill="url(#' . $uid . 'p)" transform="skewX(-14)"/></g>', $defs ) );
		$layers[] = array( .55, $svg( '<g fill="none" stroke="url(#' . $uid . 'g)" stroke-width="1.2" opacity=".75"><path d="M820 250V118a92 92 0 0 1 184 0v132"/><path d="M848 250V122a64 64 0 0 1 128 0v128" opacity=".6"/><path d="M1040 250V150a58 58 0 0 1 116 0v100" opacity=".5"/></g>', $defs ) );
		$layers[] = array( .9, $svg( '<g><rect x="690" y="150" width="210" height="10" fill="url(#' . $uid . 'g)" opacity=".7"/><rect x="610" y="176" width="320" height="2" fill="url(#' . $uid . 'g)" opacity=".55"/><rect x="740" y="44" width="2" height="150" fill="url(#' . $uid . 'g)" opacity=".4" transform="skewX(-14)"/></g>', $defs ) );
	} elseif ( 'editorial' === $d ) {
		$defs     = '<radialGradient id="' . $uid . 'r" cx=".78" cy=".1" r=".7"><stop offset="0" stop-color="#1E6A54" stop-opacity=".9"/><stop offset="1" stop-color="#062D24" stop-opacity="0"/></radialGradient>';
		$layers[] = array( .2, $svg( '<rect width="1200" height="240" fill="url(#' . $uid . 'r)"/>', $defs ) );
		$layers[] = array( .6, '<span class="gl-stage__word">' . esc_html( $word ? $word : get_bloginfo( 'name' ) ) . '</span>' );
		$layers[] = array( .9, $svg( '<g><rect x="760" y="30" width="1" height="180" fill="#C5A059" opacity=".55"/><rect x="760" y="30" width="120" height="1" fill="url(#' . $uid . 'g)" opacity=".8"/></g>' ) );
	} else { // silk
		$defs     = '<linearGradient id="' . $uid . 'a" x1="0" y1="0" x2="1" y2=".4"><stop offset="0" stop-color="#104D3B" stop-opacity="0"/><stop offset=".4" stop-color="#1D6E56"/><stop offset=".55" stop-color="#4C9E83"/><stop offset=".62" stop-color="#2A7C63"/><stop offset="1" stop-color="#062D24"/></linearGradient>'
			. '<linearGradient id="' . $uid . 'b" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#031A15" stop-opacity="0"/><stop offset=".45" stop-color="#0E4535"/><stop offset=".6" stop-color="#5FAE92" stop-opacity=".85"/><stop offset=".68" stop-color="#155C47"/><stop offset="1" stop-color="#031A15"/></linearGradient>';
		$layers[] = array( .25, $svg( '<path d="M300 240C470 150 640 250 820 168S1080 60 1220 120V240Z" fill="url(#' . $uid . 'a)" opacity=".95"/><path d="M520 250C640 120 800 200 960 120S1140 30 1230 70V250Z" fill="url(#' . $uid . 'a)" opacity=".35"/><path d="M640 -10C760 60 900 20 1010 70S1160 40 1220 20V-10Z" fill="url(#' . $uid . 'a)" opacity=".45"/>', $defs ) );
		$layers[] = array( .55, $svg( '<path d="M420 250C600 170 760 230 920 186S1120 120 1230 160V250Z" fill="url(#' . $uid . 'b)" opacity=".9"/>', $defs ) );
		$layers[] = array( .95, $svg( '<g fill="none" stroke="url(#' . $uid . 'g)"><path d="M380 210C560 120 740 200 910 140S1110 70 1230 110" stroke-width="1.6"/><path d="M430 226C600 150 770 214 930 160S1120 96 1230 130" stroke-width=".8" opacity=".6"/></g>', $defs ) );
	}
	echo '<div class="gl-stage gl-stage--' . esc_attr( $context ) . '" aria-hidden="true" data-gl-stage>';
	echo '<span class="gl-stage__light"></span>';
	foreach ( $layers as $i => $l ) {
		printf( '<div class="gl-stage__layer gl-stage__layer--%d" style="--d:%s">%s</div>', (int) $i + 1, esc_attr( (string) $l[0] ), $l[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup; the only dynamic text is escaped.
	}
	echo '</div>';
}
