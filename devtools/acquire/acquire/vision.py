"""Image similarity with the models already cached on this machine (CPU, offline; no image leaves the PC).

sim = 0.55 * DINOv2 cosine (shape/texture) + 0.45 * rescaled SigLIP cosine (appearance), the metric calibrated for
the earlier handbag work (devtools/catalog/ai/simlib.py): >= ~0.75 usually the same item, < ~0.70 often different.
"""
import hashlib, io, os

import numpy as np

MODELS = os.environ.get("ACQUIRE_MODELS", r"C:\devstack\ai\models")
os.environ.setdefault("HF_HOME", os.path.join(MODELS, "hf"))
os.environ.setdefault("TORCH_HOME", os.path.join(MODELS, "torch"))
os.environ.setdefault("OPENCLIP_CACHE_DIR", os.path.join(MODELS, "open_clip"))
os.environ.setdefault("HF_HUB_OFFLINE", "1")
os.environ.setdefault("TRANSFORMERS_OFFLINE", "1")


def similarity(a, b):
    (ca, da), (cb, db) = a, b
    return float(0.55 * float(da @ db) + 0.45 * float(np.clip((float(ca @ cb) - 0.4) / 0.6, 0, 1)))


class Vision:
    def __init__(self, ctx):
        self.ctx = ctx
        self.th = ctx.cfg.get("vision", {"confirmed": 0.80, "potential": 0.72, "uncertain": 0.65})
        self._loaded = False
        self.refs = []  # [(ref_id, path, (clip, dino))]

    def _load(self):
        if self._loaded:
            return
        self.ctx.log("loading image models (SigLIP + DINOv2, local cache)")
        import torch, open_clip
        from transformers import AutoImageProcessor, AutoModel
        torch.set_num_threads(max(1, (os.cpu_count() or 2) - 1))
        self.torch = torch
        self.clip, _, self.pre = open_clip.create_model_and_transforms(
            "ViT-B-16-SigLIP", pretrained="webli", cache_dir=os.environ["OPENCLIP_CACHE_DIR"])
        self.clip.eval()
        self.dproc = AutoImageProcessor.from_pretrained("facebook/dinov2-small")
        self.dino = AutoModel.from_pretrained("facebook/dinov2-small").eval()
        self._loaded = True

    def embed_bytes(self, data):
        key = hashlib.sha256(data).hexdigest()
        row = self.ctx.db.one("SELECT clip, dino FROM embeddings WHERE key=?", (key,))
        if row:
            return np.frombuffer(row["clip"], dtype=np.float32), np.frombuffer(row["dino"], dtype=np.float32)
        from PIL import Image
        self._load()
        im = Image.open(io.BytesIO(data)).convert("RGB")
        torch = self.torch
        with torch.no_grad():
            c = self.clip.encode_image(self.pre(im).unsqueeze(0))[0]
            c = (c / c.norm()).numpy().astype(np.float32)
            o = self.dino(**self.dproc(images=im, return_tensors="pt"))
            d = torch.cat([o.last_hidden_state[:, 0], o.last_hidden_state[:, 1:].mean(1)], -1)[0]
            d = (d / d.norm()).numpy().astype(np.float32)
        self.ctx.db.x("INSERT OR REPLACE INTO embeddings(key,clip,dino) VALUES(?,?,?)", (key, c.tobytes(), d.tobytes()))
        return c, d

    def embed_file(self, path):
        with open(path, "rb") as f:
            return self.embed_bytes(f.read())

    def set_references(self, items):
        """items: [(ref_id, [image paths])] - a video reference contributes all its frames."""
        self.refs = [(rid, p, self.embed_file(p)) for rid, paths in items for p in paths]
        if self.refs:
            self.ctx.log(f"{len(items)} reference item(s), {len(self.refs)} reference image(s) embedded")

    def scores(self, emb):
        """-> {ref_id: best similarity over that reference's images}"""
        out = {}
        for rid, _, e in self.refs:
            s = similarity(emb, e)
            if s > out.get(rid, -1):
                out[rid] = s
        return out

    def best(self, emb):
        """-> (score, ref_id) of the closest reference item."""
        sc = self.scores(emb)
        if not sc:
            return None, None
        rid = max(sc, key=sc.get)
        return sc[rid], rid

    def embed_url(self, url, fetch):
        """Cover embeddings are cached by URL so later searches with new references need no new request."""
        row = self.ctx.db.one("SELECT e.clip, e.dino FROM cover_cache c JOIN embeddings e ON e.key=c.key WHERE c.url=?",
                              (url,))
        if row:
            return np.frombuffer(row["clip"], dtype=np.float32), np.frombuffer(row["dino"], dtype=np.float32)
        data = fetch()
        emb = self.embed_bytes(data)
        self.ctx.db.x("INSERT OR REPLACE INTO cover_cache(url,key) VALUES(?,?)", (url, hashlib.sha256(data).hexdigest()))
        return emb
