<?php
/**
 * LOCAL ONLY - "production view": shows the local store the way production will look with the same code, i.e.
 * without the 16 local "sob consulta" handbags (meta _grifes_sale_gate) and without the "Em breve" previews.
 * Nothing in the database changes; products are only left out of queries and term counts for this browser.
 *   ?local-prod=1  on (session cookie)      ?local-prod=0  off
 * Used by devtools/site-audit.ps1 -ProdView and devtools/perf-measure.ps1 -ProdView.
 */
if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$grifes_pv = isset( $_GET['local-prod'] ) ? '1' === $_GET['local-prod'] : ( isset( $_COOKIE['gl_prodview'] ) && '1' === $_COOKIE['gl_prodview'] );
if ( isset( $_GET['local-prod'] ) && ! headers_sent() ) {
	setcookie( 'gl_prodview', $grifes_pv ? '1' : '0', 0, '/' );
}
// phpcs:enable
add_filter( 'grifes_luxe_home_ignored_params', static fn( $p ) => array_merge( $p, array( 'local-prod' ) ) );
if ( ! $grifes_pv ) {
	return;
}

/** IDs of the local-only consult products (cached per request; direct SQL so no query hooks recurse). */
function grifes_local_pv_hidden(): array {
	static $ids = null;
	if ( null === $ids ) {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_grifes_sale_gate'" ) );
	}
	return $ids;
}

add_filter( 'grifes_core_show_upcoming', '__return_false', 99 );

add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		$hidden = grifes_local_pv_hidden();
		$pt     = (array) $q->get( 'post_type' );
		if ( ! $hidden || ( $pt && ! array_intersect( $pt, array( 'product', 'any' ) ) && ! $q->is_tax( array( 'product_cat', 'product_brand' ) ) && ! $q->is_search() ) ) {
			return;
		}
		$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), $hidden ) );
	},
	999 // after WooCommerce's own product query (front-page shop archive)
);
add_action(
	'template_redirect',
	static function () {
		if ( is_singular( 'product' ) && in_array( (int) get_queried_object_id(), grifes_local_pv_hidden(), true ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	}
);

/** Term counts without the hidden products; empty terms dropped where the caller asked for hide_empty. */
add_filter(
	'get_terms',
	static function ( $terms, $taxonomies, $args ) {
		if ( ! is_array( $terms ) || ! array_intersect( (array) $taxonomies, array( 'product_cat', 'product_brand' ) ) || ! grifes_local_pv_hidden() ) {
			return $terms;
		}
		$out = array();
		foreach ( $terms as $t ) {
			if ( $t instanceof WP_Term && in_array( $t->taxonomy, array( 'product_cat', 'product_brand' ), true ) ) {
				$in       = get_objects_in_term( $t->term_id, $t->taxonomy );
				$t->count = max( 0, $t->count - count( array_intersect( array_map( 'intval', (array) $in ), grifes_local_pv_hidden() ) ) );
				if ( ! empty( $args['hide_empty'] ) && 0 === $t->count ) {
					continue;
				}
			}
			$out[] = $t;
		}
		return $out;
	},
	10,
	3
);
