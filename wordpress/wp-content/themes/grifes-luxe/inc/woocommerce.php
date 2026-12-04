<?php
/**
 * WooCommerce presentation hooks. Uses native templates/hooks; never changes product data.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WooCommerce' ) ) {
	return;
}

add_action(
	'init',
	static function () {
		// Product cards are rendered by woocommerce/content-product.php; keep only the title hook (brand + title).
		remove_action( 'woocommerce_before_shop_loop_item', 'woocommerce_template_loop_product_link_open', 10 );
		remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close', 5 );
		remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_show_product_loop_sale_flash', 10 );
		remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10 );
		remove_action( 'woocommerce_shop_loop_item_title', 'woocommerce_template_loop_product_title', 10 );
		remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_rating', 5 );
		remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price', 10 );
		remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10 );
		add_action( 'woocommerce_shop_loop_item_title', 'grifes_luxe_loop_title', 10 );

		// Archive header is rendered by the theme.
		remove_action( 'woocommerce_archive_description', 'woocommerce_taxonomy_archive_description', 10 );
		remove_action( 'woocommerce_archive_description', 'woocommerce_product_archive_description', 10 );
		remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );

		// Single product: brand (Grifes Core, prio 4) › title › price › excerpt › add to cart › meta.
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10 );
		add_action( 'woocommerce_single_product_summary', 'grifes_luxe_single_assurances', 35 );
	},
	30
);

/** Loop product title. */
function grifes_luxe_loop_title(): void {
	printf( '<h3 class="gl-card__title">%s</h3>', esc_html( get_the_title() ) );
}

/**
 * Service notes under the add-to-cart button. Wording taken from the client's own pages
 * (home, "Sobre", "Política de Trocas").
 */
