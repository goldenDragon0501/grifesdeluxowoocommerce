<?php
/**
 * LOCAL import of the approved priority-40 handbags into WooCommerce ("sob consulta" catalog items).
 *
 *   .\devtools\wp.ps1 eval-file devtools\catalog\import-bags.php <export.json> [publish|draft|private]
 *
 * - Source: the workstation export (priority40-manual.json). Only non-rejected products with photos.
 * - Photos: COPIES of the original supplier files are added to the Media Library (originals untouched; SHA-256
 *   checked); featured photo + gallery in the reviewer's order. Re-runs reuse attachments by SHA-256.
 * - Product: simple, no price ("Preço sob consulta"), never purchasable until "Venda liberada" is ticked
 *   (meta _grifes_sale_gate), brand marked provisional unless the brand name was read on the photo.
 * - Taxonomies: existing category Bolsas + its existing brand sub-category; native product_brand term
 *   (created only when missing). Existing products, prices, stock and terms are never modified.
 * - Idempotent: products are matched by SKU (= workstation code, e.g. GL-GUC-001) and then left as they are,
 *   so edits made in wp-admin are never overwritten.
 * Writes C:\devstack\catalog\reports\woo-import.json.
 */

defined( 'ABSPATH' ) || exit;
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$json   = $args[0] ?? '';
$status = $args[1] ?? 'draft';
if ( ! is_readable( $json ) || ! in_array( $status, array( 'publish', 'draft', 'private' ), true ) ) {
	WP_CLI::error( 'usage: import-bags.php <export.json> [publish|draft|private]' );
}
$raw    = 'C:/devstack/catalog/raw/images/';
$data   = json_decode( file_get_contents( $json ), true );
$cats   = array( 'Gucci' => 'gucci', 'Louis Vuitton' => 'louis-vuitton', 'Prada' => 'prada', 'Hermès' => 'hermes' );
$parent = get_term_by( 'slug', 'bolsas', 'product_cat' );
if ( ! $parent ) {
	WP_CLI::error( 'Category "bolsas" not found' );
}

function grifes_import_brand_term( string $brand ): int {
	$t = get_term_by( 'name', $brand, 'product_brand' );
	if ( $t ) {
		return (int) $t->term_id;
	}
	$r = wp_insert_term( $brand, 'product_brand', array( 'slug' => sanitize_title( $brand ) ) );
	return is_wp_error( $r ) ? 0 : (int) $r['term_id'];
}

function grifes_import_photo( string $src, string $sha, string $title ): int {
	$found = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_grifes_source_sha256', 'meta_value' => $sha, 'fields' => 'ids', 'numberposts' => 1 ) );
	if ( $found ) {
		return (int) $found[0];
	}
	if ( strtoupper( hash_file( 'sha256', $src ) ) !== strtoupper( $sha ) ) {
		WP_CLI::warning( "SHA-256 mismatch, skipped: $src" );
		return 0;
	}
	$tmp = wp_tempnam( basename( $src ) );
	copy( $src, $tmp ); // the original stays where it is, unchanged
	$name = sanitize_title( $title ) . '.jpg';
	$id   = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0, $title );
	if ( is_wp_error( $id ) ) {
		@unlink( $tmp ); // phpcs:ignore
		WP_CLI::warning( "upload failed: $src - " . $id->get_error_message() );
		return 0;
	}
	update_post_meta( $id, '_grifes_source_sha256', strtoupper( $sha ) );
	update_post_meta( $id, '_grifes_source_file', basename( $src ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $title );
	return (int) $id;
}

