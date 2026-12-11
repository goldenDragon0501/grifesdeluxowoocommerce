<?php
/**
 * Grifes Luxe – child theme of Best Shop.
 *
 * Keeps the parent's PHP (theme supports, menu locations, WooCommerce gallery support) and replaces
 * its presentation layer (CSS/JS/header/footer/templates) with a lean luxury design system.
 */

defined( 'ABSPATH' ) || exit;

define( 'GRIFES_LUXE_VERSION', '1.6.1' );

require_once get_stylesheet_directory() . '/inc/helpers.php';
require_once get_stylesheet_directory() . '/inc/woocommerce.php';
require_once get_stylesheet_directory() . '/inc/design.php';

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
				// Phones: card quick-add follows Grifes Core's approved mobile cart redirect (same switch/filter).
				'goCart'   => defined( 'GRIFES_CORE_VERSION' ) && version_compare( GRIFES_CORE_VERSION, '1.3.3', '>=' ) && wp_is_mobile() && apply_filters( 'grifes_core_mobile_cart_redirect', true ),
				'i18n'     => array(
					'choose'   => __( 'Escolha o tamanho', 'grifes-luxe' ),
					/* translators: %s: attribute name, e.g. "tamanho" */
					'chooseHint' => __( 'Escolha o %s para adicionar à sacola.', 'grifes-luxe' ),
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
		$ignored = apply_filters( 'grifes_luxe_home_ignored_params', array( 'intro', 'woo-share', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'gclid' ) );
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

/**
 * Home intro concepts (all use real catalog products and their original Media Library photos):
 *   vitrine   – "Vitrine Dourada": one product in a 3D gold arch (default product #702).
 *   editorial – "Editorial": a product film – the product's own gallery photos as camera cuts (default #707).
 *   galeria   – "Galeria 3D": a rotating 3D ring of several catalog products.
 * Chosen with the `grifes_luxe_splash_concept` filter (default: vitrine).
 */
function grifes_luxe_splash_concept(): string {
	$c = (string) apply_filters( 'grifes_luxe_splash_concept', 'vitrine' );
	return in_array( $c, array( 'vitrine', 'editorial', 'galeria' ), true ) ? $c : 'vitrine';
}

/** A published, visible product with a photo, or null. */
function grifes_luxe_splash_valid( $p ): ?WC_Product {
	$p = $p ? wc_get_product( $p ) : null;
	return ( $p && 'publish' === $p->get_status() && $p->is_visible() && $p->get_image_id() ) ? $p : null;
}

/** Product presented by the single-product concepts; falls back to the newest valid product. */
function grifes_luxe_splash_product( int $default_id = 702 ): ?WC_Product {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return null;
	}
	$p = grifes_luxe_splash_valid( (int) apply_filters( 'grifes_luxe_splash_product_id', $default_id, grifes_luxe_splash_concept() ) );
	if ( $p ) {
		return $p;
	}
	foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
		if ( grifes_luxe_splash_valid( $p ) ) {
			return $p;
		}
	}
	return null;
}

/**
 * Everything the intro template needs for the active concept, or null when there is nothing to present.
 *
 * @return array{concept:string,product:?WC_Product,images:int[],products:WC_Product[]}|null
 */
function grifes_luxe_splash_data(): ?array {
	static $data = false;
	if ( false !== $data ) {
		return $data;
	}
	$data    = null;
	$concept = grifes_luxe_splash_concept();
	if ( ! function_exists( 'wc_get_products' ) ) {
		return $data;
	}
	if ( 'galeria' === $concept ) {
		// Up to 10 products, newest first, at most 4 per category so the ring shows the range.
		$picked = array();
		$per    = array();
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 40, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			if ( ! grifes_luxe_splash_valid( $p ) ) {
				continue;
			}
			$cat = (int) ( $p->get_category_ids()[0] ?? 0 );
			if ( ( $per[ $cat ] ?? 0 ) >= 4 ) {
				continue;
			}
			$per[ $cat ] = ( $per[ $cat ] ?? 0 ) + 1;
			$picked[]    = $p;
			if ( count( $picked ) >= 10 ) {
				break;
			}
		}
		if ( count( $picked ) >= 3 ) {
			$data = array( 'concept' => $concept, 'product' => $picked[0], 'images' => array(), 'products' => $picked );
		}
		return $data;
	}
	$p = grifes_luxe_splash_product( 'editorial' === $concept ? 707 : 702 );
	if ( ! $p ) {
		return $data;
	}
	$images = array( (int) $p->get_image_id() );
	if ( 'editorial' === $concept ) {
		// Preferred cuts (must belong to the product's own gallery): #707 → fur-hood close-up, cuff detail.
		$gallery   = array_map( 'intval', $p->get_gallery_image_ids() );
		$preferred = array_map( 'intval', (array) apply_filters( 'grifes_luxe_splash_editorial_images', 707 === $p->get_id() ? array( 705, 1004 ) : array(), $p ) );
		foreach ( array_merge( array_intersect( $preferred, $gallery ), $gallery ) as $id ) {
			$meta = wp_get_attachment_metadata( $id );
			// Only portrait/square photos that already have the "large" size (no regeneration ever needed).
			if ( ! empty( $meta['sizes']['large'] ) && ( $meta['height'] ?? 0 ) >= ( $meta['width'] ?? 1 ) && ! in_array( (int) $id, $images, true ) ) {
				$images[] = (int) $id;
			}
			if ( count( $images ) >= 3 ) {
				break;
			}
		}
	}
	$data = array( 'concept' => $concept, 'product' => $p, 'images' => $images, 'products' => array( $p ) );
	return $data;
}

