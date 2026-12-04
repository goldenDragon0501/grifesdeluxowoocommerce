<?php
/**
 * Fluid design layer (grifes-luxe 1.6.0): "Royal Emerald" - flowing silk movement, framed depth, editorial type.
 * (The A/B/C prototypes of 1.5.0 were removed after the owner approved Royal Emerald.)
 * Decoration only: inline SVG + CSS (transform/opacity animation), no images, no libraries.
 */

defined( 'ABSPATH' ) || exit;

/** Art direction (single approved direction; kept as a function because templates and CSS key off it). */
function grifes_luxe_design_direction(): string {
	return 'royal';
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
	if ( 'royal' === $d ) {
		// Royal Emerald: sculptural planes (B) behind an editorial title word (C), flowing silk folds (A) in front, gold ribbons + arch closest.
		$defs     = '<linearGradient id="' . $uid . 'p" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#145842"/><stop offset="1" stop-color="#031A15"/></linearGradient>'
			. '<radialGradient id="' . $uid . 'r" cx=".8" cy=".05" r=".75"><stop offset="0" stop-color="#2A7C63" stop-opacity=".75"/><stop offset="1" stop-color="#062D24" stop-opacity="0"/></radialGradient>'
			. '<linearGradient id="' . $uid . 'a" x1="0" y1="0" x2="1" y2=".45"><stop offset="0" stop-color="#104D3B" stop-opacity="0"/><stop offset=".38" stop-color="#155C47"/><stop offset=".53" stop-color="#5FAE92"/><stop offset=".6" stop-color="#2A7C63"/><stop offset=".78" stop-color="#0E4535"/><stop offset="1" stop-color="#062D24"/></linearGradient>'
			. '<linearGradient id="' . $uid . 'b" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#031A15" stop-opacity="0"/><stop offset=".42" stop-color="#0A3A2E"/><stop offset=".58" stop-color="#6DBA9D" stop-opacity=".9"/><stop offset=".66" stop-color="#155C47"/><stop offset="1" stop-color="#031A15"/></linearGradient>';
		$layers[] = array( .18, $svg( '<rect width="1200" height="240" fill="url(#' . $uid . 'r)"/><g opacity=".8"><rect x="700" y="-40" width="230" height="320" fill="url(#' . $uid . 'p)" transform="skewX(-16)"/><rect x="930" y="-40" width="150" height="320" fill="url(#' . $uid . 'p)" opacity=".75" transform="skewX(-16)"/><rect x="928" y="-40" width="1.2" height="320" fill="#C5A059" opacity=".35" transform="skewX(-16)"/></g><g fill="none" stroke="#C5A059" stroke-opacity=".22"><path d="M1040 250V96a104 104 0 0 1 208 0v154"/></g>', $defs ) );
		$layers[] = array( .35, '<span class="gl-stage__word">' . esc_html( $word ? $word : get_bloginfo( 'name' ) ) . '</span>' );
		$layers[] = array( .6, $svg( '<path d="M330 250C500 150 660 246 840 166S1090 58 1230 112V250Z" fill="#021510" opacity=".45" transform="translate(-14 -12)"/><path d="M330 250C500 150 660 246 840 166S1090 58 1230 112V250Z" fill="url(#' . $uid . 'a)" opacity=".92"/><path d="M660 -12C780 58 920 18 1030 66S1170 38 1230 18V-12Z" fill="url(#' . $uid . 'a)" opacity=".4"/><path d="M470 252C620 176 780 232 940 188S1130 124 1230 160V252Z" fill="url(#' . $uid . 'b)" opacity=".85"/>', $defs ) );
		$layers[] = array( 1, $svg( '<g fill="none" stroke="url(#' . $uid . 'g)"><path d="M380 214C560 122 742 204 912 142S1112 72 1230 112" stroke-width="1.6"/><path d="M440 230C606 154 774 216 934 162S1122 98 1230 134" stroke-width=".7" opacity=".55"/><path d="M968 250V128a76 76 0 0 1 152 0v122" stroke-width="1" opacity=".55"/></g>', $defs ) );
	}
	echo '<div class="gl-stage gl-stage--' . esc_attr( $context ) . '" aria-hidden="true" data-gl-stage>';
	echo '<span class="gl-stage__light"></span>';
	if ( 'royal' === $d ) {
		echo '<span class="gl-stage__glint"></span>'; // slow soft reflection travelling across the silk
	}
	foreach ( $layers as $i => $l ) {
		printf( '<div class="gl-stage__layer gl-stage__layer--%d" style="--d:%s">%s</div>', (int) $i + 1, esc_attr( (string) $l[0] ), $l[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup; the only dynamic text is escaped.
	}
	echo '</div>';
}
