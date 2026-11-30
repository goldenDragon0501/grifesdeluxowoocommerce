<?php
/**
 * Grifes Luxe – child theme of Best Shop.
 *
 * Keeps the parent's PHP (theme supports, menu locations, WooCommerce gallery support) and replaces
 * its presentation layer (CSS/JS/header/footer/templates) with a lean luxury design system.
 */

defined( 'ABSPATH' ) || exit;

define( 'GRIFES_LUXE_VERSION', '1.2.0' );

require_once get_stylesheet_directory() . '/inc/helpers.php';
require_once get_stylesheet_directory() . '/inc/woocommerce.php';

/**
 * Theme setup (runs after the parent's setup at priority 10).
 */
add_action(
	'after_setup_theme',
	static function () {
		load_child_theme_textdomain( 'grifes-luxe', get_stylesheet_directory() . '/languages' );

		register_nav_menus(
			array(
				'grifes-footer-help' => __( 'Rodapé – Atendimento', 'grifes-luxe' ),
			)
		);

		// No new image sizes and no WooCommerce image-size changes: the theme only uses sizes that already
		// exist for every photo (medium_large 768 px, large 1024 px), so deploying never requires regenerating
		// (re-encoding) media on production. Presentation (crop/ratio) is done in CSS.
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'align-wide' );
		add_theme_support( 'wc-product-gallery-zoom' );
		add_theme_support( 'wc-product-gallery-lightbox' );
		add_theme_support( 'wc-product-gallery-slider' );
	},
	20
);

/**
 * Parent defaults that the redesign replaces (parent reads these through best_shop_get_setting()).
 */
add_filter(
	'best_shop_settings',
	static function ( array $values ): array {
		$values['preloader_enabled']   = false;
		$values['enable_top_bar']      = false;
		$values['enable_sticky_menu']  = false;
		$values['enable_back_to_top']  = false;
		$values['header_layout']       = 'default';
		return $values;
	},
	20
);

/**
 * Assets: drop the parent's stylesheet, Bootstrap, Google Fonts and jQuery plugins; load ours.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		foreach ( array( 'best-shop-google-fonts', 'best-shop-bootstrap', 'best-shop-style', 'blossom_woocommerce_cfg_parent' ) as $h ) {
			wp_dequeue_style( $h );
		}
		foreach ( array( 'best-shop-bootstrap', 'best-shop-navigation', 'best-shop-model', 'best-shop--marquee', 'best-shop-custom', 'best-shop-scroll', 'best-shop-scroll-top' ) as $h ) {
			wp_dequeue_script( $h );
		}

		$uri = get_stylesheet_directory_uri();
		$dir = get_stylesheet_directory();
		wp_enqueue_style( 'grifes-luxe', $uri . '/assets/css/main.css', array(), GRIFES_LUXE_VERSION . '.' . filemtime( $dir . '/assets/css/main.css' ) );
		wp_enqueue_script( 'grifes-luxe', $uri . '/assets/js/theme.js', array(), GRIFES_LUXE_VERSION . '.' . filemtime( $dir . '/assets/js/theme.js' ), array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_localize_script(
			'grifes-luxe',
			'grifesLuxe',
			array(
				'storeApi' => esc_url_raw( rest_url( 'wc/store/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wc_store_api' ),
				'cartUrl'  => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
				'i18n'     => array(
					'choose'   => __( 'Escolha o tamanho', 'grifes-luxe' ),
					'adding'   => __( 'Adicionando…', 'grifes-luxe' ),
					'added'    => __( 'Adicionado à sacola', 'grifes-luxe' ),
					'viewCart' => __( 'Ver sacola', 'grifes-luxe' ),
					'error'    => __( 'Não foi possível adicionar. Tente pela página do produto.', 'grifes-luxe' ),
					'soldOut'  => __( 'esgotado', 'grifes-luxe' ),
					'close'    => __( 'Fechar', 'grifes-luxe' ),
					'favEmpty' => __( 'Toque no coração de uma peça para guardá-la aqui.', 'grifes-luxe' ),
					'remove'   => __( 'Remover', 'grifes-luxe' ),
				),
			)
		);
	},
	100
);

/** Preload the two most used fonts. */
add_action(
	'wp_head',
	static function () {
		$base = get_stylesheet_directory_uri() . '/assets/fonts/';
		foreach ( array( 'cormorant-garamond-latin-500-normal.woff2', 'jost-latin-400-normal.woff2' ) as $f ) {
			printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( $base . $f ) );
		}
	},
	1
);

/**
 * Parent hooks that output markup/CSS the redesign replaces.
 */
add_action(
	'init',
	static function () {
		remove_action( 'wp_head', 'best_shop_custom_css' );
		remove_action( 'wp_footer', 'best_shop_scroll_options' );
		remove_action( 'woocommerce_before_main_content', 'best_shop_wc_wrapper' );
		remove_action( 'woocommerce_after_main_content', 'best_shop_wc_wrapper_end' );
		remove_filter( 'woocommerce_add_to_cart_fragments', 'best_shop_header_add_to_cart_fragment' );
		remove_filter( 'woocommerce_show_page_title', '__return_false' );
	},
	20
);

/**
 * The shop page is the site's front page, so WooCommerce would render the product archive on "/".
 * Show the editorial home on the bare front page only; any pagination, sorting or filter shows the archive.
 */
add_filter(
	'template_include',
	static function ( string $template ): string {
		if ( ! is_front_page() || is_paged() || is_search() ) {
			return $template;
		}
		$ignored = apply_filters( 'grifes_luxe_home_ignored_params', array( 'woo-share', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'gclid' ) );
		if ( array_diff( array_keys( $_GET ), $ignored ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return $template;
		}
		$home = locate_template( 'front-page.php' );
		if ( $home ) {
			$GLOBALS['grifes_luxe_is_home'] = true;
			return $home;
		}
		return $template;
	},
	99
);

/** Body classes used by the stylesheet. */
add_filter(
	'body_class',
	static function ( array $classes ): array {
		$classes[] = 'gl';
		if ( ! empty( $GLOBALS['grifes_luxe_is_home'] ) ) {
			$classes[] = 'gl-home';
		}
		return $classes;
	}
);
