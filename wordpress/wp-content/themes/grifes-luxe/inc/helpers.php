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
		'home'    => '<path d="M4 10.5 12 4l8 6.5V20h-5.5v-5.5h-5V20H4v-9.5Z"/>',
		'hanger'  => '<path d="M12 8.5a2 2 0 1 1 2-2c0 1.2-2 1.4-2 3v.5"/><path d="M12 10 3.5 16.5c-.7.6-.3 1.5.6 1.5h15.8c.9 0 1.3-.9.6-1.5L12 10Z"/>',
		'handbag' => '<path d="M5 9h14l-1.2 11H6.2L5 9Z"/><path d="M8.5 9V7a3.5 3.5 0 0 1 7 0v2"/>',
		'glasses' => '<circle cx="6.5" cy="14" r="3.5"/><circle cx="17.5" cy="14" r="3.5"/><path d="M10 14h4M3 14l1.5-6M21 14l-1.5-6"/>',
		'sparkle' => '<path d="M12 3.5 13.8 10 20.5 12l-6.7 2L12 20.5 10.2 14 3.5 12l6.7-2L12 3.5Z"/>',
		'trend'   => '<path d="M3.5 17 9.5 11l4 4 7-7.5"/><path d="M15 7.5h5.5V13"/>',
		'heart'   => '<path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.3a4.3 4.3 0 0 1 7.5 2.5C19.5 15.4 12 20 12 20Z"/>',
		'pix'     => '<path d="m12 3.5 8.5 8.5-8.5 8.5L3.5 12 12 3.5Z"/><path d="m8.5 9.5 2.5 2.5-2.5 2.5M15.5 9.5 13 12l2.5 2.5"/>',
		'card'    => '<rect x="3.5" y="6" width="17" height="12" rx="1.5"/><path d="M3.5 10h17M7 14.5h4"/>',
		'gem'     => '<path d="M6.5 4.5h11l3 5-8.5 10-8.5-10 3-5Z"/><path d="M3.5 9.5h17M9.5 4.5l2.5 5 2.5-5M12 19.5l-2.5-10M12 19.5l2.5-10"/>',
		'plus'    => '<path d="M12 5v14M5 12h14"/>',
		'truck'   => '<path d="M3.5 6.5h10v10h-10zM13.5 10h4l3 3.2v3.3h-7"/><circle cx="7" cy="17.5" r="1.7"/><circle cx="17" cy="17.5" r="1.7"/>',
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
