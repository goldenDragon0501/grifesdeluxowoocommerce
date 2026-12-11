# Changelog

All notable changes to this project. Dates are local (America/Sao_Paulo).
Format: [Keep a Changelog](https://keepachangelog.com/). Production deployments are marked **DEPLOYED**.

## [Unreleased]

### Added — grifes-luxe 1.6.2: "Cintos" department (tag `release-20261211-2`; includes 1.6.1; NOT uploaded, owner approved — needs an admin to upload)
- New department **Cintos** (belt icon, "Ver todos" + its own "Marcas" list) in the sidebar, after Calçados and
  before Óculos, added through the same `grifes_core_department_map` theme filter as Calçados, from the client's new
  top-level category `cintos` (id 245 on production). No sub-groups. Hidden until a belt is published (core rule).
- Home: Calçados/Cintos get their icons on category banners; published belts feed "Complete o look" with bags/sunglasses.
- Tested locally with grifes-core 1.3.3 swapped in and a temporary published test belt + brand (removed afterwards):
  menu order Jaquetas › Bolsas › Calçados › Cintos › Óculos, Cintos panel with brand, `?departamento=cintos`,
  `/product-category/cintos/` and brand+department pages list the belt, no PHP notices, overflow 0 at 1440/390.

### Content (production, via WooCommerce REST API at the owner's request) 2026-12-11 — belts
- Category **Cintos** (id 245, top level) created with the owner's OK. 7 Chanel belt drafts #1662–#1688 (no SKU, no
  price): 3 in stock; 4 from the owner's "Out of Stocks" folder set to *Sob encomenda* (onbackorder) with the owner's
  "Produto feito sob encomenda" text instead of the shipping block. Rules: `docs/catalog-upload-rules.md`.

### Fixed — grifes-luxe 1.6.1: brands under the wrong department + footwear department (tag `release-20261211-1`; NOT uploaded, needs owner approval)
- Bug (live): the sidebar printed the site-wide brand list inside the **Jaquetas** panel, so bag brands (Prada, Louis
  Vuitton, YSL, Balenciaga) and the new shoe brand Chanel appeared under "Jaquetas"; footwear had no menu entry.
- Each department now lists only the brands with published products in it (`grifes_luxe_department_brands()`), with
  department-specific counts; brand links keep the department (`/marca/<brand>/?departamento=<dept>`, filtered by
  Grifes Core's existing query hook). Brand pages keep the brand as title with the department as eyebrow; chips show
  the selected department's brands only.
- New department **Calçados** (icon, groups Femininos / Masculinos) added through the `grifes_core_department_map`
  filter from the theme, built from the client's existing categories `sapato` › `calcados-femininos` (a future
  `calcados-masculinos` is picked up automatically). Works with the deployed grifes-core 1.3.3, so **no plugin release**.
  Hidden until footwear is published (core rule).
- Tested locally with the production pair (grifes-core 1.3.3 swapped in) and temporary footwear test data (3 products,
  removed afterwards): menus on home / department / brand / brand+department pages, filtered product lists, no PHP
  notices; overflow audit 320/390/768/1440 = 0; mobile drawer screenshot. Catalog check identical to 2026-12-10.

### Content (production, via WooCommerce REST API at the owner's request) 2026-12-11 — footwear drafts
- Brand **Chanel** (id 211) created; footwear uses the client's categories Sapato (202) › Calçados femininos (203).
- 1 Chanel flat (#1598, later published then trashed by the owner in wp-admin) and 5 footwear drafts #1621–#1625
  (2 Chanel, 3 Hermès; no SKU, no price), photos uploaded to the Media Library, tags created as needed.
  Upload rules: `docs/catalog-upload-rules.md`.

### DEPLOYED 2026-12-11 — Saint Laurent draft upload REVERTED on production (content only, no code)
- At the owner's request the live catalog was returned to its state before the upload: `revert-import.py` deleted the
  29 remaining BO-YS drafts (one had already been deleted in wp-admin), their 178 photos and the 7 tags created for
  them. 194 items, identical to the before-upload snapshot. Backups of everything deleted are kept locally; details in
  `docs/DEPLOYMENT.md`.
### Added
- `devtools/catalog/revert-import.py`: complete, dry-run-first revert of an import report (draft/trash products with
  matching SKU, their photos if unused elsewhere, created tags if unused), with JSON backups and a before/after catalog
  comparison against a snapshot.

### DEPLOYED 2026-12-11 — 30 Saint Laurent bags uploaded to production as DRAFTS (content only, no code)
- Approved by the owner on 2026-12-11. `import-plan.py` created 30 drafts (BO-YS-001…030, Bolsas → YSL, 178 photos):
  30 created, 0 failed. The before/after snapshots show the 194 existing items unchanged, 30 new drafts, and settings,
  gateways and shipping unchanged; none of the drafts is visible in the store. The client completes and publishes
  them in wp-admin. Details and rollback are in `docs/DEPLOYMENT.md`.
- Added `devtools/catalog/enrich-drafts.py`: adds an existing brand and existing tags to the drafts of one import
  report (only those two fields, only while still draft, before/after logged). Dry run by default. Run on 2026-12-11: brand YSL, 3 existing tags and 1 model tag on each of the 30 drafts (7 tags created). Then `--strip-title-prefix` (title-only mode) removed "[COMPLETAR] " from the 30 draft titles.

### Added 2026-12-11 — local review page for import plans (`devtools/catalog/plan-review.py`)
- Writes `review.html` next to `plan.json`. It shows exactly what `import-plan.py` would send for each product:
  title, SKU, status, category, prices, stock, weight, box size, description, and every photo in upload order.
- Each product can be marked OK or Excluir. The marks are kept in the browser, and "Copiar SKUs excluídos" copies
  the list so the plan can be trimmed. The page is a local file and is not published.

### Added 2026-12-11 — draft-product importer for supplier bag selections (`sheet-to-plan.py`, `import-plan.py`)
- `devtools/catalog/sheet-to-plan.py` builds an import plan either from the client's filled sheet (only rows with
  Vender = Sim and Original/autorizado = Sim; held/error rows listed, BR prices like `2.490,00` / `R$ 3.100` parsed)
  or, with `-`, as draft shells for wp-admin: `[COMPLETAR]` title, photos (first 6, re-encoded ≤1600 px, metadata
  stripped), SKU, Bolsas → YSL, weight 1 kg, supplier bag size; prices, stock and box size left for the client.
- `devtools/catalog/import-plan.py` creates the plan as WooCommerce **drafts** via REST (local or live, same code):
  create-only, existing SKUs skipped, categories must exist, photos removed again if a product fails, JSON report
  for rollback; live needs `--apply --approved-by` and a successful local run of the identical plan.
  `--rollback <report>` deletes only items still in draft.
