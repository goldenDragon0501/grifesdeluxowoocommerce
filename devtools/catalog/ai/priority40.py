"""Priority-40 handbag extraction (Gucci / Louis Vuitton / Prada / Hermès) - local CPU only, originals untouched.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\priority40.py

Reuses: cached SigLIP + DINOv2 embeddings, reports/catalog.json, ocr.csv, ocr-tiles.csv, near-duplicates.csv.
Brand evidence is kept in two strictly separate tiers:
  confirmed_marking : the brand name was READ (OCR, whole image or enlarged tile) on a photo of the product
  ai_suggestion     : visual cues only (SigLIP, measured unreliable on this collection) - always needs verification
No product is forced into a brand; nothing is generated; no photo is reused for another product.
Writes C:\\devstack\\catalog\\priority-40\\... (hard links + product.json) and Review/data.js for the dashboard.
"""
import os, sys, json, csv, re, time, shutil
sys.path.insert(0, os.path.dirname(__file__))
from common import *  # noqa
import numpy as np, torch
from PIL import Image, ImageFilter

T0 = time.time()
OUT = os.path.join(ROOT, "priority-40")
TARGET = {"Gucci": "GUC", "Louis Vuitton": "LV", "Prada": "PRA", "Hermès": "HER"}
FOLDER = {"Gucci": "Gucci", "Louis Vuitton": "Louis-Vuitton", "Prada": "Prada", "Hermès": "Hermes"}
cat = json.load(open(os.path.join(REPORTS, "catalog.json"), encoding="utf-8"))
images = {i["file"]: i for i in cat["images"]}
manifest = load_manifest()

# ------------------------------------------------------------------ literal markings (OCR whole image + tiles)
marks = {f: set(i["brand_ocr"]) for f, i in images.items()}
tile_text = {}
tp = os.path.join(REPORTS, "ocr-tiles.csv")
if os.path.exists(tp):
    for r in csv.DictReader(open(tp, encoding="utf-8-sig")):
        tile_text.setdefault(r["file"], []).append(r["text"])
        for b in filter(None, (r["brand_hits"] or "").split(";")):
            marks.setdefault(r["file"], set()).add(b)

# ------------------------------------------------------------------ models (cached embeddings + SigLIP text side)
import open_clip
cache = os.path.join(MODELS, "cache")
clip_e = dict(np.load(os.path.join(cache, "clip-ViT-B-16-SigLIP-webli.npz")))
dino_e = dict(np.load(os.path.join(cache, "dinov2-small.npz")))
model, _, preprocess = open_clip.create_model_and_transforms("ViT-B-16-SigLIP", pretrained="webli", cache_dir=os.environ["OPENCLIP_CACHE_DIR"])
model.eval(); tok = open_clip.get_tokenizer("ViT-B-16-SigLIP"); scale = model.logit_scale.exp().item()
def bank(groups):
    out = []
    with torch.no_grad():
        for texts in groups:
            e = model.encode_text(tok(texts)); e = e / e.norm(dim=-1, keepdim=True); m = e.mean(0); out.append((m / m.norm()).numpy())
    return np.stack(out)

