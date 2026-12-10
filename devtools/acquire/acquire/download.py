"""Original-photo download, local storage layout, duplicate detection and per-product reports.

Layout: <library>/<supplier>/<brand>/<category>/<ext id>-<title>/
          images/NNN_<original name>      the original files, byte-for-byte as served
          product-info.json               extracted fields + every source URL
          source-url.txt                  album/listing URL
          download-report.json            per-image status, sha256, size, errors
Interrupted downloads resume: finished files are verified by sha256 and skipped, partial '.part' files are redone.
"""
import hashlib, json, mimetypes, os, re, shutil, threading, time
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urlsplit

from .adapters.base import ImageRef
from .net import Blocked

RESERVED = {"con", "prn", "aux", "nul", *(f"com{i}" for i in range(1, 10)), *(f"lpt{i}" for i in range(1, 10))}
CT_EXT = {"image/jpeg": ".jpg", "image/png": ".png", "image/webp": ".webp", "image/gif": ".gif",
          "image/avif": ".avif", "image/bmp": ".bmp", "image/tiff": ".tif", "image/heic": ".heic"}


def safe_name(s, maxlen=60, default="unknown"):
    s = re.sub(r'[<>:"/\\|?*\x00-\x1f]+', " ", str(s or "")).strip()
    s = re.sub(r"\s+", " ", s).strip(" .")
    s = s[:maxlen].rstrip(" .")
    if not s:
        s = default
    if s.split(".")[0].lower() in RESERVED:
        s = "_" + s
    return s


def product_dir(ctx, p):
    fields = json.loads(p["fields"] or "{}") if isinstance(p["fields"], str) else (p["fields"] or {})
    parts = [ctx.library, safe_name(p["supplier"]), safe_name(fields.get("brand") or "Unknown brand"),
             safe_name(p["category_name"] or "Uncategorised"),
             safe_name(leaf if (leaf := p["ext_id"].rstrip("/").split("/")[-1]) == (p["title"] or "") else
                       f"{safe_name(leaf, 40)}-{p['title'] or 'untitled'}", 80)]
    return os.path.join(*parts)


def dhash(path):
    try:
        from PIL import Image
        im = Image.open(path).convert("L").resize((9, 8))
        px = list(im.getdata())
        bits = "".join("1" if px[r * 9 + c] > px[r * 9 + c + 1] else "0" for r in range(8) for c in range(8))
        return f"{int(bits, 2):016x}"
    except Exception:
        return None


def hamming(a, b):
    return bin(int(a, 16) ^ int(b, 16)).count("1")


