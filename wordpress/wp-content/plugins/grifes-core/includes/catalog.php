<?php
/**
 * Read-only catalog helpers. Everything is derived from existing WooCommerce data;
 * nothing here writes products, terms or settings.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Client-confirmed departments (Jaquetas, Bolsas, Óculos) and visual groups built from EXISTING
 * category slugs. Groups only change navigation: e.g. "Jaquetas Masculinas" shows the products of
 * both `jaquetas-masculinas` and `masculino-jaquetas` – no product is re-categorised.
 *
 * A group/department is shown only when it has published products, so Bolsas and Óculos appear
 * automatically once products are uploaded into those categories (or their sub-categories).
 *
 * @return array<string,array{label:string,slugs:string[],groups:array<string,array{label:string,slugs:string[]}>}>
 */
function grifes_core_department_map(): array {
	return apply_filters(
		'grifes_core_department_map',
		array(
			'jaquetas' => array(
				'label'  => __( 'Jaquetas', 'grifes-core' ),
				'slugs'  => array( 'jaquetas' ),
				'groups' => array(
					'femininas'  => array(
						'label' => __( 'Jaquetas Femininas', 'grifes-core' ),
						'short' => __( 'Femininas', 'grifes-core' ),
						'slugs' => array( 'jaquetas-femininas', 'feminino-jaquetas' ),
					),
					'masculinas' => array(
						'label' => __( 'Jaquetas Masculinas', 'grifes-core' ),
						'short' => __( 'Masculinas', 'grifes-core' ),
						'slugs' => array( 'jaquetas-masculinas', 'masculino-jaquetas' ),
					),
					'esqui'      => array(
						'label' => __( 'Jaquetas e Conjuntos Esqui', 'grifes-core' ),
						'short' => __( 'Esqui', 'grifes-core' ),
						'slugs' => array( 'jaquetas-e-conjuntos-esqui' ),
					),
				),
			),
			'bolsas'   => array(
				'label'  => __( 'Bolsas', 'grifes-core' ),
				'slugs'  => array( 'bolsas' ), // Includes its brand sub-categories (Chanel, Dior, …).
				// Existing brand sub-categories of Bolsas; a group is shown only while it has published products
				// (Hermès etc. stay prepared but hidden until products exist).
				'groups' => array(
					'gucci'         => array( 'label' => 'Bolsas Gucci', 'short' => 'Gucci', 'slugs' => array( 'gucci' ) ),
					'louis-vuitton' => array( 'label' => 'Bolsas Louis Vuitton', 'short' => 'Louis Vuitton', 'slugs' => array( 'louis-vuitton' ) ),
					'prada'         => array( 'label' => 'Bolsas Prada', 'short' => 'Prada', 'slugs' => array( 'prada' ) ),
					'hermes'        => array( 'label' => 'Bolsas Hermès', 'short' => 'Hermès', 'slugs' => array( 'hermes' ) ),
					'chanel'        => array( 'label' => 'Bolsas Chanel', 'short' => 'Chanel', 'slugs' => array( 'chanel' ) ),
					'dior'          => array( 'label' => 'Bolsas Dior', 'short' => 'Dior', 'slugs' => array( 'dior' ) ),
					'fendi'         => array( 'label' => 'Bolsas Fendi', 'short' => 'Fendi', 'slugs' => array( 'fendi' ) ),
					'balenciaga'    => array( 'label' => 'Bolsas Balenciaga', 'short' => 'Balenciaga', 'slugs' => array( 'balenciaga' ) ),
					'ysl'           => array( 'label' => 'Bolsas YSL', 'short' => 'YSL', 'slugs' => array( 'ysl' ) ),
					'miumiu'        => array( 'label' => 'Bolsas Miu Miu', 'short' => 'Miu Miu', 'slugs' => array( 'miumiu' ) ),
				),
			),
			'oculos'   => array(
				'label'  => __( 'Óculos', 'grifes-core' ),
				'slugs'  => array( 'oculos' ),
				'groups' => array(),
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
 * Published, catalog-visible product IDs in any of the given category slugs (children included).
 *
 * @param string[] $slugs
 * @return int[]
 */
function grifes_core_product_ids_in( array $slugs ): array {
	$slugs = array_values( array_filter( $slugs, static fn( $s ) => term_exists( $s, 'product_cat' ) ) );
	if ( ! $slugs ) {
		return array();
	}
	$key = 'ids_' . md5( implode( ',', $slugs ) );
	$ids = wp_cache_get( $key, 'grifes' );
	if ( false === $ids ) {
		$ids = array_map(
			'intval',
			wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'catalog',
					'limit'      => -1,
					'return'     => 'ids',
					'category'   => $slugs,
				)
			)
		);
		wp_cache_set( $key, $ids, 'grifes', HOUR_IN_SECONDS );
	}
	return $ids;
}

/** Number of published products in a category (children included). */
function grifes_core_category_product_count( WP_Term $term ): int {
	return count( grifes_core_product_ids_in( array( $term->slug ) ) );
}

/** All category slugs of a department (own + groups). */
function grifes_core_department_slugs( array $dept ): array {
	$slugs = $dept['slugs'];
	foreach ( $dept['groups'] as $g ) {
		$slugs = array_merge( $slugs, $g['slugs'] );
	}
	return array_values( array_unique( $slugs ) );
}

/** Featured image of the newest product in a set of IDs (original Media Library photo). */
function grifes_core_image_for_ids( array $ids ): int {
	if ( ! $ids ) {
		return 0;
	}
	$latest = wc_get_products(
		array(
			'status'  => 'publish',
			'include' => $ids,
			'limit'   => 1,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'ids',
		)
	);
	return $latest ? (int) get_post_thumbnail_id( $latest[0] ) : 0;
}

/**
 * Whether empty departments (Bolsas, Óculos) are shown as "Em breve". OFF by default – production shows
 * nothing for empty departments until the owner approves. The local environment switches it on via
 * devtools/local for client review.
 */
function grifes_core_show_upcoming(): bool {
	return (bool) apply_filters( 'grifes_core_show_upcoming', false );
}

/**
 * Departments with their non-empty visual groups. Empty departments are omitted, or – when
 * grifes_core_show_upcoming() – returned with 'upcoming' => true and no URL/products.
 *
 * @return array<int,array{key:string,label:string,url:string,count:int,image:int,groups:array,upcoming:bool}>
 */
function grifes_core_departments(): array {
	$out = array();
	foreach ( grifes_core_department_map() as $key => $dept ) {
		$all = grifes_core_product_ids_in( grifes_core_department_slugs( $dept ) );
		if ( ! $all ) {
			if ( grifes_core_show_upcoming() ) {
				$out[] = array( 'key' => $key, 'label' => $dept['label'], 'url' => '', 'count' => 0, 'image' => 0, 'groups' => array(), 'upcoming' => true );
			}
			continue; // Bolsas / Óculos stay hidden until they have real products.
		}
		$groups = array();
		foreach ( $dept['groups'] as $gkey => $g ) {
			$ids = grifes_core_product_ids_in( $g['slugs'] );
			if ( ! $ids ) {
				continue;
			}
			$groups[] = array(
				'key'   => $gkey,
				'label' => $g['label'],
				'short' => $g['short'] ?? $g['label'],
				'url'   => grifes_core_shop_url( array( 'departamento' => $key, 'grupo' => $gkey ) ),
				'count' => count( $ids ),
				'image' => grifes_core_image_for_ids( $ids ),
			);
		}
		$out[] = array(
			'key'    => $key,
			'label'  => $dept['label'],
			'url'    => grifes_core_shop_url( array( 'departamento' => $key ) ),
			'count'  => count( $all ),
			'image'    => grifes_core_image_for_ids( $all ),
			'groups'   => $groups,
			'upcoming' => false,
		);
	}
	return $out;
}

/**
 * Current department/group selection from the query string (validated against the map).
 *
 * @return array{dept:string,group:string,label:string,slugs:string[]}|null
 */
function grifes_core_current_selection(): ?array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$dkey = isset( $_GET['departamento'] ) ? sanitize_key( wp_unslash( $_GET['departamento'] ) ) : '';
	$gkey = isset( $_GET['grupo'] ) ? sanitize_key( wp_unslash( $_GET['grupo'] ) ) : '';
	// phpcs:enable
	$map = grifes_core_department_map();
	if ( ! $dkey || ! isset( $map[ $dkey ] ) ) {
		return null;
	}
	$dept = $map[ $dkey ];
	if ( $gkey && isset( $dept['groups'][ $gkey ] ) ) {
		return array( 'dept' => $dkey, 'group' => $gkey, 'label' => $dept['groups'][ $gkey ]['label'], 'slugs' => $dept['groups'][ $gkey ]['slugs'] );
	}
	return array( 'dept' => $dkey, 'group' => '', 'label' => $dept['label'], 'slugs' => grifes_core_department_slugs( $dept ) );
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
	return $thumb ?: grifes_core_image_for_ids( grifes_core_product_ids_in( array( $term->slug ) ) );
}

/**
 * Products for storefront sections (newest first). Only published, visible products with an image.
 *
 * @return WC_Product[]
 */
function grifes_core_showcase_products( int $limit = 8, array $args = array() ): array {
	$base     = array(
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
 * Hero slides: featured products if the store marks at least two, else the newest products with
 * one per brand first for variety. Only real product data and original photos.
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
 * Largest real discount of a product in whole percent (0 if not on sale). Variable products use
 * their variations' own regular/sale prices.
 */
function grifes_core_discount_percent( WC_Product $product ): int {
	if ( ! $product->is_on_sale() ) {
		return 0;
	}
	$pairs = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( $v && $v->is_on_sale() ) {
				$pairs[] = array( (float) $v->get_regular_price(), (float) $v->get_sale_price() );
			}
		}
	} else {
		$pairs[] = array( (float) $product->get_regular_price(), (float) $product->get_sale_price() );
	}
	$best = 0;
	foreach ( $pairs as $p ) {
		if ( $p[0] > 0 && $p[1] > 0 && $p[1] < $p[0] ) {
			$best = max( $best, (int) floor( ( 1 - $p[1] / $p[0] ) * 100 ) );
		}
	}
	return $best;
}

/**
 * Quick-add data for a product card: for variable products with exactly one variation attribute
 * (e.g. Tamanho), the purchasable options with their variation IDs. Read-only.
 *
 * @return array{type:string,attribute?:string,label?:string,options?:array}
 */
function grifes_core_quick_add_data( WC_Product $product ): array {
	if ( $product->is_type( 'simple' ) ) {
		return array( 'type' => ( $product->is_purchasable() && $product->is_in_stock() ) ? 'simple' : 'none' );
	}
	if ( ! $product->is_type( 'variable' ) ) {
		return array( 'type' => 'none' );
	}
	$attrs = $product->get_variation_attributes();
	if ( 1 !== count( $attrs ) ) {
		return array( 'type' => 'none' ); // Multi-attribute products use the product page.
	}
	$name    = (string) array_key_first( $attrs );
	$options = array();
	foreach ( $product->get_available_variations( 'objects' ) as $v ) {
		$value = (string) $v->get_attribute( $name );
		$raw   = $v->get_variation_attributes();
		$key   = (string) array_key_first( $raw );
		if ( '' === $value || '' === (string) reset( $raw ) ) {
			return array( 'type' => 'none' ); // "Any" variations: let WooCommerce's product page handle it.
		}
		$options[] = array(
			'id'    => $v->get_id(),
			'value' => (string) reset( $raw ),
			'label' => $value,
			'key'   => $key,
			'stock' => $v->is_in_stock() && $v->is_purchasable(),
		);
	}
	return $options ? array( 'type' => 'variable', 'label' => wc_attribute_label( $name, $product ), 'options' => $options ) : array( 'type' => 'none' );
}

/**
 * Archive filters (presentation only, no data is changed):
 *  ?departamento=…[&grupo=…]  → selected department/group categories
 *  ?colecao=promocoes          → products currently on sale (WooCommerce's own sale data)
 */
add_action(
	'woocommerce_product_query',
	static function ( WP_Query $q ) {
		if ( ! $q->is_main_query() ) {
			return;
		}
		if ( isset( $_GET['colecao'] ) && 'promocoes' === sanitize_key( wp_unslash( $_GET['colecao'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ids = wc_get_product_ids_on_sale();
			$q->set( 'post__in', $ids ? array_values( array_unique( array_map( static fn( $id ) => wp_get_post_parent_id( $id ) ?: $id, $ids ) ) ) : array( 0 ) );
		}
		$sel = grifes_core_current_selection();
		if ( ! $sel ) {
			return;
		}
		$tax_query   = (array) $q->get( 'tax_query' );
		$tax_query[] = array(
			'taxonomy'         => 'product_cat',
			'field'            => 'slug',
			'terms'            => $sel['slugs'],
			'include_children' => true,
		);
		$q->set( 'tax_query', $tax_query );
	}
);

/** Flush cached lookups whenever products or terms change. */
foreach ( array( 'save_post_product', 'deleted_post', 'edited_product_cat', 'set_object_terms', 'woocommerce_update_product' ) as $grifes_hook ) {
	add_action( $grifes_hook, static fn() => wp_cache_flush_group( 'grifes' ) );
}
unset( $grifes_hook );
