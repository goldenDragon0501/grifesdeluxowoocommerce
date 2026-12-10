"""Store listing fields, validation against the store's listing rules, and the JSON export of APPROVED products.

Nothing is invented: prices, stock, measurements and other facts come only from what the reviewer entered (or the
supplier text the reviewer confirmed). Missing or out-of-rule values are reported as issues, never filled in.
Photos are exported as compressed JPG copies; the downloaded originals are never modified.
"""
import io, json, os, re, time, unicodedata

ROLES = ["front", "back", "interior", "detail", "side", "strap", "logo", "worn"]
ROLE_PT = {"front": "frente", "back": "costas", "interior": "interior", "detail": "detalhe", "side": "lateral",
           "strap": "alca", "logo": "logo", "worn": "uso"}
STOCK = ("instock", "outofstock")

DEFAULT_STORE = {
    "source_note": "Brand categories, ids, price ranges and SKU patterns from the production snapshot of 2026-12-10.",
    "brands": {
        "Louis Vuitton": {"term_id": 23, "code": "LV"},
        "Chanel": {"term_id": 22, "code": "CH"},
        "YSL": {"term_id": 26, "code": "YS"},
        "Prada": {"term_id": 27, "code": "PR"},
        "Balenciaga": {"term_id": 28, "code": "BA"},
        "Miumiu": {"term_id": 30, "code": "MM"},
    },
    "brand_spelling": {"Saint Laurent": "YSL", "Yves Saint Laurent": "YSL", "Miu Miu": "Miumiu"},
    "categories": {
        "Bolsas": {"term_id": 20, "sku_prefix": "BO", "name_word": "Bolsa", "by_brand": True},
        "Jaquetas → Femininas": {"sku_prefix": "JF", "name_word": "Jaqueta"},
        "Jaquetas → Masculinas": {"sku_prefix": "JM", "name_word": "Jaqueta"},
        "Jaquetas → Esqui": {"sku_prefix": "JE", "name_word": "Jaqueta"},
    },
    "price_ranges": {"Bolsas": {"regular": [7590, 9890], "sale": [2290, 3290]}},
    "default_weight_kg": 1,
    "name_max": 70,
    "photos": {"min": 4, "min_width": 1000, "max_kb": 300, "max_px": 1600, "ratios": [1.0, 0.8], "ratio_tol": 0.04},
    "package_max_cm": 50,
    "existing_skus": [],
}


def store_cfg(ctx):
    cfg = json.loads(json.dumps(DEFAULT_STORE))
    for k, v in (ctx.cfg.get("store") or {}).items():
        cfg[k] = v
    return cfg


def _num(v):
    if v in (None, ""):
        return None
    try:
        f = float(str(v).replace(",", "."))
    except ValueError:
        return "bad"
    return int(f) if f == int(f) else f


def _int_price(v):
    if v in (None, ""):
        return None
    s = re.sub(r"[^\d,.]", "", str(v))
    if re.fullmatch(r"\d{1,3}([.,]\d{3})+", s):  # 9.890 / 9,890 -> 9890
        s = re.sub(r"[.,]", "", s)
    try:
        f = float(s.replace(",", "."))
    except ValueError:
        return "bad"
    return int(f) if f == int(f) else "bad"


def store_brand(name, sc):
    if not name:
        return None
    name = sc["brand_spelling"].get(name, name)
    for b in sc["brands"]:
        if b.lower() == name.lower():
            return b
    return name


def listing(db, p, sc):
    """Current store fields of a product (reviewer entries in edits['store'] + safe defaults)."""
    st = dict((p["edits"] or {}).get("store") or {})
    vals = (p["edits"] or {})
    f = p["fields"] or {}
    brand = st.get("brand") or store_brand(vals.get("brand") or f.get("brand"), sc)
    st.setdefault("main_category", "Bolsas")
    st["brand"] = brand
    st.setdefault("weight_kg", sc["default_weight_kg"])
    st.setdefault("stock_status", "")
    st.setdefault("includes", [])
    st.setdefault("variations", [])
    return st


