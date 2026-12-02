"""Data for the manual visual-inspection workstation (priority-40/Review). Local only; originals untouched.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\inspect_data.py

Per photo (all 434): ID, file, date, post + position, current AI group, category, brand evidence (read on the
photo via OCR, else the strongest AI visual cue with its probability - a hint, not an identification), number of
potential matches, the 20 most similar photos (DINOv2 shape/texture + SigLIP appearance + small bonus for
neighbouring photos in the same post). Previous priority-40 proposals are carried over as starting products.
Writes C:\\devstack\\catalog\\priority-40\\Review\\data.js and copies the workstation page next to it.
"""
import os, sys, json, csv, re, shutil
sys.path.insert(0, os.path.dirname(__file__))
from common import *  # noqa
import numpy as np, torch

OUT = os.path.join(ROOT, "priority-40")
cat = json.load(open(os.path.join(REPORTS, "catalog.json"), encoding="utf-8"))
imgs = sorted(cat["images"], key=lambda i: (i["published"], i["file"]))
files = [i["file"] for i in imgs]
manifest = load_manifest()
cache = os.path.join(MODELS, "cache")
clip_e = dict(np.load(os.path.join(cache, "clip-ViT-B-16-SigLIP-webli.npz")))
dino_e = dict(np.load(os.path.join(cache, "dinov2-small.npz")))

# literal markings: whole-image OCR + enlarged tiles
marks = {i["file"]: set(i["brand_ocr"]) for i in imgs}
tp = os.path.join(REPORTS, "ocr-tiles.csv")
if os.path.exists(tp):
    for r in csv.DictReader(open(tp, encoding="utf-8-sig")):
        for b in filter(None, (r["brand_hits"] or "").split(";")): marks[r["file"]].add(b)

# AI visual brand cue (hint only) - same cue set as priority40.py
import open_clip
model, _, _ = open_clip.create_model_and_transforms("ViT-B-16-SigLIP", pretrained="webli", cache_dir=os.environ["OPENCLIP_CACHE_DIR"])
model.eval(); tok = open_clip.get_tokenizer("ViT-B-16-SigLIP"); scale = model.logit_scale.exp().item()
src = open(os.path.join(os.path.dirname(__file__), "priority40.py"), encoding="utf-8").read()
CUES = eval(re.search(r"CUES = (\{.*?\n\})", src, re.S).group(1))
cue_names = list(CUES)
with torch.no_grad():
    bank = []
    for k in cue_names:
        e = model.encode_text(tok(CUES[k])); e = e / e.norm(dim=-1, keepdim=True); m = e.mean(0); bank.append((m / m.norm()).numpy())
bank = np.stack(bank)

idx_re = re.compile(r"_(?:s(\d+)|(\d+)of\d+)_")
C = np.stack([clip_e[f] for f in files]); D = np.stack([dino_e[f] for f in files])
SC, SD = C @ C.T, D @ D.T
sim = 0.55 * SD + 0.45 * np.clip((SC - 0.4) / 0.6, 0, 1)
pos = []
for f in files:
    m = idx_re.search(f); pos.append(int(m.group(1) or m.group(2)) if m else 0)
posts = [i["post"] for i in imgs]
for a in range(len(files)):
    for b in range(len(files)):
        if a != b and posts[a] == posts[b] and abs(pos[a] - pos[b]) <= 3: sim[a, b] += 0.05
np.fill_diagonal(sim, -1)

ids = {f: f"IMG-{k + 1:03d}" for k, f in enumerate(files)}
post_order = sorted(set(posts))
out_imgs, similar = [], {}
for k, i in enumerate(imgs):
    f = i["file"]
    cp = np.exp(scale * (bank @ clip_e[f]) - (scale * (bank @ clip_e[f])).max()); cp /= cp.sum(); o = int(cp.argmax())
    read = sorted(marks[f])
    out_imgs.append({"id": ids[f], "file": f, "published": i["published"], "post": i["post"], "post_no": post_order.index(i["post"]) + 1, "pos": pos[k],
                     "group": i.get("product_id", ""), "category": i["category"], "category_conf": i["category_conf"],
                     "brand_read": read, "brand_ai": cue_names[o], "brand_ai_p": round(float(cp[o]), 3),
                     "colour": i["colour"], "res": i["resolution"], "sha256": manifest.get(f, {}).get("sha256", ""),
                     "matches": int((sim[k] >= 0.75).sum()), "bag": i["category"] == "Bolsas"})
    top = np.argsort(sim[k])[::-1][:20]
    similar[ids[f]] = [[ids[files[t]], round(float(sim[k, t]), 3)] for t in top]

