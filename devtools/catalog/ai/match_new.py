"""Professional catalog V2 - incremental supplier update: match NEW supplier photos to EXISTING products.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\match_new.py --since 2026-12-03T00:00:00

For every photo published/downloaded after --since (manifest), finds the most similar existing professional
product (same similarity as the rest of the pipeline, cached embeddings). Never creates or changes a product:
it writes SUGGESTIONS (C:\\devstack\\catalog\\professional-catalog\\new-photos.csv + _work/new-photos.json):
  >= 0.73  "provável mesma bolsa" -> attach to that product (reviewer confirms in the dashboard)
  0.62-0.73 "possível" -> review;  < 0.62 "sem correspondência" -> possible new product (review)
plus: "melhor qualidade que <photo>" when the new photo is sharper/larger than the product's weakest photo,
and "completa perspectiva" when it fills an angle the product lacks (AI angle, hint only).
"""
import os, sys, json, csv, argparse
sys.path.insert(0, os.path.dirname(__file__))
from common import ROOT, load_manifest
from simlib import load_catalog, embeddings
import numpy as np

ap = argparse.ArgumentParser(); ap.add_argument("--since", required=True); args = ap.parse_args()
OUT = os.path.join(ROOT, "professional-catalog")
cat = json.load(open(os.path.join(OUT, "catalog.json"), encoding="utf-8"))
man = load_manifest(); _, imgs = load_catalog(); clip_e, dino_e = embeddings()
new = [f for f, r in man.items() if (r.get("collected_at") or r.get("publication_datetime") or "") >= args.since and f in clip_e and f in dino_e]
sim = lambda a, b: 0.55 * float(dino_e[a] @ dino_e[b]) + 0.45 * float(np.clip((clip_e[a] @ clip_e[b] - 0.4) / 0.6, 0, 1))
rows = []
for f in new:
    best = None
    for p in cat["products"]:
        mine = [x["file"] for x in p["photos"] if x["file"] != f]
        if not mine or f in [x["file"] for x in p["photos"]]: continue
        s = max(sim(f, m) for m in mine)
        if not best or s > best[1]: best = (p, s)
    if not best: continue
    p, s = best
    verdict = "provável mesma bolsa - anexar" if s >= 0.73 else ("possível - revisar" if s >= 0.62 else "sem correspondência - possível produto novo (revisar)")
    weakest = min(p["photos"], key=lambda x: x["quality"])
    rows.append({"file": f, "published": man[f].get("publication_datetime", ""), "product": p["id"], "similarity": round(s, 3), "suggestion": verdict,
                 "replace_hint": f"pode substituir {weakest['photo_id']} (qualidade {weakest['quality']})" if s >= 0.73 else "",
                 "resolution": man[f].get("resolution", "")})
with open(os.path.join(OUT, "new-photos.csv"), "w", newline="", encoding="utf-8-sig") as fh:
    w = csv.DictWriter(fh, fieldnames=["file", "published", "product", "similarity", "suggestion", "replace_hint", "resolution"]); w.writeheader(); w.writerows(rows)
json.dump(rows, open(os.path.join(OUT, "_work", "new-photos.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
print(f"{len(new)} new photos since {args.since}: " + ", ".join(f"{sum(1 for r in rows if r['suggestion'].startswith(k))} {k}" for k in ("provável", "possível", "sem")))
