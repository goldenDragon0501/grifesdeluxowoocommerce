<?php
// Router for PHP's built-in web server: emulates WordPress' .htaccess pretty-permalink rules.
$root = rtrim( $_SERVER['DOCUMENT_ROOT'], '/\\' );
$path = urldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );

// Never serve dotfiles, the config or logs.
if ( preg_match( '#(^|/)\.|wp-config\.php$|\.log$#i', $path ) ) {
	http_response_code( 403 );
	return true;
}

$target = $root . $path;
if ( is_file( $target ) || ( is_dir( $target ) && is_file( rtrim( $target, '/' ) . '/index.php' ) ) ) {
	return false; // Static file, a real .php script, or a directory index: let the server handle it.
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
chdir( $root );
require $root . '/index.php';
