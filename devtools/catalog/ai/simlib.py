"""Shared photo-similarity matrix for the priority-40 tools (local CPU only; reads cached embeddings).

sim = 0.55 * DINOv2 cosine (shape / texture) + 0.45 * rescaled SigLIP cosine (appearance)
      + 0.05 when two photos are within 3 positions of each other in the same WhatsApp post.
Calibrated earlier on this collection: >= 0.75 usually the same bag, < 0.70 often a different bag.
"""
import os, re, json, csv
import numpy as np
from common import ROOT, REPORTS, MODELS

IDX_RE = re.compile(r"_(?:s(\d+)|(\d+)of\d+)_")


def load_catalog():
    cat = json.load(open(os.path.join(REPORTS, "catalog.json"), encoding="utf-8"))
    imgs = sorted(cat["images"], key=lambda i: (i["published"], i["file"]))
    return cat, imgs


def position(f):
    m = IDX_RE.search(f)
    return int(m.group(1) or m.group(2)) if m else 0


def embeddings():
    cache = os.path.join(MODELS, "cache")
    return (dict(np.load(os.path.join(cache, "clip-ViT-B-16-SigLIP-webli.npz"))),
            dict(np.load(os.path.join(cache, "dinov2-small.npz"))))


def build_sim(imgs, clip_e, dino_e):
    files = [i["file"] for i in imgs]
    C = np.stack([clip_e[f] for f in files]); D = np.stack([dino_e[f] for f in files])
    SC, SD = C @ C.T, D @ D.T
    sim = 0.55 * SD + 0.45 * np.clip((SC - 0.4) / 0.6, 0, 1)
    pos = np.array([position(f) for f in files]); posts = np.array([i["post"] for i in imgs])
    same = (posts[:, None] == posts[None, :]) & (np.abs(pos[:, None] - pos[None, :]) <= 3)
    sim = sim + 0.05 * same
    np.fill_diagonal(sim, -1)
    return sim, SD


def ocr_marks(imgs):
    marks = {i["file"]: set(i["brand_ocr"]) for i in imgs}
    tp = os.path.join(REPORTS, "ocr-tiles.csv")
    if os.path.exists(tp):
        for r in csv.DictReader(open(tp, encoding="utf-8-sig")):
            for b in filter(None, (r["brand_hits"] or "").split(";")):
                marks.setdefault(r["file"], set()).add(b)
    return marks


def near_duplicate_pairs(cat):
    pairs = set()
    p = os.path.join(REPORTS, "near-duplicates.csv")
    if os.path.exists(p):
        pairs |= {(r["file_a"], r["file_b"]) for r in csv.DictReader(open(p, encoding="utf-8-sig")) if int(r["dhash_distance"]) <= 4}
    pairs |= {(d["file_a"], d["file_b"]) for d in cat.get("near_duplicates", [])}
    return pairs
