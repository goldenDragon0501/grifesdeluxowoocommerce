<?php
/**
 * Read-only catalog helpers. Everything is derived from existing WooCommerce data;
 * nothing here writes products, terms or settings.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Client-confirmed departments and the existing categories that belong to each.
 * Matching is by slug so it works on production without IDs. A department is only
 * shown when at least one of its categories has published products (empty departments
 * such as Bolsas/Óculos stay hidden until products are uploaded).
 *
 * @return array<string,array{label:string,slugs:string[]}>
 */
function grifes_core_department_map(): array {
	return apply_filters(
		'grifes_core_department_map',
		array(
			'jaquetas' => array(
				'label' => __( 'Jaquetas', 'grifes-core' ),
				'slugs' => array( 'jaquetas', 'jaquetas-femininas', 'jaquetas-masculinas', 'jaquetas-e-conjuntos-esqui', 'feminino-jaquetas', 'masculino-jaquetas' ),
			),
			'bolsas'   => array(
				'label' => __( 'Bolsas', 'grifes-core' ),
				'slugs' => array( 'bolsas' ),
			),
			'oculos'   => array(
				'label' => __( 'Óculos', 'grifes-core' ),
				'slugs' => array( 'oculos' ),
			),
		)
	);
}

/**
 * URL of the full product archive. The shop page is also the site's front page, so
 * wc_get_page_permalink('shop') returns the home URL; use the page's own path instead.
 */
function grifes_core_shop_url( array $args = array() ): string {
	$shop_id = wc_get_page_id( 'shop' );
	$url     = $shop_id > 0 ? home_url( user_trailingslashit( get_page_uri( $shop_id ) ) ) : home_url( '/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * Number of published, catalog-visible products in a category (including its children).
 */
function grifes_core_category_product_count( WP_Term $term ): int {
	$cache_key = 'grifes_cat_count_' . $term->term_id;
	$count     = wp_cache_get( $cache_key, 'grifes' );
	if ( false === $count ) {
		$count = count(
			wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'catalog',
					'limit'      => -1,
					'return'     => 'ids',
					'category'   => array( $term->slug ),
				)
			)
		);
		wp_cache_set( $cache_key, $count, 'grifes', HOUR_IN_SECONDS );
	}
	return (int) $count;
}

/**
 * Departments with their non-empty categories.
 *
 * @return array<int,array{key:string,label:string,url:string,count:int,categories:WP_Term[]}>
 */
function grifes_core_departments(): array {
	$out = array();
	foreach ( grifes_core_department_map() as $key => $dept ) {
		$cats  = array();
		$total = array();
		foreach ( $dept['slugs'] as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$n = grifes_core_category_product_count( $term );
			if ( $n > 0 ) {
				$cats[] = $term;
				foreach ( wc_get_products( array( 'status' => 'publish', 'visibility' => 'catalog', 'limit' => -1, 'return' => 'ids', 'category' => array( $term->slug ) ) ) as $pid ) {
					$total[ $pid ] = true;
				}
			}
		}
		if ( ! $cats ) {
			continue;
		}
		// Department landing: the shop filtered by all of the department's categories. (The department's own
		// category may hold only part of its products, e.g. "Jaquetas" currently contains 1 of 27 jackets.)
		$url = grifes_core_shop_url( array( 'departamento' => $key ) );

		$out[] = array(
			'key'        => $key,
			'label'      => $dept['label'],
			'url'        => $url,
			'count'      => count( $total ),
			'categories' => array_values( array_filter( $cats, static fn( $t ) => $t->slug !== $key ) ),
		);
	}
	return $out;
}

/**
 * Brands (native WooCommerce product_brand taxonomy) that have published products.
 *
 * @return WP_Term[]
 */
function grifes_core_brands(): array {
	if ( ! taxonomy_exists( 'product_brand' ) ) {
		return array();
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_brand',
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
		)
	);
	return is_wp_error( $terms ) ? array() : $terms;
}

/**
 * Primary brand name of a product ('' if none).
 */
function grifes_core_product_brand( $product ): string {
	$product = wc_get_product( $product );
	if ( ! $product || ! taxonomy_exists( 'product_brand' ) ) {
		return '';
	}
	$id    = $product->get_parent_id() ?: $product->get_id();
	$terms = get_the_terms( $id, 'product_brand' );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
}

/**
 * Representative image for a category: its own thumbnail if set, otherwise the featured
 * image of its most recent product (always an original Media Library photo).
 */
function grifes_core_category_image_id( WP_Term $term ): int {
	$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
	if ( $thumb ) {
		return $thumb;
	}
	$ids = wc_get_products(
		array(
			'status'   => 'publish',
			'limit'    => 1,
			'return'   => 'ids',
			'category' => array( $term->slug ),
			'orderby'  => 'date',
			'order'    => 'DESC',
		)
	);
	return $ids ? (int) get_post_thumbnail_id( $ids[0] ) : 0;
}

/**
 * Products for storefront sections. Featured products first if the store marks any,
 * otherwise the newest. Only published, visible products that have an image.
 *
 * @return WC_Product[]
 */
function grifes_core_showcase_products( int $limit = 8, array $args = array() ): array {
	$base = array(
		'status'     => 'publish',
		'visibility' => 'catalog',
		'limit'      => $limit,
		'orderby'    => 'date',
		'order'      => 'DESC',
	);
	$products = wc_get_products( array_merge( $base, $args ) );
	return array_values( array_filter( $products, static fn( $p ) => (bool) $p->get_image_id() ) );
}

/**
 * Hero slides: featured products if any are marked, else the newest products – one per brand first
 * for variety. Uses only real product data and original photos.
 *
 * @return WC_Product[]
 */
function grifes_core_hero_products( int $limit = 4 ): array {
	$featured = grifes_core_showcase_products( $limit, array( 'featured' => true ) );
	if ( count( $featured ) >= 2 ) {
		return $featured;
	}
	$pool   = grifes_core_showcase_products( 40 );
	$picked = array();
	$brands = array();
	foreach ( $pool as $p ) {
		$b = grifes_core_product_brand( $p );
		if ( ! isset( $brands[ $b ] ) ) {
			$brands[ $b ] = true;
			$picked[]     = $p;
		}
	}
	foreach ( $pool as $p ) {
		if ( count( $picked ) >= $limit ) {
			break;
		}
		if ( ! in_array( $p, $picked, true ) ) {
			$picked[] = $p;
		}
	}
	return array_slice( $picked, 0, $limit );
}

/**
 * Shop page filter by department (?departamento=jaquetas) – limits the main query to the
 * department's categories. Presentation-only: no data is changed.
 */
add_action(
	'woocommerce_product_query',
	static function ( WP_Query $q ) {
		$key = isset( $_GET['departamento'] ) ? sanitize_key( wp_unslash( $_GET['departamento'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map = grifes_core_department_map();
		if ( ! $key || ! isset( $map[ $key ] ) || ! $q->is_main_query() ) {
			return;
		}
		$tax_query   = (array) $q->get( 'tax_query' );
		$tax_query[] = array(
			'taxonomy'         => 'product_cat',
			'field'            => 'slug',
			'terms'            => $map[ $key ]['slugs'],
			'include_children' => true,
		);
		$q->set( 'tax_query', $tax_query );
	}
);

/** Flush cached counts whenever products or terms change. */
foreach ( array( 'save_post_product', 'deleted_post', 'edited_product_cat', 'set_object_terms' ) as $grifes_hook ) {
	add_action( $grifes_hook, static fn() => wp_cache_flush_group( 'grifes' ) );
}
unset( $grifes_hook );
