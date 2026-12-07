<?php
/**
 * Grifes de Luxo - Central de Seleção de Produtos (client collaborative catalog review).
 * Served by the preview router (devtools/preview/router.php) for /catalogo-revisao/* BEFORE WordPress and BEFORE the
 * preview Basic-auth gate: this app has its own login with two roles (cliente / admin).
 *
 * Storage (outside the repo):  C:/devstack/catalog/review/review.db (SQLite)  + thumbs/ + uploads/ + backups/
 * Credentials (outside repo):  C:/devstack/secrets/review-auth.php  (created by set-passwords.ps1, bcrypt hashes)
 * Original AI data (products.ai) is immutable; people's edits live in products.data; every change is logged
 * (changes + batches with before-snapshots -> undo, admin accept/undo). Nothing here publishes or imports products.
 */
declare(strict_types=1);

const RV_BASE    = '/catalogo-revisao';
const RV_AUTH    = 'C:/devstack/secrets/review-auth.php';
// GL_REVIEW_DATA: separate data folder for the automated tests (test-review.ps1); default = the real review data.
define( 'RV_DATA', str_replace( '\\', '/', rtrim( (string) ( getenv( 'GL_REVIEW_DATA' ) ?: 'C:/devstack/catalog/review' ), '/\\' ) ) );
define( 'RV_ALLOWED', array( 'C:/devstack/catalog/raw/images', 'C:/devstack/catalog/review/thumbs', RV_DATA . '/thumbs', RV_DATA . '/uploads' ) );
const RV_FIELDS  = array( 'name', 'brand', 'model', 'category', 'colour', 'size', 'material', 'width', 'height', 'depth', 'description',
	'supplier', 'availability', 'price', 'priority', 'notes' );
const RV_CATS    = array( 'Bolsas', 'Óculos', 'Sapatos', 'Mochilas', 'Jaquetas', 'Roupas', 'Outros acessórios' );
const RV_PRIOS   = array( '', 'Alta prioridade', 'Média prioridade', 'Baixa prioridade', 'Não quero cadastrar' );
const RV_STATUS  = array( 'pendente', 'selecionado', 'corrigir', 'rejeitado' );
const RV_MAX_UP  = 15 * 1024 * 1024;

return rv_main();

// ----------------------------------------------------------------------------------------------------------------
function rv_main(): bool {
	header_remove( 'X-Powered-By' );
	header( 'X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: DENY' );
	header( 'Referrer-Policy: same-origin' );
	header( "Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'" );
	$path   = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH );
	$sub    = substr( rawurldecode( $path ), strlen( RV_BASE ) );
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	if ( '' === $sub ) {
		header( 'Location: ' . RV_BASE . '/' ); http_response_code( 302 ); return true;
	}
	try {
		$db = rv_db();
		if ( '/login' === $sub && 'POST' === $method ) { return rv_login( $db ); }
		$s = rv_session( $db );
		if ( '/login' === $sub || '/login/' === $sub ) {   // direct visit / reload of the login URL: show the form (or go in)
			if ( ! $s ) { return rv_login_page(); }
			header( 'Location: ' . RV_BASE . ( 'admin' === $s['role'] ? '/admin/' : '/' ) ); http_response_code( 303 ); return true;
		}
		if ( '/' === $sub || '/admin/' === $sub || '/admin' === $sub ) {
			if ( ! $s ) { return rv_login_page(); }
			if ( str_starts_with( $sub, '/admin' ) && 'admin' !== $s['role'] ) { return rv_text( 403, 'Acesso restrito ao administrador.' ); }
			return rv_shell( str_starts_with( $sub, '/admin' ) ? 'admin' : 'cliente' );
		}
		if ( ! $s ) { return rv_json( array( 'error' => 'login' ), 401 ); }
		if ( preg_match( '#^/assets/(app\.(js|css))$#', $sub, $m ) ) {
			return rv_file( __DIR__ . '/assets/' . $m[1], 'js' === $m[2] ? 'text/javascript; charset=utf-8' : 'text/css; charset=utf-8', 'no-cache' );
		}
		if ( preg_match( '#^/img/(t|o)/([A-Za-z0-9._-]{5,120})$#', $sub, $m ) ) { return rv_image( $db, $m[1], $m[2] ); }
		if ( 'POST' === $method ) {
			$o = (string) ( $_SERVER['HTTP_ORIGIN'] ?? '' );
			if ( ! hash_equals( $s['csrf'], (string) ( $_SERVER['HTTP_X_CSRF'] ?? '' ) )
				|| ( '' !== $o && parse_url( $o, PHP_URL_HOST ) !== parse_url( 'http://' . ( $_SERVER['HTTP_HOST'] ?? '' ), PHP_URL_HOST ) ) ) {
				return rv_json( array( 'error' => 'Sessão expirada. Recarregue a página.' ), 403 );
			}
			if ( '/logout' === $sub ) {
				$db->prepare( 'DELETE FROM sessions WHERE token_hash=?' )->execute( array( $s['token_hash'] ) );
				setcookie( 'gl_rev', '', array( 'expires' => 1, 'path' => RV_BASE . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => rv_https() ) );
				return rv_json( array( 'ok' => true ) );
			}
			if ( '/api/upload' === $sub ) { return rv_upload( $db, $s ); }
			$in = json_decode( (string) file_get_contents( 'php://input' ), true );
			if ( ! is_array( $in ) ) { return rv_json( array( 'error' => 'Pedido inválido.' ), 400 ); }
			if ( '/api/save' === $sub ) { return rv_save( $db, $s, $in ); }
			if ( '/api/action' === $sub ) { return rv_action( $db, $s, $in ); }
			if ( '/api/admin/review' === $sub && 'admin' === $s['role'] ) { return rv_admin_review( $db, $s, $in ); }
			if ( '/api/admin/backup' === $sub && 'admin' === $s['role'] ) { return rv_json( array( 'ok' => true, 'file' => basename( rv_backup( $db, true ) ) ) ); }
			return rv_json( array( 'error' => 'Não encontrado.' ), 404 );
		}
		if ( '/api/state' === $sub ) { return rv_state( $db, $s ); }
		if ( '/api/history' === $sub ) { return rv_history( $db, $s, (string) ( $_GET['product'] ?? '' ) ); }
		if ( '/api/admin/changes' === $sub && 'admin' === $s['role'] ) { return rv_admin_changes( $db ); }
		if ( preg_match( '#^/export/([a-z-]+)\.(json|csv)$#', $sub, $m ) && 'admin' === $s['role'] ) { return rv_export( $db, $m[1], $m[2] ); }
		return rv_text( 404, 'Página não encontrada.' );
	} catch ( Throwable $e ) {
		error_log( '[catalogo-revisao] ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine() );
		return rv_json( array( 'error' => 'Erro interno. Tente novamente.' ), 500 );   // details only in the server log
	}
}

