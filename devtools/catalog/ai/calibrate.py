"""Grouping calibration: similarity distributions for pairs that must be the SAME product (pixel near-duplicates,
dHash distance <= 3) vs pairs that cannot be (different predicted category), for DINOv2, CLIP and a mix.
    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\calibrate.py
"""
import os, sys, json, csv
sys.path.insert(0, os.path.dirname(__file__))
from common import *  # noqa
import numpy as np

cat = json.load(open(os.path.join(REPORTS, "catalog.json"), encoding="utf-8"))
imgs = cat["images"]; idx = {i["file"]: k for k, i in enumerate(imgs)}
cache = os.path.join(MODELS, "cache")
dino = np.load(os.path.join(cache, "dinov2-small.npz")); clip = np.load(os.path.join(cache, "clip-ViT-B-16-SigLIP-webli.npz"))
D = np.stack([dino[i["file"]] for i in imgs]); C = np.stack([clip[i["file"]] for i in imgs])
SD, SC = D @ D.T, C @ C.T
same = [(idx[r["file_a"]], idx[r["file_b"]]) for r in csv.DictReader(open(os.path.join(REPORTS, "near-duplicates.csv"), encoding="utf-8-sig")) if int(r["dhash_distance"]) <= 3]
rng = np.random.default_rng(1); diff = []
while len(diff) < 4000:
    a, b = rng.integers(0, len(imgs), 2)
    if imgs[a]["category"] != imgs[b]["category"] and "Não identificado" not in (imgs[a]["category"], imgs[b]["category"]): diff.append((a, b))
samepost = [(a, b) for a in range(len(imgs)) for b in range(a + 1, len(imgs)) if imgs[a]["post"] == imgs[b]["post"] and imgs[a]["category"] == imgs[b]["category"]]
def q(S, pairs): v = np.array([S[a, b] for a, b in pairs]); return {p: round(float(np.percentile(v, p)), 3) for p in (1, 5, 25, 50, 75, 95, 99)}
for name, S in (("dino", SD), ("clip", SC), ("mix", (SD + SC) / 2)):
    print(name, "SAME(dup)", q(S, same), "\n     DIFF(cat)", q(S, diff), "\n     same-post same-cat", q(S, samepost))
