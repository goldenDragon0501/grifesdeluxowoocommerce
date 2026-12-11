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

The client catalog review app (`devtools/catalog/review-app/`, served at `/catalogo-revisao/` by the local preview
server through the Cloudflare tunnel) is local tooling: it is **never deployed** to production and never writes to
WooCommerce. Its data (SQLite, uploads, backups) lives in `C:\devstack\catalog\review\`, logins in
`C:\devstack\secrets\review-login.txt` (rotate: `set-passwords.ps1 -Rotate`). Rollback = stop the preview
(`devtools\preview\stop.ps1`) or restore a database copy from `C:\devstack\catalog\review\backups\` (stop the
preview first, copy the chosen `review-*.db` over `review.db`, delete `review.db-wal`/`review.db-shm`, restart).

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

## Release — Package A (AUTHORIZED): grifes-core 1.3.3 + grifes-luxe 1.3.3 — tag `release-20261204-A` (= commit 613e990)

Exactly the release the owner approved on 2026-12-02 (mobile cart redirect + first-attempt CEP); never uploaded.
Production today: core 1.3.2 + luxe 1.3.2 (snapshot 2026-12-04 05:25, catalog 162 items unchanged since 2026-12-02,
0 settings changed). Code only — no settings, pages, products, prices, stock, payment or EnvioEcom changes.
- `C:\devstack\releases\grifes-core-1.3.3.zip` — byte-identical to commit 613e990 (7/7 files), redirect ON.
- `C:\devstack\releases\grifes-luxe-1.3.3.zip` — byte-identical to commit 613e990 (34/34 files). Differs from
  production 1.3.2 only by the "added to cart" notice: emerald "Ir para a sacola" button (was grey/disabled-looking).
- NOT included: grifes-core 1.4.0 (handbags "sob consulta"), grifes-luxe 1.4.0 (Package B).

Local test of exactly this pair (2026-12-04, production view): mobile flow 4/4 (320/390/430 + 390 slow 3G: phone
lands in the sacola, CEP filled first attempt, totals correct), 1440 desktop notice, cart journey 22/22,
interactions 10/10, CEP suite 72/72 (deterministic: lookups from fixtures, outages simulated), page audit 17 pages
x 3-4 widths: 0 overflow / broken images / blocking layers / JS errors. On phones the card quick add shows the toast
"Adicionado à sacola · Ver sacola" (the direct jump from cards is part of Package B).

**Steps (owner's admin account — no FTP/SSH access exists for us):**
0. Full backup: Hostinger → Sites → Backups → "Criar backup" (or All-in-One WP Migration → Exportar → Arquivo) and
   download it. Then `.\devtools\live\snapshot.ps1 -Label before-pkgA`.
1. Plugins → Adicionar novo → Enviar plugin → `grifes-core-1.3.3.zip` → "Substituir o atual pelo enviado".
2. Aparência → Temas → Adicionar novo → Enviar tema → `grifes-luxe-1.3.3.zip` → "Substituir o atual pelo enviado".
3. Purge LiteSpeed/Hostinger cache if present.
**Verify (read-only, no order is ever sent):** `.\devtools\live\snapshot.ps1 -Label after-pkgA -Compare <before dir>`
(versions 1.3.3/1.3.3, catalog/settings/gateways/zones unchanged); `.\devtools\live\audit.ps1` (Mercado Pago
methods, no boleto, EnvioEcom rates); `.\devtools\mobile-flow-test.ps1 -Live -Widths 320,390,430 -Runs 2` and
`-Widths 390 -Runs 2 -Network slow3g` (after add → /cart/, CEP filled first attempt); `.\devtools\cep-transition-test.ps1
-Live` (outages simulated in the page: manual entry, no stale quotes; orders blocked in the page) and with
`-RealServices`; `.\devtools\ui-interaction-test.ps1 -Live -Widths 390`; `.\devtools\link-check.ps1 -Live`;
`.\devtools\perf-measure.ps1 -Live` (compare with `C:\devstack\screens\perf\live-*-390.json`); a real phone.
**Rollback:** re-upload `grifes-core-1.3.2.zip` and `grifes-luxe-1.3.2.zip` with "Substituir" (verified 2026-12-04:
identical to the files production serves). Without a re-upload: `add_filter( 'grifes_core_mobile_cart_redirect',
'__return_false' );` turns the redirect off.

## Release — Package B (NEEDS CLIENT APPROVAL): grifes-luxe 1.4.0 — tag `release-20261204-1`

Visual/usability changes (CHANGELOG "customer-experience completion"): mobile footer centring, card quick add →
sacola on phones, "sacola" wording, size hint, shipping line, SEO tags hidden, larger tap targets, home "Como comprar"
+ brands + contact, gallery loading. Requires grifes-core ≥ 1.3.3 (Package A first). Package
`C:\devstack\releases\grifes-luxe-1.4.0.zip` (byte-identical to the tag). Same steps as Package A step 2 + the same
verification, plus `.\devtools\site-audit.ps1 -Live -Label live-after-b`. Rollback: re-upload `grifes-luxe-1.3.3.zip`.
Client approval items: `docs/reports/2026-12-04-aprovacoes-cliente-ptbr.md`.

**Package B revision 2 — grifes-luxe 1.5.0 (fluid design layer, three directions) — LOCAL, awaiting the owner's
choice of direction and the client's approval.** Supersedes 1.4.0 as Package B once approved. Before packaging: set the
chosen direction as the default of `grifes_luxe_design_direction` in `inc/design.php`, rebuild the zip from a tag,
repeat the Package B checks. Rollback: re-upload `grifes-luxe-1.3.3.zip` (Package A theme). Package A is unaffected.

### FINAL RELEASE — grifes-core 1.3.3 + grifes-luxe 1.6.0 "Royal Emerald" (owner-approved 2026-12-04) — **DEPLOYED** (uploaded by the owner via wp-admin; verified 2026-12-10)

**Post-deployment verification 2026-12-10 (read-only, no order):** snapshot `snapshot-20261210-111411-after-royal`:
grifes-core 1.3.3 + grifes-luxe 1.6.0 active; 77 settings, gateways, shipping zones and cart/checkout pages unchanged.
Catalog 194 items: the 162 baseline items untouched + 24 handbags (+8 variations) published by the client in wp-admin
on 2026-12-06/07 (not part of this release). `live/audit` OK (6 EnvioEcom rates for 01310-100, 4 Mercado Pago methods,
no boleto); site-audit 17 pages x 9 widths: 0 overflow / broken / distorted / JS errors / blocking layers, max CLS 0.01
(privacy 404 = draft awaiting client approval); mobile flow 2/2 (CEP autofill, 6 rates, total 2412.33); UI 10/10;
links 70 / 0 broken; perf (phone, live) FCP 2.0-2.3 s, LCP home 2.2 / category 3.0 / product 3.8 s.
The 1.3.2 rollback zips remain the rollback path; they now differ from the live files, as expected.

Tag `release-20261204-royal` (theme from commit 3eabca3; core = `release-20261204-A`). Production today: core 1.3.2 +
luxe 1.3.2 (Package A was never uploaded, so this release includes it).

| Package | SHA-256 | Verified |
|---|---|---|
| `C:\devstack\releases\grifes-core-1.3.3.zip` | `C3CD2E277F23FCCA8FAD7A972E7DC7ADB612D5D2C1AE41D003DBF6926214E6F4` | 7/7 files = tag A; no handbag module (no consult.php) |
| `C:\devstack\releases\grifes-luxe-1.6.0.zip` | `6CC18CF9354F071F3B22C3A2728A7E726ADC98B7A4F13277DFB6C5E2BAF128FD` | 37/37 files = 3eabca3; only logo images; no A/B/C prototypes, no switcher, no dev code |
| rollback `grifes-core-1.3.2.zip` | `29768C4361C0E33B82DD5B948B7BAC31B028D6C0215000B98BEA1AC883BA36B9` | matches the files production serves |
| rollback `grifes-luxe-1.3.2.zip` | `E15EE7447B8B2AA1DE2834895E86B28C535FE9283104DE48CA2173204ACDBF5C` | matches the files production serves |

**Gates (all required before the upload):** (1) fresh full Hostinger backup (files + database) created AND downloaded;
(2) Flávia's approval of the Royal Emerald visual update; (3) `.\devtools\live\snapshot.ps1 -Label before-royal-final`
shows catalog 162 items / sha 5E31C13E…7DD0, settings 77, gateways and zones unchanged.

**Installation (wp-admin, ~5 min, no database change):**
1. Plugins → Adicionar novo → Enviar plugin → `grifes-core-1.3.3.zip` → Instalar agora → **"Substituir o atual pelo
   enviado"**. Confirm the list shows Grifes Core 1.3.3, active.
2. Aparência → Temas → Adicionar novo → Enviar tema → `grifes-luxe-1.6.0.zip` → Instalar agora → **"Substituir o atual
   pelo enviado"**. Confirm Grifes Luxe 1.6.0 is the active theme. (Do not activate any other theme.)
3. Purge caches if present (LiteSpeed/Hostinger cache: "Limpar todo o cache"; Cloudflare if used). Assets are
   versioned (`?ver=1.6.0.<mtime>`) so browsers fetch the new CSS/JS.

**Post-deployment verification (read-only, no orders):** `.\devtools\live\snapshot.ps1 -Label after-royal -Compare
<before-royal-final dir>` (expect versions 1.3.3/1.6.0, catalog 162 + same sha, 0 settings changed, gateways/zones
unchanged); `.\devtools\live\audit.ps1`; `.\devtools\site-audit.ps1 -Live -Label live-after-royal`;
`.\devtools\mobile-flow-test.ps1 -Live -Runs 2`; `.\devtools\cep-transition-test.ps1 -Live`;
`.\devtools\ui-interaction-test.ps1 -Live -Widths 390`; `.\devtools\link-check.ps1 -Live`;
`.\devtools\perf-measure.ps1 -Live -Label live-after-royal`; `.\devtools\compare-shots.ps1 -Live` (screenshots); one
real phone. Checkout must list Mercado Parcelado, Pix, Mercado Pago, Cartão; boleto/lotérica absent.

**Rollback (critical regression):** Plugins → Enviar plugin → `grifes-core-1.3.2.zip` → Substituir; Aparência → Temas →
Enviar tema → `grifes-luxe-1.3.2.zip` → Substituir; purge cache; rerun snapshot compare. Last resort: restore the
Hostinger backup taken in gate (1) — files only unless the database was demonstrably affected (it is not touched by
this release; restoring the DB would discard orders placed after the backup).

**Package B revision 3 — grifes-luxe 1.6.0 "Royal Emerald" (combined direction, default) — LOCAL, NOT packaged.**
Supersedes revision 2. No zip is built until the owner approves the visual result (then the client approval items).
The A/B/C prototypes remain selectable locally (`?local-dir=r|a|b|c`). After approval: optionally drop the unused
directions from `fluid.css`/`inc/design.php`, tag, build `grifes-luxe-1.6.0.zip` from the tag, rerun the Package B
checks (site-audit 8 widths, cart journey, ui, mobile flow, perf). Theme-only release: no database, payment, shipping
or product change. Rollback: re-upload `grifes-luxe-1.3.3.zip` (Package A theme) in wp-admin, then clear caches.
## Release notes — handbag collection "sob consulta" (grifes-core 1.4.0 + grifes-luxe 1.3.5) — NOT APPROVED YET

Local only. Includes the pending luxe 1.3.4 mobile-footer change. Production requires, after explicit approval:
1. Full production backup + `devtools/live/snapshot.ps1 -Label before-bags`.
2. Upload grifes-core 1.4.0 and grifes-luxe 1.3.5 (zips in `C:\devstack\releases\`).
3. Create the 16 products on production as **draft or private** (never publish purchasable): 48 photos to the
   Media Library + products via REST (`/wc/v3/products`, same fields as `import-bags.php`; tool to be written
   when approved). Existing products, prices, stock, Mercado Pago and EnvioEcom are not touched.
4. Snapshot compare (only the new products/terms may differ), storefront checks as in `test-bags-site.ps1`.

**Rollback:** move the 16 new products (SKU `GL-*`) and their attachments to the trash; restore the previous
grifes-core / grifes-luxe zips. Local rollback: `C:\devstack\backups\local-db-before-bags-20261203-023121.sql`.
## Release notes — mobile cart flow + first-attempt CEP (grifes-core 1.3.3 + grifes-luxe 1.3.3) — `release-20261202-4` — APPROVED 2026-12-02, NOT UPLOADED (superseded by release-20261204-1)

Packages: `C:\devstack\releases\grifes-core-1.3.3.zip`, `C:\devstack\releases\grifes-luxe-1.3.3.zip`. Code only:
no settings, pages, products, prices, payment or EnvioEcom changes. Mobile direct-to-cart redirect is included but
OFF (needs the owner's approval; enabling it is a one-line change in a rebuilt package, no wp-admin setting).
**Steps:** backup → Plugins → Enviar plugin → `grifes-core-1.3.3.zip` → "Substituir o atual pelo enviado" →
Aparência → Temas → Enviar tema → `grifes-luxe-1.3.3.zip` → "Substituir" → purge cache (if any) → verify:
`.\devtools\mobile-flow-test.ps1 -Live -Runs 3 -Network slow3g` and `.\devtools\cep-transition-test.ps1 -Live`
(no order is ever placed) + a real phone: add a product → "Ir para a sacola" → checkout → type the CEP at once.
**Rollback:** re-upload `grifes-core-1.3.2.zip` and `grifes-luxe-1.3.2.zip` with "Substituir".

## Release notes — CEP validation + lookup fallback (grifes-core 1.3.2) — `release-20261202-3` — DEPLOYED 2026-12-02

Supersedes 1.3.1 (`release-20261202-2`, never deployed). Package: `C:\devstack\releases\grifes-core-1.3.2.zip`
(plugin only; theme stays 1.3.2). No settings, pages, zones, products, payment or webhook changes; EnvioEcom
plugin and its settings untouched. Tested locally (CHANGELOG, 60/60). New outside service: BrasilAPI
(brasilapi.com.br, only the CEP is sent from the customer's browser, same as ViaCEP).
**Steps:** backup → Plugins → Adicionar novo → Enviar plugin → `grifes-core-1.3.2.zip` → "Substituir o atual
pelo enviado" → purge cache (if any) → verify read-only: `.\devtools\live\checkout-browser-test.ps1` (valid CEPs
fill + real EnvioEcom quotes) and on a phone: valid CEP → 00000-000 ("CEP inválido", address cleared, no frete,
total = subtotal, "Finalizar pedido" blocked) → valid CEP (re-quoted). No order placed.
**Rollback:** re-upload `grifes-core-1.3.0.zip` with "Substituir". Without a rollback: unknown-CEP block off with
`add_filter( 'grifes_core_cep_block_unknown', '__return_false' );`, state/CEP check off with
`add_filter( 'grifes_core_cep_check_state', '__return_false' );`.

## Release notes — checkout fixes (grifes-core 1.3.0 + grifes-luxe 1.3.2) — `release-20261202-1`

Client-authorised (2026-12-01): disable Boleto and Lotérica; fix CEP autofill. Tested locally only (see CHANGELOG).
Packages: `C:\devstack\releases\grifes-core-1.3.0.zip`, `C:\devstack\releases\grifes-luxe-1.3.2.zip`.

**Live audit 2026-12-02** (`devtools/live/audit.ps1`, public pages + Store API, read-only): theme 1.3.1 active,
grifes-core < 1.3.0, cart + checkout still BLOCK layout (no CPF field, no CEP autofill), boleto/lotérica no longer
offered, **every product returns `needs_shipping = false`** → shipping is switched off store-wide
(General → "Local(is) de entrega" = disable) or the variations are marked Virtual. A shipping zone alone would not
fix it. `devtools/live/checkout-fix.ps1` (application password in `C:\devstack\secrets\live-wp.txt`) reports both
and applies: classic pages, boleto off, Brasil zone + EnvioEcom, shipping locations re-enabled, PT privacy text.
Virtual flags are only reported (product data is the owner's).

**Authenticated read-only inspection 2026-12-02 11:12** (`checkout-fix.ps1` without `-Apply`; backup
`C:\devstack\backups\live-20261202-111241\state-before.json`) corrects the cause: shipping locations = '' (all
countries – NOT disabled), no Virtual products/variations. The live store has **no shipping zone with any
method** (only the default "Locais não cobertos…" zone, empty), and `WC_Cart::needs_shipping()` returns false when
`wc_get_shipping_method_count()` is 0. EnvioEcom 1.0.10 is active and registered as a method; store postcode is set.
Installed: grifes-core 1.2.0, grifes-luxe 1.3.1. Boleto e lotérica already disabled. Plan: cart #8 + checkout #9 →
shortcodes, create zone "Brasil" (BR) + EnvioEcom, PT privacy text.

**Production steps (in this order; owner's admin account; no database import):**
0. Backup (Hostinger → Backups, or All-in-One WP Migration export). Note the current state of each item below.
1. **Payments** – WooCommerce → Configurações → Pagamentos → "Boleto e lotérica" (Mercado Pago) → switch **off**
   → Salvar. Do not open/change credentials. Pix and Cartão de crédito stay on.
2. **Shipping zone** – WooCommerce → Configurações → Entrega. If there is no zone covering Brasil with the
   **EnvioEcom** method: Adicionar zona → Nome "Brasil" → Regiões "Brasil" → Adicionar método → EnvioEcom → Salvar.
   (If a zone already exists with EnvioEcom, change nothing.)
3. **Plugin + theme update** – Plugins → Adicionar novo → Enviar plugin → `grifes-core-1.3.0.zip` → "Substituir
   o atual pelo enviado". Aparência → Temas → Adicionar novo → Enviar tema → `grifes-luxe-1.3.2.zip` → Substituir.
4. **Classic cart** – Páginas → "Carrinho" → editar → select the Cart block → in the block sidebar choose
   "Mudar para o carrinho clássico" (or delete the block and add a **Shortcode** block with `[woocommerce_cart]`)
   → Atualizar.
5. **Classic checkout** – Páginas → "Finalizar compra" → same, "Mudar para a finalização clássica" (or Shortcode
   block `[woocommerce_checkout]`) → Atualizar.
6. Purge LiteSpeed cache (if present).
7. **Verify** (no order placed): add a product → Sacola → "Calcular frete" with a real CEP shows EnvioEcom rates;
   Finalizar compra → type a CEP (e.g. 01310-100) → rua/bairro/cidade/estado fill, cursor in Número; CPF/Número/
   Bairro fields visible; shipping rates appear and the total = subtotal + frete; payment list shows Pix and
   cartão, **no boleto/lotérica**; check on a phone too.
8. Optional: WooCommerce → Configurações → Contas e privacidade → "Política de privacidade" checkout text is in
   English – translate if the owner wants.

**Rollback:** pages → Revisões → restore the previous (block) version of Carrinho / Finalizar compra; re-enable
"Boleto e lotérica" only if the owner asks; re-upload the previous zips (`grifes-core-1.2.0`, `grifes-luxe-1.3.1`)
with "Substituir"; delete the "Brasil" zone only if it was created in step 2 and causes problems.
No product, price, order or credential data is changed by this release.

## Release notes — first redesign release (grifes-luxe 1.3.1 + grifes-core 1.2.0) — NOT APPROVED YET

> 1.3.1: **no home intro** – the client chose to open straight into the store. The intro is off by default and
> nothing of it is output; the 1.3.0 notes below about the intro apply only if it is ever re-enabled with
> `add_filter( 'grifes_luxe_splash_enabled', '__return_true' );`. Do not enable it without the client's request.

> 1.3.0 adds the client's crown logo (theme file, no wp-admin step) and the home intro "Vitrine Dourada".
> The intro needs no settings and is on by default; to switch it off without a redeploy, add
> `add_filter( 'grifes_luxe_splash_enabled', '__return_false' );` to a site plugin. It presents product #702
> (falls back to the newest published product with a photo if #702 is unpublished).
> Three intro concepts exist (vitrine = default, editorial, galeria). To publish B or C after the client
> chooses, add `add_filter( 'grifes_luxe_splash_concept', fn() => 'editorial' );` (or `'galeria'`) to a site
> plugin – no file changes. Rollback for the intro alone: the `grifes_luxe_splash_enabled` filter. Do not set a Customizer logo unless the client asks (it would
> replace the crown logo).

> 1.2.0: Bolsas/Óculos "Em breve" items and the placeholder "Complete o look" panel are **local preview
> only** (`grifes_core_show_upcoming`, off on production). Publishing them requires the owner's approval:
> add `add_filter( 'grifes_core_show_upcoming', '__return_true' );` to a site plugin only after approval.

Status: **deployment ordered by the project owner on 2026-12-01** (release `release-20261201-1`). Packages
(wp-admin upload, outside the repo): `C:\devstack\releases\grifes-core-1.2.0.zip` (Plugins → Add New → Upload)
and `C:\devstack\releases\grifes-luxe-1.3.1.zip` (Appearance → Themes → Add New → Upload). Built with
`git archive --prefix=<slug>/ HEAD:<path>`; catalog-verify: CATALOG UNCHANGED. Production catalog was edited by
the client on 2026-11-29/30 – navigation is built dynamically from live categories/brands, so no catalog sync.

**Files:** `wp-content/themes/grifes-luxe/`, `wp-content/plugins/grifes-core/` (new folders; nothing replaced).

**Manual wp-admin steps (in this order):**
1. Plugins → activate **Grifes Core** (enables the R$ 2.590,00 price display immediately – display only).
2. Appearance → Themes → activate **Grifes Luxe**. (Previous theme: Blossom Woocommerce — stays installed.)
3. Settings → General → Tagline: write down the current value, then set
   `Há mais de 20 anos levando o luxo acessível direto para você!`
4. Nothing else: navigation/grouping is built from existing categories/brands; no menus, widgets or image
   regeneration. Do **not** run "Regenerate thumbnails". Do not change WooCommerce currency settings.
5. Keep WooCommerce "Coming soon" enabled until the client approves the website.

**Checks after activation (preview while logged in as admin):** home, `/shop/`, a group link (Jaquetas
Masculinas shows 11), a brand page, a product (size buttons), cart, checkout shows Mercado Pago methods and
an EnvioEcom shipping quote (do not place an order), prices formatted `R$ 2.590,00`.

**Rollback:**
1. Appearance → Themes → activate **Blossom Woocommerce**.
2. Plugins → deactivate **Grifes Core** (price format returns to the stored setting automatically).
3. Settings → General → restore the tagline written down in step 3 (if desired).
No product, price, order, payment, shipping or webhook data is touched by this release.

## Catalog data upload — Saint Laurent bags as DRAFTS (client request 2026-12-10) — **UPLOADED 2026-12-11 (drafts) — REVERTED 2026-12-11**

**UPLOADED 2026-12-11 as drafts. Approved by the owner on 2026-12-11 ("owner, 2026-12-11").**
- Prerequisites: the owner confirmed the authenticity/authorization check, the Hostinger backup and the review of all
  30 products; a dedicated `grifes-import` application password was used. (An earlier one was revoked because it
  appeared in a screenshot.)
- Snapshots: before `snapshot-20261211-043145-before-ysl-drafts` (194 items), after
  `snapshot-20261211-045641-after-ysl-drafts` (224 items).
- Dry run: 30 to create, 0 skipped, categories [20, 26]. Import: 30 created, 0 skipped, 0 failed; 178 photos.
- Item-by-item comparison: the 194 existing items are unchanged; 30 new items, all draft, SKU BO-YS-*, Bolsas + YSL,
  no price. 77 settings, gateways, shipping zones and cart/checkout pages unchanged.
- Public check: the YSL category page and the shop search show none of the drafts.
- Package and report: `C:\devstack\catalog\imports\ysl-30-20261211\plan\import-live-20261211-045632.json`. Rollback:
  `import-plan.py <plan> --site live --rollback <that report> --apply --approved-by "<name, date>"` (drafts only).
- Left for the client in wp-admin: final title, prices, stock, box size, then Publicar. Brand/tags added 2026-12-11 (owner request): brand YSL #127, tags "YSL bag" #131, "saint laurent bag" #129,
  "bolsa YSL" #130, plus one model tag each (new: YSL crossbody/tote/envelope/jamie/gaby/sunset/icare bag, #195-#201), via
  `enrich-drafts.py`. Log with before/after per product: `import-live-20261211-045632.json.enrich-live-20261211-094601.json`.
  Snapshot `snapshot-20261211-094615-after-ysl-enrich`: catalog fingerprint, settings, gateways, zones and pages unchanged.
- Titles 2026-12-11 (owner request): "[COMPLETAR] " prefix removed from the 30 drafts (title only, still draft) via
  `enrich-drafts.py --strip-title-prefix`. Log: `import-live-20261211-045632.json.title-live-20261211-095357.json` (old/new
  title each). Snapshot `snapshot-20261211-095400-after-ysl-titles`: only the 30 titles differ; settings, gateways,
  zones and pages unchanged.
- **REVERTED 2026-12-11 (owner request: "revert the site to the state before the 30 products were uploaded").**
  The account `higor` was changed from Administrator to Editor by the site owner, then to Shop Manager; the revert ran
  as Shop Manager. State found before the revert: BO-YS-030 (#1578) already deleted in wp-admin, BO-YS-020 (#1510) in
  the trash, BO-YS-009 renamed "NOME ERRADO", 6 other drafts edited in wp-admin; no prices or stock added.
  `devtools/catalog/revert-import.py` (dry run first, then `--apply --approved-by "owner, 2026-12-11 (revert request)"`)
  deleted 29 products (draft/trash only, SKU checked), all 178 photos and the 7 tags it had created (#195-#201, unused).
  Kept: brand YSL #127 and tags #129/#130/#131 (they existed before). Result: 194 items, item-by-item identical to the
  before-upload snapshot `snapshot-20261211-043145-before-ysl-drafts` (0 new, 0 removed, 0 changed); 0 BO-YS products
  (trash included) and 0 of the 178 photos remain. Full JSON copies of every deleted product, photo and tag, plus the
  log: `C:\devstack\catalog\imports\ysl-30-20261211\plan\revert-live-20261211-154242\`. (`snapshot.ps1` needs
  Administrator rights for the plugin list, so the catalog part was compared by `revert-import.py` itself.)

Content only (no code, no settings). Creates 30 draft products (SKU `BO-YS-001`…`030`) in Bolsas → YSL with 4–6
photos each, alt text, weight 1 kg and the supplier's bag size. Title starts with `[COMPLETAR]`; prices, stock and
box size are empty. Drafts are invisible in the store; the client completes and publishes each one in wp-admin
(Produtos → Rascunhos). Existing products, categories, prices, stock, payment and shipping are never touched
(the importer only creates; any SKU that already exists is skipped).

Tested locally 2026-12-11: 30 created / 0 failed; re-run 0 created / 30 skipped; all 30 draft, empty slug, YSL
category, 0 visible in the YSL listing; one draft completed and published → slug from the final title, purchasable,
listed; rollback deletes only items still in draft (a published one is kept).

**Prerequisites:** owner's written approval · fresh full Hostinger backup · `snapshot.ps1 -Label before-ysl-drafts`
· a write-enabled application password in `C:\devstack\secrets\live-wp-write.txt` (user + password, two lines;
can be revoked in wp-admin → Users → Profile right after) · the identical plan applied to local first (enforced).

**Procedure**
1. `python -I devtools/catalog/sheet-to-plan.py - <products_30.json> <plan-dir> --brand "Saint Laurent" --subcategory-name YSL --sku-prefix BO-YS`
2. `python -I devtools/catalog/import-plan.py <plan-dir> --site local --apply` (then local rollback, see below)
3. `python -I devtools/catalog/import-plan.py <plan-dir> --site live` (dry run: 30 "would create", 0 skipped)
4. `python -I devtools/catalog/import-plan.py <plan-dir> --site live --apply --approved-by "<owner, date>"`
5. `snapshot.ps1 -Label after-ysl-drafts -Compare <before>`: expect only 30 new drafts (+ media), everything else equal.
6. Revoke the write application password.

**Rollback:** `python -I devtools/catalog/import-plan.py <plan-dir> --site live --rollback <plan-dir>/import-live-<ts>.json --apply`
deletes exactly the products and photos listed in the report, but only those still in draft (anything the client
already published is left alone and listed). Full fallback: restore the Hostinger backup.

## Release — grifes-luxe 1.6.2 (1.6.1 + "Cintos" department) — tag `release-20261211-2` — OWNER APPROVED, NOT UPLOADED (needs an admin)

**Upload this instead of 1.6.1** — it contains everything in 1.6.1 below plus the Cintos department (category
`cintos`, id 245 on production, created 2026-12-11). Theme-only; production keeps **grifes-core 1.3.3**.

| File | Content |
|---|---|
| `C:\devstack\releases\grifes-luxe-1.6.2.zip` | theme folder `grifes-luxe/` from tag `release-20261211-2`, 46 entries, SHA-256 `CDD638AFA81CC6209E4F773DBAC91F6DC65D2ACAC9820001D79E7E6EC550C295` |

Changed vs 1.6.1: `inc/helpers.php` (Cintos department filter + belt icon), `header.php` (icon, "Ver todos"),
`front-page.php` (banner icons, belts in "Complete o look"), `style.css` / `functions.php` (version).

**Steps:** as for 1.6.1 below, with `grifes-luxe-1.6.2.zip`; confirm "Grifes Luxe 1.6.2" is active.
**Verify (read-only):** the 1.6.1 checks below; once a belt is **published**, "Cintos" appears between Calçados and
Óculos with "Ver todos" and Chanel under Marcas; `/product-category/cintos/` lists it.
**Rollback:** `grifes-luxe-1.6.0.zip` as below (1.6.1 is never live on its own).

## Release — grifes-luxe 1.6.1 (sidebar: brands per department + Calçados) — tag `release-20261211-1` — SUPERSEDED BY 1.6.2, NOT UPLOADED

**Why:** on the live site the sidebar shows every brand inside the Jaquetas panel (bag brands and the shoe brand Chanel
appear under "Jaquetas") and footwear has no menu entry. Theme-only fix; production keeps **grifes-core 1.3.3**
(the local grifes-core 1.4.0 "sob consulta" is NOT part of this release).

| File | Content |
|---|---|
| `C:\devstack\releases\grifes-luxe-1.6.1.zip` | theme folder `grifes-luxe/` from tag `release-20261211-1`, 46 entries, SHA-256 `8A28899892662C6418BD10A81231796D362C3782172E611339714548AB8CF907` |

Changed files: `header.php`, `inc/helpers.php`, `template-parts/shop-archive.php`, `style.css`, `functions.php` (version).
No settings, products, categories, menus or plugins change. Compatible with grifes-core 1.3.3 (uses only its existing
`grifes_core_department_map` filter, `grifes_core_product_ids_in()`, `grifes_core_department_slugs()` and the
`?departamento=` query hook).

**Steps (owner, wp-admin):**
1. Backup: All-in-One WP Migration (or Hostinger) full backup, downloaded.
2. Aparência → Temas → Adicionar novo → Enviar tema → `grifes-luxe-1.6.1.zip` → Instalar agora →
   **"Substituir o atual pelo enviado"**. Confirm "Grifes Luxe 1.6.1" is the active theme.
3. Purge LiteSpeed/Hostinger cache if enabled.

**Verify (read-only):** `/marca/burberry/` → sidebar "Jaquetas › Marcas" lists only jacket brands; "Bolsas" opens
with its own brands; once a footwear product is **published**, "Calçados" appears with Femininos + its brands.
Brand links carry `?departamento=`; product, cart and checkout pages unchanged; no PHP errors in the Hostinger log.

**Rollback:** Aparência → Temas → Enviar tema → `C:\devstack\releases\grifes-luxe-1.6.0.zip` → "Substituir o atual pelo
enviado" (SHA-256 6CC18CF9354F071F3B22C3A2728A7E726ADC98B7A4F13277DFB6C5E2BAF128FD), purge cache.

## Deployment record

| Date | Release tag | Approved by | Manual steps done | Backup file | Result / rollback used |
|---|---|---|---|---|---|
| 2026-12-02 | release-20261202-3 | Project owner (approved; owner uploaded the zip) | grifes-core 1.3.0 → 1.3.2 via Plugins → Enviar plugin → Substituir. No settings changed (read-only check: pages, gateways, zones, privacy text unchanged) | `C:\devstack\backups\live-20261202-140433\state-before.json` (settings snapshot); code rollback = `grifes-core-1.3.0.zip` | Verified live, no order (order requests blocked in the test browser): `cep-transition-test.ps1 -Live` 48/48 at 1440 + 390 with real EnvioEcom quotes; `audit.ps1` OK (Mercado Pago methods only, 0 boleto mentions, classic layout, CPF, PT privacy text) |
| 2026-12-02 | release-20261202-1 | Project owner ("Approved", 4 listed changes only) | Owner uploaded grifes-core 1.3.0 + grifes-luxe 1.3.2; `checkout-fix.ps1 -Apply`: cart #8/checkout #9 → classic, zone #1 Brasil + EnvioEcom, PT privacy text | `C:\devstack\backups\live-20261202-113259\` (state-before.json, applied.txt) | Verified live desktop + mobile, no order; no rollback. Rollback: page Revisions (or backup content), delete zone #1, restore privacy text from backup |