- Local test (30 Saint Laurent shells): 30 created / 0 failed, re-run 30 skipped, 0 visible in the shop, publish of a
  completed draft OK, rollback OK. Live procedure + rollback in `docs/DEPLOYMENT.md` (not uploaded; needs approval).

### Added 2026-12-10 — PT-BR fill-in sheet for supplier bag selections (`devtools/catalog/fill-sheet.py`)
- Builds a local .xlsx for the client from a selection JSON (e.g. `products_30.json`, 30 Saint Laurent bags):
  thumbnail, proposed SKU (`BO-YS-001`…), supplier title and bag size pre-filled; gold columns left for the client:
  sell yes/no, original or authorised resale yes/no, model, colour, material, regular/sale price, stock, packed box
  size, weight (1 kg default), what's included, notes. Flags missing sizes, fewer than 4 photos and possible duplicates
  of live products (here #1127 Jamie shoulder pouch vs bags 6, 12 and 29). Nothing is created or uploaded.
- Run: `C:/devstack/ai/python/python.exe -I devtools/catalog/fill-sheet.py <selection.json> <out.xlsx> --brand "Saint Laurent" --sku-prefix BO-YS --live-snapshot <snapshot>/catalog.json --live-cat 26` (needs `openpyxl`).

### Added 2026-12-10 — acquisition tool: completion form on Approve and before the JSON export
- The JSON export showed empty name, prices, stock, box size and description for approved products whose store
  listing had never been filled in. Approve and Export now open a short form asking for model and colour, regular
  and sale price, stock, packed box size and optional extra facts. Missing fields are highlighted. Save fills in the
  name, description and SKU from those fields; Skip approves or exports without them; Cancel stops.
  The export walks every incomplete approved product in turn.
- The dashboard page is no longer cached by the browser, so updates show without a hard refresh.
- Tests (headless Chrome on an offline library, 17 checks): the form appears only when info is missing, Save
  approves with the name, description and SKU derived from the facts, Skip and Cancel behave as described, export
  asks only for incomplete products, then exports; layout checked at 1440 and 390 px.

### Added 2026-12-10 — acquisition tool: store listing + approved-only JSON export, reference photos/videos
- Store listing (PT-BR) per product in the dashboard, checked against the store's rules (name ≤70 chars without
  supplier codes/all-caps/double spaces; existing brand categories, new brands flagged for Flávia; Bolsas → brand,
  Jaquetas → Femininas/Masculinas/Esqui; whole-real prices with live-range and sale < regular checks; ≥4 photos with
  front first and back/interior second; description drafted only from entered facts; packed weight and box size;
  stock; unique SKU proposal BO-LV-001 / JF/JM/JE-XX-NNN; Cor or Tamanho/Cor variations with own photo, prices,
  stock). Photo roles and order are set in the gallery; deep link `#p=<id>`.
- "Export approved (JSON)" (and `export --format json`) writes only approved products to
  `C:\devstack\product-library\exports\store-<time>\products.json` with photos copied to JPG ≤1600 px / ≤300 KB
  (never upscaled or cropped); each product lists `ready` and remaining `issues`. Nothing is uploaded.
- Reference photos and videos (e.g. a WhatsApp export) as search input: per-reference ranking in a
  "By reference photo" view; videos get 5 extracted frames (sharpest preselected) usable as the thumbnail.
  Videos inside supplier albums are downloaded with extracted frames as selectable images.
- Tests (offline library): 30 API checks (required fields, name/price/brand/photo rules, suggestions never invent
  facts, roles/order, duplicate SKU refused, export empty until approved, only approved exported, category term ids,
  photos ≤300 KB in role order); dashboard store section rendered at 1440 px.

### Added 2026-12-10 — acquisition dashboard: combine several albums into one product
- Review grid: a "select" checkbox on every card; with 2+ selected, "Combine into one product" (choose whose title
  and details are kept). Photos of all albums go into one gallery (tagged "from #id", identical photos kept once),
  the other cards become `merged` (hidden unless filtered), `product-info.json` lists every source album and the
  CSV/JSON export adds `combined_from_urls`. "Split back" restores the separate products; nothing is deleted or
  moved on disk; later searches leave merged albums merged. CLI: `merge ID ID ... [--main ID]`, `split ID`.
- Tests (offline library): merge 3 albums with a shared photo, guards (already merged / fewer than 2 / editing a
  merged card), re-run search without re-download, split restores ids, order and selection, merge through the API,
  approve + export; grid rendered with the new controls.

