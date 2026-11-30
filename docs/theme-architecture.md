# Theme architecture

## Before (production as of 2026-11-30)
- Active theme `blossom-woocommerce` 1.0.5 (wordpress.org child theme) on parent `best-shop` 1.6.4 — both unmodified.
- Parent sets its look through the `best_shop_settings` filter (red/yellow palette, Jost/Poppins), loads
  Bootstrap + jQuery plugins + a 224 KB stylesheet, and wraps WooCommerce output via `best_shop_wc_wrapper`.
- Front page = WooCommerce shop page (ID 7); its block content references a missing image (ID 28) and a
  non-existent product (ID 24), and links to empty categories. No Customizer settings, no logo, no widgets,
  menu "Menu Principal" not assigned to any location.
- Cart/checkout use WooCommerce Blocks; My Account uses the shortcode.
- Store is in WooCommerce **Coming soon** mode.

## After
WordPress cannot use a grandchild theme, so the custom child theme replaces `blossom-woocommerce` and sits
directly on `best-shop`:

```
best-shop (parent, unmodified)            theme supports, menu locations, WC gallery support
└─ grifes-luxe (custom child theme)       ALL presentation: header/footer/templates/CSS/JS
grifes-core (custom plugin)               read-only catalog helpers: departments, brands, shop URL,
                                          brand labels, ?departamento= filter
```

### grifes-luxe
| File | Purpose |
|---|---|
| `functions.php` | dequeues parent CSS/JS/fonts, enqueues `assets/css/main.css` + `assets/js/theme.js`, front-page routing |
| `inc/helpers.php` | icons, section heads, breadcrumb, page/shop URL helpers (fallbacks if plugin inactive) |
| `inc/woocommerce.php` | loop/single hook layout, grid sizes, cart-count fragment, service notes |
| `header.php` / `footer.php` | announcement bar, wordmark, mega-menu (departments + brands), search overlay, mobile drawer |
| `front-page.php` | hero carousel, categories, new arrivals, values band, category rails, brands |
| `woocommerce.php` → `template-parts/shop-archive.php` / `shop-single.php` | product archives (sidebar filters/drawer) and product page |
| `woocommerce/content-product.php` | product card (template override) |
| `page.php`, `index.php`, `404.php` (+ `single/archive/search.php` → `index.php`) | content pages, cart/checkout/account wrapper |

Design tokens are CSS custom properties at the top of `main.css` (ivory paper, ink, champagne accent;
Cormorant Garamond + Jost, self-hosted under SIL OFL).

### Layout (iteration 2)
`header.php` opens `aside.gl-side` (vertical emerald sidebar, fixed on ≥1024 px, off-canvas drawer below)
and `div.gl-shell` (announcement bar, sticky top bar, `main`, footer), which is offset by `--gl-side-w`
(248 px at 1024–1279, 280 px from 1280). Palette tokens live at the top of `assets/css/main.css`.

### Visual groups
`grifes_core_department_map()` defines departments → groups → existing category slugs. Groups are used by
the sidebar, home banners, showcase tabs, archive chips and footer; the archive query for
`?departamento=X&grupo=Y` is extended in `woocommerce_product_query`. No product is re-categorised.

### Price display
`grifes-core/includes/locale.php` filters the read value of `woocommerce_price_thousand_sep`,
`woocommerce_price_decimal_sep`, `woocommerce_price_num_decimals` and `woocommerce_currency_pos` on the
front end (BRL only) → `R$ 2.590,00`. wp-admin still shows the stored values.

### Data rules
- Everything shown is queried live (`wc_get_products`, `get_terms`, native templates/hooks).
- Departments: client's Jaquetas / Bolsas / Óculos mapped to existing category slugs in
  `grifes_core_department_map()`; a department or category is only shown if it has published products.
- Images: only sizes that already exist for every photo (`medium`, `medium_large`, `large`, WooCommerce
  defaults). No new image sizes → no media regeneration on production. Cropping is CSS (`object-fit`).
- Copy is taken from the client's existing pages (home, Sobre, Política de Trocas) and site tagline.

## Front page routing
WooCommerce renders the product archive when the shop page is the front page. `grifes-luxe` uses
`template_include` to show `front-page.php` on the bare `/` only; any pagination, sorting or filter
(`?orderby=`, `?departamento=`, `/page/2/`) and `/shop/` still render the native archive.
