"""Turn the client's filled-in sheet (made by fill-sheet.py) into an import plan for import-plan.py.

  C:/devstack/ai/python/python.exe -I devtools/catalog/sheet-to-plan.py <filled.xlsx> <selection.json> <out-dir> \
      --brand "Saint Laurent" --category-slug bolsas --subcategory-name YSL [--max-photos 6]

Rules
- A row is imported only when "Vender" = Sim AND "Original ou revenda autorizada" = Sim.
  Rows with Vender = Sim but no "Sim" for authenticity are listed as HELD and never imported.
- Every commercial fact (model, colour, prices, stock, box size, weight) comes from the client's columns.
  Nothing is invented: rows missing a required field are listed as ERRORS and left out.
- Photos: the first N photos of the album, in album order, re-encoded (max 1600 px, metadata stripped)
  into <out-dir>/photos/<SKU>/NN.jpg. They are not visually checked: products are always created as drafts.
- Writes <out-dir>/plan.json and <out-dir>/plan-report.txt. Touches no site.

Drafts-for-wp-admin mode (pass "-" instead of the .xlsx): every bag of the selection becomes a draft SHELL
with photos, SKU, category and the supplier's bag size only; title starts with "[COMPLETAR]"; prices, stock
and box size stay empty. The client fills them in wp-admin (Produtos > Rascunhos) and publishes herself.
"""
import argparse
import hashlib
import json
import os
import re
import sys
import unicodedata

import openpyxl
from PIL import Image

YES = {"sim", "s", "yes", "y"}


def norm(v):
    return "" if v is None else str(v).strip()


def money(v):
    if v is None or norm(v) == "":
        return None
    if isinstance(v, (int, float)):
        return round(float(v), 2)
    s = re.sub(r"[^\d,.\-]", "", str(v))
    if "," in s:                      # 2.490,00 -> 2490.00
        s = s.replace(".", "").replace(",", ".")
    elif re.fullmatch(r"\d{1,3}(\.\d{3})+", s):   # 3.100 -> 3100 (BR thousands dot)
        s = s.replace(".", "")
    try:
        return round(float(s), 2)
    except ValueError:
        return "bad"


def dims(v):
    nums = [float(x.replace(",", ".")) for x in re.findall(r"\d+(?:[.,]\d+)?", norm(v))]
    return nums if len(nums) == 3 and all(n > 0 for n in nums) else None


def fmt(n):
    return ("%g" % n).replace(".", ",")


def describe(brand, model, colour, material, size, included):
    parts = [f"<p>Bolsa {brand} {model}" + (f", na cor {colour.lower()}" if colour else "") + ".</p>"]
    li = []
    if material:
        li.append(f"<li><strong>Material:</strong> {material}</li>")
    if size:
        li.append(f"<li><strong>Medidas:</strong> {size} cm (largura × altura × profundidade)</li>")
    if included:
        li.append(f"<li><strong>Acompanha:</strong> {included}</li>")
    if li:
        parts.append("<ul>" + "".join(li) + "</ul>")
    return "\n".join(parts)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("xlsx")
    ap.add_argument("selection")
    ap.add_argument("outdir")
    ap.add_argument("--brand", required=True)
    ap.add_argument("--category-slug", default="bolsas")
    ap.add_argument("--subcategory-name", required=True)
    ap.add_argument("--max-photos", type=int, default=6)
    ap.add_argument("--sku-prefix", default="BO-YS")
    a = ap.parse_args()

    sel = json.load(open(a.selection, encoding="utf-8"))
    base = os.path.dirname(os.path.abspath(a.selection))
    by_num = {p["number"]: p for p in sel["products"]}

    os.makedirs(a.outdir, exist_ok=True)
    if a.xlsx == "-":
        return write_plan(a, *draft_shells(a, sel, base), "drafts-for-wp-admin")

    ws = openpyxl.load_workbook(a.xlsx, data_only=True)["Bolsas"]
    head = [norm(c.value) for c in ws[1]]
    col = lambda prefix: next(i for i, h in enumerate(head) if h.startswith(prefix))
    C = {k: col(h) for k, h in {
        "num": "Nº", "sku": "Código", "size": "Medidas da bolsa", "sell": "Vender", "auth": "Produto original",
        "model": "Nome do modelo", "colour": "Cor", "material": "Material", "regular": "Preço normal",
        "sale": "Preço promocional", "stock": "Estoque", "box": "Medidas da embalagem", "weight": "Peso",
        "incl": "O que acompanha", "notes": "Observações"}.items()}

    plan, held, errors, skipped = [], [], [], []
    for row in ws.iter_rows(min_row=2, values_only=True):
        if row[C["num"]] is None:
            continue
        num = int(row[C["num"]])
        sku = norm(row[C["sku"]])
        g = lambda k: norm(row[C[k]])
        if g("sell").lower() not in YES:
            skipped.append(f"{sku}: Vender = '{g('sell') or 'vazio'}'")
            continue
        if g("auth").lower() not in YES:
            held.append(f"{sku}: autenticidade/autorização não confirmada ('{g('auth') or 'vazio'}')")
            continue
        err = []
        model, colour = g("model"), g("colour")
        reg, sale = money(row[C["regular"]]), money(row[C["sale"]])
        if not model:
            err.append("nome do modelo vazio")
        if reg in (None, "bad") or (isinstance(reg, float) and reg <= 0):
            err.append("preço normal inválido")
        if sale == "bad" or (isinstance(sale, float) and isinstance(reg, float) and (sale <= 0 or sale >= reg)):
            err.append("preço promocional inválido (deve ser menor que o normal)")
        try:
            stock = int(float(str(row[C["stock"]]).replace(",", ".")))
            if stock < 0:
                raise ValueError
        except (TypeError, ValueError):
            err.append("estoque inválido")
            stock = None
        box = dims(row[C["box"]])
        if not box:
            err.append("medidas da embalagem inválidas (3 números em cm)")
        w = money(row[C["weight"]])
        if not isinstance(w, float) or w <= 0 or w > 30:
            err.append("peso inválido")
        src = by_num.get(num)
        if not src:
            err.append("produto não encontrado na seleção")
        if err:
            errors.append(f"{sku}: " + "; ".join(err))
            continue

        name = f"Bolsa {a.brand} {model}" + (f" {colour}" if colour else "")
        photos = export_photos(base, src, a.outdir, sku, name, a.max_photos)
        if len(photos) < 4:
            errors.append(f"{sku}: só {len(photos)} fotos (mínimo 4) — incluído mesmo assim como rascunho")
        size = g("size") if g("size") not in ("", "—") else ""
        plan.append({
            "sku": sku, "name": name, "status": "draft", "type": "simple",
            "regular_price": f"{reg:.2f}", "sale_price": f"{sale:.2f}" if isinstance(sale, float) else "",
            "manage_stock": True, "stock_quantity": stock,
            "weight": ("%g" % w),
            "dimensions": {"length": "%g" % box[0], "width": "%g" % box[2], "height": "%g" % box[1]},
            "category_slug": a.category_slug, "subcategory_name": a.subcategory_name,
            "description": describe(a.brand, model, colour, g("material"), size, g("incl")),
            "short_description": "",
            "photos": photos,
            "client_notes": g("notes"),
            "source_album": src["album_id"],
        })

    return write_plan(a, plan, held, errors, skipped, os.path.basename(a.xlsx))


