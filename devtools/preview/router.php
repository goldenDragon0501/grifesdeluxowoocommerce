<?php
/**
 * CLIENT PREVIEW router for PHP's built-in server (devtools/preview/start.ps1, 127.0.0.1:8091).
 * Runs BEFORE WordPress: denies admin/login/dev/backup/sensitive paths, adds no-index and security headers,
 * then hands over to the normal local router (pretty permalinks, static files).
 */

$path  = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) );
$query = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY );
$lower = strtolower( $path );

// Headers for every response (also applied to static files served after `return false`).
header( 'X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Referrer-Policy: strict-origin-when-cross-origin' );
header( 'X-Frame-Options: SAMEORIGIN' );
header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()' );
header_remove( 'X-Powered-By' );

$deny = static function ( int $code = 404 ): bool {
	http_response_code( $code );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	echo 404 === $code ? "Página não encontrada.\n" : "Acesso não permitido nesta prévia.\n";
	return true;
};

// Client catalog review app (devtools/catalog/review-app): its OWN login (cliente / admin roles, session cookie, CSRF),
// so it is routed before the preview Basic-auth gate. It never loads WordPress and serves only its own data.
if ( '/catalogo-revisao' === $lower || str_starts_with( $lower, '/catalogo-revisao/' ) ) {
	if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD', 'POST' ), true ) ) {
		return $deny( 405 );
	}
	return (bool) require __DIR__ . '/../catalog/review-app/app.php';
}

// Password gate for EVERY request (pages, API, static files). Credentials live outside the repo in
// C:/devstack/secrets/preview-auth.php (returns ['user' => ..., 'salt' => random hex, 'sha' => HMAC-SHA256(password, salt)]).
// HMAC instead of bcrypt: the single-threaded server checks EVERY asset, and bcrypt (~120 ms each) made pages take
// 10+ s. The password is 14 random characters (~80 bits), so a fast salted hash is safe. Fails closed.
$auth = is_readable( 'C:/devstack/secrets/preview-auth.php' ) ? require 'C:/devstack/secrets/preview-auth.php' : null;
$hdr  = (string) ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' );
$cred = str_starts_with( $hdr, 'Basic ' ) ? explode( ':', (string) base64_decode( substr( $hdr, 6 ) ), 2 ) : array( $_SERVER['PHP_AUTH_USER'] ?? '', $_SERVER['PHP_AUTH_PW'] ?? '' );
if ( ! is_array( $auth ) || empty( $auth['sha'] ) || empty( $auth['salt'] ) || count( $cred ) < 2 || '' === (string) $cred[1]
	|| ! hash_equals( (string) $auth['user'], (string) $cred[0] )
	|| ! hash_equals( (string) $auth['sha'], hash_hmac( 'sha256', (string) $cred[1], (string) $auth['salt'] ) ) ) {
	usleep( 400000 ); // slows down guessing
	http_response_code( 401 );
	header( 'WWW-Authenticate: Basic realm="Grifes de Luxo - previa privada", charset="UTF-8"' );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	echo "Prévia privada. Informe o usuário e a senha recebidos.\n";
	return true;
}
unset( $auth, $hdr, $cred );

if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD', 'POST' ), true ) ) {
	return $deny( 405 );
}

// robots.txt: disallow everything.
if ( '/robots.txt' === $lower ) {
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo "User-agent: *\nDisallow: /\n";
	return true;
}

$blocked = array(
	'#^/wp-admin(/|$)#',                                  // admin (incl. admin-ajax.php)
	'#^/(wp-login|xmlrpc|wp-cron|wp-trackback|wp-signup|wp-activate|wp-links-opml|wp-mail|wp-comments-post|wp-config(-sample)?)\.php#',
	'#^/(readme\.html|license\.txt|licenca\.txt)$#',
	'#(^|/)\.#',                                          // dotfiles / dot-directories (.git, .env, .htaccess …)
	'#\.(sql|gz|zip|tar|7z|rar|bak|old|orig|swp|wpress|log|env|ini|conf|cnf|pem|key|crt|ps1|sh|bat|md|lock|json\.bak)$#',
	'#^/wp-content/(debug\.log|upgrade|ai1wm-backups|backups?|cache|wflogs|updraft|mu-plugins)(/|$)#',
	'#^/wp-content/uploads/(wc-logs|woocommerce_uploads|wpo|ai1wm)#',
	'#^/wp-(content|includes)/.*\.php$#',                 // no direct execution of plugin/theme/core PHP files
	'#^/(devtools|docs|img|secrets|node_modules|vendor)(/|$)#',
	'#^/wp-json/?$#',                                     // REST index (lists every route)
	'#^/(feed|comments/feed)(/|$)|/feed/?$#',             // feeds
	'#^/(wp-sitemap|sitemap|author)#',                    // sitemaps, author archives
);
foreach ( $blocked as $re ) {
	if ( preg_match( $re, $lower ) ) {
		return $deny( preg_match( '#^/wp-admin|wp-login|xmlrpc#', $lower ) ? 403 : 404 );
	}
}

// REST API: only the WooCommerce Store API (cart / product listing used by the storefront).
if ( str_starts_with( $lower, '/wp-json/' ) && ! str_starts_with( $lower, '/wp-json/wc/store/' ) ) {
	return $deny( 404 );
}
parse_str( $query, $q );
if ( isset( $q['rest_route'] ) && ! str_starts_with( strtolower( (string) $q['rest_route'] ), '/wc/store/' ) ) {
	return $deny( 404 );
}
if ( isset( $q['author'] ) || isset( $q['author_name'] ) || isset( $q['feed'] ) ) {
	return $deny( 404 );
}
foreach ( array_keys( $q ) as $k ) {          // local development switches (local-frame, local-sp, …) are not available here
	if ( str_starts_with( strtolower( (string) $k ), 'local-' ) ) {
		return $deny( 404 );
	}
}

// Static files: served here so that the headers above are kept (the built-in server drops them otherwise).
$root = rtrim( $_SERVER['DOCUMENT_ROOT'], '/\\' );
$file = realpath( $root . $path );
$mime = array(
	'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
	'json' => 'application/json', 'map' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png',
	'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif',
	'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'eot' => 'application/vnd.ms-fontobject',
	'mp4' => 'video/mp4', 'webm' => 'video/webm', 'xml' => 'application/xml', 'txt' => 'text/plain; charset=utf-8', 'pdf' => 'application/pdf',
);
if ( $file && is_file( $file ) && str_starts_with( $file, realpath( $root ) ) ) {
	$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	if ( 'php' !== $ext ) {
		if ( ! isset( $mime[ $ext ] ) ) {
			return $deny( 404 );               // unknown file types are never served
		}
		$mtime = filemtime( $file );
		$etag  = '"' . dechex( $mtime ) . '-' . dechex( filesize( $file ) ) . '"';
		header( 'Content-Type: ' . $mime[ $ext ] );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'ETag: ' . $etag );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT' );
		if ( ( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) === $etag ) {
			http_response_code( 304 );
			return true;
		}
		header( 'Content-Length: ' . filesize( $file ) );
		if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
			readfile( $file );
		}
		return true;
	}
}

return require __DIR__ . '/../router.php';