# Brand design cues (AI suggestion only). Many competing brands + "no visible logo" so nothing defaults to the 4.
CUES = {
    "Gucci": ["a handbag in Gucci GG Supreme monogram canvas", "a Gucci bag with gold horsebit hardware", "a bag with the interlocking double G logo", "a Gucci bag with the green and red web stripe", "a Gucci Jackie hobo bag"],
    "Louis Vuitton": ["a Louis Vuitton monogram canvas bag with LV initials and flowers", "a Louis Vuitton Damier checkered canvas bag", "a Louis Vuitton Speedy or Neverfull bag", "a bag with an LV logo clasp"],
    "Prada": ["a Prada bag with the triangle logo plaque", "a Prada Saffiano leather bag", "a Prada Re-Nylon bag with the triangle logo", "a Prada Galleria bag"],
    "Hermès": ["an Hermès Birkin bag with a padlock and turn lock", "an Hermès Kelly bag with a single top handle", "an Hermès Constance bag with a large H buckle", "an Hermès Evelyne bag with a perforated H", "an Hermès Picotin bucket bag"],
    "Chanel": ["a Chanel quilted bag with CC logo and chain strap", "a Chanel quilted leather flap bag"],
    "Dior": ["a Lady Dior cannage stitched bag", "a Dior oblique jacquard bag", "a Dior Saddle bag"],
    "Saint Laurent": ["a Saint Laurent bag with YSL logo", "a Saint Laurent quilted chevron bag"],
    "Celine": ["a Celine Triomphe bag", "a Celine bag with C logo"],
    "Bottega Veneta": ["a Bottega Veneta intrecciato woven leather bag"],
    "Goyard": ["a Goyard chevron pattern tote"],
    "Balenciaga": ["a Balenciaga city bag with studs", "a Balenciaga Hourglass bag"],
    "Loewe": ["a Loewe Puzzle bag", "a Loewe bag with anagram logo"],
    "Fendi": ["a Fendi Baguette bag with FF logo", "a Fendi Peekaboo bag"],
    "Miu Miu": ["a Miu Miu matelassé bag"],
    "Valentino": ["a Valentino Rockstud bag", "a Valentino bag with V logo"],
    "Sem marca visível": ["a plain leather handbag without any visible logo", "a simple handbag with no brand markings"],
}
cue_names = list(CUES); cue_bank = bank([CUES[k] for k in cue_names])
# Candidate model families (AI suggestion; exact model must be verified). Only widely known official model lines.
MODELS_BY_BRAND = {
    "Gucci": ["Jackie 1961", "Horsebit 1955", "GG Marmont", "Dionysus", "Bamboo 1947", "Ophidia", "Diana", "Blondie", "Attache"],
    "Louis Vuitton": ["Speedy", "Neverfull", "Alma", "Pochette Métis", "Capucines", "Keepall", "OnTheGo", "Twist", "Noé", "Petit Sac Plat"],
    "Prada": ["Galleria", "Re-Edition 2005", "Re-Edition 2000", "Cleo", "Cahier", "Arqué", "Moon", "Buckle", "Symbole"],
    "Hermès": ["Birkin", "Kelly", "Constance", "Evelyne", "Picotin Lock", "Lindy", "Herbag", "Garden Party", "Bolide", "Roulis"],
}
# Reference pages for the SUGGESTED model lines (found by text search; no photo was uploaded anywhere). They help the
# reviewer compare - they do not confirm the model. Official brand pages where search returned them.
MODEL_REFS = {
    ("Louis Vuitton", "Speedy"): ["https://us.louisvuitton.com/eng-us/products/speedy-bandouliere-35-monogram-nvprod5320021v/M46981"],
    ("Louis Vuitton", "Neverfull"): ["https://us.louisvuitton.com/eng-us/women/handbags/all-handbags/neverfull/_/N-tfr7qdp-akyxcuct"],
    ("Gucci", "Dionysus"): ["https://www.mytheresa.com/int/en/women/gucci-dyonisus-medium-leather-shoulder-bag-white-p01192759"],
    ("Gucci", "Horsebit 1955"): ["https://www.mytheresa.com/us/en/women/gucci-gucci-horsebit-1955-leather-shoulder-bag-black-p00435237"],
    ("Gucci", "Attache"): ["https://www.marieclaire.com/fashion/gucci-attache-bag-review", "https://www.farfetch.com/rs/shopping/women/gucci-medium-attache-shoulder-bag-item-18858102.aspx"],
}
model_bank = {b: bank([[f"a photo of a {b} {m} bag.", f"the {b} {m} handbag."] for m in ms]) for b, ms in MODELS_BY_BRAND.items()}
VIEWS = {
    "front": ["the front view of a whole handbag", "a handbag photographed from the front, fully visible"],
    "side": ["the side view of a handbag", "the back of a handbag", "a handbag at a three-quarter angle"],
    "detail": ["a close-up of handbag hardware", "the inside of an open handbag", "a close-up of a bag logo", "a close-up of a bag clasp and stitching"],
    "full": ["an entire handbag fully inside the frame"], "partial": ["a cropped close-up showing only part of a handbag"],
}
view_names = list(VIEWS); view_bank = bank([VIEWS[k] for k in view_names])
def softmax(x): x = x - x.max(); e = np.exp(x); return e / e.sum()

