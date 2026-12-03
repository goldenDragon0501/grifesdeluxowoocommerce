<?php
/**
 * Storefront output helpers (brand labels). Display only.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Brand link/label HTML for a product.
 */
function grifes_core_brand_html( $product, string $class = 'gl-brand', bool $link = true ): string {
	$product = wc_get_product( $product );
	if ( ! $product || ! taxonomy_exists( 'product_brand' ) ) {
		return '';
	}
	$terms = get_the_terms( $product->get_parent_id() ?: $product->get_id(), 'product_brand' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$term = $terms[0];
	$url  = get_term_link( $term );
	$prov = function_exists( 'grifes_core_brand_is_provisional' ) && grifes_core_brand_is_provisional( $product )
		? ' <span class="gl-prov">' . esc_html__( 'marca a confirmar', 'grifes-core' ) . '</span>' : '';
	if ( $link && ! is_wp_error( $url ) ) {
		return sprintf( '<a class="%s" href="%s">%s</a>%s', esc_attr( $class ), esc_url( $url ), esc_html( $term->name ), $prov );
	}
	return sprintf( '<span class="%s">%s%s</span>', esc_attr( $class ), esc_html( $term->name ), $prov );
}

// Brand above the title in product loops (cards link to the product, so no nested link).
add_action(
	'woocommerce_shop_loop_item_title',
	static function () {
		echo grifes_core_brand_html( get_the_ID(), 'gl-card__brand', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	},
	5
);

// Brand eyebrow above the single product title.
add_action(
	'woocommerce_single_product_summary',
	static function () {
		echo grifes_core_brand_html( get_the_ID(), 'gl-product__brand' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	},
	4
);
