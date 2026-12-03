"""Priority-40 automatic re-extraction and audit (local CPU only; supplier photos never leave this machine).

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\auto_review.py

1. Brand re-evaluation of every handbag / unidentified photo: SigLIP brand cues on the whole photo AND on six
   crops (centre, quadrants, lower half) so small logos, plaques and hardware get a closer look. Literal brand
   names read by OCR stay the only strong evidence; the visual cue is a hint, its measured accuracy is reported.
2. Audit of the 14 existing products (as the workstation holds them after its auto-fill): same bag?
   different perspectives? brand read / contradicted? duplicate of another product? -> replacement photo.
3. Every photo not used by those products is grouped across ALL posts (average linkage on the calibrated
   similarity, never joining photos whose read brand names differ) into candidate products of 3 photos.
4. Candidates are ranked by evidence strength and proposed only for the missing slots of each brand.
   Nothing is generated; a candidate needs 3 real, distinct photos. Shortages are reported, not filled.
Writes C:\\devstack\\catalog\\priority-40\\Reports\\auto-review.json and AUTO-REVIEW-REPORT.md
(inspect_data.py puts them into the workstation's data.js).
"""
import os, sys, json, re, time
sys.path.insert(0, os.path.dirname(__file__))
from common import *  # noqa
from simlib import *  # noqa
import numpy as np, torch
from PIL import Image

T0 = time.time()
OUT = os.path.join(ROOT, "priority-40"); REP = os.path.join(OUT, "Reports")
TARGETS = ["Gucci", "Louis Vuitton", "Prada", "Hermès"]
NEED = 10
SAME, WEAK, NEARDUP = 0.75, 0.70, 0.95

cat, imgs = load_catalog()
files = [i["file"] for i in imgs]; ix = {f: k for k, f in enumerate(files)}; info = {i["file"]: i for i in imgs}
clip_e, dino_e = embeddings()
sim, SD = build_sim(imgs, clip_e, dino_e)
marks = ocr_marks(imgs)
dups = near_duplicate_pairs(cat)
def neardup(a, b): return (a, b) in dups or (b, a) in dups or SD[ix[a], ix[b]] >= NEARDUP
bagish = [f for f in files if info[f]["category"] == "Bolsas" or info[f]["category"] == "Não identificado"
          or (info[f].get("multi_product") and info[f].get("category_alt") == "Bolsas")]

# ------------------------------------------------------------------ 1. brand cues on whole photo + crops
import open_clip
model, _, preprocess = open_clip.create_model_and_transforms("ViT-B-16-SigLIP", pretrained="webli", cache_dir=os.environ["OPENCLIP_CACHE_DIR"])
model.eval(); tok = open_clip.get_tokenizer("ViT-B-16-SigLIP"); scale = model.logit_scale.exp().item()
src = open(os.path.join(os.path.dirname(__file__), "priority40.py"), encoding="utf-8").read()
CUES = eval(re.search(r"CUES = (\{.*?\n\})", src, re.S).group(1))
CUES["Prada"] += ["a Prada Cleo shoulder bag in brushed leather", "a Prada Re-Edition 2005 nylon shoulder bag", "a Prada leather tote with an enamel triangle logo", "a Prada Arqué shoulder bag"]
CUES["Hermès"] += ["an Hermès Lindy bag", "an Hermès Herbag in canvas and leather", "an Hermès Garden Party tote", "an Hermès Bolide bag", "an Hermès bag with an H shaped clasp"]
cue_names = list(CUES)
with torch.no_grad():
    bank = []
    for k in cue_names:
        e = model.encode_text(tok(CUES[k])); e = e / e.norm(dim=-1, keepdim=True); m = e.mean(0); bank.append((m / m.norm()).numpy())
