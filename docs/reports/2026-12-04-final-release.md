# Grifes de Luxo — final customer-experience release (status 2026-12-04)

## Deployed versions
Nothing deployed today. Production (verified read-only 05:25): **grifes-core 1.3.2 + grifes-luxe 1.3.2**,
WooCommerce 11.3.1, Mercado Pago 8.10.3, EnvioEcom 1.0.10. Deployment needs the owner's wp-admin upload and a full
Hostinger backup (we have no hosting/FTP access; the application password is read-only by our use).

## Release packages (`C:\devstack\releases\`)
| Package | Contents | Status |
|---|---|---|
| **A — authorized** (`release-20261204-A`) | grifes-core-1.3.3.zip + grifes-luxe-1.3.3.zip | Approved 2026-12-02; verified byte-identical to the approved commit; ready to upload |
| **B — needs client approval** (`release-20261204-1`) | grifes-luxe-1.4.0.zip | Visual/usability improvements; after Package A |
| excluded | grifes-core 1.4.0 (handbags "sob consulta") | Additional scope; handbags stay unpublished |

## Authorized corrections (Package A)
- Phone: after "Adicionar à sacola" on the product page the customer lands in the sacola (production today: stays on
  the product page with a grey, disabled-looking "VER CARRINHO" button — the client's "semi-transparent screen").
- CEP typed or autofilled before the page finished loading is looked up (first attempt on slow phones).
- Desktop unchanged (notice with an emerald "Ir para a sacola" button).

## Pre-deployment verification
- Installed versions confirmed (above). Rollback zips 1.3.2 identical to the files production serves.
- Production catalog: 162 products+variations, SHA-256 unchanged since 2026-12-02; 0 settings changed; gateways
  (Mercado Parcelado, Pix, Mercado Pago, Cartão) and zone Brasil + EnvioEcom unchanged; boleto/lotérica off.
- Local catalog-verify: the 168 baseline items unchanged (differences = the 16 local-only handbags of 12-03).

## Test results (local, production view; Chrome emulation, not real devices)
| Suite | Package A (1.3.3 + 1.3.3) | Package B (1.3.3 + 1.4.0) |
|---|---|---|
| Mobile purchase flow (fresh profile, real taps, CEP typed at once) | 4/4 + desktop OK | 10/10 (12-04 morning) + 2/2 |
| Cart journey (quick add, qty 2, frete, remove, empty) | 22/22 (toast on phones) | 44/44 (phones jump to sacola) |
| Menus/overlays/gallery/fullscreen | 10/10 | 30/30 |
| CEP suite (deterministic, both services down incl.) | 72/72 | 72/72 |
| Page audit (overflow, broken images, blocking layers, JS errors) | 0 / 0 / 0 / 0 | 0 / 0 / 0 / 0 (153 combos) |
| Internal links | — | 56 checked, 0 broken (production also 0) |

CEP failures explained: the four failed checks of the morning (B1/B2 x 2 widths) were the only checks calling the real
BrasilAPI, which returned 404 for every valid CEP (external outage, v1 and v2; ViaCEP worked). Application behaviour
was correct (manual entry, quote by CEP). The suite now answers all lookups from fixtures and simulates outages.
Known limitation: in manual mode the server can only check that the state matches the CEP range; a street typed by
the customer cannot be verified offline (it is not presented as verified).

## Before/after screenshots
`C:\devstack\screens\compare\index.html` — 12 views (desktop/mobile home, mobile menu, footer, listing, product,
fullscreen gallery, after "Adicionar", sacola, checkout). Left = production today, right = local Package B.

## Performance (production, before; 390 px, 4x CPU, no cache)
fast 3G: home LCP 2.4 s / 336 KB; category 4.5 s; product 5.0 s / 1054 KB; checkout 8.2 s. slow 3G: home 4.8 s,
product **17.7 s**. Package A does not change loading; Package B's gallery change must be measured after its upload
(`perf-measure.ps1 -Live`).

## Remaining customer approval items
`docs/reports/2026-12-04-aprovacoes-cliente-ptbr.md` (PT-BR): privacy policy, Package B improvements, tagline,
authenticity statements, "envio em 24 h", exchange/return policy, reference prices, 3 Moncler jackets without brand.

## Limitations
- No real-device / Safari test yet (do one iPhone purchase run up to the payment screen after upload).
- Post-deployment production tests can only run after the owner uploads Package A.
- Quick-tunnel preview URL still temporary (review app keeps running on it).

## Rollback
Package A: re-upload grifes-core-1.3.2.zip and grifes-luxe-1.3.2.zip with "Substituir" (or redirect off via the
`grifes_core_mobile_cart_redirect` filter). Package B: re-upload grifes-luxe-1.3.3.zip. Last resort: the full
Hostinger backup taken in step 0 (overwrites newer orders — only with the owner's approval).