# ------------------------------------------------------------------ per-photo features (handbag photos + possibly mis-categorized)
bag_files = [f for f, i in images.items() if i["category"] == "Bolsas" or (i["category"] in ("Não identificado",) ) or (i["multi_product"] and i["category_alt"] == "Bolsas")]
def sharpness(path):
    im = Image.open(path).convert("L"); im.thumbnail((640, 640))
    a = np.asarray(im.filter(ImageFilter.FIND_EDGES), dtype=float); return float(a.var())
idx_re = re.compile(r"_(?:s(\d+)|(\d+)of\d+)_")
feat = {}
for f in bag_files:
    e = clip_e[f]
    cue_p = softmax(scale * (cue_bank @ e)); vp = view_bank @ e
    m = idx_re.search(f); pos = int(m.group(1) or m.group(2)) if m else 0
    feat[f] = {"cue_p": cue_p, "view": dict(zip(view_names, vp)), "sharp": sharpness(os.path.join(IMAGES, f)), "pos": pos, "post": images[f]["post"]}
sh = np.array([v["sharp"] for v in feat.values()]); lo, hi = np.percentile(sh, 5), np.percentile(sh, 95)
for v in feat.values(): v["sharp_n"] = float(np.clip((v["sharp"] - lo) / (hi - lo + 1e-9), 0, 1))

# ------------------------------------------------------------------ handbag-specific grouping
from sklearn.cluster import AgglomerativeClustering
files = sorted(feat); n = len(files)
D = np.stack([dino_e[f] for f in files]); S = D @ D.T
dist = 1.0 - S
for a in range(n):
    for b in range(a + 1, n):
        fa, fb = feat[files[a]], feat[files[b]]; ia, ib = images[files[a]], images[files[b]]
        pen = 0.0
        ma, mb = marks.get(files[a], set()), marks.get(files[b], set())
        if ma and mb and not ma & mb: pen = 2.0                      # different brand names read -> never the same bag
        else:
            if fa["post"] == fb["post"]:
                gap = abs(fa["pos"] - fb["pos"])
                pen -= 0.14 if gap <= 2 else 0.07 if gap <= 4 else 0.0   # supplier shoots one bag in consecutive photos
            if ia["colour"] != ib["colour"] and S[a, b] < 0.90: pen += 0.15
        dist[a, b] = dist[b, a] = max(0.0, dist[a, b] + pen)
np.fill_diagonal(dist, 0.0)
labels = AgglomerativeClustering(n_clusters=None, metric="precomputed", linkage="average", distance_threshold=0.30).fit_predict(dist)
groups = {}
for k, lab in enumerate(labels): groups.setdefault(int(lab), []).append(files[k])

# reposts: two groups whose photos are near-identical (pixel dHash or DINO >= .95) are the same bag posted twice
dup_pairs = {(r["file_a"], r["file_b"]) for r in csv.DictReader(open(os.path.join(REPORTS, "near-duplicates.csv"), encoding="utf-8-sig")) if int(r["dhash_distance"]) <= 4}
dup_pairs |= {(d["file_a"], d["file_b"]) for d in cat.get("near_duplicates", [])}
g_of = {f: g for g, fs in groups.items() for f in fs}
merged_dups = []
for a, b in dup_pairs:
    if a in g_of and b in g_of and g_of[a] != g_of[b]:
        ga, gb = g_of[a], g_of[b]
        if ga not in groups or gb not in groups: continue
        groups[ga] += groups.pop(gb); merged_dups.append([a, b])
        for f in groups[ga]: g_of[f] = ga

