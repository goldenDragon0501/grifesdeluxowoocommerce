<?php
/**
 * Product card (overrides woocommerce/templates/content-product.php).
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
$grifes_sizes   = '(max-width: 600px) 50vw, (max-width: 1100px) 33vw, 25vw';
$grifes_in      = $product->is_in_stock();
?>
<li <?php wc_product_class( 'gl-card', $product ); ?><?php echo ! empty( $GLOBALS['grifes_luxe_card_groups'] ) ? ' data-groups="' . esc_attr( implode( ' ', $GLOBALS['grifes_luxe_card_groups'] ) ) . '"' : ''; ?>>
	<?php do_action( 'woocommerce_before_shop_loop_item' ); ?>
	<a class="gl-card__link" href="<?php echo esc_url( $grifes_link ); ?>">
		<div class="gl-card__media<?php echo $grifes_alt_img ? ' has-alt' : ''; ?>">
			<?php
			echo $product->get_image( 'medium_large', array( 'class' => 'gl-card__img', 'sizes' => $grifes_sizes, 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $grifes_alt_img ) {
				echo wp_get_attachment_image( $grifes_alt_img, 'medium_large', false, array( 'class' => 'gl-card__img gl-card__img--alt', 'sizes' => $grifes_sizes, 'loading' => 'lazy', 'alt' => '', 'aria-hidden' => 'true' ) );
			}
			?>
			<div class="gl-card__badges">
				<?php if ( ! $grifes_in ) : ?>
					<span class="gl-badge gl-badge--muted"><?php esc_html_e( 'Esgotado', 'grifes-luxe' ); ?></span>
				<?php elseif ( $product->is_on_sale() ) : ?>
					<?php echo apply_filters( 'woocommerce_sale_flash', '', get_post( $product->get_id() ), $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</div>
			<span class="gl-card__cta" aria-hidden="true"><?php echo $product->is_type( 'variable' ) ? esc_html__( 'Ver opções', 'grifes-luxe' ) : esc_html__( 'Ver detalhes', 'grifes-luxe' ); ?></span>
		</div>
		<div class="gl-card__body">
			<?php
			do_action( 'woocommerce_before_shop_loop_item_title' );
			do_action( 'woocommerce_shop_loop_item_title' ); // Brand (Grifes Core) + title.
			do_action( 'woocommerce_after_shop_loop_item_title' );
			?>
			<span class="gl-card__price price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
		</div>
	</a>
	<?php do_action( 'woocommerce_after_shop_loop_item' ); ?>
</li>