bank = np.stack(bank)
CROPS = [(0.2, 0.2, 0.8, 0.8), (0, 0, .6, .6), (.4, 0, 1, .6), (0, .4, .6, 1), (.4, .4, 1, 1), (0, .5, 1, 1)]
cpath = os.path.join(MODELS, "cache", "siglip-crops.npz")
crop_e = dict(np.load(cpath)) if os.path.exists(cpath) else {}
todo = [f for f in bagish if f not in crop_e]
if todo:
    print(f"encoding crops for {len(todo)} photos ...", flush=True)
    torch.set_num_threads(os.cpu_count())
    with torch.no_grad():
        for n, f in enumerate(todo):
            im = Image.open(os.path.join(IMAGES, f)).convert("RGB"); W, H = im.size
            batch = torch.stack([preprocess(im.crop((int(a * W), int(b * H), int(c * W), int(d * H)))) for a, b, c, d in CROPS])
            e = model.encode_image(batch); e = e / e.norm(dim=-1, keepdim=True); crop_e[f] = e.numpy().astype(np.float32)
            if n % 40 == 39: print(f"  {n + 1}/{len(todo)}", flush=True); np.savez(cpath, **crop_e)
    np.savez(cpath, **crop_e)
def softmax(x): x = x - x.max(); e = np.exp(x); return e / e.sum()
cue = {}
for f in bagish:
    full = softmax(scale * (bank @ clip_e[f])); crops = np.stack([softmax(scale * (bank @ e)) for e in crop_e[f]])
    p = 0.5 * full + 0.5 * crops.max(0); cue[f] = p / p.sum()
TI = [cue_names.index(b) for b in TARGETS]

# measured reliability of the visual cue on photos whose brand was READ (OCR)
bench = [(f, b) for f in bagish for b in marks[f] if b in TARGETS]
ok_any = sum(cue_names[int(cue[f].argmax())] == b for f, b in bench)
ok_4 = sum(TARGETS[int(cue[f][TI].argmax())] == b for f, b in bench)
reliab = {"photos_with_read_target_brand": len(bench), "top1_matches_read_brand": ok_any, "top1_among_4_matches": ok_4}

# ------------------------------------------------------------------ 2. existing products (as the workstation holds them)
prev = json.load(open(os.path.join(REP, "priority-40.json"), encoding="utf-8"))["products"]
top20 = {f: [files[t] for t in np.argsort(sim[ix[f]])[::-1][:20]] for f in files}
products = []
for p in prev:
    ph = {x["role"]: x["file"] for x in p["photos"]}
    products.append({"id": p["product_id"], "brand": p["candidate_brand"], "slots": [ph.get("01-front"), ph.get("02-alternative"), ph.get("03-detail")], "auto": {}})
def used(except_id=None): return {f for q in products if q["id"] != except_id for f in q["slots"] if f}
for p in products:                                  # same rule as suggestFill() in the workstation
    have = [f for f in p["slots"] if f]
    if not have or len(have) == 3: continue
    score = {}
    for f in have:
        for c in top20[f]:
            if c not in have: score[c] = score.get(c, 0) + float(sim[ix[f], ix[c]]) / len(have)
    taken = used(p["id"]); ranked = sorted((c for c in score if c not in taken), key=lambda c: -score[c])
    for k in range(3):
        if not p["slots"][k] and ranked:
            c = ranked.pop(0); p["slots"][k] = c; p["auto"][c] = round(score[c], 3)

def brand_evidence(fs, brand=None):
    read = sorted({b for f in fs for b in marks[f]})
    pm = np.mean([cue[f] for f in fs if f in cue], 0) if any(f in cue for f in fs) else None
    out = {"read": read, "ai": {}, "ai_top": None}
    if pm is not None:
        out["ai"] = {b: round(float(pm[cue_names.index(b)]), 3) for b in TARGETS}
        o = np.argsort(pm)[::-1]; out["ai_top"] = [cue_names[o[0]], round(float(pm[o[0]]), 3)]; out["ai_second"] = [cue_names[o[1]], round(float(pm[o[1]]), 3)]
    return out
def tier(ev, brand):
    rt = [b for b in ev["read"] if b in TARGETS]
    if brand in ev["read"]: return "conflito" if any(b != brand for b in ev["read"]) else "lida"
    if rt: return "contradita"                     # another of the four brands was read on the photos
    if not ev["ai"]: return "sem_evidencia"
    pb = ev["ai"].get(brand, 0); top, tp = ev["ai_top"]
    if top == brand and tp >= 0.30: return "ia"
    if pb >= 0.15 and (top == brand or ev["ai_second"][0] == brand): return "ia_fraca"
    return "sem_evidencia"
