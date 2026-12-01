<?php
/**
 * Closes the main column, full-width footer, favourites drawer.
 */

defined( 'ABSPATH' ) || exit;

$grifes_departments = grifes_luxe_departments();
$grifes_brands      = grifes_luxe_brands();
$grifes_help        = array_filter(
	array(
		__( 'Sobre nós', 'grifes-luxe' )                      => grifes_luxe_page_url( 'sobre' ),
		__( 'Fale Conosco', 'grifes-luxe' )                   => grifes_luxe_page_url( 'contato' ),
		__( 'Política de Trocas e Devoluções', 'grifes-luxe' ) => grifes_luxe_page_url( 'politica-de-trocas' ),
		__( 'Minha Conta', 'grifes-luxe' )                    => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '',
	)
);
?>
	</main>
</div><!-- .gl-layout -->

<footer class="gl-footer">
	<div class="gl-footer__grid">
		<div class="gl-footer__brand">
			<a class="gl-footer__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo grifes_luxe_logo( 'gl-footer__logo-img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<?php if ( get_bloginfo( 'description' ) ) : ?>
				<p class="gl-footer__tagline"><?php bloginfo( 'description' ); ?></p>
			<?php endif; ?>
		</div>
		<div class="gl-footer__col">
			<p class="gl-footer__title"><?php esc_html_e( 'Coleção', 'grifes-luxe' ); ?></p>
			<ul>
				<?php foreach ( $grifes_departments as $dept ) : ?>
					<?php
					if ( ! empty( $dept['upcoming'] ) ) {
						continue;
					}
					?>
					<?php foreach ( $dept['groups'] as $g ) : ?>
						<li><a href="<?php echo esc_url( $g['url'] ); ?>"><?php echo esc_html( $g['label'] ); ?></a></li>
					<?php endforeach; ?>
				<?php endforeach; ?>
				<li><a href="<?php echo esc_url( grifes_luxe_shop_url( array( 'orderby' => 'date' ) ) ); ?>"><?php esc_html_e( 'Novidades', 'grifes-luxe' ); ?></a></li>
				<li><a href="<?php echo esc_url( grifes_luxe_shop_url( array( 'colecao' => 'promocoes' ) ) ); ?>"><?php esc_html_e( 'Promoções', 'grifes-luxe' ); ?></a></li>
			</ul>
		</div>
		<?php if ( $grifes_brands ) : ?>
			<div class="gl-footer__col">
				<p class="gl-footer__title"><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?></p>
				<ul>
					<?php foreach ( $grifes_brands as $brand ) : ?>
						<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"><?php echo esc_html( $brand->name ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<div class="gl-footer__col">
			<p class="gl-footer__title"><?php esc_html_e( 'Atendimento', 'grifes-luxe' ); ?></p>
			<ul>
				<?php foreach ( $grifes_help as $label => $url ) : ?>
					<li><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<div class="gl-footer__col">
			<p class="gl-footer__title"><?php esc_html_e( 'Pagamento', 'grifes-luxe' ); ?></p>
			<ul class="gl-footer__pay">
				<li><?php echo grifes_luxe_icon( 'pix', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Pix', 'grifes-luxe' ); ?></li>
				<li><?php echo grifes_luxe_icon( 'card', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Cartão de crédito', 'grifes-luxe' ); ?></li>
				<li><?php echo grifes_luxe_icon( 'tag', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Boleto', 'grifes-luxe' ); ?></li>
				<li><?php echo grifes_luxe_icon( 'shield', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Mercado Pago', 'grifes-luxe' ); ?></li>
			</ul>
		</div>
	</div>
	<div class="gl-footer__bottom">
		<p>&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
		<p><a class="gl-footer__intro" href="<?php echo esc_url( add_query_arg( 'intro', '1', home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Ver introdução', 'grifes-luxe' ); ?></a></p>
	</div>
</footer>

<aside class="gl-favs" id="gl-favs" aria-label="<?php esc_attr_e( 'Favoritos', 'grifes-luxe' ); ?>" hidden>
	<div class="gl-favs__backdrop" data-gl-close="gl-favs"></div>
	<div class="gl-favs__panel" role="dialog" aria-modal="true" aria-labelledby="gl-favs-title">
		<div class="gl-favs__head">
			<p class="gl-favs__title" id="gl-favs-title"><?php echo grifes_luxe_icon( 'heart', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Favoritos', 'grifes-luxe' ); ?></p>
			<button class="gl-iconbtn" type="button" data-gl-close="gl-favs">
				<?php echo grifes_luxe_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Fechar favoritos', 'grifes-luxe' ); ?></span>
			</button>
		</div>
		<div class="gl-favs__body" data-gl-favs-list>
			<p class="gl-favs__empty"><?php esc_html_e( 'Toque no coração de uma peça para guardá-la aqui.', 'grifes-luxe' ); ?></p>
		</div>
	</div>
</aside>

<?php wp_footer(); ?>
</body>
</html>