# ------------------------------------------------------------------ evaluate every group
def best_three(fs):
    """main / alternative / detail - distinct photos only (no near-identical pair)."""
    near = lambda x, y: (x, y) in dup_pairs or (y, x) in dup_pairs or float(dino_e[x] @ dino_e[y]) >= 0.97
    sc_main = {f: .45 * feat[f]["view"]["front"] + .35 * (feat[f]["view"]["full"] - feat[f]["view"]["partial"]) + .20 * feat[f]["sharp_n"] for f in fs}
    main = max(fs, key=lambda f: (sc_main[f], feat[f]["sharp_n"]))
    rest = [f for f in fs if f != main and not near(f, main)]
    alt = max(rest, key=lambda f: feat[f]["view"]["side"] - .5 * float(dino_e[f] @ dino_e[main]) + .02 * feat[f]["sharp_n"]) if rest else None
    rest2 = [f for f in rest if f != alt and (alt is None or not near(f, alt))]
    det = max(rest2, key=lambda f: feat[f]["view"]["detail"] - .3 * float(dino_e[f] @ dino_e[main]) + .02 * feat[f]["sharp_n"]) if rest2 else None
    return main, alt, det
cands = []
for g, fs in groups.items():
    fs = sorted(fs, key=lambda f: (feat[f]["post"], feat[f]["pos"]))
    read = {}
    for f in fs:
        for b in marks.get(f, ()): read[b] = read.get(b, 0) + 1
    cue = np.mean([feat[f]["cue_p"] for f in fs], 0)
    order = np.argsort(cue)[::-1]; top, top_p, second_p = cue_names[order[0]], float(cue[order[0]]), float(cue[order[1]])
    confirmed = [b for b in read if b in TARGET]
    if confirmed:
        brand, tier = max(confirmed, key=lambda b: read[b]), "confirmed_marking"
        if any(b not in TARGET for b in read): tier = "conflict"         # another brand name was also read
    elif not read and top in TARGET and top_p >= 0.45 and top_p - second_p >= 0.15:
        brand, tier = top, "ai_suggestion"
    elif not read and top in TARGET and top_p >= 0.30:
        brand, tier = top, "weak_ai_suggestion"
    elif not read and cue_names[order[1]] in TARGET and second_p >= 0.40:
        brand, tier = cue_names[order[1]], "weak_ai_suggestion"
    else:
        continue                                                          # not a candidate for the four brands
    main, alt, det = best_three(fs)
    roles = [x for x in (main, alt, det) if x]
    mv = np.mean([clip_e[f] for f in roles], 0); mv = mv / np.linalg.norm(mv)
    mp = softmax(scale * (model_bank[brand] @ mv)); mi = int(mp.argmax())
    pair_sims = [float(dino_e[a] @ dino_e[b]) for x, a in enumerate(roles) for b in roles[x + 1:]]
    variety = 1 - (np.mean(pair_sims) if pair_sims else 1)
    missing = [r for r, x in zip(("01-front", "02-alternative", "03-detail"), (main, alt, det)) if not x]
    ev_read = [{"file": f, "brands_read": sorted(marks[f]), "text": "; ".join(t for t in tile_text.get(f, []) + [images[f]["ocr_text"]] if t)[:240]} for f in fs if marks.get(f)]
    cands.append({
        "brand": brand, "tier": tier, "files": fs, "roles": {"01-front": main, "02-alternative": alt, "03-detail": det}, "missing": missing,
        "complete": not missing, "photos_available": len(fs),
        "brand_evidence": {"confirmed_markings": ev_read, "ai_visual_cue": top, "ai_visual_p": round(top_p, 3), "ai_visual_margin": round(top_p - second_p, 3),
                           "note": "Marca lida nas fotos (OCR)." if tier == "confirmed_marking" else "Marca lida junto com outra marca - verificar." if tier == "conflict" else "Sugestão FRACA da IA (baixa confiança) - somente para inspeção manual." if tier == "weak_ai_suggestion" else "Apenas sugestão visual da IA (não confirmada; precisão medida baixa nesta coleção)."},
        "model_candidate": MODELS_BY_BRAND[brand][mi], "model_p": round(float(mp[mi]), 3),
        "colour": max(set(images[f]["colour"] for f in fs), key=[images[f]["colour"] for f in fs].count),
        "posts": sorted({feat[f]["post"] for f in fs}), "published": sorted({images[f]["published"] for f in fs}),
        "variety": round(float(variety), 3), "quality": round(float(np.mean([feat[f]["sharp_n"] for f in roles])), 3),
        "min_pair_sim": round(min(pair_sims), 3) if pair_sims else None,
    })

