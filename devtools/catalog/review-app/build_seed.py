"""Client collaborative review - seed data + thumbnails (runs locally, nothing is sent out).

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\review-app\\build_seed.py

Builds C:\\devstack\\catalog\\review\\seed.json from the LATEST grouping sources, in precedence order:
  1. professional-catalog/catalog.json   (V2 pilot: researched products, merges GL-GUC-001/004 -> 002, 005 -> 003)
  2. priority-40/exports/priority40-manual.json  (the 16 store products prepared earlier; their photo groupings)
  3. reports/catalog.json                 (initial AI grouping of all 434 photos, 213 groups)
Every photo belongs to exactly one product (first source that claims it). A record whose photos were all taken
by a higher-precedence product is kept as "mesclado" (merged_into) so no previous identifier is lost.
Statuses/checkmarks from earlier tests are NOT carried over: every product starts "pendente" (nothing confirmed).
Thumbnails (360 px JPEG) -> C:\\devstack\\catalog\\review\\thumbs\\ ; dHash per photo for upload duplicate hints.
The review app imports seed.json once (new photos/products are added on later imports; edits are never overwritten).
"""
import os, sys, json, collections
from PIL import Image, ImageOps

CAT = r"C:\devstack\catalog"
OUT = os.path.join(CAT, "review")
IMAGES = os.path.join(CAT, "raw", "images")
THUMBS = os.path.join(OUT, "thumbs")
os.makedirs(THUMBS, exist_ok=True)


def load_js(path):
    s = open(path, encoding="utf-8").read()
    return json.loads(s[s.index("{"):s.rindex("}") + 1])


def dhash(img):
    g = img.convert("L").resize((9, 8), Image.BILINEAR)
    px = list(g.getdata())
    bits = 0
    for y in range(8):
        for x in range(8):
            bits = (bits << 1) | (1 if px[y * 9 + x] > px[y * 9 + x + 1] else 0)
    return f"{bits:016x}"


inspect = load_js(os.path.join(CAT, "priority-40", "Review", "data.js"))
rep = json.load(open(os.path.join(CAT, "reports", "catalog.json"), encoding="utf-8"))
manual = json.load(open(os.path.join(CAT, "priority-40", "exports", "priority40-manual.json"), encoding="utf-8"))
pro = json.load(open(os.path.join(CAT, "professional-catalog", "catalog.json"), encoding="utf-8"))
img_by_id = {i["id"]: i for i in inspect["images"]}
rep_img = {i["file"]: i for i in rep["images"]}

# ---- photos -------------------------------------------------------------------------------------------------
photos = []
for i in inspect["images"]:
    f = i["file"]
    src = os.path.join(IMAGES, f)
    th = os.path.join(THUMBS, f.rsplit(".", 1)[0] + ".jpg")
    with Image.open(src) as im:
        im = ImageOps.exif_transpose(im).convert("RGB")
        w, h = im.size
        dh = dhash(im)
        if not os.path.exists(th):
            t = im.copy(); t.thumbnail((360, 480), Image.LANCZOS); t.save(th, "JPEG", quality=74, optimize=True, progressive=True)
    r = rep_img.get(f, {})
    sim = [img_by_id[s]["file"] for s, v in inspect["similar"].get(i["id"], []) if v >= 0.6 and s in img_by_id][:12]
    photos.append({
        "id": f, "source": "whatsapp", "sha256": i["sha256"], "width": w, "height": h, "published": i["published"],
        "post": i["post"], "path": src, "thumb": th, "dhash": dh,
        "ai": {"ref": i["id"], "category": i["category"], "category_conf": i.get("category_conf"),
               "brand_read": i.get("brand_read") or [], "brand_ai": i.get("brand_ai"), "brand_ai_p": i.get("brand_ai_p"),
               "colour": i.get("colour"), "multi_product": r.get("multi_product", False), "similar": sim},
    })
files = {p["id"] for p in photos}
by_ref = {i["id"]: i["file"] for i in inspect["images"]}

# ---- products -----------------------------------------------------------------------------------------------
owner = {}          # file -> product id
products = []
SING = {"Bolsas": "Bolsa", "Mochilas": "Mochila", "Óculos": "Óculos", "Sapatos": "Sapatos", "Jaquetas": "Jaqueta",
        "Roupas": "Roupa", "Outros acessórios": "Acessório"}


def name_for(cat, brand, colour):
    n = SING.get(cat, "Produto")
    n += f" {brand}" if brand else ""
    return n + (f" {colour}" if colour else "")


def ai_brand(fl):
    read = collections.Counter(b for f in fl for b in (img(f).get("brand_read") or []))
    if read:
        return read.most_common(1)[0][0], "lida na foto"
    vis = collections.Counter(img(f).get("brand_ai") for f in fl if (img(f).get("brand_ai_p") or 0) >= 0.6 and img(f).get("brand_ai") not in (None, "", "Sem marca visível"))
    return (vis.most_common(1)[0][0], "palpite visual da IA") if vis else ("", "")


def img(f):
    return next((p["ai"] for p in photos if p["id"] == f), {}) if f not in _ai else _ai[f]


_ai = {p["id"]: p["ai"] for p in photos}


