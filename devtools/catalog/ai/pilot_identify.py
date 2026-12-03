"""Professional catalog V2 - step 2 (local only): model hypotheses, photo angles, quality, bag type.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\pilot_identify.py

Input: _work/pilot.json  {"products": [{"id", "brand", "files": [...]}]}  (built from the duplicate audit).
Per photo (local models only, nothing leaves this PC):
  - Florence-2-base: detailed caption + OCR text (textual evidence: hardware, closure, strap, printed text)
  - CLIP ViT-L/14 + SigLIP B/16 zero-shot: angle (front / back / side / interior / detail / bottom / worn),
    bag type (priority class), material / pattern
  - sharpness (variance of the Laplacian) and resolution
Per product: zero-shot ranking of REAL model families of the brand (list below), averaged over all its photos.
This is a HYPOTHESIS ranking for the research step; it never confirms a model.
Cached per file in _work/photo-cache.json (resumable).
"""
import os, sys, json, time
sys.path.insert(0, os.path.dirname(__file__))
from common import ROOT, IMAGES
import numpy as np, torch
from PIL import Image

WORK = os.path.join(ROOT, "professional-catalog", "_work")
CACHE = os.path.join(WORK, "photo-cache.json")

# Real model families per brand (official line names). Used only as zero-shot candidates.
MODELS = {
    "Gucci": ["GG Marmont matelassé shoulder bag", "GG Marmont small top handle bag", "Dionysus shoulder bag", "Jackie 1961 shoulder bag",
              "Ophidia GG shoulder bag", "Ophidia GG tote bag", "Horsebit 1955 shoulder bag", "Bamboo 1947 top handle bag",
              "Diana tote bag", "Soho Disco crossbody bag", "Blondie shoulder bag", "Padlock shoulder bag", "Sylvie shoulder bag",
              "Attache shoulder bag", "GG Emblem shoulder bag", "Petite GG mini bag", "Aphrodite shoulder bag", "Deco tote bag",
              "Horsebit Chain shoulder bag", "GG Matelassé top handle bag", "Jumbo GG tote bag", "Gucci Luce shoulder bag",
              "Ophidia GG backpack", "GG Supreme canvas tote bag", "Gucci Savoy duffle bag"],
    "Louis Vuitton": ["Neverfull tote bag", "Speedy Bandoulière bag", "Alma handbag", "Pochette Métis bag", "OnTheGo tote bag",
                      "Keepall Bandoulière travel bag", "NéoNoé bucket bag", "Noé bucket bag", "Capucines handbag", "Twist chain bag",
                      "Multi Pochette Accessoires bag", "Petit Sac Plat bag", "CarryAll bag", "Diane bag", "Coussin bag",
                      "Side Trunk bag", "Nano Speedy bag", "Boulogne bag", "Félicie Pochette", "Loop bag", "Favorite clutch bag",
                      "Odéon bag", "Dauphine bag", "Montsouris backpack", "Palm Springs backpack", "Saumur bag", "Bumbag",
                      "Cluny bag", "Marelle bag", "Speedy P9 bag", "Croissant bag", "Graceful bag"],
    "Prada": ["Galleria Saffiano leather bag", "Re-Edition 2005 nylon bag", "Re-Edition 2000 nylon mini bag", "Cleo shoulder bag",
              "Re-Nylon shoulder bag", "Arqué shoulder bag", "Prada Symbole tote", "Saffiano leather shoulder bag",
              "Re-Nylon backpack", "Prada Galleria crossbody", "Brushed leather shoulder bag", "Prada Moon bag"],
    "Hermès": ["Birkin bag", "Kelly bag", "Constance bag", "Evelyne bag", "Picotin Lock bag", "Lindy bag", "Garden Party tote",
               "Herbag", "Bolide bag", "Roulis bag", "Verrou bag", "Kelly Pochette", "Jypsière bag"],
}
ANGLES = {"frente": ["the front of a handbag, product photo", "a handbag photographed from the front"],
          "verso": ["the back of a handbag", "the rear side of a bag"],
          "lateral": ["the side profile of a handbag", "a handbag seen from a three-quarter angle"],
          "interior": ["the inside of an open handbag showing the lining", "the interior compartments of a bag, looking inside"],
          "detalhe": ["a close-up of the metal hardware of a bag", "a close-up of a bag clasp or logo", "a macro photo of leather texture"],
          "base": ["the bottom of a handbag", "the base of a bag with metal feet"],
          "uso": ["a person wearing a handbag", "a woman carrying a bag on her shoulder"],
          "etiqueta": ["a label or tag of a handbag", "a dust bag and box of a handbag", "a receipt or authenticity card"]}
