<?php
/**
 * "Sob consulta" products: catalog items shown with their real photos that cannot be bought yet.
 *
 * A product is consult-only when it carries the meta `_grifes_sale_gate` = yes (set on import for the handbag
 * collection; existing products never have it, so the jacket catalog is unaffected) and the store has NOT ticked
 * "Venda liberada" in the product editor. Consult-only products:
 *  - are never purchasable (no add to cart, also not via URL/Store API), even if a price is entered;
 *  - show "Preço sob consulta" when they have no price;
 *  - do not show the store's purchase/authenticity assurances; they show an honest consultation note instead;
 *  - may carry a provisional brand ("Marca confirmada" unticked) which is labelled "a confirmar".
 * All fields are editable in Produtos → Editar → Dados do produto → Geral.
 */

defined( 'ABSPATH' ) || exit;

function grifes_core_has_sale_gate( $product ): bool {
	$product = wc_get_product( $product );
	if ( ! $product ) {
		return false;
	}
	$id = $product->get_parent_id() ?: $product->get_id();
	return 'yes' === get_post_meta( $id, '_grifes_sale_gate', true );
}

/** True when the product may be shown but not sold yet. */
function grifes_core_is_consult_only( $product ): bool {
	$product = wc_get_product( $product );
	if ( ! $product || ! grifes_core_has_sale_gate( $product ) ) {
		return false;
	}
	$id = $product->get_parent_id() ?: $product->get_id();
	return 'yes' !== get_post_meta( $id, '_grifes_sale_ok', true ) || '' === (string) $product->get_price();
}

/** Brand still to be verified (only for gated products; existing products are never marked). */
function grifes_core_brand_is_provisional( $product ): bool {
	$product = wc_get_product( $product );
	if ( ! $product || ! grifes_core_has_sale_gate( $product ) ) {
		return false;
	}
	$id = $product->get_parent_id() ?: $product->get_id();
	return 'yes' !== get_post_meta( $id, '_grifes_brand_confirmed', true );
}

function grifes_core_product_model( $product ): string {
	$product = wc_get_product( $product );
	return $product ? trim( (string) get_post_meta( $product->get_parent_id() ?: $product->get_id(), '_grifes_model', true ) ) : '';
}

add_filter( 'woocommerce_is_purchasable', static fn( $ok, $product ) => grifes_core_is_consult_only( $product ) ? false : $ok, 20, 2 );
add_filter( 'woocommerce_variation_is_purchasable', static fn( $ok, $product ) => grifes_core_is_consult_only( $product ) ? false : $ok, 20, 2 );

add_filter(
	'woocommerce_empty_price_html',
	static function ( $html, $product ) {
		return grifes_core_has_sale_gate( $product ) ? '<span class="gl-consult">' . esc_html__( 'Preço sob consulta', 'grifes-core' ) . '</span>' : $html;
	},
	10,
	2
);

// Single product: model + consultation note instead of the purchase block.
add_action(
	'woocommerce_single_product_summary',
	static function () {
		global $product;
		if ( ! $product instanceof WC_Product || ! grifes_core_has_sale_gate( $product ) ) {
			return;
		}
		$model = grifes_core_product_model( $product );
		if ( $model ) {
			echo '<p class="gl-model"><span>' . esc_html__( 'Modelo', 'grifes-core' ) . '</span> ' . esc_html( $model ) . '</p>';
		}
		if ( grifes_core_is_consult_only( $product ) ) {
			echo '<div class="gl-consult-note"><strong>' . esc_html__( 'Disponível sob consulta', 'grifes-core' ) . '</strong><p>' .
				esc_html__( 'Preço, disponibilidade e detalhes desta peça são confirmados pelo nosso atendimento. Este item ainda não está disponível para compra online.', 'grifes-core' ) . '</p></div>';
		}
	},
	25
);

// Product editor (Geral tab): model, brand confirmation, sale release - only on gated products.
add_action(
	'woocommerce_product_options_general_product_data',
	static function () {
		global $post;
		if ( ! $post || 'yes' !== get_post_meta( $post->ID, '_grifes_sale_gate', true ) ) {
			return;
		}
		echo '<div class="options_group">';
		woocommerce_wp_text_input( array( 'id' => '_grifes_model', 'label' => __( 'Modelo', 'grifes-core' ), 'description' => __( 'Preencha somente quando o modelo estiver confirmado.', 'grifes-core' ), 'desc_tip' => true ) );
		woocommerce_wp_checkbox( array( 'id' => '_grifes_brand_confirmed', 'label' => __( 'Marca confirmada', 'grifes-core' ), 'description' => __( 'Desmarcado: a loja mostra a marca como "a confirmar".', 'grifes-core' ) ) );
		woocommerce_wp_checkbox( array( 'id' => '_grifes_sale_ok', 'label' => __( 'Venda liberada', 'grifes-core' ), 'description' => __( 'Marque somente com preço, disponibilidade e autenticidade confirmados. Desmarcado: "sob consulta", sem compra.', 'grifes-core' ) ) );
		echo '</div>';
	}
);
add_action(
	'woocommerce_admin_process_product_object',
	static function ( WC_Product $product ) {
		if ( 'yes' !== $product->get_meta( '_grifes_sale_gate' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the product form nonce.
		$product->update_meta_data( '_grifes_model', isset( $_POST['_grifes_model'] ) ? sanitize_text_field( wp_unslash( $_POST['_grifes_model'] ) ) : '' );
		$product->update_meta_data( '_grifes_brand_confirmed', isset( $_POST['_grifes_brand_confirmed'] ) ? 'yes' : 'no' );
		$product->update_meta_data( '_grifes_sale_ok', isset( $_POST['_grifes_sale_ok'] ) ? 'yes' : 'no' );
		// phpcs:enable
	}
);