def category_path(st, sc):
    main = st.get("main_category") or "Bolsas"
    c = sc["categories"].get(main, {})
    if c.get("by_brand"):
        return [main, st.get("brand") or "?"]
    return [p.strip() for p in main.split("→")]


def photos(db, pid):
    """Selected downloaded photos in export order: featured (front) first, then the reviewer's order."""
    rows = db.q("SELECT * FROM images WHERE product_id=? AND status='ok' AND selected=1 AND path IS NOT NULL "
                "ORDER BY featured DESC, COALESCE(sort, position), position, id", (pid,))
    return rows


def suggest_name(st, p):
    c = (st.get("main_category") or "Bolsas")
    word = DEFAULT_STORE["categories"].get(c, {}).get("name_word", "Bolsa")
    parts = [word, st.get("brand") or "", st.get("model") or "", st.get("color") or st.get("material") or ""]
    name = " ".join(x.strip() for x in parts if x and x.strip())
    return re.sub(r"\s+", " ", name)


def draft_description(st):
    """PT-BR description from confirmed fields only; lines without data are left out."""
    lines = []
    w, h, d = st.get("bag_width"), st.get("bag_height"), st.get("bag_depth")
    if w and h and d:
        m = f"Medidas: {w} cm (largura) × {h} cm (altura) × {d} cm (profundidade)"
        if st.get("strap_drop"):
            m += f"; altura da alça: {st['strap_drop']} cm"
        lines.append(m + ".")
    mat, cor = st.get("material"), st.get("color")
    if mat and cor:
        lines.append(f"Material: {mat}. Cor: {cor}.")
    elif mat:
        lines.append(f"Material: {mat}.")
    elif cor:
        lines.append(f"Cor: {cor}.")
    inc = st.get("includes") or []
    if inc:
        lines.append("Acompanha: " + ", ".join(inc) + ".")
    if st.get("availability"):
        lines.append(f"Disponibilidade: {st['availability']}.")
    return "\n".join(lines)


def propose_sku(db, pid, st, sc, taken):
    cat = sc["categories"].get(st.get("main_category") or "Bolsas", {})
    prefix = cat.get("sku_prefix", "BO")
    code = (sc["brands"].get(st.get("brand") or "", {}) or {}).get("code")
    if not code:
        b = unicodedata.normalize("NFKD", st.get("brand") or "XX").encode("ascii", "ignore").decode().upper()
        letters = re.sub(r"[^A-Z ]", "", b).split()
        code = (letters[0][0] + letters[1][0]) if len(letters) > 1 else (letters[0][:2] if letters else "XX")
    stem = f"{prefix}-{code}-"
    n = 1
    while f"{stem}{n:03d}" in taken:
        n += 1
    return f"{stem}{n:03d}"


def all_taken_skus(db, sc, exclude_pid=None):
    taken = set(sc.get("existing_skus") or [])
    for r in db.q("SELECT id, edits FROM products"):
        if r["id"] == exclude_pid:
            continue
        try:
            s = (json.loads(r["edits"] or "{}").get("store") or {}).get("sku")
        except ValueError:
            s = None
        if s:
            taken.add(s)
    return taken