### Added 2026-12-10 — product acquisition test tool (`devtools/acquire/`, local only, no store upload)
- Discovers products in supplier catalogs, downloads every original photo of each match to
  `C:\devstack\product-library\<supplier>\<brand>\<category>\<album>\` (images + product-info.json + source-url.txt +
  download-report.json) and reviews them in a localhost dashboard (gallery, zoom, edit, featured/gallery selection,
  approve/reject, CSV/JSON export). Modes: manual search, batch, monitoring of saved searches (new albums only), resume.
- Criteria: brand (aliases, obfuscated spellings normalised), category, type, name, model, SKU, colour, material,
  style, keywords, exclusions, custom attributes and reference photos (local SigLIP + DINOv2, offline). Every listing
  gets a verdict: confirmed / potential / uncertain / no_match / excluded / not_evaluated.
- Adapters: `yupoo` (public pages; throttled; stops on refusal, never bypasses access codes or protections) and
  `localfolder`. **No WordPress/WooCommerce module**: nothing is uploaded or published; the store is untouched.
- Tests: offline (text + image search, byte-identical duplicate stored once, field extraction, re-run without
  re-download, dashboard API incl. origin/host guards); live image search over all 11 pages of one supplier category
  (1,299 listings, 103 albums opened, 1,211/1,211 photos, 0 failures; the 20 'potential' results are the Capucines
  albums of the reference photo). Dashboard checked at 1440 and 390 px.

### DEPLOYED — grifes-core 1.3.3 + grifes-luxe 1.6.0 "Royal Emerald" (uploaded by the owner; verified 2026-12-10)
- Production verified read-only, no order: versions active; 77 settings / gateways / zones / checkout pages unchanged;
  the 162 baseline products untouched (catalog now 194 with the client's own 24 handbags + 8 variations).
- Live suites: public audit OK, site audit 17 pages x 9 widths clean (max CLS 0.01), mobile flow 2/2, UI 10/10,
  links 70/0 broken, phone LCP 2.2-3.8 s. Details in `docs/DEPLOYMENT.md`.

### Fixed 2026-12-07 — catalog review app login (`/catalogo-revisao/`, local-only tool behind the tunnel)
- Diagnosis: both accounts (flavia/cliente, admin/admin) exist and the stored logins verify against their bcrypt
  hashes; a public POST with them succeeded. The failures came from how the login was reached/typed:
  `GET /catalogo-revisao/login` (direct visit or reload after a failed attempt) returned raw JSON `{"error":"login"}`
  with 401; a password pasted with a trailing space/newline or the username typed as "Flávia" was refused; and the
  `SameSite=Strict` cookie was dropped when the link was opened from WhatsApp/e-mail.
- Fix: `GET /login` shows the form (or returns a signed-in user to the app); username trimmed + accent-folded and
  password trimmed (generated passwords never contain whitespace); session cookie `SameSite=Lax` (still Secure +
  HttpOnly; POSTs keep the X-CSRF token + origin check); auth log lines in the PHP error log with the reason
  (unknown-user / wrong-password / empty-password) and never the password. Temporary lockout counter cleared.
  Passwords not rotated (unchanged); review database, client edits and photos untouched.
- Tests: public URL 10/10 (form, wrong password refused, client + admin login, cookie flags, session, client still
  cannot export); `test-review.ps1` 74/74.
- Follow-up: the new auth log showed the remaining client failures as `unknown-user` with the correct password length:
  the login sheet reads "flavia  cliente  senha" and the role `cliente` was typed as the user name. `cliente` (any role
  held by exactly one account) is now accepted as an alias - the password is still required; decomposed accents
  (iOS/macOS) are folded too; unknown names are logged masked (first letter + length). Public URL 15/15, suite 74/74.

### Release prepared 2026-12-04 — grifes-core 1.3.3 + grifes-luxe 1.6.0 Royal Emerald (tag `release-20261204-royal`; NOT uploaded)
- Owner approved Royal Emerald. Theme: A/B/C prototype stages and CSS removed, direction fixed to `royal`, local
  R/A/B/C switcher deleted. Zips + SHA-256 in `docs/DEPLOYMENT.md`; contents verified file-by-file against git.
- Tested locally with the exact production pair (core 1.3.3 swapped in, production view): cart journey 44/44, UI 30/30,
  mobile flow 3/3, CEP 72/72, links 56/0 broken, audit 17 pages x 8 widths 0 overflow/broken/JS errors/blocking
  layers (max CLS 0.023). Perf (390, fast 3G, 4x CPU): home FCP 4.77 s (5 runs; 1.5.0: 4.85 s), category LCP 5.6 s,
  product LCP 4.9 s.
- Production read-only before: core 1.3.2 + luxe 1.3.2, catalog 162 items sha unchanged, 77 settings, gateways and
  zones unchanged, rollback zips match served files. Upload waits for the full backup and Flávia's approval.

### Added — "Royal Emerald" combined design (grifes-luxe 1.6.0 = Package B revision 3; LOCAL, NOT deployed, no zip)
- New default direction `royal` on the 1.5.0 fluid layer (no rebuild): A's flowing movement, B's framed depth, C's
  editorial typography. A/B/C stay selectable locally (`?local-dir=r|a|b|c`, floating R/A/B/C switch).
- Announcement: same four messages, 60 s seamless flow, 12.5 px set with optical centring, haloed gold diamonds, 34 px.
- Header: layered ivory with champagne light and faint gold silk lines, softly curved lower edge with gold hairline;
  logo 56 px desktop / 37–46 px phones at its original 900x189 ratio, sheen removed.
- Sidebar/drawer: layered emerald with gold edge light, silk folds behind the info card, 15 px items, framed 3D active
  item, count pills, refined submenu (same links, same info text).
- Banners: asymmetric sculpted panel (inner gold frame), sculptural planes + outlined title word + silk folds + gold
  ribbons/arch on four parallax depths, slow reflection; italic editorial title; slimmer on bag/checkout/account.
- Cards: framed 4:5 photograph, brand with gold rule, serif title, 16 px price, gold discount badge, refined
  favourite and button, restrained desktop tilt (60 %) and 4 % photo zoom; product-page badge matches.
- Footer: layered emerald with a static silk fold. Home category tiles no longer clip their button at 768–1279 px.
- New `devtools/visual-inspect.ps1` (8 views x 7 widths, overflow + handbag checks, masked screenshots).

### Added — fluid design layer, three art directions (grifes-luxe 1.5.0 = Package B revision 2; LOCAL, NOT deployed)
- `assets/css/fluid.css` + `assets/js/fluid.js` + `inc/design.php` on top of the existing theme (no rebuild, no
  libraries, no images/video): animated announcement ribbon (same four existing messages, seamless loop, pause on
  hover/focus, gold separators, light sweep), layered header with gold hairline and glass state on scroll, logo sized
  by height (no distortion) with a one-time sheen masked to the logo, luxury search (inset surface, gold focus,
  animated icon, suggestions = the store's own collections/brands, keyboard + ARIA combobox), sidebar/drawer with
  layered emerald light, gold edge, illuminated active item, staggered submenu, refined info card (same text),
  collection/page banners as layered SVG "stages" with pointer + scroll parallax and slow drift, chips with depth,
  cards 4:5 (more of each jacket visible) with brand 11.5 px, price hierarchy, glass favourite, premium buttons,
  desktop-only 3D tilt + light following the mouse, reveal-on-scroll for content below the first screen.
- Directions via `grifes_luxe_design_direction` (silk | arch | editorial; default silk until the owner chooses).
  Local selector: `devtools/local/design-direction.php` (`?local-dir=a|b|c` + floating A/B/C switch).
- Motion: transform/opacity only; `prefers-reduced-motion` → static ribbon (first message), no parallax/tilt/reveal.
- Tests (production view): page audit 9 pages x 8 widths (320–1920) 0 overflow / broken / overlays / JS errors, max
  CLS 0.015; cart journey 22/22; interactions 20/20; mobile flow 3/3. Weight: +~38 KB CSS/JS uncompressed.
- Fixed (dev tooling): `production-view.php` now runs after WooCommerce's product query (the front-page shop archive
  showed the local handbags); screenshot scripts mask `bolsa-*` photos.
- New `devtools/direction-shots.ps1` (screenshots + motion GIF per direction, `C:\devstack\screens\directions\`).

### Release preparation 2026-12-04 — Package A (authorized) / Package B (needs client approval); nothing deployed yet
- Package A = grifes-core 1.3.3 + grifes-luxe 1.3.3 (owner-approved 2026-12-02), tag `release-20261204-A`; both zips
  verified byte-identical to the approved commit. Package B = grifes-luxe 1.4.0 (visual changes), tag
  `release-20261204-1`. grifes-core 1.4.0 (handbags) excluded from both.
- Production verified read-only before deployment (`live/snapshot.ps1`): core 1.3.2 + luxe 1.3.2 installed, catalog
  162 items / settings / gateways / zones / cart+checkout pages unchanged since 2026-12-02, rollback zips match the
  served files. Local catalog-verify: the 168 baseline items unchanged (only the 16 local handbags added on 12-03).
- CEP tests made deterministic (`cep-transition-test.ps1`): ViaCEP/BrasilAPI answered from fixtures by default
  (`-RealServices` for real calls). The 4 failures of the morning run were B1/B2 calling the real BrasilAPI, which
  returned 404 for every valid CEP (external outage) — not an application defect. New checks: both services down
  after a quoted CEP (old address cleared, old quote not reused, clear PT-BR message), manual address never shown as
  verified, checkout request not blocked once the address is complete. 72/72 on luxe 1.4.0 and on Package A.
- New `devtools/link-check.ps1` (56 internal links, 0 broken on production and local) and
  `devtools/compare-shots.ps1` (production vs local screenshots, `C:\devstack\screens\compare\index.html`).
- Client catalog review app: kept running (same tunnel), database backed up with VACUUM INTO
  (`backups\review-manual-*.db`, integrity ok).

### Changed — customer-experience completion (grifes-luxe 1.4.0; LOCAL, NOT deployed)
Audit 2026-12-04 of production (read-only) and local: 17 pages x 9 widths (320-1440) — no horizontal overflow, broken
images, blocking overlays or JS errors on production; defects found were usability/consistency issues (below).
- Phones: card "Adicionar à sacola" (quick add) now goes to the sacola like the approved product-page redirect
  (needs grifes-core >= 1.3.3, same `grifes_core_mobile_cart_redirect` switch); desktop keeps the toast.
- Product page: button "Adicionar à sacola" (was "Adicionar ao carrinho"), hint "Escolha o tamanho para adicionar à
  sacola." while no size is chosen, factual note "Frete calculado pelo CEP na sacola", raw SEO tags no longer
  printed (kept on the product), empty gap above the quantity row removed.
- Gallery: first photo `fetchpriority=high`, second eager, the rest lazy (same files/sizes). WordPress's
  `sizes="auto"` is kept off inside the gallery (with lazy photos it made the slider download every full-size
  original, ~450 KB each — caught by the measurement). Local slow-3G product page: 66 -> 52 requests, fully loaded
  64.8 s -> 37.8 s; first-photo timing gain to be confirmed on production (local PHP server is uncompressed).
  Hover zoom unchanged (WooCommerce only shows the fullscreen button with zoom on).
- One word for the cart: WooCommerce's "Atualizar carrinho / Total no carrinho / adicionado ao seu carrinho /
  carrinho está vazio" -> "sacola" (display strings only); browser-tab titles Sacola / Finalizar compra / Minha conta.
- Header bag count refreshes after the cart's "Atualizar sacola" / remove (stayed at the old number).
- Cards: in-stock products that need options use the same filled button ("Escolher opções"); brand line 10 -> 11 px.
- Tap targets >= 32 px for footer, breadcrumb, brand and product-meta links (were 17-20 px); larger slider-dot hit area.
- Home: "Como comprar" (4 steps), brands with product counts (live data) and "Fale com o atendimento" — wording
  limited to the store's real setup (sizes, CEP/frete, Mercado Pago Pix/cartão).
- Includes the requested mobile footer centring (1.3.4), reviewed again at 320-430 px.
- Dev tooling: `devtools/site-audit.ps1`, `perf-measure.ps1`, `cart-journey-test.ps1`, `ui-interaction-test.ps1`,
  `devtools/local/production-view.php` (`?local-prod=1`: local store without the local-only handbags/previews).

### Added — client collaborative catalog review "Central de Seleção de Produtos" (dev tooling; store catalog unchanged)
- `devtools/catalog/review-app/`: mobile-first PT-BR web app at `/catalogo-revisao/` on the private preview (same
  Cloudflare tunnel, routed before the preview Basic-auth gate). Own login with two roles (cliente `flavia`, admin),
  bcrypt hashes outside the repo, session cookie (HttpOnly, SameSite=Strict, Secure), CSRF token + Origin check on
  every write, login throttling, noindex, CSP, no paths/hashes in client responses, images served only by id.
- All 434 supplier photos: "Produtos agrupados" (210 groups seeded from the AI grouping + the 16 store groupings +
  the V2 pilot merges; 19 earlier ids kept as "mesclado") and "Todas as fotos" (whole collection, photos without a
  product, uploads). Categories incl. Mochilas (lower priority), Marca a confirmar, selected/rejected; filters by
  brand, situation (IA / selecionados / corrigidos / aguardando / descartados), publication date; requested
  collection block Gucci / LV / Prada / Hermès x/10; progress counters; "continuar de onde parou".
- Editing of every field (partial saves), "Quero este produto / Precisa de correção / Não quero este produto",
  sales priority, uncertainty labels (Marca/Modelo/Medidas a confirmar, Fotos a conferir) with explicit confirm;
  AI suggestions shown as suggestions only. Researched size tables can fill measurements on request.
- Photos: swipe gallery, fullscreen viewer with zoom (originals), main photo, reorder, remove (photo stays in the
  collection), add from the collection with automatic suggestions, "pertence a outro produto", separate into a new
  product, merge products, mark duplicate, photo notes, phone uploads (JPEG/PNG/WebP ≤ 15 MB, validated, original
  kept byte-for-byte in `C:\devstack\catalog\review\uploads\`, SHA-256 duplicate detection, similar-product hints).
- Server-side persistence (SQLite `C:\devstack\catalog\review\review.db`): AI originals kept separately from edits,
  every change logged (product, field, old, new, role, user, time), undo per change, field-level conflict detection
  between client and admin, autosave + explicit save, hourly backups (72 kept) + manual backup.
- Admin view `/catalogo-revisao/admin/`: client changes with before/after (photo diffs as thumbnails), accept /
  undo / open, lists (selected, rejected, corrected, questions, duplicates, prices, uploads), "antes e depois"
  per product, JSON + CSV exports (preliminary, selected, corrected, rejected, missing photos / measurements /
  supplier, priced, grouping) and a WooCommerce **draft** CSV (Published -1, hidden; nothing is imported).
- Image loader: at most 6 parallel downloads + retries (the free tunnel answers request bursts with HTTP 429).
- Tests: `test-review.ps1` (API, separate test instance, 74/74), `test-review-browser.ps1` (Chrome 390/1440 px,
  slow 3G, refresh persistence, admin; 26/26), `test-review-external.ps1` (read-only through the tunnel, 9/9).

### Changed — preview server
- `preview/start.ps1`: enables `pdo_sqlite`; warms WordPress up before the security self-check (a cold first request
  could time out, fail the check and stop the tunnel). `preview/verify.ps1`: review-app checks (login form only,
  data/photos/exports/admin refused without a session) — 71/71 local, 17/17 external.

### Added — professional catalog V2, three-product pilot (dev tooling + client preview only; store catalog unchanged)
- Duplicate audit over whole supplier posts (`ai/pilot_audit.py`): GL-GUC-001 + GL-GUC-004 are the same bag as
  GL-GUC-002 (one 10-photo cluster) -> merged (reversible); GL-GUC-005 -> GL-GUC-003 (only its matching photo);
  GL-LV-001/002 share photos with GL-LV-008 but mix other posts -> suggestion only.
- Local model hypotheses (`ai/pilot_identify.py`, CLIP ViT-L/14 + SigLIP zero-shot on all photos of a product):
  angles, bag type (priority / backpacks), material, closure, strap, hardware, colour — all marked "proposto".
- Published size tables with sources and conflict flags (`research/model-specs.json`); measurements stay pending
  until the size variant is confirmed. `research/fetch-pages.ps1` + `ai/research_refs.py`: public-page reader and
  reference library (respects blocks / 429; official brand sites and most retailers refuse this server).
- `ai/build_catalog.py`: C:\devstack\catalog\professional-catalog\ (Brand/Product-ID/{supplier, authorized-images,
  reference-only, product.json, specifications.json, sources.json, description.txt}, catalog.json, products.csv,
  image-sources.csv, product-specifications.csv, duplicate-report.csv, missing-information.csv,
  extraction-report.md, woocommerce-draft.csv — draft, sale gate on).
- Dashboard V2 `dashboard/professional.html` (default view; same emerald/gold/ivory design, PT-BR): brand sections +
  Mochilas / incompletos / duplicados / reserva / modelos a confirmar / fotos a confirmar / aprovados; per-brand
  counters; full editing, photo management (add / remove / replace / reorder / featured / zoom / compare /
  suggestions), merge / undo merge / split / reserve / reject / delete / restore, undo/redo, 8-item manual
  checklist (never pre-ticked) + separate commercial requirements; edits invalidate related checks/approval.
  Test `dashboard/test-professional.ps1` 21/21.
- `update-catalog.ps1` ("Atualizar catálogo") + `ai/match_new.py`: incremental channel download, reprocessing, new
  photos matched to existing products as suggestions (no automatic products).
- Client preview (`preview/runtime/demo.php`): "Prévia de demonstração" notice on every page; authenticity
  statements (announcement bar, side menu, home benefits, product assurances) replaced by neutral wording in the
  preview only. verify.ps1 62/62, browser test 5/5.

### Fixed — client preview slow / link down (dev tooling only, nothing deployed)
- Client could not open the preview. Cause: the single-threaded preview server spent ~120 ms of bcrypt on EVERY
  request (each image/CSS/JS) and ran without OPcache, so the first page took ~14 s and mobile browsers gave up
  (cloudflared logged "context canceled"). Router now checks the password with salted HMAC-SHA256 (14-char random
  password); preview server runs with OPcache. First load 14 s -> 6 s through the tunnel.
- During the restart the fail-safe stopped the old quick tunnel; a new quick-tunnel URL was issued (same password).
- New `devtools/preview/test-browser.ps1`: headless Chrome through the public URL with the password — 16 cards,
  48 product photos loaded, 1440 px and 390 px, no overflow, no JS errors (photos counted, never captured).

### Added — handbag collection "sob consulta" (grifes-core 1.4.0 + grifes-luxe 1.3.5; LOCAL ONLY, NOT deployed)
- 16 handbags approved in the priority-40 workstation (Gucci 7, Louis Vuitton 8, Prada 1; 48 original supplier
  photos) imported into the LOCAL store with `devtools/catalog/import-bags.php` (simple products, SKU = GL code,
  existing categories Bolsas > brand, native brand terms; photos are copies, originals untouched).
- grifes-core `includes/consult.php`: products with meta `_grifes_sale_gate` are shown but never purchasable until
  "Venda liberada" is ticked in the product editor (and a price exists); "Preço sob consulta" when no price;
  consultation note on the product page; editor fields Modelo / Marca confirmada / Venda liberada (only on these
  products). Brands not read on the photos are labelled "marca a confirmar". Jackets unaffected (no meta).
- grifes-core: Bolsas groups from the EXISTING brand sub-categories (shown only while populated; Hermès hidden).
- grifes-luxe: card label "Ver detalhes" + provisional-brand tag; no purchase/authenticity assurances on
  consult-only products; selected department's chips first.
- Tests: `devtools/catalog/test-bags-site.ps1` 16/16 (desktop + 390 px, purchase refused via URL and Store API,
  jackets still purchasable); catalog-verify: 16 ADDED + term changes only, 168 existing items unchanged.
- Client preview (approved 2026-12-03: temporary link from this PC): `devtools/preview/start-quick.ps1` starts a
  Cloudflare quick tunnel to the sanitized preview copy (no orders/customers/accounts/credentials) behind an HTTP
  password gate in `devtools/preview/router.php` (every page, API call and file; fails closed; login only in
  `C:\devstack\secrets\`). Self-check 60/60 local + 8/8 through the tunnel; any failure stops everything.
  Stop: `devtools/preview/stop.ps1` (link dies immediately). External checks use .NET (Windows curl 8.8 fails on HTTPS here).
### Changed — mobile footer centred (grifes-luxe 1.3.4; local, awaiting the owner's review, NOT deployed)
- Phones (< 600px, single-column footer): logo, tagline, Coleção / Marcas / Atendimento / Pagamento titles and
  links, payment rows (icon + label together, each row centred) and the copyright are centred; short gold rule
  under each title. Tablet/desktop (>= 600px) unchanged. Checked at 320/375/390/430 (left = right margins, icons
  vertically centred, no horizontal overflow) and 600/768/1440 (unchanged). Not part of release-20261202-4.

### 1.3.3 release update — mobile cart redirect ON (owner-approved); "no default customer location" rejected
- Rebuilt grifes-core-1.3.3.zip with the redirect on (desktop unchanged). Pre-deployment snapshot
  (devtools/live/snapshot.ps1): production grifes-core 1.3.2 / grifes-luxe 1.3.2, rollback zips byte-identical
  to the served files, 77 settings, catalog fingerprint 162 items.
- Tested locally before applying: WooCommerce "Sem localização padrão" leaves the checkout country empty ->
  no shipping rates. Not applied to production (approval was conditional on checkout staying correct).

### Fixed — mobile cart flow + first-attempt CEP autofill (grifes-core 1.3.3 + grifes-luxe 1.3.3; local, NOT deployed)
Client report (mobile): CEP did not autofill on the first checkout attempt (worked on the second); after adding
a product a "semi-transparent screen" stayed instead of going to the cart.
- Root cause 1 (reproduced on production, slow 3G, fresh session): cep.js is deferred - a CEP typed (or
  browser-autofilled) before it initialised was never looked up; on the 2nd attempt assets are cached, so it
  worked. Root cause 2 (found while testing): WooCommerce core address-i18n.js re-sorts the address rows on
  start-up (`rows.detach().appendTo()`), which drops the focus from a CEP field being typed in (phone keyboard
  closes, digits lost). Not cache: production pages are DYNAMIC/MISS; checkout redirects an empty cart to /cart/.
- cep.js: start-up scan of CEP fields (typed early / autofill / saved CEP without street -> lookup; saved address
  kept); a CEP different from the loaded one is looked up on "change" too (iOS autofill); focus restored (microtask)
  and digits typed in the instant without focus are kept, only during start-up and never after a user tap.
- Root cause 3: the "added to cart" notice button used WooCommerce's default grey button with the theme's ivory
  text -> looked disabled/transparent. No overlay, scroll lock or JS error was found after adding (checked in every
  run). Theme: notice buttons in the theme's emerald style, full width on phones, labelled "Ir para a sacola".
- grifes-core includes/cart-flow.php: optional direct redirect to the cart after adding on phones
  (`grifes_core_mobile_cart_redirect`, OFF until the owner approves); the store-wide WooCommerce setting untouched.
- Tests (`devtools/mobile-flow-test.ps1`, fresh profile per run, real touch taps + key presses, CEP typed as soon
  as the field exists): 12/12 mobile runs (320, 390, 430 x3; 390 slow-3G x3), 768 1/1, 1440 3/4 (the miss was a
  tap that landed during page load - field never focused, harness); redirect option mobile ON / desktop unaffected;
  CEP regression suite 60/60; CATALOG UNCHANGED (168).

### Fixed — CEP lookup is no longer a single point of failure (grifes-core 1.3.2; supersedes 1.3.1) — **DEPLOYED 2026-12-02**
- Lookup chain: ViaCEP (5 s) → BrasilAPI (6 s, independent) when ViaCEP fails or says unknown → manual entry
  when both are unavailable (neutral note, not blocked; prefilled address of the previous CEP cleared).
- Distinguished cases: incomplete (blocked), outside every state's official CEP range e.g. 00000-000 ("CEP
  inválido", blocked, no lookup), explicitly unknown by ViaCEP and not confirmed by BrasilAPI (blocked), lookup
  unavailable (manual), valid with EnvioEcom quote.
- Server: Correios CEP-range table per UF (`grifes_core_cep_uf`) shared with the browser; out-of-range CEPs never
  quoted and rejected; state must match the CEP range (client + server; filter `grifes_core_cep_check_state`).
  Delivery orders still need a rate calculated for the posted address (WooCommerce core rule, verified).
- State message clears via jQuery change (selectWoo). Local mock: CEP 69999-999 returns no quote.
- Tests `devtools/cep-transition-test.ps1`: 60/60 at 1440 + 390 (A transitions, B ViaCEP timeout/unknown →
  BrasilAPI real, C both down → manual entry, state mismatch, re-quote for new CEP, no-quote CEP, D cart).
  CATALOG UNCHANGED (168).
- Live verification after the owner's upload: `cep-transition-test.ps1 -Live` 48/48 (1440 + 390, real EnvioEcom
  quotes, order requests blocked in the test browser, no order placed); `audit.ps1` OK; settings unchanged.

### Fixed — invalid / incomplete / unknown CEP handling (grifes-core 1.3.1; local, NOT deployed)
- `cep.js`: an incomplete, unknown or unreachable CEP clears the autofilled street/neighbourhood/city/**state**
  (values the customer typed – número, complemento, edited fields – are kept) and refreshes the checkout so old
  quotes and their cost leave the total. Only the newest ViaCEP lookup per field may write (older requests are
  aborted and their answers ignored). PT-BR messages ("CEP incompleto…", "CEP não encontrado…"). Checkout and cart
  "Calcular frete" cannot be submitted while the CEP is incomplete/unknown (capture-phase submit guard).
  A pre-filled (saved) CEP is not re-looked-up on blur, so a saved address is not rewritten.
- `includes/cep.php`: unknown CEPs posted by the browser (`grifes_cep_invalid`) are kept in the WC session, marked
  on the shipping package (cache hash), EnvioEcom is skipped for them (`woocommerce_shipping_envioecom_is_available`
  + `woocommerce_package_rates` safety net, other methods untouched) and checkout is rejected server-side
  ("CEP de cobrança não encontrado…"). Opt-out: `grifes_core_cep_block_unknown` filter.
- Tests: `devtools/cep-transition-test.ps1` (CDP, 1440 + 390): valid → manual edits → unknown → blocked submit →
  direct server post rejected → incomplete → delayed older answer ignored → new valid re-quoted; cart calculator
  valid → unknown blocked → valid. 36/36 pass. CATALOG UNCHANGED (168). Shared CDP driver: `devtools/lib/cdp.ps1`.

### DEPLOYED 2026-12-02 — `release-20261202-1` live checkout fixes (owner-approved)
- Owner uploaded grifes-core 1.3.0 + grifes-luxe 1.3.2. Via `devtools/live/checkout-fix.ps1 -Apply` (only these
  4 writes): cart #8 / checkout #9 → classic shortcodes; zone #1 "Brasil" (BR) + EnvioEcom (instance 2) – root
  cause of "no freight" was zero shipping methods in any zone; checkout privacy text → PT-BR.
- Verified live (`devtools/live/checkout-browser-test.ps1`, 1440 + 390 px, no order): CEP autofill (SP, MG, BA),
  unknown/short CEP messages, CPF/Número/Bairro present, real EnvioEcom quotes (5–6 carriers), totals = subtotal +
  frete, cart calculator, payments Mercado Parcelado/Pix/Mercado Pago/Cartão, no boleto/lotérica text, Checkout Pro
  lists Pix/cards/saldo only, no horizontal overflow.
- Added `devtools/live/checkout-browser-test.ps1` (CDP-driven customer simulation, throw-away cart).

### Fixed — checkout: CEP autofill, classic cart/checkout, boleto removed (grifes-core 1.3.0 + grifes-luxe 1.3.2)
Client report (2026-12-01): CEP does not fill the address; an unwanted "Boleto e lotérica" option appears.
- **Cause (CEP):** Brazilian Market on WooCommerce 4.0.2 no longer has an address lookup (removed upstream), and
  it declares no Cart/Checkout-block support – its CPF/número/bairro fields only work in the classic checkout.
- **grifes-core 1.3.0 – CEP autofill** (`includes/cep.php`, `assets/js/cep.js`): on the classic checkout
  (billing + shipping) and the cart shipping calculator, an 8-digit CEP is looked up on ViaCEP from the
  customer's browser and fills rua, bairro, cidade, estado, then focuses "Número". Unknown CEP → message and the
  previous CEP's address is cleared; incomplete CEP → message on leaving the field; ViaCEP offline → message,
  manual entry. Triggers the checkout refresh so shipping is re-quoted. Filter `grifes_core_cep_autofill`.
- **grifes-luxe 1.3.2:** luxury styling for the classic cart + checkout (cards, two-column checkout with sticky
  order summary, select2, shipping/payment lists, mobile cart cards); header/home/footer only mention boleto
  while the Mercado Pago "Boleto e lotérica" gateway is enabled (`grifes_luxe_offers_boleto()`).
- **Local DB (mirrors the production changes, see DEPLOYMENT):** Mercado Pago "Boleto e lotérica" disabled
  (only `enabled`; other settings/credentials untouched); cart/checkout pages switched to `[woocommerce_cart]` /
  `[woocommerce_checkout]` (previous block content saved in `C:\devstack\baselines\checkout-pages-before-classic.json`);
  shipping zone "Brasil" + EnvioEcom method added – the 2026-11-30 snapshot had **no shipping zone at all**, so
  WooCommerce never asked EnvioEcom for a quote (likely the "cart not working" report).
- **Local tests** (`devtools/checkout-test.ps1`, driver `devtools/local/checkout-test.php`, EnvioEcom quotes
  simulated by `devtools/local/envioecom-mock.php` – no real API call, orders/webhooks stay blocked): valid CEPs
  SP/BA/MG fill correctly, CEP change replaces the address, unknown and short CEPs show messages, cart calculator
  fills city/state and quotes, totals = subtotal + chosen rate (R$ 2.615,90 / 2.632,50 / 2.651,20). Offered
  gateways: Pix, Cartão de crédito, Mercado Pago, Mercado Parcelado. No overflow 320–1440; CATALOG UNCHANGED.

### Release packaged — `release-20261201-1` (grifes-luxe 1.3.1 + grifes-core 1.2.0)
- Owner ordered the deployment; wp-admin upload packages built in `C:\devstack\releases\` (not in the repo).
  Not yet marked DEPLOYED – record it in docs/DEPLOYMENT.md once installed and verified.

### Changed — home intro removed from the site (grifes-luxe 1.3.1; client decision)
- The client prefers the site to open straight into the store, with no entry screen. The intro is now **off by
  default** (`grifes_luxe_splash_enabled` defaults to `false`): no splash markup, CSS or JS is output, `?intro=1`
  does nothing, and the footer link "Ver introdução" is removed. The intro code stays dormant in the theme;
  re-enable only on request with `add_filter( 'grifes_luxe_splash_enabled', '__return_true' );`.
- `devtools/gif/record.ps1`: `-Suffix` option (mobile recordings, e.g. `-Width 390 -Height 844 -Suffix '-celular'`).

### Added — client review GIFs of the intro concepts (local tooling)
- `devtools/gif/record.ps1` records frame-exact frames (headless Chrome, exact-size frame harness) of each
  concept's full visit – 5.2 s intro, exit into the store, home components arriving, smooth scroll through the
  home page – and `devtools/gif/make-gif.php` builds a looping animated GIF with PHP GD only (per-frame
  palettes, changed-area cropping, merged identical frames). No extra software installed.
- Local hooks `?local-rec=<ms>` (intro + exit frozen frame by frame) and `?local-scroll=<y>`; the hero
  carousel holds on its first slide while recording. `splash.js`: when the local hold flag is set, the faded
  intro layer is kept during the exit (normal visitors unaffected – verified).
- Output (outside the repo): `C:\devstack\gif\email\` (560 px, 4.8–6.2 MB each, ~22 MB encoded together –
  fits one Gmail message), `C:\devstack\gif\alta-qualidade\` (800 px), `email-flavia.txt` (pt-BR draft).
- The Cloudflare client-preview tooling (`devtools/preview/`) stays available but unused; preview stopped.

### Added — home intro concepts B and C (grifes-luxe 1.3.0; local only, for client review)
- Concepts share the brand formation, copy, controls, session rules and 5 s timeline; only the scene differs.
  Selected with the `grifes_luxe_splash_concept` filter (`vitrine` default | `editorial` | `galeria`).
  Local review: `?intro=1&local-concept=a|b|c`.
- **B · Editorial** – a product film: letterbox bars open, a diagonal gold-edged panel reveals the product's own
  gallery photos as camera cuts (push-in, pan, tilt, warm light leak on each cut) with a live "Em cena" label
  and cut indicator; left-aligned editorial typography, letters track in. Default product #707 (Jaqueta Moncler
  Feminina Pêlo Branco Boed: full view → fur-hood close-up → cuff detail; filter
  `grifes_luxe_splash_editorial_images`). Only photos that already have the `large` size are used.
- **C · Galeria 3D** – a ring of up to 10 real products (newest first, max 4 per category) in gold-rimmed arch
  cards spins in from depth and keeps turning slowly over a lit floor; brand on top, invitation below,
  letters drop in. Brand captions only where the product has a brand.
- Portrait compositions for both; reduced motion shows the first cut / the still ring.
- `splash-frames.ps1 -Concept a|b|c`.

### Verified (concepts B and C)
- Frames at 1920×1080, 1440×900, 1366×768, 768×1024, 390×844 inside the viewport; reduced-motion frames;
  lifecycle (plays with page inert, removed after exit) for both; concept A unchanged.
- No overflow 320–1920 px; no new PHP notices; `catalog-verify.ps1`: CATALOG UNCHANGED.

### Added — client logo + cinematic home intro "Vitrine Dourada" (grifes-luxe 1.3.0; local only)
- **Client logo** (img/Coroa Dourada Grifes de Luxo.png) in the header and footer, replacing the temporary
  typographic wordmark. Web versions built by `devtools/logo-build.php` (trimmed, 900 px WebP 44 KB + PNG;
  crown-only 520 px WebP for the intro). The source file is unchanged; a Customizer logo still takes precedence.
- **5-second intro on the home page** (`template-parts/splash.php`, `assets/css/splash.css`, `assets/js/splash.js`;
  no external libraries). Scene: emerald atmosphere and gold light lines → a real catalog product
  (#702 Jaqueta Moncler Boed Feminina Gola Pelo Natural — Caramelo, original photo) enters in a 3D gold arch with
  halo rings, floor light, slow camera push and breathing → the crown draws in, "Grifes de Luxo" forms letter by
  letter in metallic gold behind a light trail, "Moda & Sofisticação" opens → "Elegância em cada detalhe."
  rises word by word, the description focuses in → 3D gold "Entrar na loja" with reflection pass. Live label
  with the product's real name, brand and price. Exit: zoom + expanding gold light + crossfade; header,
  sidebar, hero, benefits, banners and products then arrive in sequence (no reload, no white flash).
- Fits one screen at any size (16:9 unit system; dedicated portrait composition for phones/tablets; compact
  landscape-phone variant). Pointer parallax on desktop. Controls: Entrar na loja, Pular introdução, Rever,
  Esc; focus stays in the intro while open; auto-enter pauses when a keyboard user tabs into the controls.
  Reduced motion: static composition, fade only.
- Shown once per browsing session, only when landing on the home page from outside the site; never on
  product, cart, checkout or account pages or internal navigation. `?intro=1` replays (footer link "Ver
  introdução"), `?intro=0` skips. Filters: `grifes_luxe_splash_enabled`, `grifes_luxe_splash_product_id`.
- Tooling: `devtools/splash-frames.ps1` (frame-exact intro screenshots at any size, `-ReducedMotion`),
  `?local-sp=<ms>` freeze in `devtools/local/preview.php`.

### Verified
- Frames at 1920×1080, 2560×1080, 1440×900, 1366×768, 1280×720, 844×390, 768×1024, 390×844, 360×640: whole
  composition inside the viewport. Intro lifecycle: playing at 2.5 s with the page inert; removed and page
  restored after the exit; `?intro=0` and the cart page show no intro.
- No horizontal overflow at 320–1920 px; no PHP notices from theme code.
- `catalog-verify.ps1` before and after: CATALOG UNCHANGED. No product image files touched.

### Changed — critical design revision: compact shopping dashboard (grifes-luxe 1.2.0, grifes-core 1.2.0; local only)
- New shell: full-width 32 px announcement bar + 76 px header (wordmark · large rounded search
  "Busque por produtos, marcas ou coleções..." · Minha Conta / Favoritos / Sacola with live count), then a
  **permanent 235 px emerald sidebar** (gold active item, gold icons, animated expandable Jaquetas with the
  visual groups and brands; Bolsas/Óculos, Novidades, Mais Vendidos, Promoções, Fale Conosco) and the
  ivory content column. Mobile: the sidebar becomes an animated drawer.
- Home rebuilt: compact **panoramic hero carousel** (300–340 px; copy "Nova coleção / Elegância em cada
  detalhe. / Descubra peças que traduzem o seu estilo.", Explorar Coleção / Ver Novidades, arrows, dots,
  real-product feature card) → **benefits bar** (5 items, verified) → **3 horizontal category banners**
  (Jaquetas / Bolsas / Óculos) → **Destaques da Coleção** carousel (5 cards at ≥1600 px) + **Complete o look**.
- Product card: original photo (1:1, zoom + second photo on hover), real discount badge (e.g. -73%, computed
  from stored prices), favourite heart, brand, name, `R$ 2.590,00` + struck regular price, emerald
  **Adicionar à sacola**. Variable products open a size picker built from their real variations, then add
  via the WooCommerce Store API (header count updates; toast with "Ver sacola").
- Favoritos: stored in the visitor's browser (no database writes), listed in a drawer via the Store API.
- Palette adds secondary emerald #10483A. Effects: gold shimmer on buttons/banners, carousel fades, card
  lift/zoom, sidebar expansion, cart-count bump; all disabled under `prefers-reduced-motion`.
- grifes-core: `grifes_core_show_upcoming()` (Bolsas/Óculos "Em breve" + placeholder "Complete o look" —
  **OFF by default; enabled only locally** in `devtools/local/preview.php` for client review),
  `?colecao=promocoes` (products with a sale price), `grifes_core_discount_percent()`,
  `grifes_core_quick_add_data()`.

### Verified
- Benefits shown only where verified: Mercado Pago checkout; Pix, credit card and boleto gateways enabled;
  exchanges within 7 days (Política de Trocas); originals with tags/QR code (Sobre); WhatsApp service (Contato).
  Not shown (not configured/verified): Pix discount, installment terms, fast delivery.
- Quick add of #817 size M → cart line R$ 2.590,00, header count 1.
- No horizontal overflow at 320–1920 px on home, grouped archive, product, cart, checkout, account, contact.
- `catalog-verify.ps1`: CATALOG UNCHANGED; media library byte-identical (0 changed/missing/added files);
  stored WooCommerce settings unchanged; Coming soon still enabled.

### Changed — design iteration 2 (grifes-luxe 1.1.0, grifes-core 1.1.0; local, not deployed)
- New client palette: emerald #062D24, forest #041F19, gold #C5A059, champagne #E5CF9A, ivory #FAF7EF,
  beige #EDE4D6, black #171717 (plus a deeper gold #8A6A2F for small text on ivory, for contrast).
- Layout per the approved composition: **vertical emerald sidebar** (desktop ≥1024 px; becomes the mobile
  drawer), premium top bar with search/account/bag, **cinematic hero** (blurred photo backdrop, gold-framed
  original photo, counter + arrows), **benefits bar**, **collection banners**, **product showcase with group
  tabs**, emerald statement band, brand strip, forest footer. Archive pages: emerald header + filter chips.
- **Visual grouping** of existing categories (no data change): "Jaquetas Masculinas" = `jaquetas-masculinas`
  + `masculino-jaquetas` (product #14 now appears with the other men's jackets, 11 pieces); "Jaquetas
  Femininas" = `jaquetas-femininas` + `feminino-jaquetas`. Links use `?departamento=jaquetas&grupo=…`.
- **Brazilian price display** `R$ 2.590,00` (grifes-core `includes/locale.php`): read-time option filters,
  so classic templates, Blocks cart/checkout and the Store API all match. Stored settings and prices unchanged.
- Full archive heading "Toda a coleção" (the shop page's stored title is "Início").
- Cart line items fit at 320 px.
- Bolsas / Óculos: department logic ready; hidden until real products exist.
- Local tagline corrected (DB option, applied by hand on production):
  "A Mais de 20 anos levando o Luxo Acessível direto pra você !" →
  "Há mais de 20 anos levando o luxo acessível direto para você!"
- Tooling: `devtools/local/responsive-frame.php` + `screenshot.ps1 -Widths … [-AuditOnly]` (exact-width
  rendering and horizontal-overflow audit), `?local-open=<id>` to capture drawers.

### Verified
- No horizontal overflow at 320 / 390 / 430 / 768 / 1024 / 1280 / 1440 / 1920 px on home, grouped archive,
  product, cart, checkout, account and content pages.
- `catalog-verify.ps1`: CATALOG UNCHANGED. Media library byte-identical to the backup (0 changed/added files).
- Stored WooCommerce settings unchanged; Coming soon still enabled.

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
