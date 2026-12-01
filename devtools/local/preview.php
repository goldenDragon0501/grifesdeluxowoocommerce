<?php
/**
 * LOCAL ONLY: bypass WooCommerce "Coming soon" mode for previews/screenshots without changing the
 * store setting (production has coming-soon enabled; the DB value stays untouched).
 * Open any URL with ?local-preview=1 once; a session cookie keeps it on. ?local-preview=0 turns it off.
 */
if ( ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
// Client review: show Bolsas / Óculos "Em breve" states and the placeholder "Complete o look" panel
// LOCALLY only. Production keeps them hidden until the owner approves (grifes_core_show_upcoming = false).
add_filter( 'grifes_core_show_upcoming', '__return_true' );

// Local-only query parameters must not switch the home page to the product archive.
add_filter( 'grifes_luxe_home_ignored_params', static fn( $p ) => array_merge( $p, array( 'local-preview', 'local-open', 'local-sp', 'local-concept' ) ) );

// ?intro=1&local-concept=a|b|c (or vitrine|editorial|galeria): review the three intro concepts.
add_filter(
	'grifes_luxe_splash_concept',
	static function ( $concept ) {
		$map = array( 'a' => 'vitrine', 'b' => 'editorial', 'c' => 'galeria' );
		$c   = isset( $_GET['local-concept'] ) ? sanitize_key( wp_unslash( $_GET['local-concept'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $map[ $c ] ?? ( in_array( $c, $map, true ) ? $c : $concept );
	}
);

// GIF recording (devtools/gif/record.ps1):
//   ?intro=1&local-rec=<ms>  frame at <ms> of intro (0–5200) + exit into the store (5200–7600), frozen
//   ?intro=0&local-scroll=<y> home page scrolled to <y> px
add_filter( 'grifes_luxe_home_ignored_params', static fn( $p ) => array_merge( $p, array( 'local-rec', 'local-scroll' ) ) );
add_action(
	'wp_footer',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['local-rec'] ) || isset( $_GET['local-scroll'] ) ) {
			// Recording: hold the hero carousel on its first slide so every frame shows the same home page.
			echo '<script>document.querySelectorAll(".gl-hero").forEach(function(h){h.classList.add("is-paused");});</script>';
		}
		if ( isset( $_GET['local-rec'] ) ) {
			$ms = max( 0, (int) $_GET['local-rec'] );
			printf(
				'<script>window.glSplashHold=true;(function(){var T=%d,END=5200,sp=document.getElementById("gl-splash");if(!sp)return;'
				. 'function freeze(list,t){list.forEach(function(a){a.pause();a.currentTime=t;});}'
				. 'new MutationObserver(function(m,o){if(!sp.classList.contains("is-playing"))return;o.disconnect();'
				. 'requestAnimationFrame(function(){var intro=sp.getAnimations({subtree:true});freeze(intro,Math.min(T,END));'
				. 'if(T<=END){document.documentElement.setAttribute("data-rec","intro");return;}'
				. 'var skip=sp.querySelector("[data-sp-skip]");skip.click();getComputedStyle(sp).opacity;getComputedStyle(document.querySelector(".gl-header")).opacity;'
				. 'var exit=document.getAnimations().filter(function(a){return intro.indexOf(a)<0;});freeze(exit,T-END);'
				. 'document.documentElement.setAttribute("data-rec","exit:"+exit.length);});'
				. '}).observe(sp,{attributes:true,attributeFilter:["class"]});})();</script>',
				$ms // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
		if ( isset( $_GET['local-scroll'] ) ) {
			printf(
				'<script>window.addEventListener("load",function(){document.documentElement.style.scrollBehavior="auto";window.scrollTo(0,%d);window.dispatchEvent(new Event("scroll"));});</script>',
				max( 0, (int) $_GET['local-scroll'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
		// phpcs:enable
	},
	998
);

// ?intro=1&local-sp=<ms>: freeze the home intro at <ms> into its timeline (frame-exact screenshots).
add_action(
	'wp_footer',
	static function () {
		if ( ! isset( $_GET['local-sp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$ms = (int) $_GET['local-sp']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<script>window.glSplashHold=true;(function(){var sp=document.getElementById("gl-splash");if(!sp)return;'
			. 'new MutationObserver(function(m,o){if(!sp.classList.contains("is-playing"))return;o.disconnect();'
			. 'requestAnimationFrame(function(){var l=sp.getAnimations({subtree:true});l.forEach(function(a){a.pause();a.currentTime=%d;});sp.setAttribute("data-frozen",l.length);});'
			. '}).observe(sp,{attributes:true,attributeFilter:["class"]});})();</script>',
			$ms // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	},
	999
);

// ?local-open=<id>: click the matching [data-gl-open] trigger after load (screenshots of drawers/panels).
add_action(
	'wp_footer',
	static function () {
		$id = isset( $_GET['local-open'] ) ? sanitize_key( wp_unslash( $_GET['local-open'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id ) {
			printf( '<script>window.addEventListener("load",function(){var t=document.querySelector(\'[data-gl-open="%s"]\');if(t){t.click();}});</script>', esc_js( $id ) );
		}
	},
	999
);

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
