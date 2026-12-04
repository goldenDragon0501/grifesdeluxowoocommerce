# Grifes de Luxo — website completion report (2026-12-04)

Scope: customer-facing store only. Production was inspected **read-only** (public pages, a throw-away cart through
the Store API, no login, no order). All changes are local and await approval. Internal tools were not extended.

## 1. Versions

| | Production (verified today) | Local |
|---|---|---|
| grifes-luxe (theme) | **1.3.2** (asset `ver=1.3.2`) | **1.4.0** |
| grifes-core (plugin) | **1.3.2** | 1.4.0 (handbags, additional scope) — release uses **1.3.3** |
| Catalog | 27 published jackets, no handbags | same 27 jackets + 16 local-only "sob consulta" handbags |
| Payments | Mercado Parcelado, Pix, Mercado Pago, Cartão de crédito; no boleto/lotérica | same gateways (offline) |
| Shipping | EnvioEcom, 6 live rates for CEP 01310-100 | local mock (2 rates) |

The approved 1.3.3 release (2026-12-02: mobile redirect to the sacola, first-attempt CEP) **was never uploaded**.
Confirmed today on production: after "Adicionar ao carrinho" on a phone the shopper stays on the product page with
WooCommerce's washed-out grey "VER CARRINHO" button — the "semi-transparent screen" the client reported.

## 2. Authorization audit

Sources: the request history in this project, git history (39 commits), CHANGELOG, DEPLOYMENT records.

**A. Original contractual obligations**
- Per your 2026-12-02 message, the original contract was *product addition*; you then committed to taking full
  responsibility for the site until completion, and the client asked for a working store (cart, shipping) without
  extra cost. Delivered and live: redesign (grifes-luxe), working classic cart/checkout, EnvioEcom zone, CPF/CEP
  fields, PT privacy text (release-20261202-1, -3).
- Open: which products the "product addition" contract covers (see decisions). The 16 handbags are prepared locally.

**B. Explicitly requested customer corrections**
| Request | Status |
|---|---|
| No intro screen | Done, live |
| Disable boleto/lotérica | Done, live (verified today: 0 mentions, not offered) |
| CEP must fill the address | Live since 1.3.2; first-attempt fix on slow phones = 1.3.3, **approved, not uploaded** |
| "Semi-transparent screen" after adding to cart | Fix = 1.3.3, **approved, not uploaded** |
| Cart/shipping must work | Done, live |
| Mobile footer centred (your request 2026-12-02) | Done locally (1.3.4), in luxe 1.4.0, **awaiting approval** |

**C. Additional functionality awaiting quotation/approval**
- Publishing the handbag collection (16 products, grifes-core 1.4.0 "sob consulta"), Óculos/Sapatos/Mochilas.
- Product research / AI catalog work, client review app (local tooling only, never deployed).
- Stable preview URL (needs a choice of free option).

**D. Developed proactively (no client request)**
- Intro concepts B/C (not live, off), favourites drawer and quick-add size picker (live since the redesign).
- Today's polish (luxe 1.4.0, listed in section 4): directed by you in this task, not requested by the client;
  presentation only, no new paid-scope features. Included in the proposed release — please confirm.

**E. Optional future improvements** — section 7.

## 3. Customer-facing audit (production, before)

`devtools/site-audit.ps1 -Live`: 17 pages (home, 2 categories, brand, 2 products, search, empty search, empty cart,
cart, checkout, account, contact, about, returns, privacy, 404) x 9 widths (320/360/375/390/414/430/768/1024/1440).

| Check (153 page/width combinations) | Production |
|---|---|
| Horizontal overflow | 0 |
| Broken / distorted images | 0 / 0 |
| Layers blocking the screen | 0 |
| JavaScript errors | 0 |
| Max layout shift (CLS) | 0.027 |
| Tap targets < 32 px (phone widths, total) | 1478 |

Defects found (customer-visible):
1. Mobile add-to-cart: no path to the cart except a grey, disabled-looking button (1.3.3 not live).
2. Product page: "Adicionar ao carrinho" vs "Sacola" everywhere else; grey button with no hint until a size is
   chosen; empty gap above the quantity; raw SEO tags ("jaqueta esqui moncler, …"); no shipping information.
3. Cart wording mixed ("Atualizar carrinho", "Total no carrinho", "adicionado ao seu carrinho" vs "Sacola"); header
   bag count stayed old after changing the quantity in the cart.
4. Browser tab titles in English: "Cart", "Checkout", "My account".
5. Footer, breadcrumb, brand and product-meta links 17-20 px tall; slider dots 8 px; cart "×" 26 px; 13-16 px
   checkboxes — hard to tap.
6. Cards: two different button styles for in-stock products ("Adicionar à sacola" filled, "Ver opções" outline);
   brand line 10 px.
7. Home: does not explain how to buy, brands only in the footer.
8. Mobile footer left-aligned (centring prepared, not live).
9. Privacy policy: `/privacy-policy/` is **404** (page is an unpublished draft) although checkout refers to "política de
   privacidade". No terms page.
10. Product page on slow 3G: largest paint 17.7 s (all gallery photos compete with the first).

Checkout on production (read-only, `mobile-flow-test.ps1 -Live`, 390 px, 2 fresh sessions): CEP typed as soon as the
field appeared → filled on the first attempt both times, 6 EnvioEcom rates, total = subtotal + frete, 4 Mercado Pago
methods, no errors, no overlay.

## 4. Corrections made locally (grifes-luxe 1.4.0)

