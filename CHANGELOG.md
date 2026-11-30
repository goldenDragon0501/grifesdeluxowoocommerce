# Changelog

All notable changes to this project. Dates are local (America/Sao_Paulo).
Format: [Keep a Changelog](https://keepachangelog.com/). Production deployments are marked **DEPLOYED**.

## [Unreleased]

### Added — luxury storefront redesign (local, not deployed)
- Child theme **`grifes-luxe` 1.0.0** (parent `best-shop`): new design system (ivory/ink/champagne,
  Cormorant Garamond + Jost self-hosted), sticky header with department/brand mega-menu, search overlay,
  mobile drawer, editorial home (hero carousel of real products, category tiles, new arrivals, values band,
  category rails, brand strip), archive with filter sidebar/drawer, redesigned product cards (hover second
  photo), product page (sticky summary, size buttons mirroring WooCommerce selects, service notes, tabs),
  styled cart/checkout blocks, account, content pages, 404, footer. Fully responsive (390 px → 1440 px+).
- Plugin **`grifes-core` 1.0.0**: read-only catalog helpers (departments Jaquetas/Bolsas/Óculos built from
  existing categories, brands with products, shop URL, brand labels, `?departamento=` archive filter).
- `docs/theme-architecture.md`.

### Verified
- `catalog-verify.ps1`: CATALOG UNCHANGED (168 products/variations, prices, SKUs, stock, attributes,
  variations, taxonomies, descriptions, photo file hashes).
- Add-to-cart of a real variation (#817 / P) → cart shows R$ 2.590 (regular R$ 9.890) from store data.
- No PHP notices/errors from the new code; uploads byte-identical to the backup.

### Fixed (local only)
- A local `wp media regenerate` run re-encoded 212 WordPress-generated image copies (incl. 6 `-scaled`
  gallery files of product #767), detected by the catalog check. Restored byte-for-byte from the backup and
  attachment metadata restored; the theme now uses only existing image sizes so production never needs
  regeneration.

### Added
- `CLAUDE.md` with the permanent project rules and the product preservation policy.
- Catalog baseline/verification tooling: `devtools/catalog-snapshot.php` + `devtools/catalog-verify.ps1`
  (all products and variations, meta, taxonomies, image file hashes; read-only). Baseline taken 2026-11-30
  (27 published + 6 trashed products, 135 variations, 332 image references).
- `devtools/screenshot.ps1`: headless desktop (1440 px) and mobile (390 px) screenshots of the local site.
- `devtools/local/preview.php`: local-only bypass of WooCommerce "Coming soon" mode via `?local-preview=1`
  (the store setting is unchanged).
- `docs/DEPLOYMENT.md`: deployment and rollback procedure.

### Changed
- Local safety guards moved from `wp-content/mu-plugins/000-local-safety.php` to `devtools/local/safety.php`,
  loaded by the git-ignored `mu-plugins/000-local-loader.php`, so nothing local-only sits in deployable folders.

## 2026-11-30 — Local environment restored
- Local WordPress 7.1.5 / WooCommerce 11.3.1 / PHP 8.3 / MariaDB 11.8 restored from the production backup.
- Git repository and GitHub remote set up.
