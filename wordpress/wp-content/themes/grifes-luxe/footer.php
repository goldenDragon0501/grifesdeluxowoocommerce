<?php
/**
 * Site footer (inside the shell, next to the sidebar on desktop).
 */

defined( 'ABSPATH' ) || exit;

$grifes_departments = grifes_luxe_departments();
$grifes_brands      = grifes_luxe_brands();
$grifes_help        = array_filter(
	array(
		__( 'Sobre nós', 'grifes-luxe' )                      => grifes_luxe_page_url( 'sobre' ),
		__( 'Contato', 'grifes-luxe' )                        => grifes_luxe_page_url( 'contato' ),
		__( 'Política de Trocas e Devoluções', 'grifes-luxe' ) => grifes_luxe_page_url( 'politica-de-trocas' ),
		__( 'Minha conta', 'grifes-luxe' )                    => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '',
	)
);
?>
	</main>

	<footer class="gl-footer">
		<div class="gl-wrap gl-footer__grid">
			<div class="gl-footer__brand">
				<a class="gl-wordmark gl-wordmark--footer" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span><?php esc_html_e( 'Grifes', 'grifes-luxe' ); ?></span><em><?php esc_html_e( 'de Luxo', 'grifes-luxe' ); ?></em></a>
				<?php if ( get_bloginfo( 'description' ) ) : ?>
					<p class="gl-footer__tagline"><?php bloginfo( 'description' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="gl-footer__col">
				<p class="gl-footer__title"><?php esc_html_e( 'Coleção', 'grifes-luxe' ); ?></p>
				<ul>
					<?php foreach ( $grifes_departments as $dept ) : ?>
						<?php foreach ( $dept['groups'] as $g ) : ?>
							<li><a href="<?php echo esc_url( $g['url'] ); ?>"><?php echo esc_html( $g['label'] ); ?></a></li>
						<?php endforeach; ?>
						<?php if ( ! $dept['groups'] ) : ?>
							<li><a href="<?php echo esc_url( $dept['url'] ); ?>"><?php echo esc_html( $dept['label'] ); ?></a></li>
						<?php endif; ?>
					<?php endforeach; ?>
					<li><a href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Toda a coleção', 'grifes-luxe' ); ?></a></li>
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
				<?php if ( has_nav_menu( 'grifes-footer-help' ) ) : ?>
					<?php wp_nav_menu( array( 'theme_location' => 'grifes-footer-help', 'container' => false, 'depth' => 1 ) ); ?>
				<?php else : ?>
					<ul>
						<?php foreach ( $grifes_help as $label => $url ) : ?>
							<li><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>

		<div class="gl-wrap gl-footer__bottom">
			<p>&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
			<p class="gl-footer__pay"><?php echo grifes_luxe_icon( 'shield', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Pagamento seguro via Mercado Pago', 'grifes-luxe' ); ?></p>
		</div>
	</footer>
</div><!-- .gl-shell -->

<?php wp_footer(); ?>
</body>
</html>
