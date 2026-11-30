# grifesdeluxo.com — project rules (permanent)

Luxury visual redesign of an existing WooCommerce store. Local: http://localhost:8080
(start with `.\devtools\start.ps1`; previews of the coming-soon store: append `?local-preview=1`).

## Working rules
1. All development happens locally (localhost:8080). Never access or modify production without explicit approval.
2. Review the existing theme architecture before changing anything.
3. Custom code lives in the custom child theme `grifes-luxe` (presentation) and the custom plugin `grifes-core` (commerce logic). Never edit third-party themes/plugins.
4. Every interface fully responsive (test at 390 px and 1440 px: `.\devtools\screenshot.ps1`).
5. Sophisticated luxury e-commerce aesthetic.
6. Test every completed feature locally.
7. Commit **and push** after every completed and verified task.
8. Maintain `CHANGELOG.md` and `docs/DEPLOYMENT.md`.
9. Never commit sensitive data, DB backups, customer information or credentials.
10. Never overwrite the production database.
11. Preserve Mercado Pago, EnvioEcom, products, prices, shipping, webhooks and orders.
12. Ask for approval before every production deployment.
13. Every deployment has a written rollback procedure.
14. Local safety/preview code lives in `devtools/local/` (loaded by a git-ignored mu-plugin loader), never in deployable folders.

## Product catalog = single source of truth (visual redesign only)
- Never create, rename, reprice, delete, duplicate or re-categorize products; never invent brands, discounts or collections.
- No placeholder, stock or AI imagery; use original Media Library photos (presentation via CSS only). Ask before adding any new imagery.
- Everything shown must come dynamically from real WooCommerce data (native APIs/hooks/templates).
- Client categories: Jaquetas, Bolsas, Óculos. Show only categories/brands with published products; don't publish empty collections without approval.
- Before/after any catalog-affecting work: `.\devtools\catalog-verify.ps1` must report CATALOG UNCHANGED
  (baseline in `C:\devstack\baselines\`, created with `-Baseline`).
