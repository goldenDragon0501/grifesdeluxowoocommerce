<?php
/**
 * Shell: full-width announcement bar + header, then [permanent sidebar | main content].
 */

defined( 'ABSPATH' ) || exit;

$grifes_departments = grifes_luxe_departments();
$grifes_brands      = grifes_luxe_brands();
$grifes_contact     = grifes_luxe_page_url( 'contato' );
$grifes_account     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
$grifes_cart        = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
$grifes_count       = grifes_luxe_cart_count();
$grifes_sel         = function_exists( 'grifes_core_current_selection' ) ? grifes_core_current_selection() : null;
$grifes_is_home     = ! empty( $GLOBALS['grifes_luxe_is_home'] );
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$grifes_orderby     = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
$grifes_colecao     = isset( $_GET['colecao'] ) ? sanitize_key( wp_unslash( $_GET['colecao'] ) ) : '';
// phpcs:enable
$grifes_qo          = get_queried_object();
$grifes_term        = ( $grifes_qo instanceof WP_Term ) ? $grifes_qo : null;
$grifes_jackets_on  = ( $grifes_sel && 'jaquetas' === $grifes_sel['dept'] ) || ( $grifes_term && in_array( $grifes_term->taxonomy, array( 'product_cat', 'product_brand' ), true ) );

