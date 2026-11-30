<?php
/**
 * Template helpers. Fallbacks keep the theme working if Grifes Core is inactive.
 */

defined( 'ABSPATH' ) || exit;

/** Full product archive URL. */
function grifes_luxe_shop_url( array $args = array() ): string {
	if ( function_exists( 'grifes_core_shop_url' ) ) {
		return grifes_core_shop_url( $args );
	}
	return function_exists( 'wc_get_page_permalink' ) ? add_query_arg( $args, wc_get_page_permalink( 'shop' ) ) : home_url( '/' );
}

/** Departments with products (see Grifes Core). */
function grifes_luxe_departments(): array {
	return function_exists( 'grifes_core_departments' ) ? grifes_core_departments() : array();
}

/** Brands with products. */
function grifes_luxe_brands(): array {
	return function_exists( 'grifes_core_brands' ) ? grifes_core_brands() : array();
}

/** Permalink of a published page by slug, or '' if it does not exist. */
function grifes_luxe_page_url( string $slug ): string {
	$page = get_page_by_path( $slug );
	return ( $page && 'publish' === $page->post_status ) ? (string) get_permalink( $page ) : '';
}

/** Cart item count (0 when the cart is not available). */
function grifes_luxe_cart_count(): int {
	return ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
}

/**
 * Inline SVG icon (stroke icons, 1.25 px, inherit currentColor).
 */
function grifes_luxe_icon( string $name, int $size = 20 ): string {
	$paths = array(
		'search'  => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
		'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 20.5c1.6-3.6 4.5-5.5 8-5.5s6.4 1.9 8 5.5"/>',
		'bag'     => '<path d="M5 8h14l-1 12.5H6L5 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
		'menu'    => '<path d="M3.5 7h17M3.5 12h17M3.5 17h17"/>',
		'close'   => '<path d="m5.5 5.5 13 13M18.5 5.5l-13 13"/>',
		'arrow-r' => '<path d="M4 12h15.5M14 6.5l5.5 5.5-5.5 5.5"/>',
		'arrow-l' => '<path d="M20 12H4.5M10 6.5 4.5 12l5.5 5.5"/>',
		'chev-d'  => '<path d="m6 9.5 6 6 6-6"/>',
		'filter'  => '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
		'shield'  => '<path d="M12 3.5 19 6v5.5c0 4.3-3 7.7-7 9-4-1.3-7-4.7-7-9V6l7-2.5Z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
		'tag'     => '<path d="M3.5 12.5V4.5h8l9 9-8 8-9-9Z"/><circle cx="8" cy="9" r="1.3"/>',
		'chat'    => '<path d="M4.5 18.5 5.8 15A7.5 7.5 0 1 1 9 18.2l-4.5.3Z"/>',
		'return'  => '<path d="M9 7.5 5 11.5l4 4"/><path d="M5.5 11.5H15a4.5 4.5 0 0 1 0 9h-3"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return sprintf(
		'<svg class="gl-icon gl-icon--%1$s" width="%2$d" height="%2$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%3$s</svg>',
		esc_attr( $name ),
		$size,
		$paths[ $name ]
	);
}

/** Section heading (eyebrow + title + optional link). */
function grifes_luxe_section_head( string $eyebrow, string $title, string $link_url = '', string $link_label = '' ): void {
	?>
	<header class="gl-section__head">
		<div>
			<?php if ( $eyebrow ) : ?><p class="gl-eyebrow"><?php echo esc_html( $eyebrow ); ?></p><?php endif; ?>
			<h2 class="gl-section__title"><?php echo esc_html( $title ); ?></h2>
		</div>
		<?php if ( $link_url ) : ?>
			<a class="gl-link-arrow" href="<?php echo esc_url( $link_url ); ?>"><?php echo esc_html( $link_label ); ?><?php echo grifes_luxe_icon( 'arrow-r', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
		<?php endif; ?>
	</header>
	<?php
}

/** Simple breadcrumb using WooCommerce's breadcrumb on shop pages, Home › Title elsewhere. */
function grifes_luxe_breadcrumb(): void {
	if ( function_exists( 'woocommerce_breadcrumb' ) && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) ) {
		woocommerce_breadcrumb(
			array(
				'delimiter'   => '<span class="gl-crumbs__sep" aria-hidden="true">/</span>',
				'wrap_before' => '<nav class="gl-crumbs" aria-label="' . esc_attr__( 'Navegação estrutural', 'grifes-luxe' ) . '">',
				'wrap_after'  => '</nav>',
				'home'        => __( 'Início', 'grifes-luxe' ),
			)
		);
		return;
	}
	printf(
		'<nav class="gl-crumbs" aria-label="%s"><a href="%s">%s</a><span class="gl-crumbs__sep" aria-hidden="true">/</span><span>%s</span></nav>',
		esc_attr__( 'Navegação estrutural', 'grifes-luxe' ),
		esc_url( home_url( '/' ) ),
		esc_html__( 'Início', 'grifes-luxe' ),
		esc_html( wp_strip_all_tags( get_the_title() ) )
	);
}