# ---- validation ----------------------------------------------------------------------------------------
def validate(db, p, sc, st=None, imgs=None):
    st = st or listing(db, p, sc)
    imgs = photos(db, p["id"]) if imgs is None else imgs
    issues = []
    add = lambda field, level, msg: issues.append({"field": field, "level": level, "message": msg})
    main = st.get("main_category") or "Bolsas"
    cat = sc["categories"].get(main)
    if not cat:
        add("category", "error", f"unknown main category '{main}'")
    # 1 name
    name = (st.get("name") or "").strip()
    if not name:
        add("name", "error", "name missing (PT-BR: category word + brand + model + colour/material)")
    else:
        word = (cat or {}).get("name_word")
        if word and not name.startswith(word + " "):
            add("name", "error", f"name must start with '{word}'")
        if "  " in st.get("name", ""):
            add("name", "error", "double spaces in name")
        if len(name) > sc["name_max"]:
            add("name", "warning", f"name has {len(name)} characters (about {sc['name_max']} at most)")
        caps = [w for w in re.findall(r"[A-Za-zÀ-ÿ]{4,}", name) if w.isupper()]
        if caps:
            add("name", "error", "all-capital words: " + ", ".join(caps))
        codes = re.findall(r"\b[A-Z]{0,3}\d{4,}[A-Z]?\b", name)
        if codes:
            add("name", "error", "supplier code in name: " + ", ".join(codes))
        if re.search(r"[　-鿿]", name):
            add("name", "error", "Chinese characters in name")
    # 2 brand / 3 category
    brand = st.get("brand")
    if not brand:
        add("brand", "error", "brand missing")
    elif brand not in sc["brands"]:
        add("brand", "error", f"'{brand}' has no brand category in the store: new brand needs Flávia's approval "
                              "before its category is created")
    # 4/5 prices (product level unless it has variations)
    var = [v for v in (st.get("variations") or []) if (v.get("value") or "").strip()]
    rng = sc["price_ranges"].get(main.split("→")[0].strip(), {})

    def check_prices(field, reg, sale):
        r, s = _int_price(reg), _int_price(sale)
        if r is None:
            add(field, "error", "regular price missing (Flávia only)")
        elif r == "bad":
            add(field, "error", f"regular price '{reg}' is not a whole number of reais")
        if s is None:
            add(field, "error", "sale price missing (Flávia only)")
        elif s == "bad":
            add(field, "error", f"sale price '{sale}' is not a whole number of reais")
        if isinstance(r, int) and isinstance(s, int):
            if s >= r:
                add(field, "error", f"sale price R$ {s} must be lower than regular R$ {r}")
        for v, key, label in ((r, "regular", "regular"), (s, "sale", "sale")):
            if isinstance(v, int) and rng.get(key) and not (rng[key][0] <= v <= rng[key][1]):
                add(field, "warning", f"{label} price R$ {v} is outside the live range R$ {rng[key][0]}–{rng[key][1]}")
        return r, s

    if not var:
        check_prices("price", st.get("regular_price"), st.get("sale_price"))
    # 6 photos
    pc = sc["photos"]
    if len(imgs) < pc["min"]:
        add("photos", "error", f"{len(imgs)} photo(s) selected; at least {pc['min']} needed (front, back, interior, detail)")
    if imgs:
        if (imgs[0].get("role") or "") != "front":
            add("photos", "warning", "first (main) photo is not marked as 'front'")
        if len(imgs) > 1 and (imgs[1].get("role") or "") not in ("back", "interior"):
            add("photos", "warning", "second photo (shown on hover) should be the back or the interior")
        for i, im in enumerate(imgs, 1):
            w, h = _dims(im)
            if w and w < pc["min_width"]:
                add("photos", "warning", f"photo {i} is {w} px wide (at least {pc['min_width']} px)")
            if w and h:
                r = w / h
                if not any(abs(r - t) <= pc["ratio_tol"] for t in pc["ratios"]):
                    add("photos", "warning", f"photo {i} is {w}×{h} (not square or 4:5; it is exported uncropped)")
            if im["kind"] == "video_frame":
                add("photos", "warning", f"photo {i} is a frame taken from a video")
    if not st.get("photos_checked"):
        add("photos", "warning", "photos not yet checked for watermarks, supplier logos, prices, text or Chinese characters")
    # 7 description
    desc = (st.get("description") or "").strip()
    if not desc:
        add("description", "error", "description missing (PT-BR)")
    else:
        if not re.search(r"\d+(?:[.,]\d+)?\s*cm", desc):
            add("description", "warning", "description has no measurements in cm")
        for claim in ("couro legítimo", "couro legitimo", "numeração de série", "numeracao de serie"):
            if claim in desc.lower() and not st.get("facts_confirmed"):
                add("description", "error", f"'{claim}' must only be stated when confirmed")
    if not st.get("facts_confirmed"):
        add("description", "warning", "facts (measurements, material, contents, availability) not yet confirmed by Flávia")
    # 8/9 shipping
    wkg = _num(st.get("weight_kg"))
    if wkg in (None, "bad") or wkg <= 0:
        add("weight", "error", "shipping weight (kg, packed) missing")
    dims = [_num(st.get(k)) for k in ("pkg_length", "pkg_width", "pkg_height")]
    if any(d in (None, "bad") for d in dims):
        add("package", "error", "package dimensions (packed box, cm: length × width × height) missing")
    elif any(d > sc["package_max_cm"] for d in dims):
        add("package", "warning", f"package side over {sc['package_max_cm']} cm: check it is the box, not oversized")
    # 10 stock
    if st.get("stock_status") not in STOCK and not var:
        add("stock", "error", "stock status missing (in stock / out of stock - Flávia)")
    # 11 SKU
    if not st.get("sku"):
        add("sku", "warning", "SKU will be proposed at export")
    # variations
    ids = {im["id"] for im in imgs}
    for n, v in enumerate(var, 1):
        label = f"variation {n} ({v.get('value')})"
        if not v.get("image_id") or int(v["image_id"]) not in ids:
            add("variations", "error", f"{label}: choose its own photo among the selected photos")
        before = len(issues)
        check_prices("variations", v.get("regular_price"), v.get("sale_price"))
        for it in issues[before:]:
            it["message"] = f"{label}: {it['message']}"
        if v.get("stock_status") not in STOCK:
            add("variations", "error", f"{label}: stock status missing")
    return issues


