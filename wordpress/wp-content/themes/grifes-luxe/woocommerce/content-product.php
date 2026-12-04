<?php
/**
 * Product card (overrides woocommerce/templates/content-product.php).
 * All data from WooCommerce: photo, name, brand, prices, real discount, variations for quick add.
 *
 * @package grifes-luxe
 * @version 9.4.0
 */

defined( 'ABSPATH' ) || exit;

global $product;

if ( ! is_a( $product, WC_Product::class ) || ! $product->is_visible() ) {
	return;
}

$grifes_link    = $product->get_permalink();
$grifes_gallery = $product->get_gallery_image_ids();
$grifes_alt_img = $grifes_gallery ? (int) $grifes_gallery[0] : 0;
$grifes_sizes   = '(max-width: 767px) 50vw, (max-width: 1599px) 25vw, 20vw';
$grifes_in      = $product->is_in_stock();
$grifes_off     = function_exists( 'grifes_core_discount_percent' ) ? grifes_core_discount_percent( $product ) : 0;
$grifes_qa      = function_exists( 'grifes_core_quick_add_data' ) ? grifes_core_quick_add_data( $product ) : array( 'type' => 'none' );
$grifes_brand   = function_exists( 'grifes_core_product_brand' ) ? grifes_core_product_brand( $product ) : '';
$grifes_groups  = $GLOBALS['grifes_luxe_card_groups'] ?? array();
?>
<li <?php wc_product_class( 'gl-card', $product ); ?> data-product-id="<?php echo (int) $product->get_id(); ?>"<?php echo $grifes_groups ? ' data-groups="' . esc_attr( implode( ' ', $grifes_groups ) ) . '"' : ''; ?>>
	<?php do_action( 'woocommerce_before_shop_loop_item' ); ?>
	<div class="gl-card__media<?php echo $grifes_alt_img ? ' has-alt' : ''; ?>">
		<a class="gl-card__imglink" href="<?php echo esc_url( $grifes_link ); ?>" tabindex="-1" aria-hidden="true">
			<?php
			echo $product->get_image( 'medium_large', array( 'class' => 'gl-card__img', 'sizes' => $grifes_sizes, 'loading' => 'lazy', 'alt' => $product->get_name() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $grifes_alt_img ) {
				echo wp_get_attachment_image( $grifes_alt_img, 'medium_large', false, array( 'class' => 'gl-card__img gl-card__img--alt', 'sizes' => $grifes_sizes, 'loading' => 'lazy', 'alt' => '' ) );
			}
			?>
		</a>
		<div class="gl-card__badges">
			<?php if ( ! $grifes_in ) : ?>
				<span class="gl-badge gl-badge--muted"><?php esc_html_e( 'Esgotado', 'grifes-luxe' ); ?></span>
			<?php elseif ( $grifes_off > 0 ) : ?>
				<span class="gl-badge"><?php echo esc_html( sprintf( '-%d%%', $grifes_off ) ); ?></span>
			<?php endif; ?>
		</div>
		<button type="button" class="gl-fav" data-gl-fav="<?php echo (int) $product->get_id(); ?>" aria-pressed="false" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Favoritar %s', 'grifes-luxe' ), $product->get_name() ) ); ?>">
			<?php echo grifes_luxe_icon( 'heart', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
	</div>
	<div class="gl-card__body">
		<a class="gl-card__link" href="<?php echo esc_url( $grifes_link ); ?>">
			<?php if ( $grifes_brand ) : ?><span class="gl-card__brand"><?php echo esc_html( $grifes_brand ); ?><?php if ( function_exists( 'grifes_core_brand_is_provisional' ) && grifes_core_brand_is_provisional( $product ) ) : ?> <span class="gl-prov"><?php esc_html_e( 'a confirmar', 'grifes-luxe' ); ?></span><?php endif; ?></span><?php endif; ?>
			<h3 class="gl-card__title"><?php echo esc_html( $product->get_name() ); ?></h3>
		</a>
		<span class="gl-card__price price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
		<div class="gl-card__buy">
			<?php if ( 'none' === $grifes_qa['type'] || ! $grifes_in ) : ?>
				<?php $grifes_consult = function_exists( 'grifes_core_is_consult_only' ) && grifes_core_is_consult_only( $product ); ?>
				<a class="gl-addbtn<?php echo ( $grifes_consult || ! $grifes_in ) ? ' gl-addbtn--link' : ''; ?>" href="<?php echo esc_url( $grifes_link ); ?>"><?php echo $grifes_consult ? esc_html__( 'Ver detalhes', 'grifes-luxe' ) : ( $grifes_in ? esc_html__( 'Escolher opções', 'grifes-luxe' ) : esc_html__( 'Ver produto', 'grifes-luxe' ) ); ?></a>
			<?php else : ?>
				<button type="button" class="gl-addbtn" data-gl-add="<?php echo (int) $product->get_id(); ?>" data-gl-qa="<?php echo esc_attr( wp_json_encode( $grifes_qa ) ); ?>">
					<?php echo grifes_luxe_icon( 'bag', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php esc_html_e( 'Adicionar à sacola', 'grifes-luxe' ); ?></span>
				</button>
			<?php endif; ?>
		</div>
	</div>
	<?php do_action( 'woocommerce_after_shop_loop_item' ); ?>
</li>