function grifes_luxe_single_assurances(): void {
	global $product;
	// "Sob consulta" items are not sold online and their authenticity is not yet confirmed: no purchase/authenticity claims.
	if ( function_exists( 'grifes_core_is_consult_only' ) && $product && grifes_core_is_consult_only( $product ) ) {
		printf( '<ul class="gl-assurances"><li>%s<span><a href="%s">%s</a></span></li></ul>', grifes_luxe_icon( 'chat', 18 ), esc_url( grifes_luxe_page_url( 'contato' ) ), esc_html__( 'Fale com o atendimento sobre esta peça', 'grifes-luxe' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return;
	}
	$items = array(
		array( 'shield', __( 'Compra segura pelo Mercado Pago', 'grifes-luxe' ) ),
		// Fact of the store's configuration (EnvioEcom carriers quoted by CEP); no delivery-time promise.
		array( 'truck', __( 'Frete calculado pelo CEP na sacola', 'grifes-luxe' ), function_exists( 'wc_get_cart_url' ) && WC()->cart && ! WC()->cart->is_empty() ? wc_get_cart_url() : '' ),
		array( 'tag', __( 'Produtos originais, com tags e QR code interno', 'grifes-luxe' ) ),
		array( 'return', __( 'Trocas em até 7 dias após o recebimento', 'grifes-luxe' ), grifes_luxe_page_url( 'politica-de-trocas' ) ),
		array( 'chat', __( 'Atendimento personalizado', 'grifes-luxe' ), grifes_luxe_page_url( 'contato' ) ),
	);
	echo '<ul class="gl-assurances">';
	foreach ( $items as $i ) {
		$label = esc_html( $i[1] );
		if ( ! empty( $i[2] ) ) {
			$label = sprintf( '<a href="%s">%s</a>', esc_url( $i[2] ), $label );
		}
		printf( '<li>%s<span>%s</span></li>', grifes_luxe_icon( $i[0], 18 ), $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</ul>';
}

/**
 * Product-page button says "sacola" like the header, the cards and the cart notice (one word for the cart).
 * Products that cannot be bought keep WooCommerce's own text.
 */
add_filter(
	'woocommerce_product_single_add_to_cart_text',
	static function ( $text, $product = null ) {
		return ( $product instanceof WC_Product && $product->is_purchasable() && $product->is_in_stock() ) ? __( 'Adicionar à sacola', 'grifes-luxe' ) : $text;
	},
	20,
	2
);

/**
 * Product gallery loading: the first photo is fetched with high priority, the next one eagerly (first swipe),
 * the rest only when they are about to be shown. Same files and sizes as before – no quality change.
 */
add_filter(
	'woocommerce_gallery_image_html_attachment_image_params',
	static function ( array $params, $attachment_id = 0, $size = '', $main = false ): array {
		static $n = 0;
		if ( $main ) {
			$params['loading']       = 'eager';
			$params['fetchpriority'] = 'high';
			$n                       = 0;
		} else {
			$params['loading'] = ++$n > 1 ? 'lazy' : 'eager';
		}
		return $params;
	},
	10,
	4
);
// WordPress adds sizes="auto" to lazy images; inside the not-yet-initialised slider that made browsers pick the
// full-size originals (~450 KB each). The gallery keeps its explicit sizes, so it gets the 600 px files as before.
add_action( 'woocommerce_before_single_product_summary', static fn() => add_filter( 'wp_img_tag_add_auto_sizes', '__return_false' ), 19 );
add_action( 'woocommerce_before_single_product_summary', static fn() => remove_filter( 'wp_img_tag_add_auto_sizes', '__return_false' ), 21 );
// Note: hover zoom stays on for every device – WooCommerce only prints the fullscreen (magnifier) button when zoom is enabled.

/**
 * Browser-tab titles of the WooCommerce pages in Portuguese (the page titles stored in WordPress are untouched;
 * the on-page headings are already "Sacola" / "Finalizar compra" / "Minha conta").
 */
add_filter(
	'document_title_parts',
	static function ( array $parts ): array {
		$map = array(
			'cart'      => __( 'Sacola', 'grifes-luxe' ),
			'checkout'  => __( 'Finalizar compra', 'grifes-luxe' ),
			'myaccount' => __( 'Minha conta', 'grifes-luxe' ),
		);
		foreach ( $map as $page => $label ) {
			$id = wc_get_page_id( $page );
			if ( $id > 0 && is_page( $id ) ) {
				$parts['title'] = $label;
			}
		}
		return $parts;
	}
);

/**
 * One word for the cart everywhere: the header, cards and buttons say "Sacola"; WooCommerce's own cart strings
 * said "carrinho". Display text only (matched on WooCommerce's English source strings).
 */
function grifes_luxe_sacola_strings(): array {
	return array(
		'Update cart'                   => __( 'Atualizar sacola', 'grifes-luxe' ),
		'Cart totals'                   => __( 'Total da sacola', 'grifes-luxe' ),
		'Your cart is currently empty.' => __( 'Sua sacola está vazia.', 'grifes-luxe' ),
		'Cart updated.'                 => __( 'Sacola atualizada.', 'grifes-luxe' ),
		'View cart'                     => __( 'Ver sacola', 'grifes-luxe' ),
	);
}
add_filter(
	'gettext_woocommerce',
	static function ( $translation, $text ) {
		$map = grifes_luxe_sacola_strings();
		return $map[ $text ] ?? $translation;
	},
	20,
	2
);
add_filter(
	'ngettext_woocommerce',
	static function ( $translation, $single, $plural, $number ) {
		if ( '%s has been added to your cart.' === $single ) {
			/* translators: %s: product name(s) */
			return 1 === (int) $number ? __( '%s foi adicionado à sua sacola.', 'grifes-luxe' ) : __( '%s foram adicionados à sua sacola.', 'grifes-luxe' );
		}
		return $translation;
	},
	20,
	4
);

/** Grid sizes. */
add_filter( 'loop_shop_columns', static fn() => 3 );
add_filter( 'loop_shop_per_page', static fn() => 24 );
add_filter(
	'woocommerce_output_related_products_args',
	static function ( array $args ): array {
		$args['posts_per_page'] = 4;
		$args['columns']        = 4;
		return $args;
	}
);
add_filter( 'woocommerce_upsell_display_args', static fn( $a ) => array_merge( $a, array( 'posts_per_page' => 4, 'columns' => 4 ) ) );

/** Sale badge wording (the sale itself is the store's existing price data). */
add_filter( 'woocommerce_sale_flash', static fn() => '<span class="gl-badge">' . esc_html__( 'Oferta', 'grifes-luxe' ) . '</span>' );

/** Header cart count, refreshed by WooCommerce cart fragments. */
add_filter(
	'woocommerce_add_to_cart_fragments',
	static function ( array $fragments ): array {
		$n = grifes_luxe_cart_count();
		$fragments['span.gl-cart-count'] = sprintf( '<span class="gl-cart-count%s">%d</span>', $n ? '' : ' is-empty', $n );
		return $fragments;
	}
);

/** Gallery thumbnails under the main image. */
add_filter( 'woocommerce_single_product_carousel_options', static fn( $o ) => array_merge( $o, array( 'directionNav' => true, 'animationSpeed' => 400 ) ) );
add_filter( 'woocommerce_gallery_thumbnail_size', static fn() => 'medium' ); // Existing size; cropped to 3:4 in CSS.

/** Tabs: keep reviews (customers must still be able to write one) but drop the "(0)" counter. */
add_filter(
	'woocommerce_product_tabs',
	static function ( array $tabs ): array {
		global $product;
		if ( isset( $tabs['reviews'] ) && $product instanceof WC_Product && 0 === $product->get_review_count() ) {
			$tabs['reviews']['title'] = __( 'Avaliações', 'grifes-luxe' );
		}
		return $tabs;
	},
	98
);

/**
 * "Added to cart" notice: one obvious next step. WooCommerce's own "Ver carrinho" link is restyled by the
 * stylesheet (WooCommerce's default grey button made it look disabled/transparent on the light notice) and
 * relabelled "Ir para a sacola" to match the header ("Sacola"). Text and link come from WooCommerce itself.
 */
add_filter(
	'wc_add_to_cart_message_html',
	static function ( $message ) {
		return preg_replace_callback(
			'#<a([^>]*)class="([^"]*\bwc-forward\b[^"]*)"([^>]*)>(.*?)</a>#s',
			static function ( $m ) {
				return '<a' . $m[1] . 'class="' . $m[2] . ' gl-goto-cart"' . $m[3] . '>' . esc_html__( 'Ir para a sacola', 'grifes-luxe' ) . '</a>';
			},
			(string) $message,
			1
		);
	},
	20
);