TYPES = {"alta": ["a handbag", "a shoulder bag", "a crossbody bag", "a tote bag", "a top handle bag"],
         "media": ["a clutch", "an evening bag", "a belt bag", "a small pouch"],
         "baixa": ["a backpack", "a travel duffel bag", "a suitcase"]}
ATTRS = {
    "fecho": {"zíper": ["a bag with a zip closure on top"], "aba com fecho": ["a bag with a front flap closure"],
              "fecho de pressão/imã": ["a bag with a snap closure"], "cadeado/turn-lock": ["a bag with a turn-lock or padlock closure"],
              "cordão (saco)": ["a bucket bag with a drawstring closure"], "aberta (sem fecho)": ["an open top tote bag without closure"]},
    "alca": {"corrente": ["a bag with a chain shoulder strap"], "alça de couro ajustável": ["a bag with an adjustable leather crossbody strap"],
             "alças de mão": ["a bag with two top handles"], "alça de mão única": ["a bag with a single top handle"],
             "alças de ombro de tote": ["a tote bag with two long shoulder handles"]},
    "ferragem": {"dourada": ["gold-tone metal hardware"], "prateada": ["silver-tone metal hardware"], "sem ferragem visível": ["a bag with no visible metal hardware"]},
    "cor": {k: [f"a {v} bag"] for k, v in {"preto": "black", "marrom": "brown", "bege": "beige", "branco": "white", "cinza": "grey",
            "azul-marinho": "navy blue", "azul": "light blue", "vermelho": "red", "rosa": "pink", "verde": "green", "caramelo": "tan caramel",
            "creme/off-white": "cream off-white", "dourado": "metallic gold", "prata": "metallic silver", "multicolorido": "multicolour"}.items()},
}
MATERIALS = {"lona monograma": ["monogram coated canvas with a repeated logo pattern"], "lona GG Supreme": ["beige and ebony GG Supreme canvas"],
             "lona Damier": ["checkerboard Damier canvas"], "couro matelassê": ["quilted chevron leather"],
             "couro liso": ["smooth leather"], "couro texturizado": ["grained textured leather", "saffiano cross-hatch leather"],
             "nylon": ["nylon fabric"], "couro Epi": ["epi leather with wavy texture"], "jacquard/tecido": ["jacquard fabric", "denim fabric"]}


def text_bank(model, tok, groups, template="{}"):
    with torch.no_grad():
        out = []
        for k, ps in groups.items():
            e = model.encode_text(tok([template.format(p) for p in ps])); e = e / e.norm(dim=-1, keepdim=True)
            m = e.mean(0); out.append((m / m.norm()).numpy())
    return list(groups), np.stack(out)


def softmax(x, s): z = np.exp(s * x - (s * x).max()); return z / z.sum()


