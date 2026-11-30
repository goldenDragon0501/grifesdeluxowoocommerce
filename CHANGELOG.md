# Changelog

All notable changes to this project. Dates are local (America/Sao_Paulo).
Format: [Keep a Changelog](https://keepachangelog.com/). Production deployments are marked **DEPLOYED**.

## [Unreleased]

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
