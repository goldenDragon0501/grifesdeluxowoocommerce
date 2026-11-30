<?php
/**
 * Home: cinematic hero → benefits bar → collection banners → product showcase → statement → brands.
 * Every product, photo, price, brand and category is read live from WooCommerce; copy comes from
 * the client's own pages and site tagline.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$grifes_hero   = function_exists( 'grifes_core_hero_products' ) ? grifes_core_hero_products( 4 ) : array();
$grifes_depts  = grifes_luxe_departments();
$grifes_brands = grifes_luxe_brands();

// Visual groups (e.g. Jaquetas Femininas / Masculinas / Esqui) – or the department itself if it has none.
$grifes_banners = array();
foreach ( $grifes_depts as $d ) {
	if ( $d['groups'] ) {
		foreach ( $d['groups'] as $g ) {
			$grifes_banners[] = $g + array( 'dept' => $d['label'] );
		}
	} else {
		$grifes_banners[] = array( 'key' => $d['key'], 'label' => $d['label'], 'short' => $d['label'], 'url' => $d['url'], 'count' => $d['count'], 'image' => $d['image'], 'dept' => $d['label'] );
	}
}

// Showcase: newest products, tagged with the groups they belong to (for the tab filter).
$grifes_show   = function_exists( 'grifes_core_showcase_products' ) ? grifes_core_showcase_products( 12 ) : array();
$grifes_groupof = array();
foreach ( $grifes_banners as $b ) {
	$dept_key = '';
	foreach ( $grifes_depts as $d ) {
		foreach ( $d['groups'] as $g ) {
			if ( $g['key'] === $b['key'] ) {
				$dept_key = $d['key'];
			}
		}
	}
	$map  = function_exists( 'grifes_core_department_map' ) ? grifes_core_department_map() : array();
	$slugs = ( $dept_key && isset( $map[ $dept_key ]['groups'][ $b['key'] ] ) ) ? $map[ $dept_key ]['groups'][ $b['key'] ]['slugs'] : array();
	foreach ( ( $slugs && function_exists( 'grifes_core_product_ids_in' ) ) ? grifes_core_product_ids_in( $slugs ) : array() as $pid ) {
		$grifes_groupof[ $pid ][] = $b['key'];
	}
}
?>

<?php if ( $grifes_hero ) : ?>
<section class="gl-hero" data-gl-carousel aria-roledescription="carousel" aria-label="<?php esc_attr_e( 'Destaques', 'grifes-luxe' ); ?>">
	<?php
	foreach ( $grifes_hero as $i => $p ) :
		$brand = function_exists( 'grifes_core_product_brand' ) ? grifes_core_product_brand( $p ) : '';
		$gal   = $p->get_gallery_image_ids();
		$first = 0 === $i;
		?>
		<article class="gl-hero__slide<?php echo $first ? ' is-active' : ''; ?>" aria-roledescription="slide" aria-label="<?php echo esc_attr( sprintf( '%d / %d', $i + 1, count( $grifes_hero ) ) ); ?>"<?php echo $first ? '' : ' aria-hidden="true"'; ?>>
			<div class="gl-hero__backdrop" aria-hidden="true">
				<?php echo wp_get_attachment_image( $p->get_image_id(), 'medium_large', false, array( 'loading' => $first ? 'eager' : 'lazy', 'alt' => '', 'sizes' => '50vw' ) ); ?>
			</div>
			<div class="gl-hero__inner">
				<div class="gl-hero__copy">
					<p class="gl-eyebrow gl-eyebrow--gold"><?php echo esc_html( $brand ? $brand : get_bloginfo( 'name' ) ); ?></p>
					<?php if ( $first ) : ?>
						<h1 class="gl-hero__title"><?php echo esc_html( $p->get_name() ); ?></h1>
					<?php else : ?>
						<h2 class="gl-hero__title"><?php echo esc_html( $p->get_name() ); ?></h2>
					<?php endif; ?>
					<div class="gl-hero__price price"><?php echo wp_kses_post( $p->get_price_html() ); ?></div>
					<div class="gl-hero__ctas">
						<a class="gl-btn gl-btn--gold" href="<?php echo esc_url( $p->get_permalink() ); ?>"<?php echo $first ? '' : ' tabindex="-1"'; ?>><?php esc_html_e( 'Ver a peça', 'grifes-luxe' ); ?></a>
						<a class="gl-btn gl-btn--line" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"<?php echo $first ? '' : ' tabindex="-1"'; ?>><?php esc_html_e( 'Ver coleção', 'grifes-luxe' ); ?></a>
					</div>
				</div>
				<div class="gl-hero__media">
					<a class="gl-hero__frame" href="<?php echo esc_url( $p->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
						<?php
						echo wp_get_attachment_image(
							$p->get_image_id(),
							'large',
							false,
							array(
								'loading'       => $first ? 'eager' : 'lazy',
								'fetchpriority' => $first ? 'high' : 'auto',
								'sizes'         => '(max-width: 1023px) 90vw, 40vw',
								'alt'           => $p->get_name(),
							)
						);
						?>
					</a>
					<?php if ( ! empty( $gal[0] ) ) : ?>
						<div class="gl-hero__detail" aria-hidden="true">
							<?php echo wp_get_attachment_image( $gal[0], 'medium', false, array( 'loading' => 'lazy', 'alt' => '' ) ); ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</article>
	<?php endforeach; ?>

	<?php if ( count( $grifes_hero ) > 1 ) : ?>
		<div class="gl-hero__controls">
			<div class="gl-hero__dots">
				<?php foreach ( $grifes_hero as $i => $p ) : ?>
					<button type="button" class="gl-hero__dot<?php echo 0 === $i ? ' is-active' : ''; ?>" data-gl-goto="<?php echo (int) $i; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: slide number */ __( 'Ir para o slide %d', 'grifes-luxe' ), $i + 1 ) ); ?>"<?php echo 0 === $i ? ' aria-current="true"' : ''; ?>><span></span></button>
				<?php endforeach; ?>
			</div>
			<p class="gl-hero__counter" aria-hidden="true"><span data-gl-current>01</span> / <?php echo esc_html( sprintf( '%02d', count( $grifes_hero ) ) ); ?></p>
			<div class="gl-hero__arrows">
				<button type="button" class="gl-iconbtn gl-iconbtn--gold" data-gl-prev aria-label="<?php esc_attr_e( 'Anterior', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-l', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<button type="button" class="gl-iconbtn gl-iconbtn--gold" data-gl-next aria-label="<?php esc_attr_e( 'Próximo', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-r', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
			</div>
		</div>
	<?php endif; ?>
</section>
<?php endif; ?>

<section class="gl-benefits" aria-label="<?php esc_attr_e( 'Vantagens', 'grifes-luxe' ); ?>">
	<?php /* Wording from the client's pages: home, "Sobre", "Política de Trocas". */ ?>
	<ul class="gl-wrap gl-benefits__list">
		<li><?php echo grifes_luxe_icon( 'tag', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Produtos originais', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Com tags, QR code interno e dust bag', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'shield', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Compra segura', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Pagamento pelo Mercado Pago', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'return', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Trocas em até 7 dias', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Após o recebimento', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'chat', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Atendimento', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Personalizado para a sua escolha', 'grifes-luxe' ); ?></span></div></li>
	</ul>
</section>

<?php if ( $grifes_banners ) : ?>
<section class="gl-section gl-wrap">
	<?php grifes_luxe_section_head( __( 'Coleções', 'grifes-luxe' ), __( 'Escolha sua categoria', 'grifes-luxe' ), grifes_luxe_shop_url(), __( 'Ver toda a coleção', 'grifes-luxe' ) ); ?>
	<div class="gl-banners gl-banners--<?php echo (int) min( 3, count( $grifes_banners ) ); ?>">
		<?php foreach ( $grifes_banners as $n => $b ) : ?>
			<a class="gl-banner<?php echo 0 === $n ? ' gl-banner--lead' : ''; ?>" href="<?php echo esc_url( $b['url'] ); ?>">
				<div class="gl-banner__media">
					<?php echo $b['image'] ? wp_get_attachment_image( $b['image'], 'large', false, array( 'loading' => 'lazy', 'sizes' => '(max-width: 767px) 100vw, 50vw', 'alt' => '' ) ) : ''; ?>
				</div>
				<div class="gl-banner__label">
					<p class="gl-eyebrow gl-eyebrow--gold"><?php echo esc_html( $b['dept'] ); ?></p>
					<h3><?php echo esc_html( $b['short'] ); ?></h3>
					<span class="gl-banner__cta">
						<?php
						/* translators: %d: number of products */
						printf( esc_html( _n( 'Explorar %d peça', 'Explorar %d peças', $b['count'], 'grifes-luxe' ) ), (int) $b['count'] );
						?>
						<?php echo grifes_luxe_icon( 'arrow-r', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</span>
				</div>
			</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>

<?php if ( $grifes_show ) : ?>
<section class="gl-section gl-wrap gl-showcase" data-gl-showcase>
	<header class="gl-section__head">
		<div>
			<p class="gl-eyebrow"><?php esc_html_e( 'Recém-chegados', 'grifes-luxe' ); ?></p>
			<h2 class="gl-section__title"><?php esc_html_e( 'Vitrine', 'grifes-luxe' ); ?></h2>
		</div>
		<?php if ( count( $grifes_banners ) > 1 ) : ?>
			<div class="gl-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filtrar vitrine', 'grifes-luxe' ); ?>">
				<button type="button" class="gl-tab" role="tab" aria-selected="true" data-gl-filter=""><?php esc_html_e( 'Todos', 'grifes-luxe' ); ?></button>
				<?php foreach ( $grifes_banners as $b ) : ?>
					<button type="button" class="gl-tab" role="tab" aria-selected="false" data-gl-filter="<?php echo esc_attr( $b['key'] ); ?>"><?php echo esc_html( $b['short'] ); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</header>
	<?php
	wc_setup_loop( array( 'columns' => 4, 'name' => 'grifes-showcase' ) );
	woocommerce_product_loop_start();
	foreach ( $grifes_show as $p ) {
		$GLOBALS['post'] = get_post( $p->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['grifes_luxe_card_groups'] = $grifes_groupof[ $p->get_id() ] ?? array();
		wc_get_template_part( 'content', 'product' );
	}
	unset( $GLOBALS['grifes_luxe_card_groups'] );
	woocommerce_product_loop_end();
	wp_reset_postdata();
	wc_reset_loop();
	?>
	<p class="gl-showcase__more"><a class="gl-btn gl-btn--emerald" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver toda a coleção', 'grifes-luxe' ); ?></a></p>
</section>
<?php endif; ?>

<section class="gl-statement">
	<div class="gl-wrap gl-statement__inner">
		<p class="gl-eyebrow gl-eyebrow--gold"><?php bloginfo( 'name' ); ?></p>
		<?php /* Client copy from the original home page + site tagline. */ ?>
		<p class="gl-statement__text"><?php esc_html_e( 'Elegância selecionada para mulheres e homens.', 'grifes-luxe' ); ?></p>
		<?php if ( get_bloginfo( 'description' ) ) : ?>
			<p class="gl-statement__sub"><?php bloginfo( 'description' ); ?></p>
		<?php endif; ?>
	</div>
</section>

<?php if ( $grifes_brands ) : ?>
<section class="gl-section gl-wrap gl-brands">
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
