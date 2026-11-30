<?php
/**
 * LOCAL ONLY: responsive test harness.
 *   /?local-frame=390&src=/shop/   → page rendered in an exact 390 px same-origin iframe, plus an
 *   overflow audit written into #gl-audit (read with Chrome --dump-dom).
 * Needed because headless Chrome enforces a ~500 px minimum window width.
 */
if ( ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
add_action(
	'init',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['local-frame'], $_GET['src'] ) ) {
			return;
		}
		$w   = max( 280, min( 2560, (int) $_GET['local-frame'] ) );
		$h   = max( 400, min( 12000, (int) ( $_GET['h'] ?? 2400 ) ) );
		$src = '/' . ltrim( (string) wp_unslash( $_GET['src'] ), '/' );
		// phpcs:enable
		if ( preg_match( '#^//|://#', $src ) ) {
			wp_die( 'local paths only' );
		}
		$src .= ( str_contains( $src, '?' ) ? '&' : '?' ) . 'local-preview=1';
		$open = isset( $_GET['open'] ) ? sanitize_key( wp_unslash( $_GET['open'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html><html><head><meta charset="utf-8"><title>frame <?php echo (int) $w; ?></title>
<style>html,body{margin:0;background:#777}iframe{display:block;border:0;width:<?php echo (int) $w; ?>px;height:<?php echo (int) $h; ?>px;background:#fff}#gl-audit{position:absolute;left:-9999px}</style></head>
<body><iframe id="f" src="<?php echo esc_url( home_url( $src ) ); ?>"></iframe><pre id="gl-audit">pending</pre>
<script>
var f = document.getElementById('f');
f.addEventListener('load', function () {
	setTimeout(function () {
		var d = f.contentDocument, de = d.documentElement, vw = <?php echo (int) $w; ?>, off = [];
		<?php if ( $open ) : ?>
		var t = d.querySelector('[data-gl-open="<?php echo esc_js( $open ); ?>"]'); if (t) { t.click(); }
		<?php endif; ?>
		// Only report culprits when the page really scrolls horizontally; elements clipped by an
		// overflow:hidden ancestor (hero backdrop, sliders, chip rows) don't cause scrolling.
		if (de.scrollWidth > vw + 1) {
			d.querySelectorAll('body *').forEach(function (el) {
				var r = el.getBoundingClientRect();
				if (!r.width || r.right <= vw + 1 || f.contentWindow.getComputedStyle(el).position === 'fixed') { return; }
				for (var a = el.parentElement; a && a !== d.body; a = a.parentElement) {
					var ox = f.contentWindow.getComputedStyle(a).overflowX;
					if (ox === 'hidden' || ox === 'auto' || ox === 'scroll' || ox === 'clip') { return; }
				}
				off.push((el.id ? '#' + el.id : el.tagName.toLowerCase() + '.' + String(el.className).trim().split(/\s+/).slice(0, 2).join('.')) + ' right=' + Math.round(r.right));
			});
		}
		document.getElementById('gl-audit').textContent = 'width=' + vw + ' scrollWidth=' + de.scrollWidth + ' overflowing=' + off.length + (off.length ? ' :: ' + off.slice(0, 6).join(' | ') : '');
	}, 2500);
});
</script></body></html>
		<?php
		exit;
	},
	0
);
