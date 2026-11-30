<?php
/**
 * 404.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="gl-empty gl-empty--page gl-container">
	<p class="gl-eyebrow">404</p>
	<h1 class="gl-pagehead__title"><?php esc_html_e( 'Página não encontrada', 'grifes-luxe' ); ?></h1>
	<p><?php esc_html_e( 'A página que você procura não existe ou foi movida.', 'grifes-luxe' ); ?></p>
	<a class="gl-btn" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver a coleção', 'grifes-luxe' ); ?></a>
</section>
<?php
get_footer();
