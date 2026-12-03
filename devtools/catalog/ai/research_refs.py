"""Professional catalog V2 - step 3: public reference library + local model verification.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\research_refs.py

For each candidate model of the pilot products (identify.json, top candidates) plus same-brand "distractor"
models, reads PUBLIC listings of an established luxury resale retailer that allows crawling (Rebag: robots.txt
allows /products; Shopify JSON endpoints), slowly (>= 8 s between requests, honours 429 Retry-After, cached).
Stores: listing title (official model name + size as written by the retailer), description text, measurements as
published, listing URL, and up to 4 photos per listing -> reference-only (research comparison; NEVER publishable).

Then, locally: embeds the reference photos (SigLIP + DINOv2, same models as the supplier pipeline) and
  1) measures the method: leave-one-listing-out k-NN model accuracy on the reference set (labelled by title);
  2) ranks the model family for each pilot product by similarity of its supplier photos to each model's refs.
Supplier photos are never uploaded. Output: _work/refs.json, _work/verify.json.
"""
import os, sys, json, time, re, hashlib, urllib.request, urllib.parse, urllib.error, html
sys.path.insert(0, os.path.dirname(__file__))
from common import ROOT, IMAGES, MODELS
import numpy as np

WORK = os.path.join(ROOT, "professional-catalog", "_work")
REFDIR = os.path.join(WORK, "refs"); os.makedirs(REFDIR, exist_ok=True)
HTTP = os.path.join(WORK, "http-cache"); os.makedirs(HTTP, exist_ok=True)
UA = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36"
SHOP = "https://shop.rebag.com"
DELAY = 8.0
_last = [0.0]

# model family -> retailer search query (+ title must contain all words in "must")
FAMILIES = {
    "Gucci": {"Ophidia Backpack": ("gucci ophidia backpack", ["ophidia", "backpack"]),
              "Dionysus": ("gucci dionysus", ["dionysus"]),
              "Ophidia Shoulder/Crossbody": ("gucci ophidia shoulder bag", ["ophidia"]),
              "GG Marmont": ("gucci gg marmont", ["marmont"]),
              "Jackie 1961": ("gucci jackie 1961", ["jackie"]),
              "Horsebit 1955": ("gucci horsebit 1955", ["horsebit"]),
              "Petite GG": ("gucci petite gg", ["petite"])},
    "Louis Vuitton": {"Neverfull": ("louis vuitton neverfull", ["neverfull"]),
                      "Speedy": ("louis vuitton speedy", ["speedy"]),
                      "Alma": ("louis vuitton alma", ["alma"]),
                      "OnTheGo": ("louis vuitton onthego", ["onthego"]),
                      "Pochette Metis": ("louis vuitton pochette metis", ["metis"]),
                      "Diane": ("louis vuitton diane", ["diane"]),
                      "NeoNoe": ("louis vuitton neonoe", ["neonoe"])},
}
PER_FAMILY = 4      # listings per family
PHOTOS = 3          # reference photos per listing


def get(url, binary=False):
    key = os.path.join(HTTP, hashlib.sha1(url.encode()).hexdigest() + (".bin" if binary else ".txt"))
    if os.path.exists(key):
        return open(key, "rb").read() if binary else open(key, encoding="utf-8").read()
    for attempt in range(3):
        wait = (1.5 if "/cdn/" in url or "cdn.shopify" in url else DELAY) - (time.time() - _last[0])
        if wait > 0: time.sleep(wait)
        _last[0] = time.time()
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept-Language": "en-US"})
            with urllib.request.urlopen(req, timeout=40) as r:
                data = r.read()
            open(key, "wb").write(data)
            return data if binary else data.decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            if e.code == 429 and attempt < 2:
                ra = int(e.headers.get("Retry-After") or 60); print(f"   429 -> waiting {min(ra, 180)} s"); time.sleep(min(ra, 180)); continue
            print(f"   HTTP {e.code} {url}"); return None
        except Exception as e:
            print(f"   ERR {e} {url}"); return None


def norm(s):
    import unicodedata
    return unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode().lower()


