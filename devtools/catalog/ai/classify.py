"""Full local classification + grouping of the catalog images (CPU only; nothing is sent out; originals untouched).

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\classify.py --arch ViT-B-16-SigLIP --tag webli

Outputs (all under C:\\devstack\\catalog):
  reports/catalog.json      images + proposed products (input of the review dashboard)
  reports/images.csv        one row per image      reports/products.csv   one row per proposed product
  reports/summary.json      counts / timings / limitations
  classified/<Categoria>/<Marca>/<GL-ID>/<file>   hard links to raw/images (no copies, originals unchanged)
  dashboard/thumbs/<file>   480 px thumbnails for the dashboard (derived files)
Rules: brand evidence from printed text (OCR) only is "alta"; visual similarity alone is at most "possível";
nothing here is a statement of authenticity. Low-confidence results are marked for manual review.
"""
import os, sys, time, json, csv, argparse, colorsys, re
sys.path.insert(0, os.path.dirname(__file__))
from common import *  # noqa
import numpy as np, torch
from PIL import Image

ap = argparse.ArgumentParser()
ap.add_argument("--arch", default="ViT-B-16-SigLIP"); ap.add_argument("--tag", default="webli")
ap.add_argument("--group-sim", type=float, default=0.75, help="average DINOv2 cosine needed to keep photos in one product group")
ap.add_argument("--post-sim", type=float, default=0.62, help="DINOv2 cosine for linking images within one post")
ap.add_argument("--min-cat", type=float, default=0.40, help="below this category probability -> Não identificado")
args = ap.parse_args()
torch.set_num_threads(os.cpu_count() or 4)
T0 = time.time()
manifest, ocr = load_manifest(), load_ocr()
files = sorted(manifest)
print(f"{len(files)} images")

# ------------------------------------------------------------------ embeddings (cached)
cache = os.path.join(MODELS, "cache"); os.makedirs(cache, exist_ok=True)
import open_clip
model, _, preprocess = open_clip.create_model_and_transforms(args.arch, pretrained=args.tag, cache_dir=os.environ["OPENCLIP_CACHE_DIR"])
model.eval(); tokenizer = open_clip.get_tokenizer(args.arch)
cat_names = list(CATEGORIES)
with torch.no_grad():
    def text_bank(groups):
        out = []
        for texts in groups:
            e = model.encode_text(tokenizer(texts)); e = e / e.norm(dim=-1, keepdim=True); m = e.mean(0); out.append(m / m.norm())
        return torch.stack(out)
    cat_emb = text_bank([[t.format(p) for p in CATEGORIES[c] for t in CATEGORY_TEMPLATES] for c in cat_names])
    br_emb = text_bank([[t.format(b, b) if t.count("{}") == 2 else t.format(b) for t in BRAND_TEMPLATES] for b in BRANDS])
scale = model.logit_scale.exp().item()

def embed_clip(paths):
    cf = os.path.join(cache, f"clip-{args.arch}-{args.tag}.npz")
    have = dict(np.load(cf, allow_pickle=True)) if os.path.exists(cf) else {}
    out = {}
    for i, f in enumerate(paths):
        if f in have: out[f] = have[f]; continue
        with torch.no_grad():
            e = model.encode_image(preprocess(Image.open(os.path.join(IMAGES, f)).convert("RGB")).unsqueeze(0))
        out[f] = (e / e.norm(dim=-1, keepdim=True))[0].numpy()
        if i % 50 == 0: print(f"  clip {i}/{len(paths)}")
    np.savez(cf, **out); return out

def embed_dino(paths):
    cf = os.path.join(cache, "dinov2-small.npz")
    have = dict(np.load(cf, allow_pickle=True)) if os.path.exists(cf) else {}
    from transformers import AutoImageProcessor, AutoModel
    proc = AutoImageProcessor.from_pretrained("facebook/dinov2-small"); dm = AutoModel.from_pretrained("facebook/dinov2-small").eval()
    out = {}
    for i, f in enumerate(paths):
        if f in have: out[f] = have[f]; continue
        with torch.no_grad():
            o = dm(**proc(images=Image.open(os.path.join(IMAGES, f)).convert("RGB"), return_tensors="pt"))
        v = torch.cat([o.last_hidden_state[:, 0], o.last_hidden_state[:, 1:].mean(1)], -1)[0]   # CLS + mean patch
        out[f] = (v / v.norm()).numpy()
        if i % 50 == 0: print(f"  dino {i}/{len(paths)}")
    np.savez(cf, **out); return out

