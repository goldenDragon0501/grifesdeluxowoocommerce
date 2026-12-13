# Catalog upload rules (products added from now on)

Owner's rules for every new product on grifesdeluxo.com, plus the category/brand mapping that keeps products in the
right place in the storefront menu (grifes-luxe ≥ 1.6.1 shows each department with its own brands).
Live term IDs checked 2026-12-11.

## 1. Always
- **Draft first.** Every product is created as *Rascunho*; the owner checks it and publishes it in wp-admin.
- **Never change a published product** (status *Publicado*) unless the owner names it explicitly. Only drafts are edited; check the status right before every change (owner rule 2026-12-12).
- **No price** (regular/sale left empty) and **no SKU**.
- **Only verified information.** If a detail is not known (size, material, accessories, measurements, condition,
  model name, gender), the line is **left out** — never "[?]", never a guess, never "to confirm" text in the product.
  - Size only when legible on the item (e.g. engraved on the sole) or given by the owner — **except footwear, which
    always gets the full size grid 34–39 (section 7)**.
  - Accessories (box, dust bag) only when the owner confirms they are included — appearing in a photo is not enough.
  - "Seminova" only when wear is visible or the owner says so.
- **No unverified brand/authenticity claims** in names or descriptions.
- **Photos:** the owner reviews every batch on a local review page first; their photo choices are final (they may keep catalogue or small photos). 1 front (featured), 2 side, 3 back/sole, 4 detail — all of the same item. Never use a photo of a
  different item (catalog/studio shots), duplicates, or very small images (< 600 px).
- **Stock status:** WhatsApp channel products = *Em estoque* (Pronta entrega, subject to confirmation);
  Yupoo-only products = *Sob encomenda*.

## 2. Where each product goes

| Product | Categories (product_cat) | Menu result |
|---|---|---|
| Women's jacket | Jaquetas Femininas (36) | Jaquetas › Femininas |
| Men's jacket | Jaquetas Masculinas (47) | Jaquetas › Masculinas |
| Ski jacket / set | Jaquetas e Conjuntos Esqui (46) | Jaquetas › Esqui |
| Handbag | Bolsas (20) **+** the brand's sub-category if it exists: Balenciaga 28, Chanel 22, Dior 21, Fendi 24, Gucci 25, Hermes 29, Louis Vuitton 23, Miumiu 30, Prada 27, YSL 26 | Bolsas |
| Women's shoes / sandals / flats | Sapato (202) **+** Calçados femininos (203) | Calçados › Femininos |
| Men's shoes | Sapato (202) + "Calçados masculinos" (create under Sapato with the owner's OK when the first one arrives) | Calçados › Masculinos |
| Footwear, gender unknown / unisex | Sapato (202) only | Calçados › Ver todos |
| Sunglasses | Óculos (50) | Óculos |
| Belt (cinto) | Cintos (245), created 2026-12-11 with the owner's OK | Cintos (from grifes-luxe 1.6.2) |
| Scarf (lenço, echarpe) | Lenços (345), created 2026-12-13 | not in the menu yet (needs a theme mapping) |
| Suitcase (mala) | Malas (346), created 2026-12-13 | not in the menu yet (needs a theme mapping) |

Never put a product only in a brand category, and never invent new top-level categories without the owner.

## 3. Brand (product_brand) — always exactly one
Existing: Balenciaga 132 · Burberry 51 · Celine 272 · Chanel 211 · Coach 317 · Dior 335 · Goyard 307 · Gucci 227 · Hermes 204 · Loewe 275 · Louis Vuitton 139 · Miu Miu 284 · Moncler 56 · Prada 62 · Rimowa 303 · Tod's 326 · Valentino 262 · YSL 127 (Celine, Loewe, Miu Miu, Valentino created 2026-12-12; Coach, Goyard, Rimowa, Tod's, Dior 2026-12-13; Celine, Loewe and Valentino bags go in Bolsas only — no brand sub-category).
A new brand term is created only for a real brand of the product (Dior, Fendi, Miu Miu have bag categories but no
brand term yet — create the brand term when the first product of that brand is uploaded).
The brand decides the "Marcas" list of the department the product is in (e.g. a Chanel flat makes Chanel appear under
Calçados, not under Jaquetas).

## 4. Name, descriptions, tags
- **Name:** `<Type> <Brand> <Model if known> <Color> [– Seminova]`, e.g.
  "Sapatilha Chanel Matelassê Preta com Laço". No size in the name of footwear (sizes are variations, section 7).
- **Description:** visible features only, then the owner's fixed blocks *ENVIO E ENTREGA* and *PAGAMENTO*.
- **Short description:** one or two sentences, same facts.
- **Tags:** brand, type, color, notable detail (lower case, reuse existing tags; e.g. `hermes`, `sandália hermes`,
  `Rasteira`, `preta`).

## 5. Process
1. Photos per product in their own folder; review page (local) → owner checks names, photos, order, open questions.
2. Upload as drafts via the WooCommerce REST API (key with Read/Write + an application password for photos); read every
   product back and compare.
3. Owner publishes in wp-admin; revoke keys when no more uploads are planned.

## 6. "Sob encomenda" text — out-of-stock items, or on the owner's explicit instruction
For items not in stock in Brazil that can be bought by pre-order/import. Owner's rule (2026-12-11): every product from
the "Out of Stocks" photo folder gets stock status *Sob encomenda* (onbackorder) and this block **replaces** the
*ENVIO E ENTREGA* block (the 48-hour dispatch promise must not appear on these). *PAGAMENTO* stays. For any other
product, add it only when the owner says so — never on our own judgement (not even for Yupoo-only items). Word for word:

```html
<p><strong>Produto feito sob encomenda</strong></p>
<p>Este produto não está disponível em estoque no Brasil e pode ser adquirido somente por meio de encomendas especiais e importação.</p>
<p><strong>Prazo estimado de entrega:</strong> Aproximadamente 20 dias ou mais</p>
<p>O prazo de entrega pode variar dependendo dos procedimentos de importação e das condições de envio.</p>
```
Owner decision (2026-12-11): *Sob encomenda* (onbackorder), not *Fora de estoque*, so customers can still buy (a price is required for the buy button to appear).

## 7. Footwear: always all sizes 34–39 (owner's rule, 2026-12-12)
The owner had to add the sizes to every shoe by hand. From now on **every footwear product** (shoes, sandals, flats)
is created as a **variable product** with the sizes already in place, exactly as the owner set up #1621–#1636:

- Product type `variable`; attribute = the global attribute **Tamanho** (`pa_tamanho`, id 1), options
  **34, 35, 36, 37, 38, 39**, "Usado para variações" ✔, "Visível na página do produto" ✔.
- **6 variations**, one per size, each with the product's stock status (no stock quantity), **no price, no SKU**.
- Storefront: the size buttons 34–39 appear only after the sizes have a price; without a price WooCommerce shows "fora de estoque e indisponível". That is expected for unpriced drafts.
- The owner fills the prices: Produto → Variações → bulk action "Definir preços regulares" / "Definir preços
  promocionais" sets all 6 sizes at once.
- REST: `POST products` with `"type":"variable","attributes":[{"id":1,"options":["34",…,"39"],"variation":true,"visible":true}]`,
  then `POST products/<id>/variations/batch` with one `create` per size (`"attributes":[{"id":1,"option":"34"}]`).
  Read back: 6 variations, options 34–39.
