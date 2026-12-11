<?php
/**
 * Product archive: shop, department/group (?departamento=&grupo=), category, brand, tag and search.
 * Native WooCommerce loop; the vertical sidebar handles navigation, chips handle quick filtering.
 */

defined( 'ABSPATH' ) || exit;

$grifes_term   = is_tax() ? get_queried_object() : null;
$grifes_depts  = grifes_luxe_departments();
$grifes_brands = grifes_luxe_brands();
$grifes_sel    = function_exists( 'grifes_core_current_selection' ) ? grifes_core_current_selection() : null;

// The shop page doubles as the home page (its title is "Início"), so the full archive gets its own heading.
$grifes_is_brand = $grifes_term && 'product_brand' === $grifes_term->taxonomy;
$grifes_title    = $grifes_sel ? $grifes_sel['label'] : ( is_shop() ? __( 'Toda a coleção', 'grifes-luxe' ) : woocommerce_page_title( false ) );
$grifes_eyebrow  = __( 'Coleção', 'grifes-luxe' );
if ( is_search() ) {
	/* translators: %s: search query */
	$grifes_title   = sprintf( __( 'Resultados para “%s”', 'grifes-luxe' ), get_search_query() );
	$grifes_eyebrow = __( 'Busca', 'grifes-luxe' );
} elseif ( $grifes_is_brand ) {
	// Brand page, optionally limited to one department (e.g. "Bolsas" › "Chanel").
	$grifes_title   = $grifes_term->name;
	$grifes_eyebrow = $grifes_sel ? $grifes_sel['label'] : __( 'Marca', 'grifes-luxe' );
}
$grifes_total = (int) wc_get_loop_prop( 'total' );
$grifes_desc  = $grifes_term ? term_description( $grifes_term ) : '';

// Chips: all, groups of the active (or only) department, brands.
$grifes_chips = array(
	array(
		'label'   => __( 'Toda a coleção', 'grifes-luxe' ),
		'url'     => grifes_luxe_shop_url(),
		'current' => is_shop() && ! $grifes_sel && ! is_search(),
	),
);
if ( $grifes_sel ) { // the selected department's chips come first
	usort( $grifes_depts, static fn( $a, $b ) => (int) ( $b['key'] === $grifes_sel['dept'] ) - (int) ( $a['key'] === $grifes_sel['dept'] ) );
}
foreach ( $grifes_depts as $d ) {
	if ( ! $d['groups'] ) {
		$grifes_chips[] = array( 'label' => $d['label'], 'url' => $d['url'], 'current' => $grifes_sel && $grifes_sel['dept'] === $d['key'] );
		continue;
	}
	foreach ( $d['groups'] as $g ) {
		$grifes_chips[] = array( 'label' => $g['label'], 'url' => $g['url'], 'current' => $grifes_sel && $grifes_sel['group'] === $g['key'] );
	}
}
// Brand chips: only the selected department's brands (links stay inside that department), else every brand.
$grifes_chip_brands = $grifes_sel ? grifes_luxe_department_brands( $grifes_sel['dept'] ) : $grifes_brands;
foreach ( $grifes_chip_brands as $b ) {
	$grifes_chips[] = array(
		'label'   => $b->name,
		'url'     => $grifes_sel ? grifes_luxe_department_brand_url( $b, $grifes_sel['dept'] ) : get_term_link( $b ),
		'current' => $grifes_term && (int) $grifes_term->term_id === (int) $b->term_id,
		'brand'   => true,
	);
}
?>
<section class="gl-pagehead gl-pagehead--stage">
	<?php grifes_luxe_stage( 'head', $grifes_title ); ?>
	<div class="gl-wrap gl-pagehead__inner">
		<?php grifes_luxe_breadcrumb(); ?>
		<p class="gl-eyebrow gl-eyebrow--gold"><?php echo esc_html( $grifes_eyebrow ); ?></p>
		<h1 class="gl-pagehead__title"><?php echo esc_html( $grifes_title ); ?></h1>
		<?php if ( $grifes_desc ) : ?>
			<div class="gl-pagehead__desc"><?php echo wp_kses_post( $grifes_desc ); ?></div>
		<?php endif; ?>
	</div>
</section>

<div class="gl-wrap gl-shop">
	<?php do_action( 'woocommerce_before_main_content' ); ?>
	<nav class="gl-chips" aria-label="<?php esc_attr_e( 'Filtrar coleção', 'grifes-luxe' ); ?>">
		<?php foreach ( $grifes_chips as $c ) : ?>
			<a class="gl-chip<?php echo ! empty( $c['brand'] ) ? ' gl-chip--brand' : ''; ?>" href="<?php echo esc_url( is_wp_error( $c['url'] ) ? grifes_luxe_shop_url() : $c['url'] ); ?>"<?php echo $c['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $c['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>

	<div class="gl-toolbar">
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
			<a class="gl-btn gl-btn--emerald" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver toda a coleção', 'grifes-luxe' ); ?></a>
		</div>
		<?php
	}
	do_action( 'woocommerce_after_main_content' );
	?>
</div>
