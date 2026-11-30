<?php
/**
 * Single product layout. Content comes from WooCommerce's own single-product templates/hooks.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="gl-container gl-single">
	<?php grifes_luxe_breadcrumb(); ?>
	<?php
	do_action( 'woocommerce_before_main_content' );
	while ( have_posts() ) {
		the_post();
		wc_get_template_part( 'content', 'single-product' );
	}
	do_action( 'woocommerce_after_main_content' );
	?>
</div>
