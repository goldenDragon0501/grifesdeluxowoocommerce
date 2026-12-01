/**
 * Grifes Luxe – home intro controller.
 * The decision to show the intro is made by the inline head script (adds html.gl-intro); this file only
 * plays it, handles Entrar / Pular / Rever / Esc, pointer parallax and the hand-off to the home page.
 */
( function () {
	'use strict';

	var html = document.documentElement;
	var sp = document.getElementById( 'gl-splash' );
	if ( ! sp ) {
		html.classList.remove( 'gl-intro' );
		return;
	}
	if ( ! html.classList.contains( 'gl-intro' ) ) {
		sp.parentNode.removeChild( sp );
		return;
	}

	var DURATION = 5200;          // auto-enter after the 5 s sequence settles
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var timer = 0;
	var leaving = false;
	var others = Array.prototype.filter.call( document.body.children, function ( el ) {
		return el !== sp && el.tagName !== 'SCRIPT';
	} );

	// Keep keyboard and screen-reader focus inside the intro while it is open.
	others.forEach( function ( el ) { el.inert = true; } );

	function arm( ms ) {
		clearTimeout( timer );
		if ( window.glSplashHold ) { // set only by local review tooling (frame-exact screenshots)
			return;
		}
		timer = setTimeout( leave, ms );
	}

	function play() {
		sp.classList.remove( 'is-playing', 'is-held' );
		void sp.offsetWidth; // restart CSS animations
		sp.classList.add( 'is-playing' );
		arm( DURATION );
	}

	function leave( from ) {
		if ( leaving ) {
			return;
		}
		leaving = true;
		clearTimeout( timer );
		if ( from && from.getBoundingClientRect ) {
			var r = from.getBoundingClientRect();
			sp.style.setProperty( '--fx', ( r.left + r.width / 2 ) + 'px' );
			sp.style.setProperty( '--fy', ( r.top + r.height / 2 ) + 'px' );
		} else {
			var vit = sp.querySelector( '.sp-arch, .sp-reel, .sp-ring' );
			if ( vit ) {
				var v = vit.getBoundingClientRect();
				sp.style.setProperty( '--fx', ( v.left + v.width / 2 ) + 'px' );
				sp.style.setProperty( '--fy', ( v.top + v.height / 2 ) + 'px' );
			}
		}
		others.forEach( function ( el ) { el.inert = false; } );
		window.scrollTo( 0, 0 );
		html.classList.add( 'gl-intro-out' );
		sp.classList.add( 'is-leaving' );
		if ( window.glSplashHold ) { // local review tooling freezes the exit frame by frame; keep the (faded) layer
			return;
		}
		setTimeout( function () {
			html.classList.remove( 'gl-intro' );
			if ( sp.parentNode ) {
				sp.parentNode.removeChild( sp );
			}
			var main = document.getElementById( 'gl-main' );
			if ( main ) {
				main.setAttribute( 'tabindex', '-1' );
				main.focus( { preventScroll: true } );
			}
		}, reduce ? 700 : 1200 );
		setTimeout( function () { html.classList.remove( 'gl-intro-out' ); }, 3200 );
	}

	sp.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( '[data-sp-enter],[data-sp-skip],[data-sp-replay]' );
		if ( ! t ) {
			return;
		}
		if ( t.hasAttribute( 'data-sp-replay' ) ) {
			play();
		} else {
			leave( t.hasAttribute( 'data-sp-enter' ) ? t : null );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! leaving ) {
			leave();
		}
	} );

	// A keyboard user who tabs into the controls is never rushed: hold the auto-enter.
	sp.addEventListener( 'focusin', function ( e ) {
		if ( e.target !== sp && e.target.matches && e.target.matches( ':focus-visible' ) ) {
			clearTimeout( timer );
			sp.classList.add( 'is-held' );
		}
	} );

	// Pointer parallax (fine pointers only), smoothed with rAF.
	if ( ! reduce && window.matchMedia( '(pointer: fine)' ).matches ) {
		var tx = 0, ty = 0, cx = 0, cy = 0, raf = 0;
		var tick = function () {
			cx += ( tx - cx ) * 0.08;
			cy += ( ty - cy ) * 0.08;
			sp.style.setProperty( '--px', cx.toFixed( 4 ) );
			sp.style.setProperty( '--py', cy.toFixed( 4 ) );
			raf = ( Math.abs( tx - cx ) > 0.001 || Math.abs( ty - cy ) > 0.001 ) ? requestAnimationFrame( tick ) : 0;
		};
		sp.addEventListener( 'pointermove', function ( e ) {
			tx = ( e.clientX / window.innerWidth ) * 2 - 1;
			ty = ( e.clientY / window.innerHeight ) * 2 - 1;
			if ( ! raf ) {
				raf = requestAnimationFrame( tick );
			}
		} );
	}

	// Start once the photo and the display font are ready (never wait more than 1.2 s – the store is never blocked).
	var started = false;
	function start() {
		if ( started ) {
			return;
		}
		started = true;
		sp.focus( { preventScroll: true } );
		play();
	}
	var img = sp.querySelector( '.sp-arch__img, .sp-reel__img, .sp-card__img' );
	var waits = [];
	if ( img && ! img.complete ) {
		waits.push( new Promise( function ( res ) { img.addEventListener( 'load', res ); img.addEventListener( 'error', res ); } ) );
	}
	if ( document.fonts && document.fonts.load ) {
		waits.push( document.fonts.load( '600 1em "Cormorant Garamond"' ).catch( function () {} ) );
	}
	Promise.all( waits ).then( start );
	setTimeout( start, 1200 );
}() );
