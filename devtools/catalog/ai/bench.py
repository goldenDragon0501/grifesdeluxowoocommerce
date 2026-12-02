"""30-image benchmark of local CPU models for category / brand / grouping. Read-only on the images.

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\bench.py

Measures per model: load time, seconds per image, category confidence, agreement between models, and brand
accuracy on images whose brand is anchored by OCR (printed brand name on box/tag/dust bag = reference label).
Writes reports/benchmark.json.
"""
import os, sys, time, random, json
sys.path.insert(0, os.path.dirname(__file__))
from common import *  # noqa
import torch
from PIL import Image

torch.set_num_threads(os.cpu_count() or 4)
random.seed(42)
manifest = load_manifest()
ocr = load_ocr()
files = sorted(manifest)

# Sample: 15 OCR-anchored (single brand hit), 15 others spread over the posts.
anchored = [f for f in files if ocr.get(f, {}).get("brand_hits") and ";" not in ocr[f]["brand_hits"]]
others = [f for f in files if f not in anchored]
by_post = {}
for f in others:
    by_post.setdefault(post_id(f), []).append(f)
spread = [random.choice(v) for k, v in sorted(by_post.items())]
random.shuffle(spread)
sample = random.sample(anchored, min(15, len(anchored))) + spread[: 30 - min(15, len(anchored))]
print(f"sample: {len(sample)} images ({min(15, len(anchored))} OCR-anchored)")
imgs = {f: Image.open(os.path.join(IMAGES, f)).convert("RGB") for f in sample}

import open_clip
results = {"sample": sample, "models": {}}
cat_names = list(CATEGORIES)


def zero_shot(model, tokenizer, preprocess, name):
    t0 = time.time()
    with torch.no_grad():
        # category text embeddings (prompt ensemble, averaged per category)
        cat_emb = []
        for c in cat_names:
            texts = [t.format(p) for p in CATEGORIES[c] for t in CATEGORY_TEMPLATES]
            e = model.encode_text(tokenizer(texts)); e = e / e.norm(dim=-1, keepdim=True)
            m = e.mean(0); cat_emb.append(m / m.norm())
        cat_emb = torch.stack(cat_emb)
        br_emb = []
        for b in BRANDS:
            e = model.encode_text(tokenizer([t.format(b, b) if t.count("{}") == 2 else t.format(b) for t in BRAND_TEMPLATES]))
            e = e / e.norm(dim=-1, keepdim=True); m = e.mean(0); br_emb.append(m / m.norm())
        br_emb = torch.stack(br_emb)
    text_s = time.time() - t0
    per, out = [], {}
    for f in sample:
        t1 = time.time()
        with torch.no_grad():
            x = preprocess(imgs[f]).unsqueeze(0)
            ie = model.encode_image(x); ie = ie / ie.norm(dim=-1, keepdim=True)
        per.append(time.time() - t1)
        scale = model.logit_scale.exp().item() if hasattr(model, "logit_scale") else 100.0
        cp = (scale * ie @ cat_emb.T).softmax(-1)[0]
        bp = (scale * ie @ br_emb.T).softmax(-1)[0]
        ci, bi = int(cp.argmax()), int(bp.argmax())
        out[f] = {"category": cat_names[ci], "cat_p": round(float(cp[ci]), 3),
                  "cat2": cat_names[int(cp.topk(2).indices[1])], "cat2_p": round(float(cp.topk(2).values[1]), 3),
                  "brand": BRANDS[bi], "brand_p": round(float(bp[bi]), 3)}
    return out, text_s, per


