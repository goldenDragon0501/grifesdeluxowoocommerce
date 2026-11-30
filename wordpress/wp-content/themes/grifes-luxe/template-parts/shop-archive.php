<?php
/**
 * Product archive: shop, category, brand, tag and search results. Native WooCommerce loop.
 */

defined( 'ABSPATH' ) || exit;

$grifes_term   = is_tax() ? get_queried_object() : null;
$grifes_depts  = grifes_luxe_departments();
$grifes_brands = grifes_luxe_brands();
$grifes_dept   = isset( $_GET['departamento'] ) ? sanitize_key( wp_unslash( $_GET['departamento'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$grifes_title  = woocommerce_page_title( false );
foreach ( $grifes_depts as $d ) {
	if ( $d['key'] === $grifes_dept ) {
		$grifes_title = $d['label'];
	}
}
if ( is_search() ) {
	/* translators: %s: search query */
	$grifes_title = sprintf( __( 'Resultados para “%s”', 'grifes-luxe' ), get_search_query() );
}
$grifes_eyebrow = __( 'Coleção', 'grifes-luxe' );
if ( $grifes_term && 'product_brand' === $grifes_term->taxonomy ) {
	$grifes_eyebrow = __( 'Marca', 'grifes-luxe' );
}
$grifes_total = (int) wc_get_loop_prop( 'total' );
$grifes_desc  = $grifes_term ? term_description( $grifes_term ) : '';

/** Is this term the current archive? */
$grifes_is_current = static fn( WP_Term $t ): bool => $grifes_term && (int) $grifes_term->term_id === (int) $t->term_id;
?>
<section class="gl-pagehead">
	<div class="gl-container">
		<?php grifes_luxe_breadcrumb(); ?>
		<p class="gl-eyebrow"><?php echo esc_html( $grifes_eyebrow ); ?></p>
		<h1 class="gl-pagehead__title"><?php echo esc_html( $grifes_title ); ?></h1>
		<?php if ( $grifes_desc ) : ?>
			<div class="gl-pagehead__desc"><?php echo wp_kses_post( $grifes_desc ); ?></div>
		<?php endif; ?>
	</div>
</section>

<div class="gl-container gl-shop">
	<aside class="gl-filters" id="gl-filters" aria-label="<?php esc_attr_e( 'Filtros', 'grifes-luxe' ); ?>">
		<div class="gl-filters__head">
			<p class="gl-filters__title"><?php esc_html_e( 'Filtrar', 'grifes-luxe' ); ?></p>
			<button class="gl-iconbtn gl-filters__close" type="button" data-gl-close="gl-filters">
				<?php echo grifes_luxe_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Fechar filtros', 'grifes-luxe' ); ?></span>
			</button>
		</div>

		<div class="gl-filters__group">
			<p class="gl-filters__label"><?php esc_html_e( 'Categorias', 'grifes-luxe' ); ?></p>
			<ul>
				<li><a href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"<?php echo ( is_shop() && ! $grifes_dept && ! is_search() ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Toda a coleção', 'grifes-luxe' ); ?></a></li>
				<?php foreach ( $grifes_depts as $d ) : ?>
					<li><a href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $grifes_dept === $d['key'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $d['label'] ); ?> <small><?php echo (int) $d['count']; ?></small></a>
						<ul>
							<?php foreach ( $d['categories'] as $c ) : ?>
								<li><a href="<?php echo esc_url( get_term_link( $c ) ); ?>"<?php echo $grifes_is_current( $c ) ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $c->name ); ?> <small><?php echo (int) ( function_exists( 'grifes_core_category_product_count' ) ? grifes_core_category_product_count( $c ) : $c->count ); ?></small></a></li>
							<?php endforeach; ?>
						</ul>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<?php if ( $grifes_brands ) : ?>
			<div class="gl-filters__group">
				<p class="gl-filters__label"><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?></p>
				<ul>
					<?php foreach ( $grifes_brands as $b ) : ?>
						<li><a href="<?php echo esc_url( get_term_link( $b ) ); ?>"<?php echo $grifes_is_current( $b ) ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $b->name ); ?> <small><?php echo (int) $b->count; ?></small></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</aside>
	<div class="gl-filters__backdrop" data-gl-close="gl-filters" hidden></div>

	<div class="gl-shop__main">
		<?php do_action( 'woocommerce_before_main_content' ); ?>
		<div class="gl-toolbar">
			<button class="gl-btn gl-btn--ghost gl-btn--sm gl-toolbar__filter" type="button" aria-controls="gl-filters" aria-expanded="false" data-gl-open="gl-filters">
				<?php echo grifes_luxe_icon( 'filter', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Filtrar', 'grifes-luxe' ); ?>
			</button>
			<p class="gl-toolbar__count">
				<?php
				/* translators: %d: number of products */
				printf( esc_html( _n( '%d peça', '%d peças', $grifes_total, 'grifes-luxe' ) ), (int) $grifes_total );
				?>
			</p>
			<?php
			if ( woocommerce_product_loop() ) {
				woocommerce_catalog_ordering();
			}
			?>
		</div>
		<?php
		if ( woocommerce_product_loop() ) {
			wc_print_notices();
			woocommerce_product_loop_start();
			if ( wc_get_loop_prop( 'total' ) ) {
				while ( have_posts() ) {
					the_post();
					do_action( 'woocommerce_shop_loop' );
					wc_get_template_part( 'content', 'product' );
				}
			}
			woocommerce_product_loop_end();
			woocommerce_pagination();
		} else {
			?>
			<div class="gl-empty">
				<p class="gl-empty__title"><?php esc_html_e( 'Nenhuma peça encontrada.', 'grifes-luxe' ); ?></p>
				<a class="gl-btn" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver toda a coleção', 'grifes-luxe' ); ?></a>
			</div>
			<?php
		}
		do_action( 'woocommerce_after_main_content' );
		?>
	</div>
</div>