# ------------------------------------------------------------------ rank, de-duplicate, select up to 10 per brand
def rank_key(c):
    ev = {"confirmed_marking": 3, "conflict": 1.5, "ai_suggestion": 1, "weak_ai_suggestion": 0}[c["tier"]]
    return (ev, 1 if c["complete"] else 0, c["variety"], c["quality"], c["model_p"])
selected, reserve, dup_groups = {b: [] for b in TARGET}, {b: [] for b in TARGET}, []
for c in sorted(cands, key=rank_key, reverse=True):
    b = c["brand"]; mv = np.mean([dino_e[f] for f in c["files"]], 0); mv /= np.linalg.norm(mv); c["_vec"] = mv
    same = [o for o in selected[b] + reserve[b] if float(o["_vec"] @ mv) >= 0.90 and o["colour"] == c["colour"]]
    if same:
        c["possible_duplicate_of"] = same[0]["id"] if "id" in same[0] else None; dup_groups.append([same[0]["files"][0], c["files"][0]])
    (selected[b] if len(selected[b]) < 10 and not same and c["tier"] != "weak_ai_suggestion" else reserve[b]).append(c)
for b, code in TARGET.items():
    for k, c in enumerate(selected[b] + reserve[b], 1):
        c["id"] = f"GL-{code}-{k:03d}"; c["slot"] = "selected" if k <= len(selected[b]) else "reserve"

# ------------------------------------------------------------------ output folders + product.json (hard links only)
if os.path.isdir(OUT):
    for sub in list(FOLDER.values()) + ["Incomplete", "Pending-Verification", "Reserve"]:
        d = os.path.join(OUT, sub)
        if os.path.isdir(d):
            for dp, dn, fn in os.walk(d, topdown=False):
                for x in fn: os.remove(os.path.join(dp, x))           # hard links / product.json created by this script
                for x in dn: os.rmdir(os.path.join(dp, x))
for sub in list(FOLDER.values()) + ["Incomplete", "Pending-Verification", "Reserve", "Review", "Reports"]:
    os.makedirs(os.path.join(OUT, sub), exist_ok=True)