def cohesion(fs):
    ps = [float(sim[ix[a], ix[b]]) for k, a in enumerate(fs) for b in fs[k + 1:]]
    return round(min(ps), 3) if ps else None
# Calibration on this collection (bag photos): different-post pairs reach 0.65 at the 95th and 0.73 at the 99th
# percentile; neighbouring photos of one post have a median of 0.65. So a pair is "strong" only at >= 0.73, a
# same-post neighbour (<= 3 positions) is "plausible" at >= 0.58; anything else cannot be confirmed by the model.
STRONG, PLAUS, UNLIKELY = 0.73, 0.58, 0.55
def link(a, b):
    s = float(sim[ix[a], ix[b]])
    if s >= STRONG: return 2
    if s >= PLAUS and info[a]["post"] == info[b]["post"] and abs(position(a) - position(b)) <= 3: return 1
    return 0
def same_bag(fs):
    """provavel: all photos connected by strong/plausible links; improvavel: a photo is < 0.55 to every other photo."""
    if len(fs) < 2: return "incompleto"
    if any(max(float(sim[ix[f], ix[g]]) for g in fs if g != f) < UNLIKELY for f in fs): return "improvavel"
    seen, todo = {fs[0]}, [fs[0]]
    while todo:
        x = todo.pop()
        for y in fs:
            if y not in seen and link(x, y): seen.add(y); todo.append(y)
    return "provavel" if len(seen) == len(fs) else "nao_confirmavel"

audit = []
for p in products:
    fs = [f for f in p["slots"] if f]; ev = brand_evidence(fs, p["brand"]); t = tier(ev, p["brand"])
    a = {"id": p["id"], "brand": p["brand"], "photos": fs, "ai_filled": p["auto"], "min_pair_sim": cohesion(fs), "flags": [], "brand_tier": t, "brand_evidence": ev,
         "same_bag": same_bag(fs)}
    if len(fs) < 3: a["flags"].append("incompleto")
    if a["same_bag"] == "improvavel": a["flags"].append("bolsas_diferentes")
    elif a["same_bag"] == "nao_confirmavel": a["flags"].append("confirmar_mesma_bolsa")
    if any(neardup(x, y) for k, x in enumerate(fs) for y in fs[k + 1:]): a["flags"].append("perspectiva_repetida")
    if t in ("contradita", "conflito"): a["flags"].append("marca_" + t)
    if t == "sem_evidencia": a["flags"].append("marca_sem_evidencia")
    elif ev["ai_top"] and ev["ai_top"][0] in TARGETS and ev["ai_top"][0] != p["brand"] and ev["ai_top"][1] >= 0.4 and t != "lida":
        a["flags"].append("ia_sugere_" + ev["ai_top"][0])
    if len(fs) == 3 and a["same_bag"] != "provavel":   # odd photo + best free replacement (only if it really helps)
        avg = {f: np.mean([sim[ix[f], ix[g]] for g in fs if g != f]) for f in fs}; odd = min(avg, key=avg.get)
        keep = [f for f in fs if f != odd]; taken = used()
        best = max((c for c in bagish if c not in taken and not any(neardup(c, k2) for k2 in keep)), key=lambda c: min(sim[ix[c], ix[k2]] for k2 in keep))
        bs = min(float(sim[ix[best], ix[k2]]) for k2 in keep)
        a["odd_photo"] = odd
        if same_bag(keep + [best]) == "provavel" or bs >= STRONG:
            a["replacement"] = {"file": best, "min_sim": round(bs, 3), "result": same_bag(keep + [best])}
    audit.append(a)
for k, a in enumerate(audit):                     # duplicates between products
    for b in audit[k + 1:]:
        cross = max(float(sim[ix[x], ix[y]]) for x in a["photos"] for y in b["photos"]) if a["photos"] and b["photos"] else 0
        if cross >= 0.92 or any(neardup(x, y) for x in a["photos"] for y in b["photos"]):
            a["flags"].append("duplicata_" + b["id"]); b["flags"].append("duplicata_" + a["id"])