def main():
    import open_clip
    from transformers import AutoProcessor, AutoModelForCausalLM
    pilot = json.load(open(os.path.join(WORK, "pilot.json"), encoding="utf-8"))
    cache = json.load(open(CACHE, encoding="utf-8")) if os.path.exists(CACHE) else {}
    t0 = time.time()
    L, _, preL = open_clip.create_model_and_transforms("ViT-L-14", pretrained="openai", cache_dir=os.environ["OPENCLIP_CACHE_DIR"]); L.eval()
    tokL = open_clip.get_tokenizer("ViT-L-14")
    S, _, preS = open_clip.create_model_and_transforms("ViT-B-16-SigLIP", pretrained="webli", cache_dir=os.environ["OPENCLIP_CACHE_DIR"]); S.eval()
    tokS = open_clip.get_tokenizer("ViT-B-16-SigLIP")
    try:   # optional: the cached remote code is incompatible with newer transformers releases
        fp = AutoProcessor.from_pretrained("microsoft/Florence-2-base", trust_remote_code=True)
        fm = AutoModelForCausalLM.from_pretrained("microsoft/Florence-2-base", trust_remote_code=True, torch_dtype=torch.float32).eval()
    except Exception as e:
        fp = fm = None; print("Florence-2 unavailable (captions/OCR skipped):", str(e)[:120])
    print(f"models loaded {time.time() - t0:.0f}s")
    banks = {}
    for name, (m, tk) in {"L": (L, tokL), "S": (S, tokS)}.items():
        banks[name] = {"angle": text_bank(m, tk, ANGLES), "type": text_bank(m, tk, TYPES), "mat": text_bank(m, tk, MATERIALS), **{a: text_bank(m, tk, g) for a, g in ATTRS.items()},
                       **{f"model:{b}": text_bank(m, tk, {x: [f"a photo of the {b} {x}.", f"{b} {x}, official product photo."] for x in v}) for b, v in MODELS.items()}}
    scale = {"L": 100.0, "S": float(S.logit_scale.exp().item())}
    for p in pilot["products"]:
        for f in p["files"]:
            if f in cache: continue
            t1 = time.time()
            img = Image.open(os.path.join(IMAGES, f)).convert("RGB")
            rec = {"res": f"{img.width}x{img.height}"}
            w = min(1024, img.width)
            g = np.asarray(img.resize((w, int(img.height * w / img.width))).convert("L"), dtype=np.float64)
            lap = g[1:-1, :-2] + g[1:-1, 2:] + g[:-2, 1:-1] + g[2:, 1:-1] - 4 * g[1:-1, 1:-1]
            rec["sharp"] = round(float(lap.var()), 1)
            with torch.no_grad():
                for name, (m, pre) in {"L": (L, preL), "S": (S, preS)}.items():
                    e = m.encode_image(pre(img).unsqueeze(0))[0]; e = (e / e.norm()).numpy()
                    rec[name] = {k: [float(x) for x in (bank[1] @ e)] for k, bank in banks[name].items()}
                rec["caption"] = rec["ocr"] = ""
                for task in (("<MORE_DETAILED_CAPTION>", "<OCR>") if fm else ()):
                    inp = fp(text=task, images=img, return_tensors="pt")
                    ids = fm.generate(input_ids=inp["input_ids"], pixel_values=inp["pixel_values"], max_new_tokens=110, num_beams=3)
                    rec["caption" if task.startswith("<MORE") else "ocr"] = fp.batch_decode(ids, skip_special_tokens=True)[0].strip()
            cache[f] = rec
            json.dump(cache, open(CACHE, "w", encoding="utf-8"), ensure_ascii=False)
            print(f"  {f} {time.time() - t1:.1f}s")
    # aggregate
    res = {"products": [], "seconds_models": round(time.time() - t0, 1)}
    for p in pilot["products"]:
        photos = []
        for f in p["files"]:
            c = cache[f]; ph = {"file": f, "res": c["res"], "sharp": c["sharp"], "caption": c["caption"], "ocr": c["ocr"]}
            for k, groups in (("angle", ANGLES), ("type", TYPES), ("mat", MATERIALS), *ATTRS.items()):
                pr = 0.5 * softmax(np.array(c["L"][k]), scale["L"]) + 0.5 * softmax(np.array(c["S"][k]), scale["S"])
                o = int(pr.argmax()); ph[k] = list(groups)[o]; ph[k + "_p"] = round(float(pr[o]), 2)
            photos.append(ph)
        mk = f"model:{p['brand']}"; names = MODELS[p["brand"]]
        P = np.mean([0.5 * softmax(np.array(cache[f]["L"][mk]), scale["L"]) + 0.5 * softmax(np.array(cache[f]["S"][mk]), scale["S"]) for f in p["files"]], axis=0)
        # agreement: share of photos whose own top-1 is the product's top-1
        tops = [int(np.argmax(0.5 * softmax(np.array(cache[f]["L"][mk]), scale["L"]) + 0.5 * softmax(np.array(cache[f]["S"][mk]), scale["S"]))) for f in p["files"]]
        order = np.argsort(P)[::-1][:5]
        votes = {}
        for a in ("mat", *ATTRS):
            agg = {}
            for ph in photos:
                if ph["angle"] in ("frente", "verso", "lateral", "uso") or a in ("cor", "ferragem"): agg[ph[a]] = agg.get(ph[a], 0) + ph[a + "_p"]
            tot = sum(agg.values()) or 1
            votes[a] = sorted(([k, round(v / tot, 2)] for k, v in agg.items()), key=lambda x: -x[1])[:3]
        res["products"].append({**p, "photos": photos, "attributes": votes,
                                "model_candidates": [{"model": names[k], "p": round(float(P[k]), 3), "photo_votes": tops.count(int(k))} for k in order]})
    json.dump(res, open(os.path.join(WORK, "identify.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    for p in res["products"]:
        print(f"\n{p['id']} ({p['brand']}, {len(p['files'])} photos)")
        for c in p["model_candidates"]: print(f"   {c['p']:.3f} votes {c['photo_votes']}/{len(p['files'])}  {c['model']}")
        for a, v in p["attributes"].items(): print(f"   {a}: {v}")
        for ph in p["photos"]:
            print(f"   - {ph['file'][:26]} {ph['res']:>9} sharp {ph['sharp']:7.0f} | {ph['angle']} {ph['angle_p']} | {ph['type']} | {ph['mat']} {ph['mat_p']}")
            if ph['caption']: print(f"       caption: {ph['caption'][:230]}")
            if ph['ocr']: print(f"       ocr: {ph['ocr'][:120]}")


if __name__ == "__main__":
    main()
