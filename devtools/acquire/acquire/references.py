"""Reference items for image search: photos and videos (a video is represented by frames extracted from it).

Each input file is one reference item (refs table); the images used for matching are the photo itself or the video's
frames (ref_images). Frames and copies live in <library>/_refs/<sha12>/ so the dashboard can show them.
"""
import hashlib, os, shutil

from .criteria import IMG_EXT
from .video import VIDEO_EXT, extract_frames


def _sha(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def expand(paths):
    out = []
    for p in paths:
        if os.path.isdir(p):
            for root, _, files in os.walk(p):
                out += [os.path.join(root, f) for f in sorted(files) if f.lower().endswith(IMG_EXT + VIDEO_EXT)]
        elif os.path.isfile(p):
            out.append(p)
        else:
            raise SystemExit(f"Reference not found: {p}")
    return out


def prepare(ctx, paths):
    """-> list of (ref_id, [image paths]) for every photo/video. Videos are decoded once and cached."""
    db = ctx.db
    items = []
    for src in expand(paths):
        sha = _sha(src)
        row = db.one("SELECT * FROM refs WHERE sha256=?", (sha,))
        if not row:
            folder = os.path.join(ctx.library, "_refs", sha[:12])
            os.makedirs(folder, exist_ok=True)
            name = os.path.basename(src)
            if src.lower().endswith(VIDEO_EXT):
                ctx.log(f"extracting frames from video {name}")
                try:
                    r = extract_frames(src, folder, "frame", cfg=ctx.cfg)
                except RuntimeError as e:
                    ctx.log(f"reference video {name} skipped: {e}", "warn")
                    continue
                rid = db.x("INSERT INTO refs(sha256,source,name,kind,thumb,width,height,duration) VALUES(?,?,?,?,?,?,?,?)",
                           (sha, src, name, "video", r["thumb"], r["width"], r["height"], r["duration"]))
                for f in r["frames"]:
                    db.x("INSERT OR IGNORE INTO ref_images(ref_id,path) VALUES(?,?)", (rid, f))
            else:
                copy = os.path.join(folder, name)
                if not os.path.exists(copy):
                    shutil.copyfile(src, copy)
                try:
                    from PIL import Image
                    w, h = Image.open(copy).size
                except Exception:
                    w = h = None
                rid = db.x("INSERT INTO refs(sha256,source,name,kind,thumb,width,height) VALUES(?,?,?,?,?,?,?)",
                           (sha, src, name, "photo", copy, w, h))
                db.x("INSERT OR IGNORE INTO ref_images(ref_id,path) VALUES(?,?)", (rid, copy))
            row = db.one("SELECT * FROM refs WHERE id=?", (rid,))
        imgs = [r["path"] for r in db.q("SELECT path FROM ref_images WHERE ref_id=? ORDER BY id", (row["id"],))]
        items.append((row["id"], imgs))
    return items