def add(pid, origin, cat, fl, ai_extra, data_extra, all_files=None):
    if any(p["id"] == pid for p in products):   # same id in a lower-precedence source (e.g. store product researched in V2)
        return
    mine =[f for f in fl if f in files and f not in owner]
    rec = {"id": pid, "origin": origin, "all_files": all_files or fl}
    if not mine:
        # every photo already belongs to a higher-precedence product -> keep the identifier as merged
        holders = collections.Counter(owner[f] for f in fl if f in owner)
        rec.update(status="mesclado", merged_into=holders.most_common(1)[0][0] if holders else "", photos=[])
        rec["ai"] = dict(ai_extra, category=cat); rec["data"] = dict(data_extra, category=cat)
        products.append(rec); return
    for f in mine:
        owner[f] = pid
    rec.update(status="pendente", photos=mine)
    rec["ai"] = dict(ai_extra, category=cat); rec["data"] = dict(data_extra, category=cat)
    products.append(rec)


# 1. professional catalog (V2 pilot, researched)
for p in pro["products"]:
    order = {x["photo_id"]: x["file"] for x in p["photos"]}
    fl = [order[k] for k in p.get("photo_order") or [] if k in order] + [x["file"] for x in p["photos"] if x["photo_id"] not in (p.get("photo_order") or [])]
    spec = p.get("specs") or {}
    material = (spec.get("Material") or {}).get("value", "")
    colour = (spec.get("Cor") or {}).get("value", "")
    refs = []
    if p["model"].get("reference_url"):
        refs.append({"label": f"Referência do modelo {p['model']['proposed']}", "url": p["model"]["reference_url"]})
    sizes = []
    for o in p["size"].get("options") or []:
        sizes.append({"size": o["size"], "dims_cm": o["dims_cm"], "order": o.get("order", ""), "status": o["status"], "conflict": o.get("conflict"),
                      "sources": [{"site": s["site"], "url": s["url"], "value": s["value"]} for s in o.get("sources", [])]})
    ai = {"brand": p["brand"], "brand_basis": "lida na foto" if p.get("brand_status") == "verificada" else "a confirmar",
          "model": p["model"].get("proposed", ""), "model_confidence": p["model"].get("confidence", ""),
          "model_alternatives": [c["model"] for c in p["model"].get("candidates", [])[1:3]],
          "colour": colour, "material": material, "sizes": sizes, "references": refs,
          "name": p["description"].get("title_proposed") or p["description"].get("title"),
          "description": p["description"].get("long", ""), "priority": {"baixa": "Baixa prioridade", "alta": "Alta prioridade", "média": "Média prioridade"}.get(p.get("priority"), ""),
          "research_note": "Produto pesquisado no piloto V2: marca lida na foto; modelo e medidas a confirmar.",
          "merged_from": p.get("merged_from") or []}
    data = {"name": ai["name"], "brand": p["brand"], "model": ai["model"], "colour": colour, "material": material,
            "description": ai["description"], "merged_from": p.get("merged_from") or []}
    add(p["id"], "Piloto de pesquisa V2", p["category"], fl, ai, data)

# 2. the 16 store products prepared earlier (groupings only; earlier test checkmarks are not carried over)
for p in manual["products"]:
    fl = [x["file"] for x in p["photos"]]
    b, basis = ai_brand(fl)
    ai = {"brand": p["brand"], "brand_basis": "lida na foto" if basis == "lida na foto" and b == p["brand"] else "proposta anterior (a confirmar)",
          "model": p.get("model") or "", "colour": p.get("colour", ""), "material": "", "sizes": [], "references": [],
          "name": p.get("name", ""), "description": "", "priority": "", "research_note": "Produto da loja de demonstração (16 produtos)."}
    data = {"name": p.get("name", ""), "brand": p["brand"], "model": p.get("model") or "", "colour": p.get("colour", "")}
    add(p["id"], "Produto da loja de demonstração", p.get("category") or "Bolsas", fl, ai, data)

# 3. initial AI grouping (all 434 photos)
for p in rep["products"]:
    fl = p["images"]
    b, basis = ai_brand(fl)
    if p["brand"] not in ("", "Desconhecida"):
        b, basis = p["brand"], "lida na foto"
    colour = p.get("colour") or ""
    ai = {"brand": b, "brand_basis": basis, "model": "", "colour": colour, "material": "", "sizes": [], "references": [],
          "name": name_for(p["category"], b if basis == "lida na foto" else "", colour), "description": "", "priority": "",
          "research_note": "Agrupamento automático inicial (fotos semelhantes)."}
    data = {"name": ai["name"], "brand": b if basis == "lida na foto" else "", "model": "", "colour": colour}
    add(p["product_id"], "Agrupamento automático da IA", p["category"], fl, ai, data)

missing = files - set(owner)
for f in sorted(missing):   # safety net: a photo no source grouped still gets its own product
    a = _ai[f]
    add("GL-FOTO-" + a["ref"].split("-")[1], "Foto sem grupo", a["category"], [f], {"brand": "", "brand_basis": "", "model": "", "colour": a.get("colour", ""), "sizes": [], "references": [], "name": name_for(a["category"], "", a.get("colour", "")), "description": "", "priority": "", "research_note": ""}, {"name": name_for(a["category"], "", a.get("colour", "")), "colour": a.get("colour", "")})

for i, p in enumerate(products):
    p["sort"] = i
assert len(owner) == len(files) == 434, (len(owner), len(files))
seed = {"generated": __import__("datetime").datetime.now().isoformat(timespec="seconds"), "photos": photos, "products": products}
json.dump(seed, open(os.path.join(OUT, "seed.json"), "w", encoding="utf-8"), ensure_ascii=False)
act = [p for p in products if p["status"] != "mesclado"]
print(f"photos {len(photos)}  products {len(act)} active + {len(products) - len(act)} merged identifiers")
print(dict(collections.Counter(p["data"]["category"] for p in act)))
