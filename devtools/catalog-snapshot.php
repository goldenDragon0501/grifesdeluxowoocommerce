<?php
/**
 * Read-only catalog snapshot. Run via:  .\devtools\wp.ps1 eval-file devtools/catalog-snapshot.php <output.json>
 * Captures every product + variation (any status except auto-draft): core fields, ALL post meta,
 * taxonomies, image/gallery attachments incl. MD5 of the original files. Writes nothing to the DB.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$out = $args[0] ?? '';
if ( ! $out ) {
	WP_CLI::error( 'Usage: eval-file catalog-snapshot.php <output.json>' );
}

// Meta that legitimately changes without anyone editing the catalog.
$volatile = array( '_edit_lock', '_edit_last', '_wc_review_count', '_wc_rating_count', '_wc_average_rating', 'total_sales', '_transient_wc_product_children', '_product_version' );

$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status NOT IN ('auto-draft') ORDER BY ID" );

$attachment_info = static function ( $att_id ) {
	$att_id = (int) $att_id;
	if ( ! $att_id ) {
		return null;
	}
	$file = get_attached_file( $att_id, true );
	return array(
		'id'    => $att_id,
		'file'  => get_post_meta( $att_id, '_wp_attached_file', true ),
		'md5'   => ( $file && file_exists( $file ) ) ? md5_file( $file ) : 'MISSING',
		'alt'   => get_post_meta( $att_id, '_wp_attachment_image_alt', true ),
		'title' => get_the_title( $att_id ),
	);
};

$items = array();
foreach ( $ids as $id ) {
	$p = get_post( $id );
	$meta = array();
	foreach ( get_post_meta( $id ) as $k => $vals ) {
		if ( in_array( $k, $volatile, true ) ) {
			continue;
		}
		$meta[ $k ] = array_map( 'maybe_unserialize', $vals );
	}
	ksort( $meta );

	$tax = array();
	foreach ( get_object_taxonomies( $p->post_type ) as $t ) {
		$terms = wp_get_object_terms( $id, $t, array( 'fields' => 'all' ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			continue;
		}
		$tax[ $t ] = array_values( array_map( static fn( $x ) => $x->term_id . ':' . $x->slug . ':' . $x->name, $terms ) );
		sort( $tax[ $t ] );
	}
	ksort( $tax );

	$gallery = array_filter( explode( ',', (string) get_post_meta( $id, '_product_image_gallery', true ) ) );

	$items[ $id ] = array(
		'ID'           => (int) $id,
		'type'         => $p->post_type,
		'parent'       => (int) $p->post_parent,
		'status'       => $p->post_status,
		'title'        => $p->post_title,
		'slug'         => $p->post_name,
		'permalink'    => get_permalink( $id ),
		'content'      => $p->post_content,
		'excerpt'      => $p->post_excerpt,
		'menu_order'   => (int) $p->menu_order,
		'date'         => $p->post_date_gmt,
		'modified'     => $p->post_modified_gmt,
		'meta'         => $meta,
		'taxonomies'   => $tax,
		'image'        => $attachment_info( get_post_meta( $id, '_thumbnail_id', true ) ),
		'gallery'      => array_values( array_map( $attachment_info, $gallery ) ),
	);
	$items[ $id ]['hash'] = md5( wp_json_encode( array_diff_key( $items[ $id ], array( 'modified' => 1 ) ) ) );
}

// Taxonomy definitions (categories, brands, attributes) as they stand.
$terms = array();
foreach ( array( 'product_cat', 'product_brand', 'product_tag' ) as $t ) {
	if ( ! taxonomy_exists( $t ) ) {
		continue;
	}
	foreach ( get_terms( array( 'taxonomy' => $t, 'hide_empty' => false ) ) as $term ) {
		$terms[ $t ][] = array( 'id' => $term->term_id, 'slug' => $term->slug, 'name' => $term->name, 'parent' => $term->parent, 'description' => $term->description, 'thumbnail_id' => (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) );
	}
}
$attrs = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}woocommerce_attribute_taxonomies ORDER BY attribute_id", ARRAY_A );
foreach ( $attrs as $a ) {
	$tx = 'pa_' . $a['attribute_name'];
	foreach ( get_terms( array( 'taxonomy' => $tx, 'hide_empty' => false ) ) as $term ) {
		$terms[ $tx ][] = array( 'id' => $term->term_id, 'slug' => $term->slug, 'name' => $term->name );
	}
}

$snapshot = array(
	'generated_utc' => gmdate( 'c' ),
	'site'          => home_url(),
	'counts'        => array_count_values( array_map( static fn( $i ) => $i['type'] . '/' . $i['status'], $items ) ),
	'attributes'    => $attrs,
	'terms'         => $terms,
	'items'         => $items,
);
file_put_contents( $out, wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
WP_CLI::success( sprintf( 'Snapshot of %d products/variations written to %s', count( $items ), $out ) );
