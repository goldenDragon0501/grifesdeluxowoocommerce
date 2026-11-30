<?php
/**
 * Site header: announcement bar, centred wordmark, department navigation, search/account/cart.
 */

defined( 'ABSPATH' ) || exit;

$grifes_departments = grifes_luxe_departments();
$grifes_brands      = grifes_luxe_brands();
$grifes_about       = grifes_luxe_page_url( 'sobre' );
$grifes_contact     = grifes_luxe_page_url( 'contato' );
$grifes_account     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
$grifes_cart        = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
$grifes_count       = grifes_luxe_cart_count();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#121110">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="gl-skip" href="#gl-main"><?php esc_html_e( 'Pular para o conteúdo', 'grifes-luxe' ); ?></a>

<div class="gl-announce" role="note">
	<div class="gl-container gl-announce__inner">
		<span><?php esc_html_e( 'Compra segura pelo Mercado Pago', 'grifes-luxe' ); ?></span>
		<span class="gl-announce__dot" aria-hidden="true"></span>
		<span class="gl-announce__desk"><?php esc_html_e( 'Produtos originais com tags e QR code interno', 'grifes-luxe' ); ?></span>
		<span class="gl-announce__dot gl-announce__desk" aria-hidden="true"></span>
		<span class="gl-announce__desk"><?php esc_html_e( 'Atendimento personalizado', 'grifes-luxe' ); ?></span>
	</div>
</div>

