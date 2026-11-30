<?php
/**
 * Site shell: vertical emerald sidebar (desktop) / drawer (mobile), announcement bar and premium top bar.
 */

defined( 'ABSPATH' ) || exit;

$grifes_departments = grifes_luxe_departments();
$grifes_brands      = grifes_luxe_brands();
$grifes_about       = grifes_luxe_page_url( 'sobre' );
$grifes_contact     = grifes_luxe_page_url( 'contato' );
$grifes_returns     = grifes_luxe_page_url( 'politica-de-trocas' );
$grifes_account     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
$grifes_cart        = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
$grifes_count       = grifes_luxe_cart_count();
$grifes_sel         = function_exists( 'grifes_core_current_selection' ) ? grifes_core_current_selection() : null;
$grifes_term        = is_tax( 'product_brand' ) ? get_queried_object() : null;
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

<aside class="gl-side" id="gl-side" aria-label="<?php esc_attr_e( 'Navegação da loja', 'grifes-luxe' ); ?>">
	<div class="gl-side__inner">
		<div class="gl-side__top">
			<a class="gl-side__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<?php if ( has_custom_logo() ) : ?>
					<?php echo wp_get_attachment_image( (int) get_theme_mod( 'custom_logo' ), 'medium', false, array( 'class' => 'gl-side__logo', 'alt' => get_bloginfo( 'name' ) ) ); ?>
				<?php else : ?>
					<span class="gl-wordmark"><span><?php esc_html_e( 'Grifes', 'grifes-luxe' ); ?></span><em><?php esc_html_e( 'de Luxo', 'grifes-luxe' ); ?></em></span>
				<?php endif; ?>
			</a>
			<button class="gl-iconbtn gl-side__close" type="button" data-gl-close="gl-side">
				<?php echo grifes_luxe_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Fechar menu', 'grifes-luxe' ); ?></span>
			</button>
		</div>

		<nav class="gl-side__nav" aria-label="<?php esc_attr_e( 'Menu principal', 'grifes-luxe' ); ?>">
			<ul class="gl-side__list">
				<li><a class="gl-side__link" href="<?php echo esc_url( home_url( '/' ) ); ?>"<?php echo is_front_page() && ! empty( $GLOBALS['grifes_luxe_is_home'] ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Início', 'grifes-luxe' ); ?></a></li>
				<?php foreach ( $grifes_departments as $dept ) : ?>
					<li>
						<?php if ( $dept['groups'] ) : ?>
							<details class="gl-side__acc" <?php echo ( ! $grifes_sel || $grifes_sel['dept'] === $dept['key'] ) ? 'open' : ''; ?>>
								<summary class="gl-side__link">
									<?php echo esc_html( $dept['label'] ); ?>
									<?php echo grifes_luxe_icon( 'chev-d', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</summary>
								<ul class="gl-side__sub">
									<?php foreach ( $dept['groups'] as $g ) : ?>
										<li><a href="<?php echo esc_url( $g['url'] ); ?>"<?php echo ( $grifes_sel && $grifes_sel['group'] === $g['key'] ) ? ' aria-current="page"' : ''; ?>><span><?php echo esc_html( $g['short'] ); ?></span><small><?php echo (int) $g['count']; ?></small></a></li>
									<?php endforeach; ?>
									<li><a href="<?php echo esc_url( $dept['url'] ); ?>"<?php echo ( $grifes_sel && $grifes_sel['dept'] === $dept['key'] && ! $grifes_sel['group'] ) ? ' aria-current="page"' : ''; ?>><span><?php esc_html_e( 'Ver todas', 'grifes-luxe' ); ?></span><small><?php echo (int) $dept['count']; ?></small></a></li>
								</ul>
							</details>
						<?php else : ?>
							<a class="gl-side__link" href="<?php echo esc_url( $dept['url'] ); ?>"><?php echo esc_html( $dept['label'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				<?php if ( $grifes_brands ) : ?>
					<li>
						<details class="gl-side__acc"<?php echo $grifes_term ? ' open' : ''; ?>>
							<summary class="gl-side__link">
								<?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?>
								<?php echo grifes_luxe_icon( 'chev-d', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</summary>
							<ul class="gl-side__sub">
								<?php foreach ( $grifes_brands as $brand ) : ?>
									<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"<?php echo ( $grifes_term && (int) $grifes_term->term_id === (int) $brand->term_id ) ? ' aria-current="page"' : ''; ?>><span><?php echo esc_html( $brand->name ); ?></span><small><?php echo (int) $brand->count; ?></small></a></li>
								<?php endforeach; ?>
							</ul>
						</details>
					</li>
				<?php endif; ?>
				<li><a class="gl-side__link" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"<?php echo ( is_shop() && ! $grifes_sel && empty( $GLOBALS['grifes_luxe_is_home'] ) && ! is_search() ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Toda a coleção', 'grifes-luxe' ); ?></a></li>
			</ul>

			<ul class="gl-side__list gl-side__list--minor">
				<?php if ( $grifes_about ) : ?><li><a href="<?php echo esc_url( $grifes_about ); ?>"><?php esc_html_e( 'Sobre nós', 'grifes-luxe' ); ?></a></li><?php endif; ?>
				<?php if ( $grifes_contact ) : ?><li><a href="<?php echo esc_url( $grifes_contact ); ?>"><?php esc_html_e( 'Contato', 'grifes-luxe' ); ?></a></li><?php endif; ?>
				<?php if ( $grifes_returns ) : ?><li><a href="<?php echo esc_url( $grifes_returns ); ?>"><?php esc_html_e( 'Trocas e devoluções', 'grifes-luxe' ); ?></a></li><?php endif; ?>
				<?php if ( $grifes_account ) : ?><li><a href="<?php echo esc_url( $grifes_account ); ?>"><?php esc_html_e( 'Minha conta', 'grifes-luxe' ); ?></a></li><?php endif; ?>
			</ul>
		</nav>

		<div class="gl-side__foot">
			<?php echo grifes_luxe_icon( 'shield', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p><?php esc_html_e( 'Compra segura pelo Mercado Pago', 'grifes-luxe' ); ?></p>
		</div>
	</div>
</aside>
<div class="gl-side__backdrop" data-gl-close="gl-side" hidden></div>

<div class="gl-shell">
	<div class="gl-announce" role="note">
		<div class="gl-announce__inner">
			<span><?php esc_html_e( 'Produtos originais com tags e QR code interno', 'grifes-luxe' ); ?></span>
			<span class="gl-announce__dot gl-announce__desk" aria-hidden="true"></span>
			<span class="gl-announce__desk"><?php esc_html_e( 'Trocas em até 7 dias', 'grifes-luxe' ); ?></span>
			<span class="gl-announce__dot gl-announce__desk" aria-hidden="true"></span>
			<span class="gl-announce__desk"><?php esc_html_e( 'Atendimento personalizado', 'grifes-luxe' ); ?></span>
		</div>
	</div>

	<header class="gl-top" id="gl-header">
		<div class="gl-top__bar">
			<button class="gl-iconbtn gl-top__burger" type="button" aria-controls="gl-side" aria-expanded="false" data-gl-open="gl-side">
				<?php echo grifes_luxe_icon( 'menu', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Abrir menu', 'grifes-luxe' ); ?></span>
			</button>

			<a class="gl-top__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<span class="gl-wordmark gl-wordmark--inline"><span><?php esc_html_e( 'Grifes', 'grifes-luxe' ); ?></span> <em><?php esc_html_e( 'de Luxo', 'grifes-luxe' ); ?></em></span>
			</a>

			<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="gl-top__search">
				<label class="screen-reader-text" for="gl-search-input"><?php esc_html_e( 'Buscar produtos', 'grifes-luxe' ); ?></label>
				<?php echo grifes_luxe_icon( 'search', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<input id="gl-search-input" type="search" name="s" placeholder="<?php esc_attr_e( 'Buscar por peça ou marca', 'grifes-luxe' ); ?>" autocomplete="off" value="<?php echo esc_attr( get_search_query() ); ?>">
				<input type="hidden" name="post_type" value="product">
			</form>

			<div class="gl-top__actions">
				<button class="gl-iconbtn gl-top__searchbtn" type="button" aria-controls="gl-search" aria-expanded="false" data-gl-open="gl-search">
					<?php echo grifes_luxe_icon( 'search', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Buscar', 'grifes-luxe' ); ?></span>
				</button>
				<?php if ( $grifes_account ) : ?>
					<a class="gl-top__action gl-top__account" href="<?php echo esc_url( $grifes_account ); ?>">
						<?php echo grifes_luxe_icon( 'user', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="gl-top__label"><?php esc_html_e( 'Conta', 'grifes-luxe' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( $grifes_cart ) : ?>
					<a class="gl-top__action gl-top__cart" href="<?php echo esc_url( $grifes_cart ); ?>">
						<span class="gl-top__bag">
							<?php echo grifes_luxe_icon( 'bag', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="gl-cart-count<?php echo $grifes_count ? '' : ' is-empty'; ?>"><?php echo (int) $grifes_count; ?></span>
						</span>
						<span class="gl-top__label"><?php esc_html_e( 'Sacola', 'grifes-luxe' ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<div class="gl-search" id="gl-search" hidden>
		<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="gl-search__form">
			<label class="screen-reader-text" for="gl-search-input-m"><?php esc_html_e( 'Buscar produtos', 'grifes-luxe' ); ?></label>
			<?php echo grifes_luxe_icon( 'search', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input id="gl-search-input-m" type="search" name="s" placeholder="<?php esc_attr_e( 'Buscar por peça ou marca', 'grifes-luxe' ); ?>" autocomplete="off">
			<input type="hidden" name="post_type" value="product">
			<button class="gl-iconbtn" type="button" data-gl-close="gl-search">
				<?php echo grifes_luxe_icon( 'close', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Fechar busca', 'grifes-luxe' ); ?></span>
			</button>
		</form>
	</div>

	<main id="gl-main" class="gl-main">