// ---------------------------------------------------------------- storage -------------------------------------
function rv_db(): PDO {
	static $db = null;
	if ( $db ) { return $db; }
	foreach ( array( '', '/uploads', '/backups', '/thumbs' ) as $d ) {
		if ( ! is_dir( RV_DATA . $d ) ) { mkdir( RV_DATA . $d, 0700, true ); }
	}
	$db = new PDO( 'sqlite:' . RV_DATA . '/review.db', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC ) );
	$db->exec( 'PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;' );
	$db->exec( 'CREATE TABLE IF NOT EXISTS photos(id TEXT PRIMARY KEY, source TEXT, sha256 TEXT, width INT, height INT, published TEXT, post TEXT, path TEXT, thumb TEXT, dhash TEXT, ai TEXT, uploaded_by TEXT, uploaded_at TEXT);
		CREATE INDEX IF NOT EXISTS photos_sha ON photos(sha256);
		CREATE TABLE IF NOT EXISTS products(id TEXT PRIMARY KEY, origin TEXT, ai TEXT, data TEXT, version INT NOT NULL DEFAULT 1, sort INT, created TEXT, updated_at TEXT, updated_by TEXT);
		CREATE TABLE IF NOT EXISTS batches(id INTEGER PRIMARY KEY AUTOINCREMENT, ts TEXT, user TEXT, role TEXT, action TEXT, summary TEXT, before TEXT, after_versions TEXT, undone_by INT, undo_of INT, review TEXT, review_by TEXT, review_ts TEXT);
		CREATE TABLE IF NOT EXISTS changes(id INTEGER PRIMARY KEY AUTOINCREMENT, batch INT, product_id TEXT, field TEXT, old TEXT, new TEXT, role TEXT, user TEXT, ts TEXT);
		CREATE INDEX IF NOT EXISTS changes_p ON changes(product_id);
		CREATE TABLE IF NOT EXISTS sessions(token_hash TEXT PRIMARY KEY, user TEXT, role TEXT, csrf TEXT, created INT, last_seen INT);
		CREATE TABLE IF NOT EXISTS login_fail(ip TEXT, ts INT);
		CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT);' );
	rv_import_seed( $db );
	rv_backup( $db, false );
	return $db;
}

/** Imports seed.json: new photos/products are added; existing rows (and every edit) are never overwritten. */
function rv_import_seed( PDO $db ): void {
	$f = RV_DATA . '/seed.json';
	if ( ! is_file( $f ) ) { return; }
	$stamp = filemtime( $f ) . '-' . filesize( $f );
	$q     = $db->query( "SELECT v FROM meta WHERE k='seed'" )->fetchColumn();
	if ( $q === $stamp ) { return; }
	$seed = json_decode( (string) file_get_contents( $f ), true );
	$now  = gmdate( 'c' );
	$db->beginTransaction();
	$ph = $db->prepare( 'INSERT OR IGNORE INTO photos(id,source,sha256,width,height,published,post,path,thumb,dhash,ai) VALUES(?,?,?,?,?,?,?,?,?,?,?)' );
	foreach ( $seed['photos'] as $p ) {
		$ph->execute( array( $p['id'], $p['source'], $p['sha256'], $p['width'], $p['height'], $p['published'], $p['post'], $p['path'], $p['thumb'], $p['dhash'], json_encode( $p['ai'], JSON_UNESCAPED_UNICODE ) ) );
	}
	$owned = array();
	foreach ( $db->query( 'SELECT data FROM products' ) as $r ) {
		foreach ( json_decode( $r['data'], true )['photos'] ?? array() as $x ) { $owned[ $x ] = true; }
	}
	$pr = $db->prepare( 'INSERT OR IGNORE INTO products(id,origin,ai,data,version,sort,created,updated_at,updated_by) VALUES(?,?,?,?,1,?,?,?,?)' );
	foreach ( $seed['products'] as $p ) {
		$photos = array_values( array_filter( $p['photos'], static fn( $x ) => ! isset( $owned[ $x ] ) ) );
		$ai     = $p['ai'] + array( 'photos' => $p['photos'], 'all_files' => $p['all_files'], 'status' => $p['status'], 'merged_into' => $p['merged_into'] ?? '' );
		$data   = rv_blank( $p['data'] + array( 'status' => $p['status'], 'merged_into' => $p['merged_into'] ?? '', 'photos' => $photos ) );
		$pr->execute( array( $p['id'], $p['origin'], json_encode( $ai, JSON_UNESCAPED_UNICODE ), json_encode( $data, JSON_UNESCAPED_UNICODE ), $p['sort'], $now, $now, 'IA' ) );
	}
	$db->prepare( "INSERT OR REPLACE INTO meta(k,v) VALUES('seed',?)" )->execute( array( $stamp ) );
	$db->commit();
}

function rv_blank( array $d ): array {
	foreach ( RV_FIELDS as $k ) { $d[ $k ] = isset( $d[ $k ] ) ? (string) $d[ $k ] : ''; }
	return $d + array( 'status' => 'pendente', 'photos' => array(), 'merged_into' => '', 'merged_from' => array(), 'dup_of' => '',
		'photo_notes' => (object) array(), 'confirmed' => (object) array(), 'touched' => (object) array(), 'reviewed' => false );
}

function rv_backup( PDO $db, bool $force ): string {
	$last = (int) $db->query( "SELECT v FROM meta WHERE k='backup'" )->fetchColumn();
	if ( ! $force && time() - $last < 3600 ) { return ''; }
	$file = RV_DATA . '/backups/review-' . date( 'Ymd-His' ) . '.db';
	$db->exec( 'VACUUM INTO ' . $db->quote( $file ) );
	$db->prepare( "INSERT OR REPLACE INTO meta(k,v) VALUES('backup',?)" )->execute( array( (string) time() ) );
	$all = glob( RV_DATA . '/backups/review-*.db' ) ?: array();
	sort( $all );
	foreach ( array_slice( $all, 0, max( 0, count( $all ) - 72 ) ) as $old ) { unlink( $old ); }   // keep the last 72
	return $file;
}

// ---------------------------------------------------------------- auth ----------------------------------------
function rv_https(): bool {
	return 'https' === strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) || ! empty( $_SERVER['HTTPS'] );
}
function rv_ip(): string { return substr( (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 64 ); }

function rv_session( PDO $db ): ?array {
	$t = (string) ( $_COOKIE['gl_rev'] ?? '' );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $t ) ) { return null; }
	$st = $db->prepare( 'SELECT * FROM sessions WHERE token_hash=?' );
	$st->execute( array( hash( 'sha256', $t ) ) );
	$s = $st->fetch();
	if ( ! $s || time() - (int) $s['last_seen'] > 30 * 86400 ) { return null; }
	$users = is_readable( RV_AUTH ) ? require RV_AUTH : array();
	if ( ! isset( $users[ $s['user'] ] ) || $users[ $s['user'] ]['role'] !== $s['role'] ) { return null; }   // account removed/changed
	if ( time() - (int) $s['last_seen'] > 300 ) {
		$db->prepare( 'UPDATE sessions SET last_seen=? WHERE token_hash=?' )->execute( array( time(), $s['token_hash'] ) );
	}
	return $s;
}

