<?php
/**
 * Pages. Cart, checkout and account pages get a wide layout; content pages a reading column.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$grifes_is_commerce = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );

// Display headings for WooCommerce pages (their stored titles are in English: "Cart", "Checkout", "My account").
$grifes_heading = '';
if ( $grifes_is_commerce ) {
	if ( is_cart() ) {
		$grifes_heading = __( 'Sacola', 'grifes-luxe' );
	} elseif ( is_checkout() && is_wc_endpoint_url( 'order-received' ) ) {
		$grifes_heading = __( 'Pedido recebido', 'grifes-luxe' );
	} elseif ( is_checkout() ) {
		$grifes_heading = __( 'Finalizar compra', 'grifes-luxe' );
	} else {
		$grifes_heading = __( 'Minha conta', 'grifes-luxe' );
	}
}

while ( have_posts() ) :
	the_post();
	?>
	<section class="gl-pagehead<?php echo $grifes_is_commerce ? ' gl-pagehead--compact' : ''; ?> gl-pagehead--stage">
		<?php grifes_luxe_stage( 'head', $grifes_heading ? $grifes_heading : get_the_title() ); ?>
		<div class="gl-container gl-pagehead__inner">
			<?php
			if ( ! $grifes_is_commerce ) {
				grifes_luxe_breadcrumb();
			}
			?>
			<h1 class="gl-pagehead__title"><?php echo $grifes_heading ? esc_html( $grifes_heading ) : esc_html( get_the_title() ); ?></h1>
		</div>
	</section>
	<article id="post-<?php the_ID(); ?>" <?php post_class( $grifes_is_commerce ? 'gl-container gl-commerce' : 'gl-container gl-prose' ); ?>>
		<?php the_content(); ?>
		<?php wp_link_pages(); ?>
	</article>
	<?php
endwhile;

get_footer();