t = time.time(); clip_e = embed_clip(files); t_clip = time.time() - t
t = time.time(); dino_e = embed_dino(files); t_dino = time.time() - t

# ------------------------------------------------------------------ colour (dominant non-background colour, centre crop)
PALETTE = {"preto": (25, 25, 25), "branco": (240, 240, 235), "cinza": (128, 128, 128), "bege": (215, 195, 160), "marrom": (110, 70, 40),
           "caramelo": (180, 120, 60), "vermelho": (180, 30, 35), "bordô": (110, 25, 40), "rosa": (225, 150, 170), "laranja": (230, 120, 40),
           "amarelo": (230, 200, 60), "verde": (40, 120, 70), "azul": (40, 70, 150), "azul-marinho": (25, 35, 70), "roxo": (110, 60, 130),
           "dourado": (200, 160, 70), "prata": (190, 190, 195)}
def dominant_colour(path):
    im = Image.open(path).convert("RGB"); w, h = im.size
    im = im.crop((int(w * .2), int(h * .2), int(w * .8), int(h * .8))).resize((48, 48))
    px = np.asarray(im).reshape(-1, 3).astype(float)
    # drop light, low-saturation background pixels (the supplier shoots on pale backdrops)
    hsv = np.array([colorsys.rgb_to_hsv(*(p / 255)) for p in px])
    keep = ~((hsv[:, 2] > .78) & (hsv[:, 1] < .18))
    px = px[keep] if keep.sum() > 50 else px
    names = list(PALETTE); pal = np.array([PALETTE[n] for n in names], float)
    idx = np.argmin(((px[:, None, :] - pal[None]) ** 2).sum(-1), 1)
    counts = np.bincount(idx, minlength=len(names))
    order = counts.argsort()[::-1]
    return names[order[0]], (names[order[1]] if counts[order[1]] > .25 * counts[order[0]] else "")

# ------------------------------------------------------------------ per-image classification
images = []
for f in files:
    e = torch.tensor(clip_e[f])[None]
    cp = (scale * e @ cat_emb.T).softmax(-1)[0]; bp = (scale * e @ br_emb.T).softmax(-1)[0]
    top = cp.topk(2); ci, c2 = int(top.indices[0]), int(top.indices[1])
    cat, cat_p = cat_names[ci], float(top.values[0])
    multi = float(top.values[1]) >= 0.25 and cat_names[c2] != cat
    if cat_p < args.min_cat: cat = NOT_IDENTIFIED
    hits = [b for b in (ocr.get(f, {}).get("brand_hits") or "").split(";") if b]
    btop = bp.topk(2); vb, vb_p, vb_m = BRANDS[int(btop.indices[0])], float(btop.values[0]), float(btop.values[0] - btop.values[1])
    # Brand ONLY from printed text (OCR). Measured on this collection: the visual top-1 brand matched the OCR brand of
    # its product group in 22/58 photos; high-confidence visual guesses 18/33 -> not usable as a brand. The visual
    # guess is kept as a hint (brand_visual / brand_visual_p) for the reviewer only.
    if hits:
        brand, b_conf, b_ev = hits[0], "alta", f"texto impresso lido por OCR: {', '.join(hits)}"
    else:
        brand, b_conf, b_ev = "Desconhecida", "—", ""
    col1, col2 = dominant_colour(os.path.join(IMAGES, f))
    m = manifest[f]
    images.append({"file": f, "post": post_id(f), "published": m.get("publication_datetime", ""), "width": None, "height": None,
                   "category": cat, "category_conf": round(cat_p, 3), "category_alt": cat_names[c2], "category_alt_conf": round(float(top.values[1]), 3),
                   "multi_product": multi, "brand": brand, "brand_conf": b_conf, "brand_evidence": b_ev, "brand_ocr": hits,
                   "brand_visual": vb, "brand_visual_p": round(vb_p, 3), "colour": col1, "colour2": col2,
                   "ocr_text": (ocr.get(f, {}).get("text") or "")[:300], "sha256": m.get("sha256", ""), "bytes": int(m.get("bytes") or 0),
                   "resolution": m.get("resolution", "")})