products = []
for b in TARGET:
    for c in selected[b] + reserve[b]:
        if c["slot"] == "reserve": base = os.path.join(OUT, "Reserve", FOLDER[b])
        elif not c["complete"]: base = os.path.join(OUT, "Incomplete", FOLDER[b])
        elif c["tier"] != "confirmed_marking": base = os.path.join(OUT, "Pending-Verification", FOLDER[b])
        else: base = os.path.join(OUT, FOLDER[b])
        d = os.path.join(base, c["id"]); os.makedirs(d, exist_ok=True)
        for role, f in c["roles"].items():
            if f: os.link(os.path.join(IMAGES, f), os.path.join(d, role + ".jpg"))
        pj = {
            "product_id": c["id"], "slot": c["slot"], "candidate_brand": b, "brand_tier": c["tier"],
            "candidate_model": {"name": c["model_candidate"], "source": "sugestão da IA local (SigLIP) - NÃO verificado", "p": c["model_p"],
                                 "reference_urls": MODEL_REFS.get((b, c["model_candidate"]), []), "reference_note": "referência da linha sugerida para comparação - não confirma o modelo", "matching_characteristics": [], "conflicting_characteristics": [], "verification_status": "requer verificação"},
            "temporary_name": f"Bolsa {b} {c['colour']} (modelo a confirmar)", "category": "Bolsas", "colour": c["colour"],
            "visible_characteristics": "a preencher na revisão manual (não descrito automaticamente)",
            "photos": [{"role": r, "file": f, "original_path": os.path.join(IMAGES, f), "sha256": manifest.get(f, {}).get("sha256", ""),
                        "published": images[f]["published"], "post": images[f]["post"], "sharpness_norm": round(feat[f]["sharp_n"], 3)} for r, f in c["roles"].items() if f],
            "all_matching_photos": c["files"], "missing_photos": c["missing"], "complete": c["complete"],
            "image_matching_evidence": {"group_photos": c["photos_available"], "min_pair_similarity_dinov2": c["min_pair_sim"], "view_variety": c["variety"], "posts": c["posts"]},
            "brand_identification_evidence": c["brand_evidence"], "possible_duplicate_of": c.get("possible_duplicate_of"),
            "manual_review_status": "pendente", "supplier": "", "stock": "", "price": "", "authenticity": "não verificada",
        }
        json.dump(pj, open(os.path.join(d, "product.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=2)
        products.append({**pj, "folder": d})

# ------------------------------------------------------------------ candidate photo pool for the dashboard (replace / browse)
pool = {}
for p in products:
    vec = np.mean([dino_e[f] for f in p["all_matching_photos"]], 0); vec /= np.linalg.norm(vec)
    sims = sorted(((float(dino_e[f] @ vec), f) for f in bag_files), reverse=True)[:24]
    pool[p["product_id"]] = [{"file": f, "sim": round(s, 3)} for s, f in sims]
photo_meta = {f: {"published": images[f]["published"], "post": images[f]["post"], "colour": images[f]["colour"], "res": images[f]["resolution"],
                  "marks": sorted(marks.get(f, [])), "sharp": round(feat[f]["sharp_n"], 2) if f in feat else None} for f in images}
counts = {b: {"required": 10, "candidates": sum(1 for p in products if p["candidate_brand"] == b),
              "selected": sum(1 for p in products if p["candidate_brand"] == b and p["slot"] == "selected"),
              "complete": sum(1 for p in products if p["candidate_brand"] == b and p["slot"] == "selected" and p["complete"]),
              "incomplete": sum(1 for p in products if p["candidate_brand"] == b and p["slot"] == "selected" and not p["complete"]),
              "confirmed_marking": sum(1 for p in products if p["candidate_brand"] == b and p["slot"] == "selected" and p["brand_tier"] == "confirmed_marking"),
              "ai_suggestion_only": sum(1 for p in products if p["candidate_brand"] == b and p["slot"] == "selected" and p["brand_tier"] == "ai_suggestion"),
              "reserve": sum(1 for p in products if p["candidate_brand"] == b and p["slot"] == "reserve")} for b in TARGET}
report = {"generated": time.strftime("%Y-%m-%d %H:%M"), "photos_examined": len(images), "handbag_photos_analysed": len(bag_files),
          "handbag_groups": len(groups), "candidates_total": len(products), "per_brand": counts,
          "duplicate_groups_merged_reposts": len(merged_dups), "possible_duplicate_candidates": len(dup_groups),
          "selected_photos": sum(len(p["photos"]) for p in products if p["slot"] == "selected"),
          "missing_photos": sum(len(p["missing_photos"]) for p in products if p["slot"] == "selected"),
          "seconds": round(time.time() - T0, 1)}
rep = os.path.join(OUT, "Reports"); os.makedirs(rep, exist_ok=True)
json.dump({"report": report, "products": [{k: v for k, v in p.items() if k != "folder"} for p in products]}, open(os.path.join(rep, "priority-40.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=2)
with open(os.path.join(rep, "priority-40.csv"), "w", newline="", encoding="utf-8-sig") as fh:
    w = csv.writer(fh); w.writerow(["product_id", "slot", "brand", "brand_tier", "model_candidate (AI, unverified)", "colour", "complete", "missing", "photo_01", "photo_02", "photo_03", "group_photos", "folder"])
    for p in products:
        ph = {x["role"]: x["file"] for x in p["photos"]}
        w.writerow([p["product_id"], p["slot"], p["candidate_brand"], p["brand_tier"], p["candidate_model"]["name"], p["colour"], p["complete"], ";".join(p["missing_photos"]),
                    ph.get("01-front", ""), ph.get("02-alternative", ""), ph.get("03-detail", ""), p["image_matching_evidence"]["group_photos"], p["folder"]])
# dashboard data (+ thumbnails reused from the main dashboard)
with open(os.path.join(OUT, "Review", "data.js"), "w", encoding="utf-8") as fh:
    fh.write("window.P40 = " + json.dumps({"report": report, "products": [{k: v for k, v in p.items() if k != "folder"} for p in products], "pool": pool, "photos": photo_meta}, ensure_ascii=False) + ";\n")
shutil.copyfile(os.path.join(os.path.dirname(__file__), "..", "dashboard", "priority40.html"), os.path.join(OUT, "Review", "index.html"))
print(json.dumps(report, ensure_ascii=False, indent=1))