# ------------------------------------------------------------------ 3. group every unused photo across all posts
from sklearn.cluster import AgglomerativeClustering
taken = used(); pool = [f for f in bagish if f not in taken]
P = np.array([[0.0 if a == b else 1 - float(sim[ix[a], ix[b]]) for b in pool] for a in pool])
for x, a in enumerate(pool):
    for y, b in enumerate(pool):
        if marks[a] and marks[b] and not marks[a] & marks[b]: P[x, y] = 2.0
P = np.clip(P, 0, None)
lab = AgglomerativeClustering(n_clusters=None, metric="precomputed", linkage="average", distance_threshold=1 - WEAK).fit_predict(P)
clusters = {}
for f, l in zip(pool, lab): clusters.setdefault(int(l), []).append(f)

def pick_three(fs):
    """three distinct perspectives with the strongest mutual similarity (no near-identical pair)."""
    best, bs = None, -1
    fs = sorted(fs, key=lambda f: (info[f]["post"], position(f)))[:14]
    for a in range(len(fs)):
        for b in range(a + 1, len(fs)):
            if neardup(fs[a], fs[b]): continue
            for c in range(b + 1, len(fs)):
                if neardup(fs[a], fs[c]) or neardup(fs[b], fs[c]): continue
                t3 = [fs[a], fs[b], fs[c]]
                if same_bag(t3) != "provavel": continue
                s = cohesion(t3)
                if s > bs: best, bs = t3, s
    return best, bs
cands, unbranded, no_triple = [], [], 0
for fs in clusters.values():
    if len(fs) < 3:
        continue
    three, coh = pick_three(fs)
    if not three: no_triple += 1; continue
    ev = brand_evidence(fs)
    if not any(tier(ev, b) not in ("sem_evidencia", "contradita") for b in TARGETS):
        unbranded.append({"brand": None, "tier": "sem_evidencia", "photos": three, "group": sorted(fs), "min_pair_sim": coh,
                          "posts": sorted({info[f]["post"] for f in fs}), "brand_evidence": ev, "strength": round(0.5 * coh, 3)})
    for b in TARGETS:
        t = tier(ev, b)
        if t in ("sem_evidencia", "contradita"): continue
        strength = {"lida": 3.0, "conflito": 1.5, "ia": 1.0, "ia_fraca": 0.4}[t] + ev["ai"].get(b, 0) + 0.5 * coh + 0.1 * min(3, len({info[f]["post"] for f in fs}) - 1)
        cands.append({"brand": b, "tier": t, "photos": three, "group": sorted(fs), "min_pair_sim": coh, "posts": sorted({info[f]["post"] for f in fs}),
                      "brand_evidence": ev, "strength": round(strength, 3)})
cands.sort(key=lambda c: -c["strength"])
counts = {b: sum(1 for p in products if p["brand"] == b) for b in TARGETS}
missing = {b: max(0, NEED - counts[b]) for b in TARGETS}
proposed, reserve, used_c = {b: [] for b in TARGETS}, [], set()
for c in cands:                                   # one cluster -> one product; only usable evidence fills slots
    key = tuple(c["group"])
    if key in used_c: continue
    if c["tier"] in ("lida", "conflito", "ia") and len(proposed[c["brand"]]) < missing[c["brand"]]:
        proposed[c["brand"]].append(c); used_c.add(key)
for c in cands:
    if tuple(c["group"]) not in used_c: reserve.append(c); used_c.add(tuple(c["group"]))
reserve += sorted(unbranded, key=lambda c: -c["strength"])
n = 0
for b in TARGETS:
    for c in proposed[b]: n += 1; c["key"] = f"AUTO-{n:03d}"