class Downloader:
    def __init__(self, ctx):
        self.ctx = ctx
        self.db = ctx.db
        self.workers = max(1, int(ctx.cfg.get("download_workers", 3)))
        self.max_attempts = int(ctx.cfg.get("max_image_attempts", 5))
        self.stop = threading.Event()
        self.blocked = None

    def ensure_dir(self, p):
        d = p["dir"]
        if not d:
            d = product_dir(self.ctx, p)
            base, i = d, 2
            while self.db.one("SELECT id FROM products WHERE dir=? AND id<>?", (d, p["id"])):
                d, i = f"{base} ({i})", i + 1
            self.db.x("UPDATE products SET dir=? WHERE id=?", (d, p["id"]))
        os.makedirs(os.path.join(d, "images"), exist_ok=True)
        return d

    def _one(self, adapter, pdir, img):
        if self.stop.is_set():
            return
        images_dir = os.path.join(pdir, "images")
        if img["status"] in ("ok", "duplicate") and img["path"] and os.path.isfile(img["path"]):
            return
        url_name = os.path.basename(urlsplit(img["url"]).path) if "://" in img["url"] else os.path.basename(img["url"])
        orig = img["orig_name"] or url_name or "photo"
        stem, ext = os.path.splitext(safe_name(orig, 70, "photo"))
        url_ext = os.path.splitext(url_name)[1].lower()
        part = os.path.join(images_dir, f".{img['id']}.part")
        self.db.x("UPDATE images SET status='downloading', attempts=attempts+1 WHERE id=?", (img["id"],))
        try:
            ref = ImageRef(img["url"], img["orig_name"], img["kind"], img["width"], img["height"], img["referer"])
            ctype = (adapter.download(ref, part) or "").split(";")[0].strip().lower()
            size = os.path.getsize(part)
            if size == 0:
                raise IOError("empty file")
            if ctype and not ctype.startswith("image/") and ctype != "application/octet-stream":
                raise IOError(f"not an image (content-type {ctype})")
            # extension: keep the original format; the served file decides when the names disagree
            # keep the original extension unless the served format contradicts it
            orig_ext = (ext or url_ext).lower()
            same_type = ctype and mimetypes.guess_type("x" + orig_ext)[0] == ctype
            ext = orig_ext if (orig_ext and (same_type or not CT_EXT.get(ctype))) else (CT_EXT.get(ctype) or orig_ext or ".jpg")
            final = os.path.join(images_dir, f"{img['position']:03d}_{stem}{ext}")
            h = hashlib.sha256()
            with open(part, "rb") as f:
                for chunk in iter(lambda: f.read(1 << 20), b""):
                    h.update(chunk)
            sha = h.hexdigest()
            same = self.db.one("SELECT id FROM images WHERE product_id=? AND sha256=? AND id<>? AND status='ok'",
                               (img["product_id"], sha, img["id"]))
            if same:  # identical file already stored for this product: keep one copy
                os.remove(part)
                self.db.x("UPDATE images SET status='duplicate', sha256=?, bytes=?, duplicate_of=?, path=NULL, "
                          "selected=0, error=NULL WHERE id=?", (sha, size, same["id"], img["id"]))
                return
            os.replace(part, final)
            other = self.db.one("SELECT id FROM images WHERE sha256=? AND product_id<>? AND status='ok'",
                                (sha, img["product_id"]))
            self.db.x("UPDATE images SET status='ok', path=?, sha256=?, bytes=?, dhash=?, duplicate_of=?, error=NULL "
                      "WHERE id=?", (final, sha, size, dhash(final), other["id"] if other else None, img["id"]))
        except Blocked as e:
            self.blocked = str(e)
            self.stop.set()
            self.db.x("UPDATE images SET status='pending', error=? WHERE id=?", (str(e)[:500], img["id"]))
        except Exception as e:
            self.db.x("UPDATE images SET status='failed', error=? WHERE id=?", (f"{type(e).__name__}: {e}"[:500], img["id"]))
        finally:
            if os.path.exists(part):
                try:
                    os.remove(part)
                except OSError:
                    pass

    def product(self, pid, retry_failed=True):
        p = self.db.one("SELECT * FROM products WHERE id=?", (pid,))
        if not p or p["status"] in ("rejected", "merged"):
            return
        adapter = self.ctx.adapter(p["supplier"])
        pdir = self.ensure_dir(p)
        if p["status"] not in ("approved",):
            self.db.x("UPDATE products SET status='downloading', updated=? WHERE id=?", (time.time(), pid))
        statuses = ("pending", "downloading", "failed") if retry_failed else ("pending", "downloading")
        todo = [i for i in self.db.images(pid) if i["kind"] == "photo" and
                (i["status"] in statuses and i["attempts"] < self.max_attempts or
                 i["status"] == "ok" and not (i["path"] and os.path.isfile(i["path"])))]
        if todo:
            with ThreadPoolExecutor(self.workers) as pool:
                list(pool.map(lambda i: self._one(adapter, pdir, i), todo))
        if not self.stop.is_set():
            self.video_frames(adapter, pid, pdir)
        self.mark_near_duplicates(pid)
        c = self.db.refresh_counts(pid)
        p = self.ctx.db.product(pid)
        if p["status"] not in ("approved", "rejected"):
            status = "pending_review" if c["total"] and not c["failed"] and c["ok"] == c["total"] else \
                ("downloading" if self.blocked else "download_incomplete")
            self.db.x("UPDATE products SET status=? WHERE id=?", (status, pid))
        self.write_reports(pid)
        if c["failed"]:
            self.ctx.log(f"product #{pid}: {c['failed']} of {c['total']} photo(s) failed to download", "warn", pid)

    def video_frames(self, adapter, pid, pdir):
        """Download each product video (original file kept in videos/) and add frames extracted from it to the
        gallery as kind 'video_frame': the sharpest one selected, the others available to choose as featured image."""
        p = self.db.product(pid)
        vids = p["videos"] or []
        if not vids:
            return
        from .video import extract_frames
        vdir = os.path.join(pdir, "videos")
        os.makedirs(vdir, exist_ok=True)
        for n, v in enumerate(vids, 1):
            url = v.get("url") or ""
            done = self.db.q("SELECT id, path FROM images WHERE product_id=? AND kind='video_frame' AND url LIKE ? "
                             "AND status='ok'", (pid, url + "#frame%"))
            if done and all(d["path"] and os.path.isfile(d["path"]) for d in done):
                continue
            raw = v.get("orig_name") or os.path.basename(urlsplit(url).path if "://" in url else url) or f"video{n}.mp4"
            name = safe_name(raw, 70, f"video{n}.mp4")
            vpath = os.path.join(vdir, f"V{n:02d}_{name}")
            try:
                if not os.path.isfile(vpath):
                    part = vpath + ".part"
                    adapter.download(ImageRef(url, name, "video", referer=v.get("referer")), part)
                    os.replace(part, vpath)
                r = extract_frames(vpath, os.path.join(vdir, f"V{n:02d}_frames"), "frame", cfg=self.ctx.cfg)
                stem = os.path.splitext(name)[0]
                for i, f in enumerate(r["frames"], 1):
                    sec = os.path.splitext(f)[0].rsplit("_", 1)[-1]
                    dest = os.path.join(pdir, "images", f"V{n:02d}_{stem}_frame{i}_{sec}.jpg")
                    shutil.copyfile(f, dest)
                    with open(dest, "rb") as fh:
                        data = fh.read()
                    self.db.x("""INSERT INTO images(product_id,position,url,referer,orig_name,kind,width,height,path,
                                 sha256,bytes,status,selected) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)
                                 ON CONFLICT(product_id,url) DO UPDATE SET path=excluded.path, sha256=excluded.sha256,
                                 bytes=excluded.bytes, status='ok', error=NULL""",
                              (pid, 1000 + n * 10 + i, f"{url}#frame{i}", v.get("referer"),
                               f"{name} - frame at {sec}", "video_frame", r["width"], r["height"], dest,
                               hashlib.sha256(data).hexdigest(), len(data), "ok", 1 if f == r["thumb"] else 0))
                shutil.rmtree(os.path.join(vdir, f"V{n:02d}_frames"), ignore_errors=True)
            except Blocked as e:
                self.blocked = str(e)
                self.stop.set()
                return
            except Exception as e:
                self.ctx.log(f"product #{pid}: video {name}: {type(e).__name__}: {e}", "warn", pid)
                if os.path.exists(vpath + ".part"):
                    os.remove(vpath + ".part")

    def mark_near_duplicates(self, pid, max_bits=2):
        imgs = [i for i in self.db.images(pid) if i["status"] == "ok" and i["dhash"]]
        for i, a in enumerate(imgs):
            for b in imgs[:i]:
                if hamming(a["dhash"], b["dhash"]) <= max_bits:
                    self.db.x("UPDATE images SET near_duplicate_of=? WHERE id=?", (b["id"], a["id"]))
                    break

    def write_reports(self, pid):
        p = self.db.product(pid)
        if not p or not p["dir"]:
            return
        imgs = self.db.images(pid)
        os.makedirs(p["dir"], exist_ok=True)
        info = {
            "product_id": p["id"], "supplier": p["supplier"], "supplier_product_id": p["ext_id"],
            "listing_url": p["url"], "album_url": p["url"],
            "title": p["title"], "description": p["description"], "source_category": p["category_name"],
            "extracted_fields": p["fields"], "user_edits": p["edits"],
            "status": p["status"], "match": {"class": p["match_class"], "text": p["text_class"],
                                             "image": p["image_class"], "text_score": p["text_score"],
                                             "image_score": p["image_score"], "detail": p["match_detail"]},
            "image_urls": [i["url"].split("#dup-")[0] for i in imgs if i["kind"] == "photo"],
            "merged_into": p.get("merged_into"),
            "combined_from": [{"product_id": m["id"], "supplier_product_id": m["ext_id"], "url": m["url"],
                               "title": m["title"]} for m in self.db.q(
                "SELECT id, ext_id, url, title FROM products WHERE merged_into=? ORDER BY id", (pid,))],
            "video_urls": [v.get("url") for v in p["videos"]],
            "video_files": sorted(os.listdir(os.path.join(p["dir"], "videos")))
            if os.path.isdir(os.path.join(p["dir"], "videos")) else [],
            "written": time.strftime("%Y-%m-%dT%H:%M:%S"),
        }
        report = {
            "product_id": p["id"], "complete": bool(p["image_total"]) and p["image_ok"] == p["image_total"],
            "photos_expected": p["image_total"], "photos_ok": p["image_ok"], "photos_failed": p["image_failed"],
            "images": [{k: i[k] for k in ("position", "url", "orig_name", "status", "path", "sha256", "bytes",
                                          "width", "height", "error", "attempts", "duplicate_of", "near_duplicate_of",
                                          "source_product_id")}
                       for i in imgs],
            "written": info["written"],
        }
        for name, obj in (("product-info.json", info), ("download-report.json", report)):
            tmp = os.path.join(p["dir"], name + ".tmp")
            with open(tmp, "w", encoding="utf-8") as f:
                json.dump(obj, f, ensure_ascii=False, indent=2)
            os.replace(tmp, os.path.join(p["dir"], name))
        with open(os.path.join(p["dir"], "source-url.txt"), "w", encoding="utf-8") as f:
            f.write(p["url"] + "\n")
