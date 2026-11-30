# Inventory of existing work (from backup 2026-11-30)

## Result of the code audit

Every installed plugin and theme was compared file-by-file (MD5) with the official
wordpress.org release of the **same version**:

| Component | Version | Result |
|---|---|---|
| woocommerce | 11.3.1 | identical |
| woocommerce-mercadopago | 8.10.3 | identical |
| woocommerce-extra-checkout-fields-for-brazil | 4.0.2 | identical |
| envioecom-shipping | 1.0.10 | identical |
| woo-rede (inactive) | 5.6.0 | identical |
| melhor-envio-cotacao (inactive) | 3.0.8 | identical |
| hostinger, hostinger-reach | 3.0.83 / 1.8.11 | Hostinger's own trimmed build (files only *missing*, none changed) |
| hostinger-ai-assistant, hostinger-easy-onboarding | 3.1.11 / 3.0.7 | not on wordpress.org (Hostinger platform plugins) |
| theme best-shop (parent) | 1.6.4 | identical |
| theme blossom-woocommerce (active child) | 1.0.5 | identical |
| theme mega-store-woocommerce (inactive) | 6.4.6 | identical |
| twentytwentythree/four/five | – | identical / core-bundled copy |
| mu-plugins | – | only Hostinger platform files |

No Additional CSS (`custom_css`), no saved theme_mods, no code snippets, no PHP/JS in uploads.

**Conclusion: no custom code exists on the production server.** Any custom code written
on the lost VPS after the initial upload was never deployed and must be redone.

## Work that *is* on production (database content/configuration)

* **Products:** 27 published (+6 trashed, 4 auto-drafts), 135 published variations,
  price range R$ 2.200–5.490, currency BRL. Created 2026-11-24 → 2026-11-30.
* **Attributes:** Tamanho (P, M, G, GG), Cor (Preto, Branco, Off-white, Caramelo, …).
* **Categories:** Jaquetas Femininas (11), Jaquetas Masculinas (10), Jaquetas e Conjuntos
  Esqui (5) + empty brand categories (Dior, Chanel, LV, Fendi, Gucci, Prada, YSL, …).
* **Pages:** sobre, contato, politica-de-trocas, vitrine, shop, cart, checkout, my-account
  (front page = static page).
* **Navigation:** "Menu Principal" (6 items) + one block navigation.
* **Media:** ~2,840 images in `uploads/2026/11`.
* **Theme:** blossom-woocommerce on best-shop; global styles entry is empty (no changes).
* **Payments:** Mercado Pago (ticket, credits, pix, basic, custom) enabled.
* **Shipping:** EnvioEcom plugin (no WooCommerce zone methods); 2 webhooks
  (order.created / order.updated → envioecom.com.br).
* **Checkout:** Brazilian Market fields (CPF/CNPJ etc.).
* **Orders:** 2 (test/placeholder), **users:** 2 administrators.

## Where to put new custom code

`blossom-woocommerce` is a wordpress.org child theme — editing it directly will be lost on
theme updates. Put customizations in a small custom plugin (e.g.
`wp-content/plugins/grifes-custom/`, add it to the whitelist in `.gitignore`) or fork the
child theme under a new slug.