def _dims(im):
    if im.get("_w"):
        return im["_w"], im["_h"]
    try:
        from PIL import Image
        with Image.open(im["path"]) as x:
            im["_w"], im["_h"] = x.size
    except Exception:
        im["_w"], im["_h"] = im.get("width"), im.get("height")
    return im["_w"], im["_h"]


# ---- photo preparation -------------------------------------------------------------------------------------
def prepare_photo(src, dest, pc):
    """JPG copy, longest side <= max_px (never upscaled, never below min_width when downsizing), <= max_kb if possible."""
    from PIL import Image, ImageOps
    with Image.open(src) as im:
        im = ImageOps.exif_transpose(im).convert("RGB")
    w, h = im.size
    scale = min(1.0, pc["max_px"] / max(w, h))
    target = im.resize((round(w * scale), round(h * scale)), Image.LANCZOS) if scale < 1 else im
    limit = pc["max_kb"] * 1024
    data = None
    for _ in range(6):
        for q in (88, 82, 76, 70, 64):
            buf = io.BytesIO()
            target.save(buf, "JPEG", quality=q, optimize=True, progressive=True)
            data = buf.getvalue()
            if len(data) <= limit:
                break
        if len(data) <= limit or target.size[0] * 0.85 < pc["min_width"]:
            break
        target = target.resize((round(target.size[0] * 0.85), round(target.size[1] * 0.85)), Image.LANCZOS)
    with open(dest, "wb") as f:
        f.write(data)
    return {"width": target.size[0], "height": target.size[1], "bytes": len(data), "over_limit": len(data) > limit}