/** Sidebar link helper. */
$grifes_item = static function ( string $icon, string $label, string $url, bool $active ): void {
	printf(
		'<li><a class="gl-nav__link%s" href="%s"%s>%s<span>%s</span></a></li>',
		$active ? ' is-active' : '',
		esc_url( $url ),
		$active ? ' aria-current="page"' : '',
		grifes_luxe_icon( $icon, 19 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html( $label )
	);
};
$grifes_dept_icons = array( 'jaquetas' => 'hanger', 'bolsas' => 'handbag', 'oculos' => 'glasses' );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#062D24">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="gl-skip" href="#gl-main"><?php esc_html_e( 'Pular para o conteúdo', 'grifes-luxe' ); ?></a>

<?php /* Only benefits verified in the store's settings and policy pages. */ ?>
<div class="gl-announce" role="note">
	<ul class="gl-announce__list">
		<li><?php echo grifes_luxe_icon( 'shield', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Compra segura com Mercado Pago', 'grifes-luxe' ); ?></li>
		<li class="gl-announce__more"><?php echo grifes_luxe_icon( 'pix', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Pix, cartão de crédito e boleto', 'grifes-luxe' ); ?></li>
		<li class="gl-announce__more"><?php echo grifes_luxe_icon( 'return', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Trocas em até 7 dias', 'grifes-luxe' ); ?></li>
		<li class="gl-announce__more gl-announce__wide"><?php echo grifes_luxe_icon( 'tag', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Produtos originais com tags e QR code', 'grifes-luxe' ); ?></li>
	</ul>
</div>

<header class="gl-header" id="gl-header">
	<div class="gl-header__bar">
		<button class="gl-iconbtn gl-header__burger" type="button" aria-controls="gl-side" aria-expanded="false" data-gl-open="gl-side">
			<?php echo grifes_luxe_icon( 'menu', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Abrir menu', 'grifes-luxe' ); ?></span>
		</button>

		<a class="gl-header__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
			<?php if ( has_custom_logo() ) : ?>
				<?php echo wp_get_attachment_image( (int) get_theme_mod( 'custom_logo' ), 'medium', false, array( 'class' => 'gl-header__logo-img', 'alt' => get_bloginfo( 'name' ) ) ); ?>
			<?php else : ?>
				<span class="gl-wordmark"><span class="gl-wordmark__main"><?php esc_html_e( 'Grifes', 'grifes-luxe' ); ?></span><span class="gl-wordmark__sub"><?php esc_html_e( 'de Luxo', 'grifes-luxe' ); ?></span></span>
			<?php endif; ?>
		</a>

		<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="gl-search">
			<label class="screen-reader-text" for="gl-search-input"><?php esc_html_e( 'Buscar produtos', 'grifes-luxe' ); ?></label>
			<input id="gl-search-input" type="search" name="s" placeholder="<?php esc_attr_e( 'Busque por produtos, marcas ou coleções...', 'grifes-luxe' ); ?>" autocomplete="off" value="<?php echo esc_attr( get_search_query() ); ?>">
			<input type="hidden" name="post_type" value="product">
			<button type="submit" class="gl-search__btn">
				<?php echo grifes_luxe_icon( 'search', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Buscar', 'grifes-luxe' ); ?></span>
			</button>
		</form>

		<nav class="gl-actions" aria-label="<?php esc_attr_e( 'Conta e sacola', 'grifes-luxe' ); ?>">
			<?php if ( $grifes_account ) : ?>
				<a class="gl-action gl-action--account" href="<?php echo esc_url( $grifes_account ); ?>">
					<?php echo grifes_luxe_icon( 'user', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="gl-action__label"><?php echo is_user_logged_in() ? esc_html__( 'Minha Conta', 'grifes-luxe' ) : wp_kses_post( __( 'Minha Conta<small>Entrar</small>', 'grifes-luxe' ) ); ?></span>
				</a>
			<?php endif; ?>
			<button class="gl-action gl-action--favs" type="button" aria-controls="gl-favs" aria-expanded="false" data-gl-open="gl-favs">
				<span class="gl-action__icon">
					<?php echo grifes_luxe_icon( 'heart', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="gl-count gl-fav-count is-empty" aria-hidden="true">0</span>
				</span>
				<span class="gl-action__label"><?php esc_html_e( 'Favoritos', 'grifes-luxe' ); ?></span>
			</button>
			<?php if ( $grifes_cart ) : ?>
				<a class="gl-action gl-action--cart" href="<?php echo esc_url( $grifes_cart ); ?>">
					<span class="gl-action__icon">
						<?php echo grifes_luxe_icon( 'bag', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="gl-count gl-cart-count<?php echo $grifes_count ? '' : ' is-empty'; ?>"><?php echo (int) $grifes_count; ?></span>
					</span>
					<span class="gl-action__label"><?php esc_html_e( 'Sacola', 'grifes-luxe' ); ?></span>
				</a>
			<?php endif; ?>
		</nav>
	</div>
</header>

<div class="gl-layout">
	<aside class="gl-side" id="gl-side" aria-label="<?php esc_attr_e( 'Categorias', 'grifes-luxe' ); ?>">
		<div class="gl-side__head">
			<span class="gl-side__title"><?php esc_html_e( 'Menu', 'grifes-luxe' ); ?></span>
			<button class="gl-iconbtn gl-side__close" type="button" data-gl-close="gl-side">
				<?php echo grifes_luxe_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Fechar menu', 'grifes-luxe' ); ?></span>
			</button>
		</div>
		<nav class="gl-nav" aria-label="<?php esc_attr_e( 'Menu principal', 'grifes-luxe' ); ?>">
			<ul class="gl-nav__list">
				<?php $grifes_item( 'home', __( 'Início', 'grifes-luxe' ), home_url( '/' ), $grifes_is_home ); ?>

				<?php foreach ( $grifes_departments as $dept ) : ?>
					<?php if ( ! empty( $dept['upcoming'] ) ) : ?>
						<li><span class="gl-nav__link is-upcoming" aria-disabled="true"><?php echo grifes_luxe_icon( $grifes_dept_icons[ $dept['key'] ] ?? 'tag', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $dept['label'] ); ?></span><em class="gl-soon"><?php esc_html_e( 'Em breve', 'grifes-luxe' ); ?></em></span></li>
					<?php elseif ( $dept['groups'] || ( 'jaquetas' === $dept['key'] && $grifes_brands ) ) : ?>
						<li class="gl-nav__group">
							<details class="gl-nav__acc"<?php echo ( 'jaquetas' === $dept['key'] && ( $grifes_jackets_on || $grifes_is_home ) ) ? ' open' : ''; ?>>
								<summary class="gl-nav__link<?php echo ( 'jaquetas' === $dept['key'] && $grifes_jackets_on ) ? ' is-active' : ''; ?>">
									<?php echo grifes_luxe_icon( $grifes_dept_icons[ $dept['key'] ] ?? 'tag', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( $dept['label'] ); ?></span>
									<?php echo grifes_luxe_icon( 'chev-d', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</summary>
								<div class="gl-nav__panel">
									<ul class="gl-nav__sub">
										<?php foreach ( $dept['groups'] as $g ) : ?>
											<li><a href="<?php echo esc_url( $g['url'] ); ?>"<?php echo ( $grifes_sel && $grifes_sel['group'] === $g['key'] ) ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $g['short'] ); ?><small><?php echo (int) $g['count']; ?></small></a></li>
										<?php endforeach; ?>
										<li><a href="<?php echo esc_url( $dept['url'] ); ?>"<?php echo ( $grifes_sel && $grifes_sel['dept'] === $dept['key'] && ! $grifes_sel['group'] ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Ver todas', 'grifes-luxe' ); ?><small><?php echo (int) $dept['count']; ?></small></a></li>
									</ul>
									<?php if ( 'jaquetas' === $dept['key'] && $grifes_brands ) : ?>
										<p class="gl-nav__label"><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?></p>
										<ul class="gl-nav__sub">
											<?php foreach ( $grifes_brands as $brand ) : ?>
												<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"<?php echo ( $grifes_term && (int) $grifes_term->term_id === (int) $brand->term_id ) ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $brand->name ); ?><small><?php echo (int) $brand->count; ?></small></a></li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</div>
							</details>
						</li>
					<?php else : ?>
						<?php $grifes_item( $grifes_dept_icons[ $dept['key'] ] ?? 'tag', $dept['label'], $dept['url'], (bool) ( $grifes_sel && $grifes_sel['dept'] === $dept['key'] ) ); ?>
					<?php endif; ?>
				<?php endforeach; ?>

				<?php
				$grifes_item( 'sparkle', __( 'Novidades', 'grifes-luxe' ), grifes_luxe_shop_url( array( 'orderby' => 'date' ) ), 'date' === $grifes_orderby );
				$grifes_item( 'trend', __( 'Mais Vendidos', 'grifes-luxe' ), grifes_luxe_shop_url( array( 'orderby' => 'popularity' ) ), 'popularity' === $grifes_orderby );
				$grifes_item( 'tag', __( 'Promoções', 'grifes-luxe' ), grifes_luxe_shop_url( array( 'colecao' => 'promocoes' ) ), 'promocoes' === $grifes_colecao );
				if ( $grifes_contact ) {
					$grifes_item( 'chat', __( 'Fale Conosco', 'grifes-luxe' ), $grifes_contact, is_page( 'contato' ) );
				}
				?>
			</ul>
		</nav>
		<div class="gl-side__card">
			<?php echo grifes_luxe_icon( 'gem', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p class="gl-side__card-title"><?php esc_html_e( 'Produtos originais', 'grifes-luxe' ); ?></p>
			<p><?php esc_html_e( 'Peças com tags, QR code interno e dust bag da marca.', 'grifes-luxe' ); ?></p>
		</div>
	</aside>
	<div class="gl-side__backdrop" data-gl-close="gl-side" hidden></div>

	<main id="gl-main" class="gl-main">