<header class="gl-header" id="gl-header">
	<div class="gl-container gl-header__bar">
		<div class="gl-header__left">
			<button class="gl-iconbtn gl-header__burger" type="button" aria-controls="gl-drawer" aria-expanded="false" data-gl-open="gl-drawer">
				<?php echo grifes_luxe_icon( 'menu', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Abrir menu', 'grifes-luxe' ); ?></span>
			</button>

			<nav class="gl-nav" aria-label="<?php esc_attr_e( 'Menu principal', 'grifes-luxe' ); ?>">
				<ul class="gl-nav__list">
					<?php foreach ( $grifes_departments as $dept ) : ?>
						<li class="gl-nav__item<?php echo $dept['categories'] ? ' has-panel' : ''; ?>">
							<a class="gl-nav__link" href="<?php echo esc_url( $dept['url'] ); ?>"><?php echo esc_html( $dept['label'] ); ?></a>
							<?php if ( $dept['categories'] ) : ?>
								<div class="gl-panel" role="group" aria-label="<?php echo esc_attr( $dept['label'] ); ?>">
									<div class="gl-container gl-panel__inner">
										<div class="gl-panel__col">
											<p class="gl-eyebrow"><?php echo esc_html( $dept['label'] ); ?></p>
											<ul class="gl-panel__links">
												<?php foreach ( $dept['categories'] as $cat ) : ?>
													<li><a href="<?php echo esc_url( get_term_link( $cat ) ); ?>"><?php echo esc_html( $cat->name ); ?></a></li>
												<?php endforeach; ?>
												<li><a class="gl-panel__all" href="<?php echo esc_url( $dept['url'] ); ?>">
													<?php
													/* translators: %s: department name */
													printf( esc_html__( 'Ver todas as %s', 'grifes-luxe' ), esc_html( mb_strtolower( $dept['label'] ) ) );
													?>
												</a></li>
											</ul>
										</div>
										<?php if ( $grifes_brands ) : ?>
											<div class="gl-panel__col">
												<p class="gl-eyebrow"><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?></p>
												<ul class="gl-panel__links">
													<?php foreach ( $grifes_brands as $brand ) : ?>
														<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"><?php echo esc_html( $brand->name ); ?></a></li>
													<?php endforeach; ?>
												</ul>
											</div>
										<?php endif; ?>
										<?php
										$grifes_panel_cats = array_slice( $dept['categories'], 0, 3 );
										foreach ( $grifes_panel_cats as $cat ) :
											$img = function_exists( 'grifes_core_category_image_id' ) ? grifes_core_category_image_id( $cat ) : 0;
											if ( ! $img ) {
												continue;
											}
											?>
											<a class="gl-panel__feature" href="<?php echo esc_url( get_term_link( $cat ) ); ?>">
												<?php echo wp_get_attachment_image( $img, 'medium_large', false, array( 'loading' => 'lazy', 'sizes' => '220px' ) ); ?>
												<span><?php echo esc_html( $cat->name ); ?></span>
											</a>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
					<?php if ( $grifes_brands ) : ?>
						<li class="gl-nav__item has-panel">
							<a class="gl-nav__link" href="<?php echo esc_url( get_term_link( $grifes_brands[0] ) ); ?>"><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?></a>
							<div class="gl-panel" role="group" aria-label="<?php esc_attr_e( 'Marcas', 'grifes-luxe' ); ?>">
								<div class="gl-container gl-panel__inner gl-panel__inner--brands">
									<?php foreach ( $grifes_brands as $brand ) : ?>
										<a class="gl-panel__brand" href="<?php echo esc_url( get_term_link( $brand ) ); ?>">
											<span><?php echo esc_html( $brand->name ); ?></span>
											<small>
												<?php
												/* translators: %d: number of products */
												printf( esc_html( _n( '%d peça', '%d peças', $brand->count, 'grifes-luxe' ) ), (int) $brand->count );
												?>
											</small>
										</a>
									<?php endforeach; ?>
								</div>
							</div>
						</li>
					<?php endif; ?>
					<?php if ( $grifes_about ) : ?>
						<li class="gl-nav__item"><a class="gl-nav__link" href="<?php echo esc_url( $grifes_about ); ?>"><?php esc_html_e( 'Sobre', 'grifes-luxe' ); ?></a></li>
					<?php endif; ?>
				</ul>
			</nav>
		</div>

		<a class="gl-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
			<?php if ( has_custom_logo() ) : ?>
				<?php echo wp_get_attachment_image( (int) get_theme_mod( 'custom_logo' ), 'medium', false, array( 'class' => 'gl-logo__img', 'alt' => get_bloginfo( 'name' ) ) ); ?>
			<?php else : ?>
				<span class="gl-logo__word"><?php bloginfo( 'name' ); ?></span>
			<?php endif; ?>
		</a>

		<div class="gl-header__right">
			<button class="gl-iconbtn" type="button" aria-controls="gl-search" aria-expanded="false" data-gl-open="gl-search">
				<?php echo grifes_luxe_icon( 'search', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Buscar', 'grifes-luxe' ); ?></span>
			</button>
			<?php if ( $grifes_account ) : ?>
				<a class="gl-iconbtn gl-header__account" href="<?php echo esc_url( $grifes_account ); ?>">
					<?php echo grifes_luxe_icon( 'user', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Minha conta', 'grifes-luxe' ); ?></span>
				</a>
			<?php endif; ?>
			<?php if ( $grifes_cart ) : ?>
				<a class="gl-iconbtn gl-header__cart" href="<?php echo esc_url( $grifes_cart ); ?>">
					<?php echo grifes_luxe_icon( 'bag', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="gl-cart-count<?php echo $grifes_count ? '' : ' is-empty'; ?>"><?php echo (int) $grifes_count; ?></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Sacola', 'grifes-luxe' ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	</div>
</header>

<div class="gl-search" id="gl-search" hidden>
	<div class="gl-container gl-search__inner">
		<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="gl-search__form">
			<label class="screen-reader-text" for="gl-search-input"><?php esc_html_e( 'Buscar produtos', 'grifes-luxe' ); ?></label>
			<?php echo grifes_luxe_icon( 'search', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input id="gl-search-input" type="search" name="s" placeholder="<?php esc_attr_e( 'Buscar por peça ou marca…', 'grifes-luxe' ); ?>" autocomplete="off" value="<?php echo esc_attr( get_search_query() ); ?>">
			<input type="hidden" name="post_type" value="product">
			<button type="submit" class="gl-btn gl-btn--sm"><?php esc_html_e( 'Buscar', 'grifes-luxe' ); ?></button>
		</form>
		<button class="gl-iconbtn gl-search__close" type="button" data-gl-close="gl-search">
			<?php echo grifes_luxe_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Fechar busca', 'grifes-luxe' ); ?></span>
		</button>
	</div>
</div>

<div class="gl-drawer" id="gl-drawer" hidden>
	<div class="gl-drawer__backdrop" data-gl-close="gl-drawer"></div>
	<div class="gl-drawer__panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Menu', 'grifes-luxe' ); ?>">
		<div class="gl-drawer__head">
			<span class="gl-logo__word gl-logo__word--sm"><?php bloginfo( 'name' ); ?></span>
			<button class="gl-iconbtn" type="button" data-gl-close="gl-drawer">
				<?php echo grifes_luxe_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Fechar menu', 'grifes-luxe' ); ?></span>
			</button>
		</div>
		<nav class="gl-drawer__nav" aria-label="<?php esc_attr_e( 'Menu principal', 'grifes-luxe' ); ?>">
			<?php foreach ( $grifes_departments as $dept ) : ?>
				<details class="gl-acc" open>
					<summary><?php echo esc_html( $dept['label'] ); ?><?php echo grifes_luxe_icon( 'chev-d', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></summary>
					<ul>
						<?php foreach ( $dept['categories'] as $cat ) : ?>
							<li><a href="<?php echo esc_url( get_term_link( $cat ) ); ?>"><?php echo esc_html( $cat->name ); ?></a></li>
						<?php endforeach; ?>
						<li><a href="<?php echo esc_url( $dept['url'] ); ?>"><?php esc_html_e( 'Ver todas', 'grifes-luxe' ); ?></a></li>
					</ul>
				</details>
			<?php endforeach; ?>
			<?php if ( $grifes_brands ) : ?>
				<details class="gl-acc">
					<summary><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?><?php echo grifes_luxe_icon( 'chev-d', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></summary>
					<ul>
						<?php foreach ( $grifes_brands as $brand ) : ?>
							<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"><?php echo esc_html( $brand->name ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
			<ul class="gl-drawer__links">
				<li><a href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Toda a coleção', 'grifes-luxe' ); ?></a></li>
				<?php if ( $grifes_about ) : ?><li><a href="<?php echo esc_url( $grifes_about ); ?>"><?php esc_html_e( 'Sobre nós', 'grifes-luxe' ); ?></a></li><?php endif; ?>
				<?php if ( $grifes_contact ) : ?><li><a href="<?php echo esc_url( $grifes_contact ); ?>"><?php esc_html_e( 'Contato', 'grifes-luxe' ); ?></a></li><?php endif; ?>
				<?php if ( $grifes_account ) : ?><li><a href="<?php echo esc_url( $grifes_account ); ?>"><?php esc_html_e( 'Minha conta', 'grifes-luxe' ); ?></a></li><?php endif; ?>
			</ul>
		</nav>
	</div>
</div>

<main id="gl-main" class="gl-main">