# ------------------------------------------------------------------ grouping (same physical product)
n = len(images); D = np.stack([dino_e[i["file"]] for i in images]); S = D @ D.T
# Average-linkage clustering on DINOv2 similarity (no chaining). Calibrated on this collection (calibrate.py):
# identical photos ~0.88-1.0, different categories mostly <0.46, same post+category median 0.64 (mostly DIFFERENT
# products shot on the same backdrop) -> link only clearly similar photos; prefer separate groups when unsure
# (merging in the dashboard is one click). Hard "cannot link": different category, different OCR brand.
from sklearn.cluster import AgglomerativeClustering
dist = 1.0 - S
for a in range(n):
    for b in range(a + 1, n):
        ia, ib = images[a], images[b]
        pen = 0.0
        if ia["category"] != ib["category"] and NOT_IDENTIFIED not in (ia["category"], ib["category"]): pen = 2.0
        elif ia["brand_ocr"] and ib["brand_ocr"] and not set(ia["brand_ocr"]) & set(ib["brand_ocr"]): pen = 2.0
        else:
            if ia["colour"] != ib["colour"] and S[a, b] < 0.90: pen += 0.08
            if ia["post"] == ib["post"]: pen -= 0.02
        dist[a, b] = dist[b, a] = max(0.0, dist[a, b] + pen)
np.fill_diagonal(dist, 0.0)
labels = AgglomerativeClustering(n_clusters=None, metric="precomputed", linkage="average", distance_threshold=1.0 - args.group_sim).fit_predict(dist)
parent = list(labels)
def find(a): return parent[a]
groups = {}
for i in range(n): groups.setdefault(find(i), []).append(i)
CODES = {"Bolsas": "BOL", "Óculos": "OCU", "Sapatos": "SAP", "Jaquetas": "JAQ", "Roupas": "ROU", "Outros acessórios": "ACE", NOT_IDENTIFIED: "NID"}
products, counters = [], {}
for members in sorted(groups.values(), key=lambda m: min(images[i]["published"] for i in m)):
    cats = [images[i]["category"] for i in members]
    cat = max(set(cats), key=cats.count)
    counters[cat] = counters.get(cat, 0) + 1
    pid = f"GL-{CODES[cat]}-{counters[cat]:04d}"
    ocr_brands = [b for i in members for b in images[i]["brand_ocr"]]
    vis = [images[i]["brand"] for i in members if images[i]["brand_conf"] == "possível"]
    if ocr_brands:
        brand, bconf = max(set(ocr_brands), key=ocr_brands.count), "alta"
    else:
        brand, bconf = "Desconhecida", "—"
    sims = [S[a, b] for x, a in enumerate(members) for b in members[x + 1:]]
    min_sim = float(min(sims)) if sims else 1.0
    reasons = []
    if len(set(ocr_brands)) > 1: reasons.append("mais de uma marca lida no grupo")
    if len(set(cats)) > 1: reasons.append("categorias diferentes no grupo")
    if len(members) > 1 and min_sim < 0.55: reasons.append("fotos pouco parecidas entre si")
    if len(members) > 14: reasons.append("grupo muito grande")
    if any(images[i]["multi_product"] for i in members): reasons.append("foto com possível mais de um produto")
    if cat == NOT_IDENTIFIED or float(np.mean([images[i]["category_conf"] for i in members])) < 0.55: reasons.append("categoria incerta")
    colours = [images[i]["colour"] for i in members]
    for i in members:
        images[i]["product_id"] = pid
    products.append({"product_id": pid, "category": cat, "brand": brand, "brand_conf": bconf,
                     "colour": max(set(colours), key=colours.count), "images": [images[i]["file"] for i in members],
                     "posts": sorted({images[i]["post"] for i in members}), "first_published": min(images[i]["published"] for i in members),
                     "min_similarity": round(min_sim, 3), "needs_review": bool(reasons), "review_reasons": reasons,
                     "category_conf": round(float(np.mean([images[i]["category_conf"] for i in members])), 3)})

# ------------------------------------------------------------------ near duplicates (different files, same picture)
near = []
for a in range(n):
    for b in range(a + 1, n):
        if S[a, b] >= 0.95: near.append({"file_a": images[a]["file"], "file_b": images[b]["file"], "dino_cosine": round(float(S[a, b]), 4)})

# ------------------------------------------------------------------ classified/ (hard links), thumbnails
FOLDER = {"Bolsas": "Bolsas", "Óculos": "Oculos", "Sapatos": "Sapatos", "Jaquetas": "Jaquetas", "Roupas": "Roupas",
          "Outros acessórios": "Outros", NOT_IDENTIFIED: "Nao-identificado"}
