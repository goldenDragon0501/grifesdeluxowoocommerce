# Deployment & rollback

Production: https://grifesdeluxo.com (Hostinger). **No deployment without the project owner's explicit approval.**

## What gets deployed
Only code and design files we own:

| Deployable | Path on server |
|---|---|
| Child theme `grifes-luxe` | `public_html/wp-content/themes/grifes-luxe/` |
| Plugin `grifes-core` | `public_html/wp-content/plugins/grifes-core/` |

Never deployed: the database, `wp-config.php`, `devtools/`, `mu-plugins/000-local-loader.php`, uploads,
third-party plugins/themes, WordPress core.

Settings that must be changed by hand in the live wp-admin are listed per release in the deployment record
(e.g. activating the theme, assigning menus). Product, price, payment, shipping and webhook settings are never touched.

## Procedure (each release)
1. **Prepare locally**
   - `.\devtools\catalog-verify.ps1` → `CATALOG UNCHANGED`.
   - Screenshots desktop + mobile reviewed; checkout tested locally with an offline gateway.
   - `CHANGELOG.md` updated; commit tagged: `git tag -a release-YYYYMMDD-N -m "..."; git push --tags`.
   - Build the package: `git archive --format=zip -o C:\devstack\releases\release-YYYYMMDD-N.zip HEAD wordpress/wp-content/themes/grifes-luxe wordpress/wp-content/plugins/grifes-core`.
2. **Approval** — send the owner: release tag, file list, manual wp-admin steps, screenshots, rollback plan. Wait for an explicit "approved".
3. **Back up production** (immediately before deploying)
   - All-in-One WP Migration (or Hostinger backup) → full backup, download it, keep it outside the repo.
   - Also download the current copies of the folders that will be replaced (if they exist).
   - Note the currently active theme (Appearance → Themes) and active plugins.
4. **Deploy**
   - Upload the folders via SFTP / Hostinger File Manager to a temporary name (e.g. `grifes-luxe.new`), then rename
     old → `*.prev`, new → final name (near-atomic switch).
   - Perform the listed manual wp-admin steps.
   - If a page cache/LiteSpeed is present, purge it.
5. **Verify production** (read-only checks): home, category, product, cart, checkout page loads (no order placed),
   Mercado Pago methods visible at checkout, EnvioEcom quote appears, no PHP errors in Hostinger error log.
6. **Record** — fill in the deployment record below and update `CHANGELOG.md` (**DEPLOYED** + date).

## Rollback
Pick the smallest step that fixes the problem:

1. **Theme problem** → Appearance → Themes → re-activate the previous theme (`blossom-woocommerce` for the first
   release). Then re-assign menus if they were changed. No data is lost; products/orders are unaffected.
2. **Plugin problem** → Plugins → deactivate `grifes-core` (or rename its folder to `grifes-core.off` via SFTP if
   wp-admin is unreachable).
3. **Broken files** → via SFTP rename `grifes-luxe` → `grifes-luxe.bad` and `grifes-luxe.prev` → `grifes-luxe`
   (same for `grifes-core`).
4. **Last resort** → restore the pre-deployment backup from step 3. ⚠ A full restore overwrites orders and
   customers created after the backup — only with the owner's approval, and export new orders first.

## Release notes — first redesign release (pending approval)

**Files:** `wp-content/themes/grifes-luxe/`, `wp-content/plugins/grifes-core/` (new folders; nothing replaced).

**Manual wp-admin steps (in this order):**
1. Plugins → activate **Grifes Core**.
2. Appearance → Themes → activate **Grifes Luxe**. (Previous theme: Blossom Woocommerce — stays installed.)
3. Nothing else: navigation is built from existing categories/brands, no menus/widgets/image regeneration
   needed. Do **not** run "Regenerate thumbnails".
4. Leave WooCommerce "Coming soon" as the owner decides (the redesign doesn't change it).

**Checks after activation:** home, `/shop/`, a category, a brand page, a product (size buttons), cart,
checkout page shows Mercado Pago methods and an EnvioEcom shipping quote (do not place an order).

**Rollback:** Appearance → Themes → activate **Blossom Woocommerce**; Plugins → deactivate **Grifes Core**.
Nothing in the database was changed by the release except the active theme/plugin list, so this fully
restores the previous storefront.

## Deployment record

| Date | Release tag | Approved by | Manual steps done | Backup file | Result / rollback used |
|---|---|---|---|---|---|
| – | – | – | – | – | – |