# previous priority-40 proposals (preserved as starting products)
prev = []
pp = os.path.join(OUT, "Reports", "priority-40.json")
if os.path.exists(pp):
    for p in json.load(open(pp, encoding="utf-8"))["products"]:
        ph = {x["role"]: ids.get(x["file"]) for x in p["photos"]}
        prev.append({"id": p["product_id"], "brand": p["candidate_brand"], "model": "", "modelAi": p["candidate_model"]["name"],
                     "slots": [ph.get("01-front"), ph.get("02-alternative"), ph.get("03-detail")], "origin": f"proposta automática anterior ({p['brand_tier']}, {p['slot']})"})

REFS = {
    "Gucci": {"links": [["Site oficial Gucci", "https://www.gucci.com/"],
                        ["Bolsas Gucci (Selfridges, varejista)", "https://www.selfridges.com/US/en/cat/gucci/bags/womens"]],
              "traits": ["Monograma GG (Supreme) em lona bege/ébano", "Ferragem Horsebit (freio de cavalo) dourada", "Listra Web verde-vermelho-verde",
                         "Logo de G entrelaçados (GG Marmont)", "Fecho de cabeça de tigre (Dionysus)", "Gravação/etiqueta 'GUCCI' e 'made in Italy'"]},
    "Louis Vuitton": {"links": [["Bolsas femininas (site oficial)", "https://us.louisvuitton.com/eng-us/women/handbags/all-handbags/_/N-tfr7qdp-bl19enpnc"],
                                ["Neverfull (site oficial)", "https://us.louisvuitton.com/eng-us/women/handbags/all-handbags/neverfull/_/N-tfr7qdp-akyxcuct"],
                                ["Speedy Bandoulière 35 (site oficial)", "https://us.louisvuitton.com/eng-us/products/speedy-bandouliere-35-monogram-nvprod5320021v/M46981"]],
                      "traits": ["Lona Monogram: iniciais LV com flores de quatro pétalas", "Lona Damier (xadrez ébano ou azur)", "Couro Epi (textura em ondas) e Monogram Empreinte",
                                 "Cadeado e clochette gravados 'LOUIS VUITTON'", "Acabamento em couro natural (vachetta) que escurece com o uso", "Etiqueta interna 'LOUIS VUITTON PARIS made in ...'"]},
    "Prada": {"links": [["Bolsas femininas (site oficial)", "https://www.prada.com/us/en/womens/bags/c/10062US"],
                        ["Bolsas de ombro e transversais (site oficial)", "https://www.prada.com/ww/en/womens/bags/shoulder-bags/c/10066EU"]],
              "traits": ["Placa triangular invertida em esmalte com 'PRADA MILANO'", "Couro Saffiano (textura cruzada) - linha Galleria", "Re-Nylon com triângulo (Re-Edition)",
                         "Ferragens gravadas 'PRADA'", "Forro com logo jacquard 'PRADA'"]},
    "Hermès": {"links": [["Bolsas e clutches (site oficial)", "https://www.hermes.com/us/en/category/leather-goods/bags-and-clutches/"],
                         ["Bolsas femininas - Birkin, Kelly, Constance (site oficial)", "https://www.hermes.com/us/en/category/women/bags-and-small-leather-goods/bags-and-clutches/?facet_category=sacs_a_main"]],
               "traits": ["Birkin/Kelly: fecho turn-lock com cadeado (cadena) e clochette com chaves", "Constance: fivela grande em H", "Evelyne: H perfurado na lateral",
                          "Carimbo 'HERMÈS PARIS MADE IN FRANCE' gravado no couro", "Costura sela à mão, couros Togo/Epsom/Clemence"]},
}
data = {"images": out_imgs, "similar": similar, "previous": prev, "refs": REFS,
        "note": "Marca 'lida' = nome encontrado por OCR na própria foto. 'IA' = palpite visual (não confirma marca). Nada aqui comprova autenticidade."}
os.makedirs(os.path.join(OUT, "Review"), exist_ok=True)
with open(os.path.join(OUT, "Review", "data.js"), "w", encoding="utf-8") as fh:
    fh.write("window.INSPECT = " + json.dumps(data, ensure_ascii=False) + ";\n")
shutil.copyfile(os.path.join(os.path.dirname(__file__), "..", "dashboard", "priority40.html"), os.path.join(OUT, "Review", "index.html"))
print(f"images {len(out_imgs)} (bags {sum(1 for i in out_imgs if i['bag'])}), previous proposals {len(prev)}, "
      f"photos with a brand read: {sum(1 for i in out_imgs if i['brand_read'])}, mean matches {np.mean([i['matches'] for i in out_imgs]):.1f}")