# ---- export ----------------------------------------------------------------------------------------------------
def export_approved(ctx, out_root=None):
    db = ctx.db
    sc = store_cfg(ctx)
    stamp = time.strftime("%Y%m%d-%H%M%S")
    out = out_root or os.path.join(ctx.library, "exports", f"store-{stamp}")
    os.makedirs(os.path.join(out, "photos"), exist_ok=True)
    products, seen_skus = [], set()
    for r in db.q("SELECT id FROM products WHERE status='approved' ORDER BY id"):
        p = db.product(r["id"])
        st = listing(db, p, sc)
        if not st.get("sku"):  # propose once and keep it, so the code stays stable between exports
            st["sku"] = propose_sku(db, p["id"], st, sc, all_taken_skus(db, sc, p["id"]) | seen_skus)
            edits = dict(p["edits"] or {})
            edits["store"] = dict(edits.get("store") or {}, sku=st["sku"])
            db.x("UPDATE products SET edits=? WHERE id=?", (json.dumps(edits, ensure_ascii=False), p["id"]))
            p = db.product(r["id"])
        imgs = photos(db, p["id"])
        issues = validate(db, p, sc, st, imgs)
        if st["sku"] in seen_skus or st["sku"] in set(sc.get("existing_skus") or []):
            issues.append({"field": "sku", "level": "error", "message": f"SKU {st['sku']} is already used"})
        seen_skus.add(st["sku"])
        folder = os.path.join(out, "photos", re.sub(r"[^A-Za-z0-9_-]", "_", st["sku"]))
        os.makedirs(folder, exist_ok=True)
        ph = []
        for i, im in enumerate(imgs, 1):
            role = im.get("role") or ""
            dest = os.path.join(folder, f"{i:02d}-{ROLE_PT.get(role, 'foto')}.jpg")
            info = prepare_photo(im["path"], dest, sc["photos"])
            if info["over_limit"]:
                issues.append({"field": "photos", "level": "warning",
                               "message": f"photo {i} is {info['bytes'] // 1024} KB after compression"})
            ph.append({"position": i, "role": role or None, "main": i == 1, "file": dest, **info,
                       "original_file": im["path"], "original_url": im["url"].split("#")[0],
                       "is_video_frame": im["kind"] == "video_frame"})
        img_pos = {im["id"]: n for n, im in enumerate(imgs, 1)}
        var = [v for v in (st.get("variations") or []) if (v.get("value") or "").strip()]
        cats = category_path(st, sc)
        brand_cat = sc["brands"].get(st.get("brand") or "", {})
        main_cat = sc["categories"].get(st.get("main_category") or "Bolsas", {})
        products.append({
            "library_id": p["id"],
            "status": "approved",
            "ready": not any(i["level"] == "error" for i in issues),
            "name": (st.get("name") or "").strip() or None,
            "brand": st.get("brand"),
            "category": cats,
            "category_term_ids": [x for x in (main_cat.get("term_id"), brand_cat.get("term_id")) if x],
            "type": "variable" if var else "simple",
            "regular_price": None if var else _int_price(st.get("regular_price")),
            "sale_price": None if var else _int_price(st.get("sale_price")),
            "photos": ph,
            "description": (st.get("description") or "").strip() or None,
            "shipping_weight_kg": _num(st.get("weight_kg")),
            "package_dimensions_cm": {"length": _num(st.get("pkg_length")), "width": _num(st.get("pkg_width")),
                                      "height": _num(st.get("pkg_height"))},
            "stock_status": None if var else (st.get("stock_status") or None),
            "stock_quantity": _num(st.get("stock_quantity")) if not var else None,
            "sku": st["sku"],
            "variations": {"attribute": st.get("variation_attribute") or "Cor", "options": [
                {"value": v["value"].strip(), "photo_position": img_pos.get(int(v.get("image_id") or 0)),
                 "regular_price": _int_price(v.get("regular_price")), "sale_price": _int_price(v.get("sale_price")),
                 "stock_status": v.get("stock_status") or None} for v in var]} if var else None,
            "facts_confirmed": bool(st.get("facts_confirmed")),
            "photos_checked": bool(st.get("photos_checked")),
            "source": {"supplier": p["supplier"], "supplier_product_id": p["ext_id"], "url": p["url"],
                       "combined_from": [m["url"] for m in db.q("SELECT url FROM products WHERE merged_into=?",
                                                               (p["id"],))]},
            "issues": issues,
        })
    doc = {"exported_at": time.strftime("%Y-%m-%dT%H:%M:%S"), "only_status": "approved", "count": len(products),
           "ready": sum(1 for p in products if p["ready"]), "rules_source": sc["source_note"],
           "products": products}
    path = os.path.join(out, "products.json")
    with open(path, "w", encoding="utf-8") as f:
        json.dump(doc, f, ensure_ascii=False, indent=2)
    ctx.log(f"store export: {len(products)} approved product(s), {doc['ready']} ready -> {path}")
    return path, doc
