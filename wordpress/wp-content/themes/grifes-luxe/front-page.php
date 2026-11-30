<?php
/**
 * Editorial home. Every product, image, price, brand and category shown here is read live from
 * WooCommerce; copy comes from the client's existing pages and site tagline.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$grifes_hero   = function_exists( 'grifes_core_hero_products' ) ? grifes_core_hero_products( 4 ) : array();
$grifes_new    = function_exists( 'grifes_core_showcase_products' ) ? grifes_core_showcase_products( 8 ) : array();
$grifes_depts  = grifes_luxe_departments();
$grifes_brands = grifes_luxe_brands();
$grifes_cats   = array();
foreach ( $grifes_depts as $d ) {
	foreach ( $d['categories'] as $c ) {
		$grifes_cats[] = $c;
	}
}
?>

<?php if ( $grifes_hero ) : ?>
<section class="gl-hero" data-gl-carousel aria-roledescription="carousel" aria-label="<?php esc_attr_e( 'Destaques', 'grifes-luxe' ); ?>">
	<div class="gl-hero__track">
		<?php
		foreach ( $grifes_hero as $i => $p ) :
			$brand = function_exists( 'grifes_core_product_brand' ) ? grifes_core_product_brand( $p ) : '';
			$gal   = $p->get_gallery_image_ids();
			?>
			<article class="gl-hero__slide<?php echo 0 === $i ? ' is-active' : ''; ?>" aria-roledescription="slide" aria-label="<?php echo esc_attr( sprintf( '%d / %d', $i + 1, count( $grifes_hero ) ) ); ?>"<?php echo 0 === $i ? '' : ' aria-hidden="true"'; ?>>
				<div class="gl-hero__copy">
					<p class="gl-eyebrow"><?php echo esc_html( $brand ? $brand : get_bloginfo( 'name' ) ); ?></p>
					<?php if ( 0 === $i ) : ?>
						<h1 class="gl-hero__title"><?php echo esc_html( $p->get_name() ); ?></h1>
					<?php else : ?>
						<h2 class="gl-hero__title"><?php echo esc_html( $p->get_name() ); ?></h2>
					<?php endif; ?>
					<p class="gl-hero__price"><?php echo wp_kses_post( $p->get_price_html() ); ?></p>
					<div class="gl-hero__ctas">
						<a class="gl-btn" href="<?php echo esc_url( $p->get_permalink() ); ?>"<?php echo 0 === $i ? '' : ' tabindex="-1"'; ?>><?php esc_html_e( 'Ver a peça', 'grifes-luxe' ); ?></a>
						<a class="gl-btn gl-btn--ghost" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"<?php echo 0 === $i ? '' : ' tabindex="-1"'; ?>><?php esc_html_e( 'Ver coleção', 'grifes-luxe' ); ?></a>
					</div>
				</div>
				<div class="gl-hero__media">
					<a class="gl-hero__main" href="<?php echo esc_url( $p->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
						<?php
						echo wp_get_attachment_image(
							$p->get_image_id(),
							'large',
							false,
							array(
								'loading'       => 0 === $i ? 'eager' : 'lazy',
								'fetchpriority' => 0 === $i ? 'high' : 'auto',
								'sizes'         => '(max-width: 900px) 100vw, 50vw',
								'alt'           => $p->get_name(),
							)
						);
						?>
					</a>
					<?php if ( ! empty( $gal[0] ) ) : ?>
						<div class="gl-hero__detail" aria-hidden="true">
							<?php echo wp_get_attachment_image( $gal[0], 'medium_large', false, array( 'loading' => 'lazy', 'sizes' => '240px', 'alt' => '' ) ); ?>
						</div>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<?php if ( count( $grifes_hero ) > 1 ) : ?>
		<div class="gl-container gl-hero__controls">
			<div class="gl-hero__dots" role="tablist">
				<?php foreach ( $grifes_hero as $i => $p ) : ?>
					<button type="button" class="gl-hero__dot<?php echo 0 === $i ? ' is-active' : ''; ?>" data-gl-goto="<?php echo (int) $i; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: slide number */ __( 'Ir para o slide %d', 'grifes-luxe' ), $i + 1 ) ); ?>"<?php echo 0 === $i ? ' aria-current="true"' : ''; ?>><span></span></button>
				<?php endforeach; ?>
			</div>
			<div class="gl-hero__arrows">
				<button type="button" class="gl-iconbtn gl-iconbtn--ring" data-gl-prev aria-label="<?php esc_attr_e( 'Anterior', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-l', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<button type="button" class="gl-iconbtn gl-iconbtn--ring" data-gl-next aria-label="<?php esc_attr_e( 'Próximo', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-r', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
			</div>
		</div>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php if ( $grifes_cats ) : ?>
<section class="gl-section gl-container">
	<?php grifes_luxe_section_head( __( 'Coleção', 'grifes-luxe' ), __( 'Escolha sua categoria', 'grifes-luxe' ), grifes_luxe_shop_url(), __( 'Ver toda a coleção', 'grifes-luxe' ) ); ?>
	<div class="gl-cats gl-cats--<?php echo (int) min( 4, count( $grifes_cats ) ); ?>">
		<?php
		foreach ( $grifes_cats as $cat ) :
			$img = function_exists( 'grifes_core_category_image_id' ) ? grifes_core_category_image_id( $cat ) : 0;
			$n   = function_exists( 'grifes_core_category_product_count' ) ? grifes_core_category_product_count( $cat ) : (int) $cat->count;
			?>
			<a class="gl-cat" href="<?php echo esc_url( get_term_link( $cat ) ); ?>">
				<div class="gl-cat__media">
					<?php echo $img ? wp_get_attachment_image( $img, 'medium_large', false, array( 'loading' => 'lazy', 'sizes' => '(max-width: 600px) 100vw, (max-width: 1100px) 50vw, 33vw', 'alt' => '' ) ) : ''; ?>
				</div>
				<div class="gl-cat__label">
					<h3><?php echo esc_html( $cat->name ); ?></h3>
					<span>
						<?php
						/* translators: %d: number of products */
						printf( esc_html( _n( '%d peça', '%d peças', $n, 'grifes-luxe' ) ), (int) $n );
						?>
						<?php echo grifes_luxe_icon( 'arrow-r', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</span>
				</div>
			</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>

<?php if ( $grifes_new ) : ?>
<section class="gl-section gl-container">
	<?php grifes_luxe_section_head( __( 'Recém-chegados', 'grifes-luxe' ), __( 'Novidades', 'grifes-luxe' ), grifes_luxe_shop_url( array( 'orderby' => 'date' ) ), __( 'Ver tudo', 'grifes-luxe' ) ); ?>
	<?php
	wc_setup_loop( array( 'columns' => 4, 'name' => 'grifes-home-new' ) );
	woocommerce_product_loop_start();
	foreach ( $grifes_new as $p ) {
		$GLOBALS['post'] = get_post( $p->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );
		wc_get_template_part( 'content', 'product' );
	}
	woocommerce_product_loop_end();
	wp_reset_postdata();
	wc_reset_loop();
	?>
</section>
<?php endif; ?>

<section class="gl-values">
	<div class="gl-container gl-values__grid">
		<div class="gl-values__intro">
			<p class="gl-eyebrow gl-eyebrow--light"><?php bloginfo( 'name' ); ?></p>
			<?php /* Client copy from the original home page. */ ?>
			<p class="gl-values__statement"><?php esc_html_e( 'Elegância selecionada para mulheres e homens.', 'grifes-luxe' ); ?></p>
		</div>
		<ul class="gl-values__list">
			<li><?php echo grifes_luxe_icon( 'tag', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><strong><?php esc_html_e( 'Originais', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Com tags, QR code interno e dust bag da marca.', 'grifes-luxe' ); ?></span></li>
			<li><?php echo grifes_luxe_icon( 'shield', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><strong><?php esc_html_e( 'Compra segura', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Pagamento processado pelo Mercado Pago.', 'grifes-luxe' ); ?></span></li>
			<li><?php echo grifes_luxe_icon( 'chat', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><strong><?php esc_html_e( 'Atendimento', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Personalizado para ajudar na sua escolha.', 'grifes-luxe' ); ?></span></li>
		</ul>
	</div>
</section>

<?php
// One rail per non-empty category (real products only).
foreach ( $grifes_cats as $cat ) :
	$rail = function_exists( 'grifes_core_showcase_products' ) ? grifes_core_showcase_products( 10, array( 'category' => array( $cat->slug ) ) ) : array();
	if ( count( $rail ) < 3 ) {
		continue;
	}
	?>
	<section class="gl-section gl-container gl-rail" data-gl-rail>
		<header class="gl-section__head">
			<div>
				<p class="gl-eyebrow"><?php esc_html_e( 'Seleção', 'grifes-luxe' ); ?></p>
				<h2 class="gl-section__title"><?php echo esc_html( $cat->name ); ?></h2>
			</div>
			<div class="gl-rail__nav">
				<a class="gl-link-arrow" href="<?php echo esc_url( get_term_link( $cat ) ); ?>"><?php esc_html_e( 'Ver todas', 'grifes-luxe' ); ?><?php echo grifes_luxe_icon( 'arrow-r', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
				<button type="button" class="gl-iconbtn gl-iconbtn--ring" data-gl-rail-prev aria-label="<?php esc_attr_e( 'Anterior', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-l', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<button type="button" class="gl-iconbtn gl-iconbtn--ring" data-gl-rail-next aria-label="<?php esc_attr_e( 'Próximo', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-r', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
			</div>
		</header>
		<?php
		wc_setup_loop( array( 'columns' => 4, 'name' => 'grifes-rail' ) );
		echo '<ul class="products gl-rail__track">';
		foreach ( $rail as $p ) {
			$GLOBALS['post'] = get_post( $p->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $GLOBALS['post'] );
			wc_get_template_part( 'content', 'product' );
		}
		echo '</ul>';
		wp_reset_postdata();
		wc_reset_loop();
		?>
	</section>
<?php endforeach; ?>

<?php if ( $grifes_brands ) : ?>
<section class="gl-section gl-container gl-brands">
	<p class="gl-eyebrow gl-brands__eyebrow"><?php esc_html_e( 'Marcas na loja', 'grifes-luxe' ); ?></p>
	<ul class="gl-brands__list">
		<?php foreach ( $grifes_brands as $brand ) : ?>
			<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"><?php echo esc_html( $brand->name ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>

<?php
get_footer();
