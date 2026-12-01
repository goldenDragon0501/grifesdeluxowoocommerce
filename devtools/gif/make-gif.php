<?php
/**
 * Animated GIF builder using only PHP GD (no external software).
 *   php make-gif.php <frames.txt> <out.gif> [width=800] [dither=1]
 * frames.txt: one "path/to/frame.png|delay_in_centiseconds" per line.
 * Each frame gets its own optimized 256-colour palette (local colour table), the GIF loops forever.
 * Unchanged areas between consecutive frames are not re-encoded (frames are cropped to the changed box).
 */

[ , $listFile, $out ] = $argv + array( null, null, null );
$width  = (int) ( $argv[3] ?? 800 );
$dither = (bool) (int) ( $argv[4] ?? 1 );
if ( ! $listFile || ! $out ) {
	fwrite( STDERR, "usage: php make-gif.php frames.txt out.gif [width] [dither]\n" );
	exit( 1 );
}
$frames = array();
foreach ( file( $listFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	[ $path, $delay ] = explode( '|', $line );
	$frames[] = array( trim( $path ), max( 2, (int) $delay ) );
}

/** Scaled true-colour frame. */
$load = static function ( string $path ) use ( $width ) {
	$src = imagecreatefrompng( $path );
	$h   = (int) round( imagesy( $src ) * $width / imagesx( $src ) );
	$dst = imagecreatetruecolor( $width, $h );
	imagecopyresampled( $dst, $src, 0, 0, 0, 0, $width, $h, imagesx( $src ), imagesy( $src ) );
	imagedestroy( $src );
	return $dst;
};

/** Bounding box of pixels that differ noticeably from the previous frame (or null when identical). */
$diffBox = static function ( $a, $b ) {
	$w = imagesx( $a ); $h = imagesy( $a );
	$minx = $w; $miny = $h; $maxx = -1; $maxy = -1;
	for ( $y = 0; $y < $h; $y += 2 ) {
		for ( $x = 0; $x < $w; $x += 2 ) {
			$p = imagecolorat( $a, $x, $y ); $q = imagecolorat( $b, $x, $y );
			if ( abs( ( $p >> 16 & 255 ) - ( $q >> 16 & 255 ) ) + abs( ( $p >> 8 & 255 ) - ( $q >> 8 & 255 ) ) + abs( ( $p & 255 ) - ( $q & 255 ) ) > 9 ) {
				if ( $x < $minx ) { $minx = $x; } if ( $x > $maxx ) { $maxx = $x; }
				if ( $y < $miny ) { $miny = $y; } if ( $y > $maxy ) { $maxy = $y; }
			}
		}
	}
	if ( $maxx < 0 ) {
		return null;
	}
	$minx = max( 0, $minx - 2 ); $miny = max( 0, $miny - 2 );
	return array( $minx, $miny, min( $w, $maxx + 3 ) - $minx, min( $h, $maxy + 3 ) - $miny );
};

/** Encode one (sub)image with GD and return [colour table bytes, packed bits, image data bytes]. */
$encode = static function ( $img ) use ( $dither ) {
	$pal = imagecreatetruecolor( imagesx( $img ), imagesy( $img ) );
	imagecopy( $pal, $img, 0, 0, 0, 0, imagesx( $img ), imagesy( $img ) );
	imagetruecolortopalette( $pal, $dither, 256 );
	ob_start();
	imagegif( $pal );
	$g = ob_get_clean();
	imagedestroy( $pal );
	$packed = ord( $g[10] );
	$gctLen = ( $packed & 0x80 ) ? 3 * ( 1 << ( ( $packed & 7 ) + 1 ) ) : 0;
	$gct    = substr( $g, 13, $gctLen );
	$pos    = 13 + $gctLen;
	while ( $pos < strlen( $g ) ) {
		$b = ord( $g[ $pos ] );
		if ( 0x21 === $b ) {                 // extension: skip label + sub-blocks
			$pos += 2;
			while ( ( $len = ord( $g[ $pos ] ) ) !== 0 ) { $pos += $len + 1; }
			$pos++;
		} elseif ( 0x2C === $b ) {          // image descriptor
			$desc = ord( $g[ $pos + 9 ] );
			$data = substr( $g, $pos + 10, strlen( $g ) - ( $pos + 10 ) - 1 ); // without trailer
			return array( $gct, ( $packed & 7 ), $data, $desc & 0x40 );
		} else {
			break;
		}
	}
	throw new RuntimeException( 'unexpected GIF structure' );
};

$first = $load( $frames[0][0] );
$W     = imagesx( $first );
$H     = imagesy( $first );
$fh    = fopen( $out, 'wb' );
fwrite( $fh, 'GIF89a' . pack( 'vvCCC', $W, $H, 0x70, 0, 0 ) );                      // no global colour table
fwrite( $fh, "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00" );                        // loop forever

$prev    = null;
$pending = 0; // delay accumulated from skipped identical frames
foreach ( $frames as $i => [ $path, $delay ] ) {
	$img = 0 === $i ? $first : $load( $path );
	$box = $prev ? $diffBox( $prev, $img ) : array( 0, 0, $W, $H );
	if ( null === $box ) {                  // identical: extend the previous frame's delay instead
		$pending += $delay;
		imagedestroy( $img );
		continue;
	}
	if ( $pending && isset( $lastGcePos ) ) { // patch previous frame delay
		$here = ftell( $fh );
		fseek( $fh, $lastGcePos );
		fwrite( $fh, pack( 'v', $lastDelay + $pending ) );
		fseek( $fh, $here );
		$pending = 0;
	}
	[ $x, $y, $w, $h ] = $box;
	$sub = imagecreatetruecolor( $w, $h );
	imagecopy( $sub, $img, 0, 0, $x, $y, $w, $h );
	[ $lct, $bits, $data, $interlace ] = $encode( $sub );
	imagedestroy( $sub );
	fwrite( $fh, "\x21\xF9\x04" . chr( 1 << 2 ) );                                       // disposal: keep previous
	$lastGcePos = ftell( $fh );
	$lastDelay  = $delay;
	fwrite( $fh, pack( 'v', $delay ) . "\x00\x00" );
	fwrite( $fh, "\x2C" . pack( 'vvvv', $x, $y, $w, $h ) . chr( 0x80 | $interlace | $bits ) . $lct . $data );
	if ( $prev && $prev !== $first ) {
		imagedestroy( $prev );
	}
	$prev = $img;
}
if ( $pending && isset( $lastGcePos ) ) {
	fseek( $fh, $lastGcePos );
	fwrite( $fh, pack( 'v', $lastDelay + $pending ) );
	fseek( $fh, 0, SEEK_END );
}
fwrite( $fh, "\x3B" );
fclose( $fh );
$total = array_sum( array_column( $frames, 1 ) ) / 100;
printf( "%s  %dx%d  %d frames  %.1f s  %.1f MB\n", basename( $out ), $W, $H, count( $frames ), $total, filesize( $out ) / 1048576 );