def collect():
    lib = json.load(open(os.path.join(WORK, "refs.json"), encoding="utf-8")) if os.path.exists(os.path.join(WORK, "refs.json")) else {"listings": {}}
    for brand, fams in FAMILIES.items():
        for fam, (q, must) in fams.items():
            have = [l for l in lib["listings"].values() if l["family"] == fam and l["brand"] == brand]
            if len(have) >= PER_FAMILY: continue
            print(f"{brand} / {fam}")
            s = get(f"{SHOP}/search/suggest.json?q={urllib.parse.quote(q)}&resources[type]=product&resources[limit]=10")
            if not s: continue
            for r in json.loads(s)["resources"]["results"]["products"]:
                if len([l for l in lib["listings"].values() if l["family"] == fam and l["brand"] == brand]) >= PER_FAMILY: break
                if not all(m in norm(r["title"]) for m in must) or r["handle"] in lib["listings"]: continue
                pj = get(f"{SHOP}/products/{r['handle']}.json")
                if not pj: continue
                p = json.loads(pj)["product"]
                if norm(brand) not in norm(p.get("vendor", "") + " " + p.get("body_html", "")): continue
                text = html.unescape(re.sub(r"<[^>]+>", "\n", p.get("body_html", "")))
                text = "\n".join(t.strip() for t in text.splitlines() if t.strip())
                photos = []
                for im in p.get("images", [])[:PHOTOS]:
                    src = im["src"].split("?")[0]; b = get(src + "?width=800", binary=True)
                    if not b: continue
                    fn = hashlib.sha256(b).hexdigest()[:20] + ".jpg"; open(os.path.join(REFDIR, fn), "wb").write(b)
                    photos.append({"file": fn, "source_url": src, "sha256": hashlib.sha256(b).hexdigest(), "position": im.get("position")})
                lib["listings"][r["handle"]] = {"brand": brand, "family": fam, "title": p["title"], "url": f"{SHOP}/products/{r['handle']}",
                                                "text": text[:3000], "photos": photos, "collected": time.strftime("%Y-%m-%dT%H:%M:%S"),
                                                "source": "Rebag (revendedor de luxo; anúncio de peça seminova)", "rights": "referencia_apenas"}
                print(f"   + {p['title']} ({len(photos)} fotos)")
                json.dump(lib, open(os.path.join(WORK, "refs.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    return lib


def embed(paths):
    import torch, open_clip
    from PIL import Image
    from transformers import AutoImageProcessor, AutoModel
    S, _, pre = open_clip.create_model_and_transforms("ViT-B-16-SigLIP", pretrained="webli", cache_dir=os.environ["OPENCLIP_CACHE_DIR"]); S.eval()
    dp = AutoImageProcessor.from_pretrained("facebook/dinov2-small"); dm = AutoModel.from_pretrained("facebook/dinov2-small").eval()
    out = {}
    with torch.no_grad():
        for k, p in paths.items():
            im = Image.open(p).convert("RGB")
            a = S.encode_image(pre(im).unsqueeze(0))[0]; a = (a / a.norm()).numpy()
            d = dm(**dp(images=im, return_tensors="pt")).last_hidden_state[:, 0][0]; d = (d / d.norm()).numpy()
            out[k] = (a, d)
    return out


def sim(x, y):  # same formula as simlib (without the same-post bonus)
    return 0.55 * float(x[1] @ y[1]) + 0.45 * float(np.clip((x[0] @ y[0] - 0.4) / 0.6, 0, 1))


def verify(lib):
    pilot = json.load(open(os.path.join(WORK, "pilot.json"), encoding="utf-8"))["products"]
    paths = {("ref", l, ph["file"]): os.path.join(REFDIR, ph["file"]) for l, L in lib["listings"].items() for ph in L["photos"]}
    paths.update({("sup", p["id"], f): os.path.join(IMAGES, f) for p in pilot for f in p["files"]})
    E = embed(paths)
    refs = [(k, lib["listings"][k[1]]) for k in E if k[0] == "ref"]
    res = {"method": {}, "products": {}}
    # 1) method accuracy: leave-one-LISTING-out; a listing's photos vote by mean of top-3 similarities per family
    for brand in FAMILIES:
        B = [(k, L) for k, L in refs if L["brand"] == brand]; listings = sorted({k[1] for k, _ in B}); ok = n = 0; conf = []
        for lst in listings:
            mine = [k for k, _ in B if k[1] == lst]; rest = [(k, L) for k, L in B if k[1] != lst]
            score = {}
            for fam in {L["family"] for _, L in rest}:
                ss = sorted([max(sim(E[m], E[k]) for m in mine) for k, L in rest if L["family"] == fam], reverse=True)[:3]
                score[fam] = float(np.mean(ss)) if ss else 0
            pred = max(score, key=score.get); true = lib["listings"][lst]["family"]; n += 1; ok += pred == true
            conf.append([true, pred])
        res["method"][brand] = {"listings": n, "top1_correct": ok, "accuracy": round(ok / n, 2) if n else None, "pairs": conf}
        print(f"method check {brand}: {ok}/{n} listings -> correct family (leave-one-listing-out)")
    # 2) pilot products vs reference families
    for p in pilot:
        mine = [k for k in E if k[0] == "sup" and k[1] == p["id"]]
        B = [(k, L) for k, L in refs if L["brand"] == p["brand"]]
        fam_scores = {}
        for fam in {L["family"] for _, L in B}:
            per_ref = sorted([(max(sim(E[m], E[k]) for m in mine), k[1]) for k, L in B if L["family"] == fam], reverse=True)
            fam_scores[fam] = {"score": round(float(np.mean([s for s, _ in per_ref[:3]])), 3),
                               "best_listing": per_ref[0][1], "best": round(per_ref[0][0], 3)}
        ranked = sorted(fam_scores.items(), key=lambda x: -x[1]["score"])
        res["products"][p["id"]] = [{"family": f, **v, "title": lib["listings"][v["best_listing"]]["title"], "url": lib["listings"][v["best_listing"]]["url"]} for f, v in ranked]
        print(f"{p['id']}: " + " | ".join(f"{f} {v['score']}" for f, v in ranked[:4]))
    json.dump(res, open(os.path.join(WORK, "verify.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)


if __name__ == "__main__":
    t = time.time(); lib = collect(); print(f"collected {len(lib['listings'])} listings in {time.time() - t:.0f}s")
    if "--collect-only" not in sys.argv: verify(lib)