candidates = [("ViT-B-32", "openai"), ("ViT-B-16-SigLIP", "webli"), ("ViT-L-14", "openai")]
for arch, tag in candidates:
    name = f"{arch}/{tag}"
    try:
        t0 = time.time()
        model, _, preprocess = open_clip.create_model_and_transforms(arch, pretrained=tag, cache_dir=os.environ["OPENCLIP_CACHE_DIR"])
        model.eval(); tokenizer = open_clip.get_tokenizer(arch)
        load_s = time.time() - t0
        out, text_s, per = zero_shot(model, tokenizer, preprocess, name)
        brand_ref = [(f, ocr[f]["brand_hits"]) for f in sample if f in anchored]
        brand_ok = sum(1 for f, b in brand_ref if out[f]["brand"] == b)
        results["models"][name] = {"load_s": round(load_s, 1), "text_s": round(text_s, 1),
            "s_per_image": round(sum(per) / len(per), 3), "brand_acc_on_ocr_refs": f"{brand_ok}/{len(brand_ref)}",
            "mean_cat_p": round(sum(o["cat_p"] for o in out.values()) / len(out), 3), "predictions": out}
        print(f"{name:24s} load {load_s:5.1f}s  {sum(per)/len(per):.3f}s/img  brand(OCR refs) {brand_ok}/{len(brand_ref)}  mean cat conf {results['models'][name]['mean_cat_p']}")
        del model
    except Exception as e:
        results["models"][name] = {"error": str(e)}
        print(f"{name}: ERROR {e}")

# Agreement between the CLIP-family models on the category
names = [n for n in results["models"] if "predictions" in results["models"][n]]
agree = {}
for i in range(len(names)):
    for j in range(i + 1, len(names)):
        a, b = results["models"][names[i]]["predictions"], results["models"][names[j]]["predictions"]
        agree[f"{names[i]} vs {names[j]}"] = f"{sum(1 for f in sample if a[f]['category'] == b[f]['category'])}/{len(sample)}"
results["category_agreement"] = agree
print("category agreement:", agree)

# DINOv2-small (grouping embeddings): speed only
try:
    from transformers import AutoImageProcessor, AutoModel
    t0 = time.time(); proc = AutoImageProcessor.from_pretrained("facebook/dinov2-small"); dm = AutoModel.from_pretrained("facebook/dinov2-small").eval()
    load_s = time.time() - t0; per = []
    for f in sample:
        t1 = time.time()
        with torch.no_grad():
            dm(**proc(images=imgs[f], return_tensors="pt"))
        per.append(time.time() - t1)
    results["models"]["dinov2-small"] = {"load_s": round(load_s, 1), "s_per_image": round(sum(per) / len(per), 3)}
    print(f"dinov2-small             load {load_s:5.1f}s  {sum(per)/len(per):.3f}s/img")
except Exception as e:
    results["models"]["dinov2-small"] = {"error": str(e)}; print("dinov2-small: ERROR", e)

# Florence-2-base (small vision-language model: captions) on 5 images: speed + sample captions
try:
    from transformers import AutoProcessor, AutoModelForCausalLM
    t0 = time.time()
    fp = AutoProcessor.from_pretrained("microsoft/Florence-2-base", trust_remote_code=True)
    fm = AutoModelForCausalLM.from_pretrained("microsoft/Florence-2-base", trust_remote_code=True, torch_dtype=torch.float32).eval()
    load_s = time.time() - t0; per, caps = [], {}
    for f in sample[:5]:
        t1 = time.time()
        with torch.no_grad():
            inp = fp(text="<MORE_DETAILED_CAPTION>", images=imgs[f], return_tensors="pt")
            ids = fm.generate(input_ids=inp["input_ids"], pixel_values=inp["pixel_values"], max_new_tokens=80, num_beams=1)
        caps[f] = fp.batch_decode(ids, skip_special_tokens=True)[0]
        per.append(time.time() - t1)
    results["models"]["florence-2-base"] = {"load_s": round(load_s, 1), "s_per_image": round(sum(per) / len(per), 2), "captions": caps}
    print(f"florence-2-base          load {load_s:5.1f}s  {sum(per)/len(per):.2f}s/img")
except Exception as e:
    results["models"]["florence-2-base"] = {"error": str(e)[:300]}; print("florence-2-base: ERROR", str(e)[:300])

save_json("benchmark.json", results)
print("saved reports/benchmark.json")
