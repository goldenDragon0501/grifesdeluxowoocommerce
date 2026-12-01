<?php
/**
 * Builds the web logo assets for the grifes-luxe theme from the client's original logo file
 * (img/Coroa Dourada Grifes de Luxo.png – never modified).
 *
 *   php devtools/logo-build.php
 *
 * Output (wordpress/wp-content/themes/grifes-luxe/assets/img/):
 *   logo-grifes.webp / .png  – full lock-up (crown + "Grifes de Luxo" + "Moda & Sofisticação"), trimmed
 *   logo-crown.webp          – the crown alone (splash formation, favicon-sized uses)
 *
 * Cleanup: the original cut-out has a red/magenta fringe on semi-transparent edge pixels that shows up as a
 * red halo on the emerald background. Those pixels are re-tinted to the brand gold with the same luminance
 * and alpha; nothing else in the artwork is changed.
 */

$root = dirname( __DIR__ );
$src  = $root . '/img/Coroa Dourada Grifes de Luxo.png';
$out  = $root . '/wordpress/wp-content/themes/grifes-luxe/assets/img';
if ( ! is_dir( $out ) ) {
	mkdir( $out, 0777, true );
}

$im = imagecreatefrompng( $src );
imagesavealpha( $im, true );
imagealphablending( $im, false );
$w = imagesx( $im );
$h = imagesy( $im );

// 1. Re-tint the red fringe; drop near-invisible noise.
$fixed = 0;
for ( $y = 0; $y < $h; $y++ ) {
	for ( $x = 0; $x < $w; $x++ ) {
		$c = imagecolorat( $im, $x, $y );
		$a = ( $c >> 24 ) & 0x7F;
		if ( 127 === $a ) {
			continue;
		}
		if ( $a > 118 ) { // < 7% opacity: invisible noise that would only widen the bounding box
			imagesetpixel( $im, $x, $y, imagecolorallocatealpha( $im, 0, 0, 0, 127 ) );
			continue;
		}
		$r = ( $c >> 16 ) & 255;
		$g = ( $c >> 8 ) & 255;
		$b = $c & 255;
		// Only clearly red/magenta pixels that are mostly transparent (the fringe); warm gold shading stays.
		if ( $a > 40 && $r > 90 && $r > $g * 1.7 && $r > $b * 1.7 ) {
			$lum = ( 0.30 * $r + 0.59 * $g + 0.11 * $b ) / 160; // relative to gold #C5A059 luminance (~160)
			$lum = min( 1.25, max( 0.35, $lum ) );
			$nr  = (int) min( 255, 197 * $lum );
			$ng  = (int) min( 255, 160 * $lum );
			$nb  = (int) min( 255, 89 * $lum );
			$na  = (int) min( 127, $a + ( 127 - $a ) * 0.35 ); // soften the fringe a little
			imagesetpixel( $im, $x, $y, imagecolorallocatealpha( $im, $nr, $ng, $nb, $na ) );
			$fixed++;
		}
	}
}

// 2. Bounding box + column profile.
$minx = $w; $miny = $h; $maxx = 0; $maxy = 0;
$cols = array_fill( 0, $w, 0 );
for ( $y = 0; $y < $h; $y++ ) {
	for ( $x = 0; $x < $w; $x++ ) {
		$a = ( imagecolorat( $im, $x, $y ) >> 24 ) & 0x7F;
		if ( $a < 100 ) {
			$cols[ $x ]++;
			$minx = min( $minx, $x ); $maxx = max( $maxx, $x );
			$miny = min( $miny, $y ); $maxy = max( $maxy, $y );
		}
	}
}
// Crown/wordmark split: the emptiest column between 33% and 36% of the width.
$split = (int) ( $w * 0.30 ); $best = PHP_INT_MAX;
for ( $x = (int) ( $w * 0.28 ); $x < (int) ( $w * 0.36 ); $x++ ) {
	if ( $cols[ $x ] < $best ) { $best = $cols[ $x ]; $split = $x; }
}

function crop_save( $im, int $x, int $y, int $cw, int $ch, int $tw, string $base, bool $png ): void {
	$th  = (int) round( $ch * $tw / $cw );
	$dst = imagecreatetruecolor( $tw, $th );
	imagealphablending( $dst, false );
	imagesavealpha( $dst, true );
	imagefill( $dst, 0, 0, imagecolorallocatealpha( $dst, 0, 0, 0, 127 ) );
	imagecopyresampled( $dst, $im, 0, 0, $x, $y, $tw, $th, $cw, $ch );
	imagewebp( $dst, $base . '.webp', 88 );
	if ( $png ) {
		imagepng( $dst, $base . '.png', 9 );
	}
	printf( "%s  %dx%d  webp %d KB\n", basename( $base ), $tw, $th, filesize( $base . '.webp' ) / 1024 );
}

$pad = 6;
crop_save( $im, $minx - $pad, $miny - $pad, $maxx - $minx + 2 * $pad, $maxy - $miny + 2 * $pad, 900, $out . '/logo-grifes', true );

// Crown only: its own vertical extent.
$cminy = $h; $cmaxy = 0; $cminx = $w;
for ( $y = 0; $y < $h; $y++ ) {
	for ( $x = $minx; $x < $split; $x++ ) {
		if ( ( ( imagecolorat( $im, $x, $y ) >> 24 ) & 0x7F ) < 100 ) {
			$cminy = min( $cminy, $y ); $cmaxy = max( $cmaxy, $y ); $cminx = min( $cminx, $x );
		}
	}
}
crop_save( $im, $cminx - $pad, $cminy - $pad, $split - $cminx + $pad, $cmaxy - $cminy + 2 * $pad, 520, $out . '/logo-crown', false );

printf( "re-tinted fringe pixels: %d; bbox %d,%d-%d,%d; crown split at x=%d (%d px in column)\n", $fixed, $minx, $miny, $maxx, $maxy, $split, $best );
