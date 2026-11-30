<?php
/**
 * WooCommerce pages (product archives and single products). Overrides the parent's woocommerce.php.
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( is_singular( 'product' ) ) {
	get_template_part( 'template-parts/shop', 'single' );
} else {
	get_template_part( 'template-parts/shop', 'archive' );
}

get_footer();