for k, c in enumerate(reserve, 1): c["key"] = f"RES-{k:03d}"
sizes = [len(v) for v in clusters.values()]
report = {
    "generated": time.strftime("%Y-%m-%d %H:%M"), "photos_total": len(files), "handbag_or_unidentified_photos": len(bagish),
    "photos_in_existing_products": len(taken), "unused_photos_investigated": len(pool),
    "unused_groups": len(clusters), "groups_with_3_or_more_photos": sum(s >= 3 for s in sizes), "groups_with_2": sum(s == 2 for s in sizes), "single_photos": sum(s == 1 for s in sizes),
    "groups_3plus_without_3_confirmable_views": no_triple, "complete_groups_with_target_brand_evidence": len({tuple(c["group"]) for c in cands}),
    "complete_groups_without_brand_evidence": len(unbranded), "same_bag_thresholds": {"strong": STRONG, "plausible_same_post": PLAUS, "unlikely": UNLIKELY},
    "visual_cue_reliability": reliab, "existing_per_brand": counts, "missing_per_brand": missing,
    "proposed_per_brand": {b: len(proposed[b]) for b in TARGETS},
    "shortage_per_brand": {b: missing[b] - len(proposed[b]) for b in TARGETS},
    "existing_flags": {a["id"]: a["flags"] for a in audit}, "seconds": round(time.time() - T0, 1)}
cues_out = {f: {"top": cue_names[int(cue[f].argmax())], "top_p": round(float(cue[f].max()), 3), "p": [round(float(x), 3) for x in cue[f]]} for f in bagish}
json.dump({"report": report, "audit": audit, "proposals": [c for b in TARGETS for c in proposed[b]], "reserve": reserve, "cue_names": cue_names, "cues": cues_out,
           "near_dups": sorted([a, b] for a, b in dups if a in ix and b in ix) + [[files[a], files[b]] for a in range(len(files)) for b in range(a + 1, len(files)) if SD[a, b] >= NEARDUP and (files[a], files[b]) not in dups and (files[b], files[a]) not in dups]},
          open(os.path.join(REP, "auto-review.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
L = ["# Priority-40: automatic re-extraction and audit", "", f"Generated {report['generated']} - local CPU only, no photo left this machine, nothing generated or uploaded.", "",
     "## Collection capacity", "",
     f"- Handbag/unidentified photos: {len(bagish)}; already in the 14 products: {len(taken)}; unused photos investigated across all posts: {len(pool)}",
     f"- Unused photos grouped into {len(clusters)} visual groups: {report['groups_with_3_or_more_photos']} with 3+ photos, {report['groups_with_2']} pairs, {report['single_photos']} single photos",
     f"- Complete groups (3 distinct, confirmable views) with evidence for one of the four brands: {report['complete_groups_with_target_brand_evidence']}",
     f"- Complete groups with NO evidence for the four brands: {len(unbranded)} (AI top cue / OCR mostly other brands - kept as reserve, never relabelled)",
     f"- Visual brand cue checked on photos whose brand was read by OCR: {reliab['top1_matches_read_brand']}/{reliab['photos_with_read_target_brand']} (sample too small to trust)", "",
     "| Brand | In dashboard | Missing | New proposals | Shortage |", "|---|---|---|---|---|"]
L += [f"| {b} | {counts[b]} | {missing[b]} | {len(proposed[b])} | **{missing[b] - len(proposed[b])}** |" for b in TARGETS]
L += ["", f"**The collection cannot supply the remaining products: shortage of {sum(missing[b] - len(proposed[b]) for b in TARGETS)} handbags.** No product was invented to fill the gap.", "",
      "## Audit of the existing products", "", "| Product | Same bag | Min. similarity | Brand evidence | Flags | Suggested replacement |", "|---|---|---|---|---|---|"]
L += [f"| {a['id']} | {a['same_bag']} | {a['min_pair_sim']} | {a['brand_tier']} | {', '.join(a['flags']) or '-'} | {(a['replacement']['file'] + ' (' + str(a['replacement']['min_sim']) + ')') if a.get('replacement') else '-'} |" for a in audit]
L += ["", "## New proposals", ""] + [f"- {c['key']} {c['brand']} ({c['tier']}, strength {c['strength']}): {', '.join(c['photos'])}" for b in TARGETS for c in proposed[b]]
L += ["", "Thresholds: similarity >= 0.73 = same bag likely (99th percentile of different-post pairs); same-post neighbours >= 0.58 = plausible;",
      "< 0.55 to every other photo = different bag likely. Brand tiers: lida (name read by OCR) > ia (visual hint, unverified) > ia_fraca > sem_evidencia.", ""]
open(os.path.join(REP, "AUTO-REVIEW-REPORT.md"), "w", encoding="utf-8").write("\n".join(L))
print(json.dumps(report, ensure_ascii=False, indent=1))