/**
 * Is the intro available on this request (the bare home page with something to present)?
 * OFF by default: the client prefers the site to open straight into the store (no entry screen).
 * Re-enable with `add_filter( 'grifes_luxe_splash_enabled', '__return_true' );`.
 */
function grifes_luxe_splash_enabled(): bool {
	static $on = null;
	if ( null === $on ) {
		$on = ! empty( $GLOBALS['grifes_luxe_is_home'] ) && apply_filters( 'grifes_luxe_splash_enabled', false ) && grifes_luxe_splash_data();
	}
	return $on;
}

/**
 * Decides before first paint whether to play the intro: once per browsing session, only when the visitor
 * lands on the home page from outside the site (product, cart, checkout and account links are never
 * interrupted, nor is internal navigation). `?intro=1` replays it, `?intro=0` skips it.
 * Every page marks the session as seen, so arriving on a product page and then opening the home page
 * does not trigger it either.
 */
add_action(
	'wp_head',
	static function () {
		if ( ! apply_filters( 'grifes_luxe_splash_enabled', false ) ) {
			return; // intro switched off site-wide (default): nothing to decide.
		}
		$home = grifes_luxe_splash_enabled() ? 'true' : 'false';
		echo "<script>(function(d){try{var s=window.sessionStorage,q=location.search,seen=s.getItem('glIntro');s.setItem('glIntro','1');"
			. "var force=/[?&]intro=1(&|$)/.test(q),off=/[?&]intro=0(&|$)/.test(q),internal=!!document.referrer&&document.referrer.indexOf(location.origin)===0;"
			. "if({$home}&&(force||(!seen&&!off&&!internal)))d.classList.add('gl-intro');}catch(e){}})(document.documentElement);</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	},
	1
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! grifes_luxe_splash_enabled() ) {
			return;
		}
		$uri = get_stylesheet_directory_uri();
		$dir = get_stylesheet_directory();
		wp_enqueue_style( 'grifes-luxe-splash', $uri . '/assets/css/splash.css', array( 'grifes-luxe' ), GRIFES_LUXE_VERSION . '.' . filemtime( $dir . '/assets/css/splash.css' ) );
		wp_enqueue_script( 'grifes-luxe-splash', $uri . '/assets/js/splash.js', array(), GRIFES_LUXE_VERSION . '.' . filemtime( $dir . '/assets/js/splash.js' ), array( 'strategy' => 'defer', 'in_footer' => false ) );
	},
	101
);

add_action(
	'wp_body_open',
	static function () {
		if ( grifes_luxe_splash_enabled() ) {
			get_template_part( 'template-parts/splash', null, grifes_luxe_splash_data() );
		}
	},
	1
);

/**
 * Brand logo: a logo set in Appearance → Customize wins; otherwise the client's crown logo shipped with
 * the theme (assets/img/logo-grifes.webp, built from img/ by devtools/logo-build.php).
 */
function grifes_luxe_logo( string $class = '' ): string {
	if ( has_custom_logo() ) {
		return wp_get_attachment_image( (int) get_theme_mod( 'custom_logo' ), 'medium', false, array( 'class' => trim( 'gl-logo ' . $class ), 'alt' => get_bloginfo( 'name' ) ) );
	}
	return sprintf(
		'<img class="%s" src="%s" width="900" height="189" alt="%s" decoding="async">',
		esc_attr( trim( 'gl-logo ' . $class ) ),
		esc_url( get_stylesheet_directory_uri() . '/assets/img/logo-grifes.webp' ),
		esc_attr( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'Grifes de Luxo' )
	);
}

/**
 * Is boleto offered? Mirrors the Mercado Pago "Boleto e lotérica" gateway switch in WooCommerce → Pagamentos,
 * so the header, home and footer never promise a payment method the checkout doesn't offer.
 */
function grifes_luxe_offers_boleto(): bool {
	static $on = null;
	if ( null === $on ) {
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$on       = isset( $gateways['woo-mercado-pago-ticket'] ) && 'yes' === $gateways['woo-mercado-pago-ticket']->enabled;
	}
	return $on;
}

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