def export_photos(base, src, outdir, sku, name, maxn):
    photos = []
    for i, rel in enumerate(src["photos"][:maxn], 1):
        dst_rel = f"photos/{sku}/{i:02d}.jpg"
        dst = os.path.join(outdir, dst_rel)
        os.makedirs(os.path.dirname(dst), exist_ok=True)
        im = Image.open(os.path.join(base, rel)).convert("RGB")
        im.thumbnail((1600, 1600))
        im.save(dst, "JPEG", quality=88, optimize=True)   # no EXIF/ICC copied
        photos.append({"file": dst_rel, "alt": f"{name} — foto {i}",
                       "sha256": hashlib.sha256(open(dst, "rb").read()).hexdigest()})
    return photos


def clean_title(t):
    t = unicodedata.normalize("NFKC", t or "").replace("_", " ").replace("YSL", "")
    t = re.sub(r"([A-Za-z])(\d)", r"\1 \2", t).strip()
    return " ".join(w.capitalize() if w.islower() else w for w in t.split())


def draft_shells(a, sel, base):
    """One draft per selected bag: photos, SKU, category, supplier bag size; everything commercial left empty."""
    plan, errors = [], []
    for src in sel["products"]:
        sku = f"{a.sku_prefix}-{src['number']:03d}"
        title = clean_title(src["title"])
        alt = f"Bolsa {a.brand} {title}"
        photos = export_photos(base, src, a.outdir, sku, alt, a.max_photos)
        if len(photos) < 4:
            errors.append(f"{sku}: só {len(photos)} fotos")
        d = src.get("dimensions") or {}
        size = " × ".join(fmt(d[k]) for k in ("width", "height", "depth")) if d else ""
        plan.append({
            "sku": sku, "name": f"[COMPLETAR] Bolsa {a.brand} {title}", "status": "draft", "type": "simple",
            "regular_price": "", "sale_price": "", "manage_stock": False, "stock_quantity": None,
            "weight": "1", "dimensions": {"length": "", "width": "", "height": ""},
            "category_slug": a.category_slug, "subcategory_name": a.subcategory_name,
            "description": describe(a.brand, title, "", "", size, ""),
            "short_description": "", "photos": photos, "client_notes": "", "source_album": src["album_id"],
        })
    return plan, [], errors, []


def write_plan(a, plan, held, errors, skipped, source):
    out = {"brand": a.brand, "source": source, "count": len(plan), "products": plan}
    raw = json.dumps(out, ensure_ascii=False, indent=2)
    open(os.path.join(a.outdir, "plan.json"), "w", encoding="utf-8").write(raw)
    rep = [f"PLAN {len(plan)} produto(s) -> rascunho", *[f"  + {p['sku']}  {p['name']}  R$ {p['regular_price'] or '-'}"
           + (f" / {p['sale_price']}" if p["sale_price"] else "") + f"  estoque {p['stock_quantity']}  fotos {len(p['photos'])}"
           for p in plan],
           f"HELD {len(held)} (não serão importados)", *["  ! " + h for h in held],
           f"ERRORS {len(errors)}", *["  x " + e for e in errors],
           f"SKIPPED {len(skipped)}", *["  - " + s for s in skipped],
           "plan sha256 " + hashlib.sha256(raw.encode("utf-8")).hexdigest()]
    open(os.path.join(a.outdir, "plan-report.txt"), "w", encoding="utf-8").write("\n".join(rep) + "\n")
    print("\n".join(rep))


if __name__ == "__main__":
    sys.exit(main())