1-8 above fixed (details in CHANGELOG). Also: home "Como comprar" (4 factual steps) + brands with counts (live
data) + "Fale com o atendimento"; gallery first photo high priority, others lazy, and WordPress `sizes="auto"`
disabled inside the gallery (with lazy photos it made the slider download every full-size original — found by
measuring, fixed before release). No product, price, stock, page, payment or shipping data changed
(catalog-verify: the 168 baseline items unchanged; the only differences are the 16 local handbags from 2026-12-03).

Not changed (needs the client): items 9 and section 6.

## 5. Test results (after)

Local, "production view" (`?local-prod=1`: local store without the local-only handbags/previews), emulated devices:

| Suite | Result |
|---|---|
| Page audit, 17 pages x 9 widths | 0 overflow, 0 broken images, 0 blocking layers, 0 JS errors, max CLS 0.020; small tap targets on phones 1478 → 218 (remaining ≥ 29 px or native inputs) |
| Mobile purchase flow (fresh profile, real taps, CEP typed immediately) | 320/390/430 x2: 6/6; 390 slow 3G x2: 2/2; 768 + 1440: 2/2 — phones land in the sacola, CEP filled first attempt, totals correct |
| Cart journey (card quick add → size → sacola → qty 2 → Calcular entrega → remove → empty cart → "Retornar para a loja") | 44/44 at 320/390/768/1440 |
| Interactions (menu X / Escape / backdrop, favourites, gallery swipe/arrows, fullscreen open/close, lazy photos load) | 30/30 at 320/390/768; production 10/10 at 390 |
| Release pair core 1.3.3 + luxe 1.4.0 | mobile flow 2/2, cart journey 22/22, interactions 10/10, audit clean |
| CEP regression (cep-transition-test) | 56/60 — the 4 failures are B1/B2 (ViaCEP down → BrasilAPI): **BrasilAPI returns 404 for every valid CEP today** (external outage, v1 and v2); safe behaviour kept (manual address, quote still by CEP). ViaCEP (primary) works. Re-run when BrasilAPI recovers. |

Device coverage: all results are **Chrome emulation** (headless Chrome with device metrics, touch events, iPhone user
agent, network throttling). Not done: real phones, Mobile Safari, Edge. Edge uses the same Chromium engine; Safari
needs a real iPhone — recommended after deployment (add → sacola → checkout → CEP).

## 6. Performance (390 px, 4x CPU slowdown, cache off)

| Production (before) | FCP | LCP | Data | Requests |
|---|---|---|---|---|
| Home, fast 3G | 2.4 s | 2.4 s | 336 KB | 38 |
| Category, fast 3G | 3.7 s | 4.5 s | 385 KB | 43 |
| Product, fast 3G | 3.0 s | 5.0 s | 1054 KB (806 img) | 66 |
| Cart / Checkout, fast 3G | 2.1 / 2.0 s | 2.1 / 8.2 s | 400 / 752 KB | 60 / 126 |
| Home, slow 3G | 4.8 s | 4.8 s | 381 KB | 46 |
| Product, slow 3G | 5.7 s | **17.7 s** | 951 KB | 70 |

Local before → after (same machine, production view; the local PHP server sends files uncompressed, so absolute
times are not comparable with Hostinger): product page slow 3G — requests 66 → 52, fully loaded 64.8 s → 37.8 s,
images 1068 → 992 KB, LCP 15.4 → 14.6 s. The production gain must be measured after deployment
(`perf-measure.ps1 -Live`). No caching changes were made (WooCommerce sessions/checkout unaffected).

## 7. Content for the client's approval (not changed)

1. **Privacy policy** (LGPD): publish a real policy; the WordPress draft is a generic English template. Needs the
   client's text or approval — not written by us.
2. **Tagline on production**: "A Mais de 20 anos levando o Luxo Acessível direto pra você !" → suggested
   "Há mais de 20 anos levando o luxo acessível direto para você!" (the wording in the approved release notes).
3. **Authenticity and delivery statements** shown site-wide come from the client's own "Sobre" page: "originais,
   com tags, QR code interno e dust bag", "Envio em até 24 horas". She must confirm she stands behind them.
4. **Exchange policy**: "frete de devolução por conta do cliente" — for online purchases the CDC (art. 49) gives a
   7-day withdrawal right; the client should have the wording checked.
5. **"De" prices**: every jacket shows a struck-through R$ 7.890–9.890 and −66 % to −74 % badges, taken from the
   products' regular prices. The client must confirm these reference prices are real.
6. **Product data** (commercial data, not touched): 3 Moncler jackets without a brand term (#14, #677, #737 — no
   brand line on the card and missing from the Moncler brand page);
   mixed English/Portuguese names; #692 name ends with "—"; informal descriptions ("consulte os outros anuncios").
7. **Contact page**: WhatsApp number is plain text — suggest a tap-to-chat link.

## 8. Release package and deployment

`release-20261204-1` = `grifes-core-1.3.3.zip` (approved, verified byte-identical to commit 613e990) +
`grifes-luxe-1.4.0.zip`, in `C:\devstack\releases\`. Steps, verification and rollback: docs/DEPLOYMENT.md
("customer-experience release"). Rollback = re-upload the 1.3.2 zips (byte-identical to production).

## 9. Outstanding decisions

1. Approve deployment of release-20261204-1 (core 1.3.3 + luxe 1.4.0), or core 1.3.3 alone.
2. Confirm that today's polish (category D) may go live with it.
3. Privacy policy text and the content items in section 7 (client).
4. Contract scope: are the handbags part of "product addition" (A) or additional (C)?
5. Real-device test on an iPhone after deployment (Safari).