safe = lambda s: re.sub(r"[^A-Za-z0-9 ._-]", "", s.replace("&", "and").replace("è", "e").replace("é", "e")).strip() or "Desconhecida"
cls_root = os.path.join(ROOT, "classified")
if os.path.isdir(cls_root):
    for dp, dn, fn in os.walk(cls_root, topdown=False):
        for x in fn: os.remove(os.path.join(dp, x))          # removes the hard LINK only
        for x in dn: os.rmdir(os.path.join(dp, x))
links = 0
for p in products:
    d = os.path.join(cls_root, FOLDER[p["category"]], safe(p["brand"]), p["product_id"]); os.makedirs(d, exist_ok=True)
    for f in p["images"]:
        dst = os.path.join(d, f)
        if not os.path.exists(dst): os.link(os.path.join(IMAGES, f), dst); links += 1
thumbs = os.path.join(ROOT, "dashboard", "thumbs"); os.makedirs(thumbs, exist_ok=True)
for im in images:
    t = os.path.join(thumbs, im["file"])
    with Image.open(os.path.join(IMAGES, im["file"])) as src:
        im["width"], im["height"] = src.size
        if not os.path.exists(t):
            th = src.convert("RGB"); th.thumbnail((480, 480)); th.save(t, "JPEG", quality=82)

# ------------------------------------------------------------------ outputs
total_s = time.time() - T0
cnt = lambda key, rows: {k: sum(1 for r in rows if r[key] == k) for k in sorted({r[key] for r in rows})}
summary = {"generated": time.strftime("%Y-%m-%d %H:%M"), "model_category_brand": f"{args.arch}/{args.tag}", "model_grouping": "facebook/dinov2-small",
           "ocr": "Windows.Media.Ocr (built-in)", "images": n, "products": len(products),
           "images_per_category": cnt("category", images), "images_per_brand": cnt("brand", images),
           "products_per_category": cnt("category", products), "products_per_brand": cnt("brand", products),
           "high_conf_category_images": sum(1 for i in images if i["category_conf"] >= 0.75),
           "uncertain_category_images": sum(1 for i in images if i["category_conf"] < 0.55),
           "brand_from_ocr_images": sum(1 for i in images if i["brand_conf"] == "alta"),
           "brand_visual_only_images": sum(1 for i in images if i["brand_conf"] == "possível"),
           "multi_product_images": sum(1 for i in images if i["multi_product"]),
           "products_needing_review": sum(1 for p in products if p["needs_review"]),
           "near_duplicate_pairs_dino": len(near), "hard_links_created": links,
           "seconds_total": round(total_s, 1), "seconds_clip_embed": round(t_clip, 1), "seconds_dino_embed": round(t_dino, 1),
           "avg_seconds_per_image": round(total_s / n, 3), "thresholds": vars(args)}
save_json("catalog.json", {"summary": summary, "images": images, "products": products, "near_duplicates": near})
save_json("summary.json", summary)
with open(os.path.join(REPORTS, "images.csv"), "w", newline="", encoding="utf-8-sig") as fh:
    w = csv.DictWriter(fh, fieldnames=[k for k in images[0] if k not in ("brand_ocr",)] + ["brand_ocr"]); w.writeheader()
    for i in images: w.writerow({**i, "brand_ocr": ";".join(i["brand_ocr"])})
with open(os.path.join(REPORTS, "products.csv"), "w", newline="", encoding="utf-8-sig") as fh:
    w = csv.DictWriter(fh, fieldnames=list(products[0])); w.writeheader()
    for p in products: w.writerow({**p, "images": ";".join(p["images"]), "posts": ";".join(p["posts"]), "review_reasons": "; ".join(p["review_reasons"])})
# dashboard: template from the repo + data next to it (data/photos stay outside Git)
import shutil
dash = os.path.join(ROOT, "dashboard"); os.makedirs(dash, exist_ok=True)
shutil.copyfile(os.path.join(os.path.dirname(__file__), "..", "dashboard", "index.html"), os.path.join(dash, "index.html"))
with open(os.path.join(dash, "data.js"), "w", encoding="utf-8") as fh:
    fh.write("window.CATALOG = " + json.dumps({"summary": summary, "images": images, "products": products}, ensure_ascii=False) + ";\n")
print(json.dumps(summary, ensure_ascii=False, indent=1))
