"""Professional catalog V2 - step 1 (local only): duplicate audit + photo clusters for the pilot products.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\pilot_audit.py GL-GUC-002 GL-LV-008 GL-GUC-003

For every supplier post used by the given products (and by any product sharing those posts), groups ALL photos
of the post into "same bag" clusters (average linkage on the calibrated similarity), shows which existing
products use which cluster, and proposes merges where two products draw from the same cluster.
Writes C:\\devstack\\catalog\\professional-catalog\\_work\\audit.json. Nothing is sent anywhere.
"""
import os, sys, json
sys.path.insert(0, os.path.dirname(__file__))
from common import ROOT
from simlib import load_catalog, embeddings, build_sim, position
import numpy as np

EXPORT = os.path.join(ROOT, "priority-40", "exports", "priority40-manual.json")
WORK = os.path.join(ROOT, "professional-catalog", "_work"); os.makedirs(WORK, exist_ok=True)
SAME = 0.62   # cluster cut (calibrated: different-post pairs 95th pct 0.648, adjacent same-post median 0.652)

cat, imgs = load_catalog(); files = [i["file"] for i in imgs]; ix = {f: k for k, f in enumerate(files)}
clip_e, dino_e = embeddings(); sim, SD = build_sim(imgs, clip_e, dino_e)
prods = json.load(open(EXPORT, encoding="utf-8"))["products"]
use = {}
for p in prods:
    for ph in p["photos"]: use.setdefault(ph["file"], []).append(p["id"])
want = sys.argv[1:] or [p["id"] for p in prods]
posts = sorted({ph["post"] for p in prods if p["id"] in want for ph in p["photos"]})


def clusters(members):
    groups = [[m] for m in members]
    while True:
        best, bi, bj = -1, -1, -1
        for a in range(len(groups)):
            for b in range(a + 1, len(groups)):
                s = np.mean([sim[x, y] for x in groups[a] for y in groups[b]])
                if s > best: best, bi, bj = s, a, b
        if best < SAME or bi < 0: return groups
        groups[bi] += groups.pop(bj)


out = {"posts": {}, "products": {p["id"]: p for p in prods if p["id"] in want}, "merge": []}
for post in posts:
    mem = [ix[i["file"]] for i in imgs if i["post"] == post and i["category"] == "Bolsas"]
    others = [i["file"] for i in imgs if i["post"] == post and i["category"] != "Bolsas"]
    cl = clusters(sorted(mem, key=lambda k: position(files[k])))
    rows = []
    for g in cl:
        g = sorted(g, key=lambda k: position(files[k]))
        inner = float(np.mean([sim[a, b] for a in g for b in g if a != b])) if len(g) > 1 else None
        rows.append({"files": [files[k] for k in g], "pos": [position(files[k]) for k in g], "inner": inner,
                     "products": sorted({pid for k in g for pid in use.get(files[k], [])})})
    out["posts"][post] = {"clusters": rows, "non_bag": others}
    print(f"\nPOST {post}: {len(mem)} bag photos, {len(others)} other")
    for r in rows:
        print(f"  cluster pos {r['pos']} inner={r['inner'] and round(r['inner'], 2)} used by {r['products']}")

# cross-product affinity: mean similarity between the photos of two products (pilot products vs all)
for p in prods:
    if p["id"] not in want: continue
    A = [ix[x["file"]] for x in p["photos"]]
    for q in prods:
        if q["id"] == p["id"]: continue
        B = [ix[x["file"]] for x in q["photos"]]
        s = float(np.mean([sim[a, b] for a in A for b in B])); mx = float(max(sim[a, b] for a in A for b in B))
        if s >= 0.55 or mx >= 0.75:
            out["merge"].append({"a": p["id"], "b": q["id"], "mean": round(s, 3), "max": round(mx, 3)})
            print(f"  affinity {p['id']} ~ {q['id']}: mean {s:.2f} max {mx:.2f}")
json.dump(out, open(os.path.join(WORK, "audit.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