$out = array();
foreach ( $data['products'] as $p ) {
	if ( 'rejeitado' === ( $p['status'] ?? '' ) || ! empty( $p['deleted'] ) ) {
		continue;
	}
	$photos = array_values( array_filter( $p['photos'] ?? array() ) );
	if ( ! $photos ) {
		continue;
	}
	$sku = $p['id'];
	$pid = wc_get_product_id_by_sku( $sku );
	if ( $pid ) {
		$out[ $sku ] = array( 'product_id' => $pid, 'action' => 'exists (left unchanged)', 'url' => get_permalink( $pid ) );
		WP_CLI::log( "$sku exists as #$pid - left unchanged" );
		continue;
	}
	$brand     = $p['brand'];
	$colour    = trim( (string) ( $p['colour'] ?? '' ) );
	$confirmed = str_starts_with( (string) ( $p['brand_evidence'] ?? '' ), '✓' );   // brand name READ on the photo
	$default   = trim( "Bolsa $brand $colour" );
	$name      = trim( (string) ( $p['name'] ?? '' ) );
	$title     = ( '' === $name || $name === $default ) ? trim( "Bolsa $brand " . mb_strtoupper( mb_substr( $colour, 0, 1 ) ) . mb_substr( $colour, 1 ) ) : $name;

	$desc = trim( (string) ( $p['description'] ?? '' ) );
	if ( '' === $desc ) {
		$desc = '<p>Bolsa ' . esc_html( $brand ) . ( $colour ? ' em tom ' . esc_html( $colour ) : '' ) . ', da seleção Grifes de Luxo, apresentada com fotos reais da peça.</p>' .
			'<p>Modelo, medidas, material, estado de conservação, disponibilidade e preço são confirmados pelo nosso atendimento.</p>' .
			( $confirmed ? '' : '<p>A identificação da marca está em verificação.</p>' );
	}

	// photos: featured first, then the others in the reviewer's order
	$ids = array();
	foreach ( $photos as $k => $ph ) {
		$aid = grifes_import_photo( $raw . $ph['file'], $ph['sha256'], $title . ' — foto ' . ( $k + 1 ) );
		if ( $aid ) {
			$ids[ $ph['file'] ] = $aid;
		}
	}
	if ( ! $ids ) {
		WP_CLI::warning( "$sku: no photo imported - product skipped" );
		continue;
	}
	$feat_file = ( ! empty( $p['featured_photo'] ) && isset( $ids[ $p['featured_photo'] ] ) ) ? $p['featured_photo'] : array_key_first( $ids );
	$gallery   = array_values( array_diff_key( $ids, array( $feat_file => 1 ) ) );

	$prod = new WC_Product_Simple();
	$prod->set_name( $title );
	$prod->set_status( $status );
	$prod->set_sku( $sku );
	$prod->set_description( $desc );
	$prod->set_short_description( '<p>Peça sob consulta: fale com o atendimento para preço e disponibilidade.</p>' );
	$prod->set_regular_price( '' );
	$prod->set_catalog_visibility( 'visible' );
	$prod->set_manage_stock( false );
	$prod->set_stock_status( 'instock' );
	$prod->set_image_id( $ids[ $feat_file ] );
	$prod->set_gallery_image_ids( $gallery );
	$sub = isset( $cats[ $brand ] ) ? get_term_by( 'slug', $cats[ $brand ], 'product_cat' ) : null;
	$prod->set_category_ids( array_values( array_filter( array( (int) $parent->term_id, $sub ? (int) $sub->term_id : 0 ) ) ) );
	$prod->update_meta_data( '_grifes_sale_gate', 'yes' );
	$prod->update_meta_data( '_grifes_sale_ok', 'no' );
	$prod->update_meta_data( '_grifes_brand_confirmed', $confirmed ? 'yes' : 'no' );
	$prod->update_meta_data( '_grifes_model', (string) ( $p['model'] ?? '' ) );
	$prod->update_meta_data( '_grifes_source', 'priority-40 ' . $sku . ' · ' . basename( $json ) );
	$id = $prod->save();
	$bt = grifes_import_brand_term( $brand );
	if ( $bt ) {
		wp_set_object_terms( $id, array( $bt ), 'product_brand' );
	}
	foreach ( $ids as $aid ) {
		wp_update_post( array( 'ID' => $aid, 'post_parent' => $id ) );
	}
	$out[ $sku ] = array( 'product_id' => $id, 'action' => 'created', 'title' => $title, 'brand' => $brand, 'brand_confirmed' => $confirmed, 'photos' => count( $ids ), 'url' => get_permalink( $id ) );
	WP_CLI::log( "$sku -> #$id $title (" . count( $ids ) . ' photos, brand ' . ( $confirmed ? 'confirmed' : 'provisional' ) . ')' );
}
foreach ( array_keys( $cats ) as $b ) {
	grifes_import_brand_term( $b ); // empty brands are prepared internally (hidden while empty)
}
wp_cache_flush();
file_put_contents( 'C:/devstack/catalog/reports/woo-import.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
WP_CLI::success( count( array_filter( $out, static fn( $r ) => 'created' === $r['action'] ) ) . ' created, ' . count( $out ) . ' total' );