function rv_login( PDO $db ): bool {
	$ip = rv_ip();
	$db->prepare( 'DELETE FROM login_fail WHERE ts<?' )->execute( array( time() - 900 ) );
	$n = $db->prepare( 'SELECT COUNT(*) FROM login_fail WHERE ip=?' );
	$n->execute( array( $ip ) );
	if ( (int) $n->fetchColumn() >= 8 ) { return rv_login_page( 'Muitas tentativas. Aguarde 15 minutos.' ); }
	$users = is_readable( RV_AUTH ) ? require RV_AUTH : array();
	// Tolerate how people actually type: "Flávia", " flavia ", and a password pasted with a space/newline
	// (generated passwords never contain whitespace, so trimming cannot weaken them).
	$typed = trim( (string) ( $_POST['usuario'] ?? '' ) );
	$u     = (string) preg_replace( '/\p{Mn}/u', '', $typed );   // decomposed accents (a + combining acute, iOS/macOS input)
	$u     = strtolower( strtr( $u, array( 'á' => 'a', 'Á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'É' => 'e', 'ê' => 'e', 'í' => 'i', 'Í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c' ) ) );
	// The login sheet lists "usuario  papel  senha"; people type the role ("cliente") as the user name. Accept the role
	// as an alias when exactly one account has it (the password is still required, so nothing is weakened).
	if ( ! isset( $users[ $u ] ) ) {
		$byRole = array_keys( array_filter( $users, static fn( $a ) => $a['role'] === $u ) );
		if ( 1 === count( $byRole ) ) { $u = $byRole[0]; }
	}
	$pw    = trim( (string) ( $_POST['senha'] ?? '' ) );
	$ok    = isset( $users[ $u ] ) && '' !== $pw && password_verify( $pw, $users[ $u ]['hash'] );
	if ( ! $ok ) {
		// Auth log: reason only, never the password; unknown usernames are not echoed.
		$why = ! is_readable( RV_AUTH ) ? 'auth-file-unreadable' : ( ! isset( $users[ $u ] ) ? 'unknown-user' : ( '' === $pw ? 'empty-password' : 'wrong-password' ) );
		// Unknown names are masked (first letter + length) so a password typed into the user field is never logged.
		$hint = isset( $users[ $u ] ) ? ' user=' . $u : ' typed=' . ( '' === $typed ? '(empty)' : mb_substr( $typed, 0, 1 ) . '*len' . mb_strlen( $typed ) );
		error_log( '[catalogo-revisao] login failed: ' . $why . $hint . ' pwlen=' . strlen( $pw ) . ' ip=' . $ip );
		$db->prepare( 'INSERT INTO login_fail(ip,ts) VALUES(?,?)' )->execute( array( $ip, time() ) );
		usleep( 600000 );
		return rv_login_page( 'Usuário ou senha incorretos.' );
	}
	$token = bin2hex( random_bytes( 32 ) );
	$db->prepare( 'INSERT INTO sessions(token_hash,user,role,csrf,created,last_seen) VALUES(?,?,?,?,?,?)' )
		->execute( array( hash( 'sha256', $token ), $u, $users[ $u ]['role'], bin2hex( random_bytes( 24 ) ), time(), time() ) );
	// Lax (not Strict): a link opened from WhatsApp/e-mail must carry the session; POSTs stay protected by the X-CSRF token.
	setcookie( 'gl_rev', $token, array( 'expires' => time() + 30 * 86400, 'path' => RV_BASE . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => rv_https() ) );
	error_log( '[catalogo-revisao] login ok: user=' . $u . ' ip=' . $ip );
	header( 'Location: ' . RV_BASE . ( 'admin' === $users[ $u ]['role'] ? '/admin/' : '/' ) );
	http_response_code( 303 );
	return true;
}

// ---------------------------------------------------------------- output helpers ------------------------------
function rv_json( $data, int $code = 200 ): bool {
	http_response_code( $code );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	$out = json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	if ( strlen( $out ) > 2048 && str_contains( (string) ( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '' ), 'gzip' ) ) {
		header( 'Content-Encoding: gzip' ); header( 'Vary: Accept-Encoding' );
		$out = gzencode( $out, 6 );
	}
	header( 'Content-Length: ' . strlen( $out ) );
	echo $out;
	return true;
}
function rv_text( int $code, string $msg ): bool {
	http_response_code( $code ); header( 'Content-Type: text/plain; charset=utf-8' ); header( 'Cache-Control: no-store' ); echo $msg, "\n"; return true;
}
function rv_file( string $file, string $type, string $cache ): bool {
	if ( ! is_file( $file ) ) { return rv_text( 404, 'Não encontrado.' ); }
	$etag = '"' . dechex( filemtime( $file ) ) . '-' . dechex( filesize( $file ) ) . '"';
	header( 'Content-Type: ' . $type ); header( 'Cache-Control: ' . $cache ); header( 'ETag: ' . $etag );
	if ( ( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) === $etag ) { http_response_code( 304 ); return true; }
	$body = file_get_contents( $file );
	if ( str_starts_with( $type, 'text/' ) && str_contains( (string) ( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '' ), 'gzip' ) ) {
		header( 'Content-Encoding: gzip' ); header( 'Vary: Accept-Encoding' ); $body = gzencode( $body, 6 );
	}
	header( 'Content-Length: ' . strlen( $body ) );
	if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) { echo $body; }
	return true;
}
function rv_image( PDO $db, string $kind, string $id ): bool {
	$st = $db->prepare( 'SELECT path, thumb FROM photos WHERE id=?' );
	$st->execute( array( $id ) );
	$r = $st->fetch();
	if ( ! $r ) { return rv_text( 404, 'Foto não encontrada.' ); }
	$file = realpath( 't' === $kind ? $r['thumb'] : $r['path'] );
	if ( ! $file ) { return rv_text( 404, 'Foto não encontrada.' ); }
	$norm = str_replace( '\\', '/', $file );
	$okay = false;
	foreach ( RV_ALLOWED as $root ) { if ( 0 === stripos( $norm, $root . '/' ) ) { $okay = true; } }
	if ( ! $okay ) { return rv_text( 404, 'Foto não encontrada.' ); }
	$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$type = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' )[ $ext ] ?? null;
	return $type ? rv_file( $file, $type, 'private, max-age=604800' ) : rv_text( 404, 'Foto não encontrada.' );
}

function rv_login_page( string $err = '' ): bool {
	http_response_code( '' === $err ? 200 : 401 );
	header( 'Content-Type: text/html; charset=utf-8' ); header( 'Cache-Control: no-store' );
	$e = '' === $err ? '' : '<p class="err">' . htmlspecialchars( $err ) . '</p>';
	echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">',
		'<title>Grifes de Luxo — Central de Seleção de Produtos</title><style>',
		'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#062D24;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#FAF7EF}',
		'form{width:min(92vw,380px);background:#FAF7EF;color:#062D24;padding:32px 24px;border-radius:14px;box-sizing:border-box}',
		'h1{font-family:Georgia,serif;font-weight:400;font-size:24px;margin:0 0 4px;letter-spacing:.02em}p.s{margin:0 0 22px;color:#8a6d2f;font-size:14px}',
		'label{display:block;font-size:14px;margin:14px 0 6px}input{width:100%;box-sizing:border-box;font-size:17px;padding:13px;border:1px solid #C5A059;border-radius:9px;background:#fff}',
		'button{margin-top:22px;width:100%;font-size:17px;padding:15px;border:0;border-radius:9px;background:#062D24;color:#E5CF9A;font-weight:600}',
		'.err{background:#fbe9e7;color:#8b1d12;padding:10px;border-radius:8px;font-size:14px}</style></head><body>',
		'<form method="post" action="', RV_BASE, '/login" autocomplete="on"><h1>Grifes de Luxo</h1><p class="s">Central de Seleção de Produtos</p>', $e,
		'<label for="u">Usuário</label><input id="u" name="usuario" autocomplete="username" autocapitalize="none" required>',
		'<label for="p">Senha</label><input id="p" name="senha" type="password" autocomplete="current-password" required>',
		'<button type="submit">Entrar</button></form></body></html>';
	return true;
}

function rv_shell( string $mode ): bool {
	header( 'Content-Type: text/html; charset=utf-8' ); header( 'Cache-Control: no-store' );
	$v = (string) @filemtime( __DIR__ . '/assets/app.js' ) . (string) @filemtime( __DIR__ . '/assets/app.css' );
	echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">',
		'<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#062D24">',
		'<title>Grifes de Luxo — Central de Seleção de Produtos</title>',
		'<link rel="stylesheet" href="', RV_BASE, '/assets/app.css?v=', $v, '"></head>',
		'<body data-mode="', $mode, '" data-base="', RV_BASE, '"><div id="app"><p class="boot">Carregando…</p></div>',
		'<script src="', RV_BASE, '/assets/app.js?v=', $v, '"></script></body></html>';
	return true;
}

// ---------------------------------------------------------------- read ----------------------------------------
function rv_state( PDO $db, array $s ): bool {
	$admin    = 'admin' === $s['role'];
	$products = array();
	foreach ( $db->query( 'SELECT * FROM products ORDER BY sort' ) as $r ) {
		$ai = json_decode( $r['ai'], true );
		if ( ! $admin ) { unset( $ai['all_files'] ); }
		$products[] = array( 'id' => $r['id'], 'origin' => $r['origin'], 'v' => (int) $r['version'], 'ai' => $ai, 'd' => json_decode( $r['data'], true ),
			'updated_at' => $r['updated_at'], 'updated_by' => $admin ? $r['updated_by'] : ( 'IA' === $r['updated_by'] ? 'IA' : '' ) );
	}
	$photos = array();
	foreach ( $db->query( 'SELECT id,source,width,height,published,post,ai,uploaded_by,uploaded_at,sha256 FROM photos ORDER BY published, id' ) as $r ) {
		$ai = json_decode( (string) $r['ai'], true ) ?: array();
		$p  = array( 'id' => $r['id'], 'src' => $r['source'], 'w' => (int) $r['width'], 'h' => (int) $r['height'], 'pub' => $r['published'] ?: $r['uploaded_at'],
			'cat' => $ai['category'] ?? '', 'sim' => $ai['similar'] ?? array(), 'dup' => $ai['duplicate_of'] ?? '', 'sug' => $ai['suggest'] ?? array() );
		if ( $admin ) { $p += array( 'ref' => $ai['ref'] ?? '', 'brand_ai' => $ai['brand_ai'] ?? '', 'brand_ai_p' => $ai['brand_ai_p'] ?? null, 'by' => $r['uploaded_by'], 'sha' => $r['sha256'] ); }
		$photos[] = $p;
	}
	$last = $db->prepare( 'SELECT v FROM meta WHERE k=?' );
	$last->execute( array( 'last:' . $s['user'] ) );
	$undo = $db->prepare( 'SELECT id, summary, ts FROM batches WHERE user=? AND undone_by IS NULL AND undo_of IS NULL ORDER BY id DESC LIMIT 1' );
	$undo->execute( array( $s['user'] ) );
	return rv_json( array( 'role' => $s['role'], 'user' => $s['user'], 'csrf' => $s['csrf'], 'products' => $products, 'photos' => $photos,
		'last_product' => (string) $last->fetchColumn(), 'undo' => $undo->fetch() ?: null, 'cats' => RV_CATS, 'prios' => RV_PRIOS,
		'server_time' => gmdate( 'c' ) ) );
}

function rv_history( PDO $db, array $s, string $pid ): bool {
	$st = $db->prepare( 'SELECT c.batch, c.field, c.old, c.new, c.role, c.user, c.ts, b.action, b.summary, b.undone_by, b.undo_of, b.review FROM changes c JOIN batches b ON b.id=c.batch WHERE c.product_id=? ORDER BY c.id DESC LIMIT 300' );
	$st->execute( array( $pid ) );
	$rows = $st->fetchAll();
	if ( 'admin' !== $s['role'] ) {
		foreach ( $rows as &$r ) { $r['user'] = 'admin' === $r['role'] ? 'Administrador' : 'Você'; }
	}
	if ( 'admin' !== $s['role'] ) {   // remember where the client stopped (resume later)
		$db->prepare( 'INSERT OR REPLACE INTO meta(k,v) VALUES(?,?)' )->execute( array( 'last:' . $s['user'], $pid ) );
	}
	return rv_json( array( 'history' => $rows ) );
}

// ---------------------------------------------------------------- write core ----------------------------------
/**
 * Runs $fn over the current data of $ids inside one IMMEDIATE transaction, logs every changed field and stores a
 * before-snapshot (batch) so the whole operation can be undone. $fn(array &$rows) receives id => data (null = new).
 */
function rv_mutate( PDO $db, array $s, array $ids, string $action, string $summary, callable $fn, ?int $undo_of = null ): array {
	$db->exec( 'BEGIN IMMEDIATE' );
	try {
		$rows = array(); $before = array(); $vers = array();
		$st   = $db->prepare( 'SELECT * FROM products WHERE id=?' );
		foreach ( array_unique( $ids ) as $id ) {
			$st->execute( array( $id ) );
			$r = $st->fetch();
			$rows[ $id ]   = $r ? json_decode( $r['data'], true ) : null;
			$before[ $id ] = $r ? array( 'data' => $rows[ $id ], 'version' => (int) $r['version'] ) : null;
		}
		$err = $fn( $rows );
		if ( is_string( $err ) ) { $db->exec( 'ROLLBACK' ); return array( 'error' => $err ); }
		$now = gmdate( 'c' );
		$db->prepare( 'INSERT INTO batches(ts,user,role,action,summary,before,undo_of) VALUES(?,?,?,?,?,?,?)' )
			->execute( array( $now, $s['user'], $s['role'], $action, $summary, json_encode( $before, JSON_UNESCAPED_UNICODE ), $undo_of ) );
		$bid = (int) $db->lastInsertId();
		$ch  = $db->prepare( 'INSERT INTO changes(batch,product_id,field,old,new,role,user,ts) VALUES(?,?,?,?,?,?,?,?)' );
		$out = array();
		foreach ( $rows as $id => $data ) {
			$old = $before[ $id ]['data'] ?? null;
			if ( null === $data ) {                                       // product removed (undo of a creation)
				if ( $old ) { $db->prepare( 'DELETE FROM products WHERE id=?' )->execute( array( $id ) ); $ch->execute( array( $bid, $id, 'produto', 'existia', 'removido', $s['role'], $s['user'], $now ) ); }
				$vers[ $id ] = null; continue;
			}
			$data = json_decode( (string) json_encode( $data, JSON_UNESCAPED_UNICODE ), true );   // objects -> arrays (new rows from rv_blank)
			if ( ! is_array( $data['touched'] ?? null ) ) { $data['touched'] = array(); }
			$diff = false;
			foreach ( array_unique( array_merge( array_keys( $data ), array_keys( $old ?? array() ) ) ) as $k ) {
				if ( in_array( $k, array( 'touched', 'reviewed' ), true ) ) { continue; }
				$a = $old[ $k ] ?? null; $b = $data[ $k ] ?? null;
				if ( ! $old && ( '' === $b || array() === $b || null === $b ) ) { continue; }   // new product: log only filled fields
				if ( json_encode( $a ) !== json_encode( $b ) ) {
					$diff = true;
					$ch->execute( array( $bid, $id, $k, is_scalar( $a ) || null === $a ? (string) $a : json_encode( $a, JSON_UNESCAPED_UNICODE ), is_scalar( $b ) || null === $b ? (string) $b : json_encode( $b, JSON_UNESCAPED_UNICODE ), $s['role'], $s['user'], $now ) );
					if ( null === $undo_of ) { $data['touched'][ $k ] = $s['role']; }
				}
			}
			if ( ! $diff && $old ) { $vers[ $id ] = $before[ $id ]['version']; $out[ $id ] = $before[ $id ]['version']; continue; }
			if ( 'cliente' === $s['role'] ) { $data['reviewed'] = true; }
			$json = json_encode( $data, JSON_UNESCAPED_UNICODE );
			if ( $old ) {
				$db->prepare( 'UPDATE products SET data=?, version=version+1, updated_at=?, updated_by=? WHERE id=?' )->execute( array( $json, $now, $s['user'], $id ) );
				$vers[ $id ] = $before[ $id ]['version'] + 1;
			} else {
				$sort = (int) $db->query( 'SELECT COALESCE(MAX(sort),0)+1 FROM products' )->fetchColumn();
				$db->prepare( 'INSERT INTO products(id,origin,ai,data,version,sort,created,updated_at,updated_by) VALUES(?,?,?,?,1,?,?,?,?)' )
					->execute( array( $id, 'Criado na revisão', json_encode( array( 'brand' => '', 'brand_basis' => '', 'model' => '', 'colour' => '', 'sizes' => array(), 'references' => array(), 'name' => '', 'description' => '', 'priority' => '', 'research_note' => 'Produto criado durante a revisão (fotos separadas de outro produto).', 'photos' => array() ), JSON_UNESCAPED_UNICODE ), $json, $sort, $now, $now, $s['user'] ) );
				$vers[ $id ] = 1;
				$ch->execute( array( $bid, $id, 'produto', '', 'criado', $s['role'], $s['user'], $now ) );
			}
			$out[ $id ] = $vers[ $id ];
		}
		$db->prepare( 'UPDATE batches SET after_versions=? WHERE id=?' )->execute( array( json_encode( $vers ), $bid ) );
		$db->exec( 'COMMIT' );
	} catch ( Throwable $e ) {
		$db->exec( 'ROLLBACK' );
		throw $e;
	}
	rv_backup( $db, false );
	return array( 'ok' => true, 'batch' => $bid, 'products' => rv_fetch( $db, array_keys( $rows ) ) );
}

function rv_fetch( PDO $db, array $ids ): array {
	$out = array();
	$st  = $db->prepare( 'SELECT id, version, data, updated_at FROM products WHERE id=?' );
	foreach ( $ids as $id ) {
		$st->execute( array( $id ) );
		$r = $st->fetch();
		$out[] = $r ? array( 'id' => $id, 'v' => (int) $r['version'], 'd' => json_decode( $r['data'], true ), 'updated_at' => $r['updated_at'] ) : array( 'id' => $id, 'deleted' => true );
	}
	return $out;
}

function rv_clean( string $k, $v ): string {
	$v = trim( str_replace( "\0", '', (string) $v ) );
	$v = mb_substr( $v, 0, in_array( $k, array( 'description', 'notes' ), true ) ? 5000 : 200 );
	if ( 'category' === $k && ! in_array( $v, RV_CATS, true ) ) { return '__invalid'; }
	if ( 'priority' === $k && ! in_array( $v, RV_PRIOS, true ) ) { return '__invalid'; }
	return $v;
}

/** Field save with field-level conflict detection: a field conflicts when someone else changed it since it was read. */
function rv_save( PDO $db, array $s, array $in ): bool {
	$id = (string) ( $in['id'] ?? '' ); $fields = $in['fields'] ?? array(); $force = ! empty( $in['force'] );
	if ( ! is_array( $fields ) || ! $fields ) { return rv_json( array( 'error' => 'Nada para salvar.' ), 400 ); }
	$conflicts = array();
	$r = rv_mutate( $db, $s, array( $id ), 'editar', 'Informações editadas', function ( array &$rows ) use ( $id, $fields, $force, &$conflicts ) {
		if ( ! $rows[ $id ] ) { return 'Produto não encontrado.'; }
		foreach ( $fields as $k => $pair ) {
			if ( in_array( $k, RV_FIELDS, true ) ) {
				$new = rv_clean( $k, $pair['new'] ?? '' );
				if ( '__invalid' === $new ) { return 'Valor inválido em ' . $k . '.'; }
				$cur = (string) ( $rows[ $id ][ $k ] ?? '' );
				if ( ! $force && $cur !== (string) ( $pair['old'] ?? '' ) && $cur !== $new ) { $conflicts[ $k ] = $cur; continue; }
				$rows[ $id ][ $k ] = $new;
			} elseif ( 'confirmed' === $k && is_array( $pair['new'] ?? null ) ) {
				foreach ( $pair['new'] as $ck => $cv ) {
					if ( in_array( $ck, array( 'brand', 'model', 'measures', 'photos', 'category', 'colour' ), true ) ) { $rows[ $id ]['confirmed'][ $ck ] = (bool) $cv; }
				}
			}
		}
		if ( $conflicts ) { return 'conflict'; }
		return null;
	} );
	if ( ( $r['error'] ?? '' ) === 'conflict' ) {
		return rv_json( array( 'error' => 'Este produto foi alterado por outra pessoa enquanto você editava.', 'conflict' => $conflicts, 'products' => rv_fetch( $db, array( $id ) ) ), 409 );
	}
	return rv_json( $r, isset( $r['error'] ) ? 400 : 200 );
}

function rv_photo_exists( PDO $db, string $f ): bool {
	$st = $db->prepare( 'SELECT 1 FROM photos WHERE id=?' ); $st->execute( array( $f ) ); return (bool) $st->fetchColumn();
}
function rv_owner( PDO $db, string $f ): string {
	foreach ( $db->query( 'SELECT id, data FROM products' ) as $r ) {
		$d = json_decode( $r['data'], true );
		if ( 'mesclado' !== ( $d['status'] ?? '' ) && in_array( $f, $d['photos'] ?? array(), true ) ) { return $r['id']; }
	}
	return '';
}

function rv_action( PDO $db, array $s, array $in ): bool {
	$op  = (string) ( $in['op'] ?? '' );
	$id  = (string) ( $in['id'] ?? '' );
	$photos = array_values( array_filter( array_map( 'strval', (array) ( $in['photos'] ?? array() ) ) ) );
	switch ( $op ) {
		case 'status':
			$st = (string) ( $in['status'] ?? '' );
			if ( ! in_array( $st, RV_STATUS, true ) ) { return rv_json( array( 'error' => 'Situação inválida.' ), 400 ); }
			$label = array( 'selecionado' => 'Quero este produto', 'corrigir' => 'Precisa de correção', 'rejeitado' => 'Não quero este produto', 'pendente' => 'Voltar para pendente' )[ $st ];
			$r = rv_mutate( $db, $s, array( $id ), 'situacao', $label, static function ( array &$rows ) use ( $id, $st ) {
				if ( ! $rows[ $id ] || 'mesclado' === $rows[ $id ]['status'] ) { return 'Produto não encontrado.'; }
				$rows[ $id ]['status'] = $st;
			} );
			break;
		case 'reorder':   // new full order of the product's photos (first = main photo)
			$r = rv_mutate( $db, $s, array( $id ), 'fotos', 'Ordem das fotos alterada', static function ( array &$rows ) use ( $id, $photos ) {
				$cur = $rows[ $id ]['photos'] ?? null;
				if ( null === $cur ) { return 'Produto não encontrado.'; }
				$a = $cur; $b = $photos; sort( $a ); sort( $b );
				if ( $a !== $b ) { return 'As fotos deste produto mudaram. Atualize a página.'; }
				$rows[ $id ]['photos'] = $photos;
			} );
			break;
		case 'remove_photos':   // photo stays in the collection (shown under "Fotos sem produto")
			$r = rv_mutate( $db, $s, array( $id ), 'fotos', 'Foto(s) removida(s) do produto', static function ( array &$rows ) use ( $id, $photos ) {
				if ( ! $rows[ $id ] ) { return 'Produto não encontrado.'; }
				foreach ( $photos as $f ) { if ( ! in_array( $f, $rows[ $id ]['photos'], true ) ) { return 'A foto já não está neste produto. Atualize a página.'; } }
				$rows[ $id ]['photos'] = array_values( array_diff( $rows[ $id ]['photos'], $photos ) );
			} );
			break;
		case 'move_photos':   // "Estas fotos pertencem a outro produto": photos -> target (from wherever they are now)
		case 'add_photos':    // add photos of the collection to this product (moved out of their current product)
			$target = 'move_photos' === $op ? (string) ( $in['target'] ?? '' ) : $id;
			if ( ! $photos || '' === $target ) { return rv_json( array( 'error' => 'Escolha as fotos e o produto.' ), 400 ); }
			$owners = array();
			foreach ( $photos as $f ) {
				if ( ! rv_photo_exists( $db, $f ) ) { return rv_json( array( 'error' => 'Foto não encontrada.' ), 400 ); }
				$o = rv_owner( $db, $f ); if ( '' !== $o ) { $owners[ $f ] = $o; }
			}
			$r = rv_mutate( $db, $s, array_merge( array( $target ), array_values( $owners ) ), 'fotos', 'add_photos' === $op ? 'Foto(s) adicionada(s)' : 'Foto(s) movida(s) para ' . $target,
				static function ( array &$rows ) use ( $photos, $owners, $target ) {
					if ( ! $rows[ $target ] || 'mesclado' === $rows[ $target ]['status'] ) { return 'Produto de destino não encontrado.'; }
					foreach ( $owners as $f => $o ) {
						if ( $o === $target ) { continue; }
						$rows[ $o ]['photos'] = array_values( array_diff( $rows[ $o ]['photos'], array( $f ) ) );
					}
					foreach ( $photos as $f ) { if ( ! in_array( $f, $rows[ $target ]['photos'], true ) ) { $rows[ $target ]['photos'][] = $f; } }
				} );
			break;
		case 'split':   // "Separar fotos": selected photos become a new product
			$new = rv_new_id( $db );
			$r   = rv_mutate( $db, $s, array( $id, $new ), 'separar', 'Fotos separadas em ' . $new, static function ( array &$rows ) use ( $id, $new, $photos ) {
				if ( ! $rows[ $id ] ) { return 'Produto não encontrado.'; }
				foreach ( $photos as $f ) { if ( ! in_array( $f, $rows[ $id ]['photos'], true ) ) { return 'A foto já não está neste produto. Atualize a página.'; } }
				if ( ! $photos ) { return 'Selecione as fotos a separar.'; }
				$src = $rows[ $id ];
				$rows[ $id ]['photos'] = array_values( array_diff( $src['photos'], $photos ) );
				$rows[ $new ] = rv_blank( array( 'name' => $src['name'], 'brand' => $src['brand'], 'category' => $src['category'], 'colour' => $src['colour'], 'photos' => $photos, 'split_from' => $id ) );
			} );
			break;
		case 'create':   // new product from photos of the collection (e.g. "Fotos sem produto"), moved out of their owners
			if ( ! $photos ) { return rv_json( array( 'error' => 'Escolha as fotos.' ), 400 ); }
			$owners = array();
			foreach ( $photos as $f ) {
				if ( ! rv_photo_exists( $db, $f ) ) { return rv_json( array( 'error' => 'Foto não encontrada.' ), 400 ); }
				$o = rv_owner( $db, $f ); if ( '' !== $o ) { $owners[ $f ] = $o; }
			}
			$new = rv_new_id( $db );
			$cat = in_array( (string) ( $in['category'] ?? '' ), RV_CATS, true ) ? (string) $in['category'] : 'Bolsas';
			$r   = rv_mutate( $db, $s, array_merge( array( $new ), array_values( $owners ) ), 'separar', 'Novo produto ' . $new, static function ( array &$rows ) use ( $new, $photos, $owners, $cat ) {
				foreach ( $owners as $f => $o ) { $rows[ $o ]['photos'] = array_values( array_diff( $rows[ $o ]['photos'], array( $f ) ) ); }
				$rows[ $new ] = rv_blank( array( 'category' => $cat, 'photos' => $photos, 'split_from' => implode( ',', array_unique( array_values( $owners ) ) ) ) );
			} );
			break;
		case 'merge':   // "Juntar produtos": other product's photos join this one; other keeps its id as "mesclado"
			$other = (string) ( $in['other'] ?? '' );
			if ( $other === $id || '' === $other ) { return rv_json( array( 'error' => 'Escolha outro produto.' ), 400 ); }
			$r = rv_mutate( $db, $s, array( $id, $other ), 'juntar', $other . ' juntado a ' . $id, static function ( array &$rows ) use ( $id, $other ) {
				if ( ! $rows[ $id ] || ! $rows[ $other ] || 'mesclado' === $rows[ $other ]['status'] || 'mesclado' === $rows[ $id ]['status'] ) { return 'Produto não encontrado.'; }
				foreach ( $rows[ $other ]['photos'] as $f ) { if ( ! in_array( $f, $rows[ $id ]['photos'], true ) ) { $rows[ $id ]['photos'][] = $f; } }
				$rows[ $id ]['merged_from'] = array_values( array_unique( array_merge( $rows[ $id ]['merged_from'] ?? array(), array( $other ) ) ) );
				foreach ( RV_FIELDS as $k ) {   // keep information typed on the other product when this one is empty
					if ( '' === (string) ( $rows[ $id ][ $k ] ?? '' ) && '' !== (string) ( $rows[ $other ][ $k ] ?? '' ) ) { $rows[ $id ][ $k ] = $rows[ $other ][ $k ]; }
				}
				$rows[ $other ]['status'] = 'mesclado'; $rows[ $other ]['merged_into'] = $id; $rows[ $other ]['photos_before_merge'] = $rows[ $other ]['photos']; $rows[ $other ]['photos'] = array();
			} );
			break;
		case 'dup':   // flag only (admin decides); '' clears
			$other = (string) ( $in['other'] ?? '' );
			$r = rv_mutate( $db, $s, array( $id ), 'duplicado', '' === $other ? 'Marcação de duplicado removida' : 'Marcado como duplicado de ' . $other, static function ( array &$rows ) use ( $id, $other ) {
				if ( ! $rows[ $id ] ) { return 'Produto não encontrado.'; }
				$rows[ $id ]['dup_of'] = $other;
			} );
			break;
		case 'photo_note':
			$f = (string) ( $in['photo'] ?? '' ); $note = mb_substr( trim( (string) ( $in['note'] ?? '' ) ), 0, 300 );
			$r = rv_mutate( $db, $s, array( $id ), 'fotos', 'Observação de foto', static function ( array &$rows ) use ( $id, $f, $note ) {
				if ( ! $rows[ $id ] || ! in_array( $f, $rows[ $id ]['photos'], true ) ) { return 'Foto não encontrada neste produto.'; }
				$n = (array) $rows[ $id ]['photo_notes']; if ( '' === $note ) { unset( $n[ $f ] ); } else { $n[ $f ] = $note; }
				$rows[ $id ]['photo_notes'] = (object) $n;
			} );
			break;
		case 'undo':   // undo the given batch (client: only her own latest change; admin: any change)
			return rv_undo( $db, $s, (int) ( $in['batch'] ?? 0 ) );
		default:
			return rv_json( array( 'error' => 'Ação desconhecida.' ), 400 );
	}
	return rv_json( $r, isset( $r['error'] ) ? 409 : 200 );
}

function rv_new_id( PDO $db ): string {
	$n = (int) $db->query( "SELECT COUNT(*) FROM products WHERE id LIKE 'GL-NOVO-%'" )->fetchColumn() + 1;
	do { $id = sprintf( 'GL-NOVO-%04d', $n++ ); $st = $db->prepare( 'SELECT 1 FROM products WHERE id=?' ); $st->execute( array( $id ) ); } while ( $st->fetchColumn() );
	return $id;
}

function rv_undo( PDO $db, array $s, int $bid ): bool {
	$st = $db->prepare( 'SELECT * FROM batches WHERE id=?' );
	$st->execute( array( $bid ) );
	$b = $st->fetch();
	if ( ! $b || $b['undone_by'] ) { return rv_json( array( 'error' => 'Esta alteração já foi desfeita.' ), 409 ); }
	if ( 'admin' !== $s['role'] && $b['user'] !== $s['user'] ) { return rv_json( array( 'error' => 'Só é possível desfazer as suas alterações.' ), 403 ); }
	$before = json_decode( $b['before'], true ); $after = json_decode( (string) $b['after_versions'], true ) ?: array();
	$r = rv_mutate( $db, $s, array_keys( $before ), 'desfazer', 'Desfeito: ' . $b['summary'], static function ( array &$rows ) use ( $db, $before, $after ) {
		$v = $db->prepare( 'SELECT version FROM products WHERE id=?' );
		foreach ( $before as $id => $snap ) {
			$v->execute( array( $id ) ); $cur = $v->fetchColumn();
			if ( ( false === $cur ? null : (int) $cur ) !== ( $after[ $id ] ?? null ) ) { return "O produto $id foi alterado depois desta alteração; desfaça primeiro as alterações mais recentes."; }
			$rows[ $id ] = $snap ? $snap['data'] : null;
		}
		foreach ( $rows as $id => $d ) {   // a photo restored to a product must not stay in another one
			foreach ( ( $d['photos'] ?? array() ) as $f ) {
				$o = rv_owner( $db, $f );
				if ( '' !== $o && ! array_key_exists( $o, $rows ) ) { return "A foto $f está agora no produto $o; mova-a de volta antes de desfazer."; }
			}
		}
	}, $bid );
	if ( isset( $r['error'] ) ) { return rv_json( $r, 409 ); }
	$db->prepare( 'UPDATE batches SET undone_by=? WHERE id=?' )->execute( array( $r['batch'], $bid ) );
	return rv_json( $r );
}

// ---------------------------------------------------------------- uploads -------------------------------------
function rv_dhash( GdImage $im ): string {
	$t = imagecreatetruecolor( 9, 8 );
	imagecopyresampled( $t, $im, 0, 0, 0, 0, 9, 8, imagesx( $im ), imagesy( $im ) );
	$bits = '';
	for ( $y = 0; $y < 8; $y++ ) {
		for ( $x = 0; $x < 8; $x++ ) {
			$a = imagecolorat( $t, $x, $y ); $b = imagecolorat( $t, $x + 1, $y );
			$ga = ( ( $a >> 16 ) & 255 ) * 299 + ( ( $a >> 8 ) & 255 ) * 587 + ( $a & 255 ) * 114;
			$gb = ( ( $b >> 16 ) & 255 ) * 299 + ( ( $b >> 8 ) & 255 ) * 587 + ( $b & 255 ) * 114;
			$bits .= $ga > $gb ? '1' : '0';
		}
	}
	return str_pad( base_convert( substr( $bits, 0, 32 ), 2, 16 ), 8, '0', STR_PAD_LEFT ) . str_pad( base_convert( substr( $bits, 32 ), 2, 16 ), 8, '0', STR_PAD_LEFT );
}
function rv_hamming( string $a, string $b ): int {
	if ( 16 !== strlen( $a ) || 16 !== strlen( $b ) ) { return 64; }
	$n = 0;
	for ( $i = 0; $i < 16; $i += 8 ) { $x = hexdec( substr( $a, $i, 8 ) ) ^ hexdec( substr( $b, $i, 8 ) ); while ( $x ) { $n += $x & 1; $x >>= 1; } }
	return $n;
}

function rv_upload( PDO $db, array $s ): bool {
	$target = (string) ( $_POST['product'] ?? '' );
	$files  = $_FILES['fotos'] ?? null;
	if ( ! $files || ! is_array( $files['name'] ) ) { return rv_json( array( 'error' => 'Nenhuma foto recebida.' ), 400 ); }
	$fi = new finfo( FILEINFO_MIME_TYPE );
	$ok = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
	$res = array(); $added = array();
	$all = $db->query( 'SELECT id, dhash, sha256 FROM photos' )->fetchAll();
	foreach ( $files['name'] as $i => $orig ) {
		$name = mb_substr( basename( (string) $orig ), 0, 120 );
		$tmp  = $files['tmp_name'][ $i ];
		if ( UPLOAD_ERR_OK !== $files['error'][ $i ] || ! is_uploaded_file( $tmp ) ) { $res[] = array( 'name' => $name, 'error' => 'Falha no envio (arquivo grande demais?).' ); continue; }
		if ( filesize( $tmp ) > RV_MAX_UP ) { $res[] = array( 'name' => $name, 'error' => 'Arquivo maior que 15 MB.' ); continue; }
		$mime = $fi->file( $tmp );
		$info = @getimagesize( $tmp );
		if ( ! isset( $ok[ $mime ] ) || ! $info || $info[0] < 200 || $info[1] < 200 || $info[0] * $info[1] > 60000000 ) { $res[] = array( 'name' => $name, 'error' => 'Formato não aceito (use JPEG, PNG ou WebP).' ); continue; }
		$sha = strtoupper( hash_file( 'sha256', $tmp ) );
		$dup = array_values( array_filter( $all, static fn( $p ) => $p['sha256'] === $sha ) );
		if ( $dup ) { $res[] = array( 'name' => $name, 'duplicate' => $dup[0]['id'], 'product' => rv_owner( $db, $dup[0]['id'] ), 'error' => 'Esta foto já existe na coleção.' ); continue; }
		$im = @imagecreatefromstring( (string) file_get_contents( $tmp ) );
		if ( ! $im ) { $res[] = array( 'name' => $name, 'error' => 'Imagem ilegível.' ); continue; }
		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$o = (int) ( @exif_read_data( $tmp )['Orientation'] ?? 1 );
			$im = array( 3 => imagerotate( $im, 180, 0 ), 6 => imagerotate( $im, -90, 0 ), 8 => imagerotate( $im, 90, 0 ) )[ $o ] ?? $im;
		}
		$day = gmdate( 'Ymd' );
		$id  = 'UP-' . $day . '-' . substr( $sha, 0, 12 ) . '.' . $ok[ $mime ];
		$dir = RV_DATA . '/uploads/' . $day;
		if ( ! is_dir( $dir ) ) { mkdir( $dir, 0700, true ); }
		$dest = $dir . '/' . $id;
		if ( file_exists( $dest ) || ! move_uploaded_file( $tmp, $dest ) ) { $res[] = array( 'name' => $name, 'error' => 'Não foi possível guardar a foto.' ); continue; }
		$w = imagesx( $im ); $h = imagesy( $im ); $sc = min( 1, 360 / $w, 480 / $h );
		$t = imagecreatetruecolor( max( 1, (int) round( $w * $sc ) ), max( 1, (int) round( $h * $sc ) ) );
		imagecopyresampled( $t, $im, 0, 0, 0, 0, imagesx( $t ), imagesy( $t ), $w, $h );
		$thumb = RV_DATA . '/thumbs/' . pathinfo( $id, PATHINFO_FILENAME ) . '.jpg';
		imagejpeg( $t, $thumb, 74 );
		$dh  = rv_dhash( $im );
		$sug = array();
		foreach ( $all as $p ) {
			$d = rv_hamming( $dh, (string) $p['dhash'] );
			if ( $d <= 12 ) { $o = rv_owner( $db, $p['id'] ); if ( '' !== $o ) { $sug[ $o ] = min( $sug[ $o ] ?? 99, $d ); } }
		}
		asort( $sug );
		$ai = array( 'category' => '', 'original_name' => $name, 'suggest' => array_keys( array_slice( $sug, 0, 5, true ) ), 'similar' => array() );
		$db->prepare( 'INSERT INTO photos(id,source,sha256,width,height,published,post,path,thumb,dhash,ai,uploaded_by,uploaded_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)' )
			->execute( array( $id, 'upload', $sha, $w, $h, '', '', $dest, $thumb, $dh, json_encode( $ai, JSON_UNESCAPED_UNICODE ), $s['user'], gmdate( 'c' ) ) );
		$all[]   = array( 'id' => $id, 'dhash' => $dh, 'sha256' => $sha );
		$added[] = $id;
		$res[]   = array( 'name' => $name, 'id' => $id, 'suggest' => $ai['suggest'] );
	}
	$out = array( 'ok' => true, 'files' => $res );
	if ( $added && '' !== $target ) {
		$r = rv_mutate( $db, $s, array( $target ), 'enviar', count( $added ) . ' foto(s) enviada(s)', static function ( array &$rows ) use ( $target, $added ) {
			if ( ! $rows[ $target ] || 'mesclado' === $rows[ $target ]['status'] ) { return 'Produto não encontrado (as fotos ficaram em "Fotos sem produto").'; }
			$rows[ $target ]['photos'] = array_merge( $rows[ $target ]['photos'], $added );
		} );
		$out += $r;
	}
	return rv_json( $out );
}

// ---------------------------------------------------------------- admin ---------------------------------------
function rv_admin_changes( PDO $db ): bool {
	$b = $db->query( 'SELECT id, ts, user, role, action, summary, undone_by, undo_of, review, review_by, review_ts FROM batches ORDER BY id DESC LIMIT 2000' )->fetchAll();
	$c = array();
	foreach ( $db->query( 'SELECT batch, product_id, field, old, new FROM changes WHERE batch > (SELECT COALESCE(MAX(id),0)-2000 FROM batches) ORDER BY id' ) as $r ) { $c[ $r['batch'] ][] = $r; }
	foreach ( $b as &$x ) { $x['changes'] = $c[ $x['id'] ] ?? array(); }
	$backups = array_map( 'basename', glob( RV_DATA . '/backups/review-*.db' ) ?: array() );
	return rv_json( array( 'batches' => $b, 'backups' => array_slice( array_reverse( $backups ), 0, 5 ), 'backup_count' => count( $backups ) ) );
}
function rv_admin_review( PDO $db, array $s, array $in ): bool {
	$st = in_array( $in['review'] ?? '', array( 'aceito', '' ), true ) ? (string) $in['review'] : null;
	if ( null === $st ) { return rv_json( array( 'error' => 'Valor inválido.' ), 400 ); }
	$ids = array_map( 'intval', (array) ( $in['batches'] ?? array() ) );
	$u   = $db->prepare( 'UPDATE batches SET review=?, review_by=?, review_ts=? WHERE id=?' );
	foreach ( $ids as $id ) { $u->execute( array( $st ?: null, $s['user'], gmdate( 'c' ), $id ) ); }
	return rv_json( array( 'ok' => true ) );
}

function rv_export( PDO $db, string $kind, string $fmt ): bool {
	$rows = array();
	$p2   = array();
	foreach ( $db->query( 'SELECT * FROM photos' ) as $p ) { $p2[ $p['id'] ] = $p; }
	$touch = array();
	$in_fields = implode( ',', array_map( array( $db, 'quote' ), RV_FIELDS ) );
	foreach ( $db->query( "SELECT DISTINCT product_id FROM changes WHERE role='cliente' AND field IN ($in_fields)" ) as $r ) { $touch[ $r['product_id'] ] = true; }
	foreach ( $db->query( 'SELECT * FROM products ORDER BY sort' ) as $r ) {
		$d = json_decode( $r['data'], true ); $ai = json_decode( $r['ai'], true );
		$active = 'mesclado' !== $d['status'];
		$m = '' !== $d['width'] && '' !== $d['height'] && '' !== $d['depth'];
		$keep = array(
			'preliminar'          => true,
			'selecionados'        => $active && 'selecionado' === $d['status'],
			'corrigidos'          => $active && isset( $touch[ $r['id'] ] ),
			'rejeitados'          => $active && ( 'rejeitado' === $d['status'] || 'Não quero cadastrar' === $d['priority'] ),
			'faltam-fotos'        => $active && 'rejeitado' !== $d['status'] && count( $d['photos'] ) < 4,
			'faltam-medidas'      => $active && 'rejeitado' !== $d['status'] && ! $m,
			'falta-fornecedor'    => $active && 'rejeitado' !== $d['status'] && '' === $d['supplier'],
			'com-preco'           => $active && '' !== $d['price'],
			'agrupamento'         => ! empty( $d['merged_from'] ) || 'mesclado' === $d['status'] || ! empty( $d['split_from'] ) || $d['photos'] !== ( $ai['photos'] ?? array() ),
			'woocommerce-rascunho' => $active && 'selecionado' === $d['status'],
		)[ $kind ] ?? null;
		if ( null === $keep ) { return rv_text( 404, 'Exportação desconhecida.' ); }
		if ( ! $keep ) { continue; }
		$rows[] = array( 'id' => $r['id'], 'origin' => $r['origin'], 'version' => (int) $r['version'], 'updated_at' => $r['updated_at'], 'updated_by' => $r['updated_by'],
			'client_edited' => isset( $touch[ $r['id'] ] ), 'data' => $d, 'ai_original' => $ai,
			'photo_files' => array_map( static fn( $f ) => array( 'id' => $f, 'source' => $p2[ $f ]['source'] ?? '', 'sha256' => $p2[ $f ]['sha256'] ?? '' ), $d['photos'] ) );
	}
	$name = 'catalogo-revisao-' . $kind . '-' . date( 'Ymd-Hi' ) . '.' . $fmt;
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	header( 'Cache-Control: no-store' );
	if ( 'json' === $fmt ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo json_encode( array( 'exported' => gmdate( 'c' ), 'kind' => $kind, 'note' => 'Seleção da cliente indica interesse, não autorização de venda: autenticidade, direitos de imagem, disponibilidade, preço e publicação ainda precisam ser verificados.', 'products' => $rows ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		return true;
	}
	header( 'Content-Type: text/csv; charset=utf-8' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	if ( 'woocommerce-rascunho' === $kind ) {   // WooCommerce product CSV importer columns; drafts only, never published
		fputcsv( $out, array( 'SKU', 'Name', 'Published', 'Visibility in catalog', 'Short description', 'Description', 'Regular price', 'Categories', 'Brands', 'Attribute 1 name', 'Attribute 1 value(s)', 'Attribute 2 name', 'Attribute 2 value(s)', 'Attribute 3 name', 'Attribute 3 value(s)', 'Width (cm)', 'Height (cm)', 'Length (cm)', 'In stock?', 'Meta: _gl_review_id', 'Meta: _gl_photo_files', 'Meta: _gl_supplier', 'Meta: _gl_notes' ) );
		foreach ( $rows as $x ) {
			$d = $x['data'];
			fputcsv( $out, array( $x['id'], $d['name'], '-1', 'hidden', '', $d['description'], '', 'Mochilas' === $d['category'] ? 'Bolsas > Mochilas' : $d['category'], $d['brand'], 'Modelo', $d['model'], 'Cor', $d['colour'], 'Material', $d['material'], $d['width'], $d['height'], $d['depth'], '0', $x['id'], implode( '|', $d['photos'] ), $d['supplier'], 'Rascunho: preço, autenticidade, direitos de imagem e disponibilidade a verificar. Preço informado pela cliente: ' . $d['price'] ) );
		}
		return true;
	}
	$cols = array_merge( array( 'id', 'status', 'origin' ), RV_FIELDS, array( 'photo_count', 'photos', 'merged_into', 'merged_from', 'dup_of', 'client_edited', 'updated_at', 'updated_by', 'ai_brand', 'ai_brand_basis', 'ai_model', 'ai_colour', 'ai_photos' ) );
	fputcsv( $out, $cols );
	foreach ( $rows as $x ) {
		$d = $x['data']; $a = $x['ai_original'];
		$line = array( $x['id'], $d['status'], $x['origin'] );
		foreach ( RV_FIELDS as $k ) { $line[] = $d[ $k ]; }
		array_push( $line, count( $d['photos'] ), implode( '|', $d['photos'] ), $d['merged_into'], implode( '|', $d['merged_from'] ?? array() ), $d['dup_of'], $x['client_edited'] ? 'sim' : 'não', $x['updated_at'], $x['updated_by'],
			$a['brand'] ?? '', $a['brand_basis'] ?? '', $a['model'] ?? '', $a['colour'] ?? '', implode( '|', $a['photos'] ?? array() ) );
		fputcsv( $out, array_map( static fn( $v ) => preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v, $line ) );   // no spreadsheet formulas
	}
	return true;
}
