"""Local review dashboard (http://127.0.0.1:8765). Binds to localhost only; serves photos by database id, never by a
path taken from the request. Approve/reject only change the local status; there is no upload or publish action."""
import csv, io, json, mimetypes, os, re, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlsplit

STATIC = os.path.join(os.path.dirname(os.path.abspath(__file__)), "static")
EDITABLE = ("title", "brand", "category", "product_type", "model", "sku", "color", "material", "dimensions",
            "price", "description", "notes")
REVIEW_STATUSES = ("pending_review", "approved", "rejected")

from .merge import merge_products, merged_sources, split_product  # noqa: E402


def product_view(db, p, with_images=False):
    edits = p["edits"] or {}
    f = p["fields"] or {}
    def val(k):
        if k in edits:
            return edits[k]
        if k == "title":
            return p["title"]
        v = f.get(k)
        return ", ".join(v) if isinstance(v, list) else v
    out = {k: p[k] for k in ("id", "supplier", "ext_id", "url", "status", "match_class", "text_class", "image_class",
                             "text_score", "image_score", "image_total", "image_ok", "image_failed", "category_name",
                             "dir", "created", "updated", "reviewed")}
    out["values"] = {k: val(k) for k in EDITABLE}
    out["source"] = {"title": p["title"], "description": p["description"], "fields": f}
    out["edited"] = sorted(edits.keys())
    out["match_detail"] = p["match_detail"]
    out["videos"] = len(p["videos"] or [])
    out["merged_into"] = p.get("merged_into")
    out["merged_from"] = merged_sources(db, p["id"])
    imgs = db.images(p["id"])
    ok_sel = [i for i in imgs if i["status"] == "ok" and i["selected"]]
    feat = next((i for i in imgs if i["featured"] and i["status"] == "ok"), None) or \
        max((i for i in ok_sel if i["similarity"] is not None), key=lambda i: i["similarity"], default=None) or \
        next(iter(ok_sel), None) or \
        next((i for i in imgs if i["status"] == "ok"), None)
    out["thumb"] = feat["id"] if feat else None
    out["selected_count"] = sum(1 for i in imgs if i["selected"] and i["status"] == "ok")
    if with_images:
        out["images"] = [{k: i[k] for k in ("id", "position", "url", "orig_name", "status", "error", "width", "height",
                                             "bytes", "sha256", "selected", "featured", "duplicate_of",
                                             "near_duplicate_of", "similarity", "source_product_id")} |
                         {"file": os.path.basename(i["path"]) if i["path"] else None} for i in imgs]
    return out


class Handler(BaseHTTPRequestHandler):
    ctx = None
    server_version = "acquire-dashboard"

    def log_message(self, fmt, *args):
        pass

    # ---- plumbing -------------------------------------------------------------------------------------
    def send(self, code, body, ctype="application/json; charset=utf-8", extra=None):
        if isinstance(body, (dict, list)):
            body = json.dumps(body, ensure_ascii=False, default=str).encode("utf-8")
        elif isinstance(body, str):
            body = body.encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", ctype)
        self.send_header("Content-Length", str(len(body)))
        self.send_header("X-Content-Type-Options", "nosniff")
        self.send_header("Cache-Control", "no-store" if ctype.startswith("application/json") else "max-age=3600")
        for k, v in (extra or {}).items():
            self.send_header(k, v)
        self.end_headers()
        self.wfile.write(body)

    def local_request(self):
        host = (self.headers.get("Host") or "").split(":")[0]
        origin = self.headers.get("Origin")
        ok_host = host in ("127.0.0.1", "localhost")
        ok_origin = origin is None or re.match(r"^http://(127\.0\.0\.1|localhost):\d+$", origin)
        return ok_host and ok_origin

    def body(self):
        n = int(self.headers.get("Content-Length") or 0)
        if n > 2_000_000:
            raise ValueError("request too large")
        if "application/json" not in (self.headers.get("Content-Type") or ""):
            raise ValueError("JSON body required")
        return json.loads(self.rfile.read(n) or b"{}")

    # ---- routes ---------------------------------------------------------------------------------------
    def do_GET(self):
        if not self.local_request():
            return self.send(403, {"error": "local access only"})
        u = urlsplit(self.path)
        qs = {k: v[0] for k, v in parse_qs(u.query).items()}
        db = self.ctx.db
        try:
            if u.path in ("/", "/index.html"):
                with open(os.path.join(STATIC, "index.html"), "rb") as f:
                    return self.send(200, f.read(), "text/html; charset=utf-8")
            if u.path == "/api/summary":
                st = db.q("SELECT status, COUNT(*) n FROM products GROUP BY status")
                mc = db.q("SELECT match_class, COUNT(*) n FROM products GROUP BY match_class")
                runs = db.q("SELECT id, kind, name, status, created, updated, stats, error, criteria FROM runs "
                            "ORDER BY id DESC LIMIT 50")
                sup = db.q("SELECT DISTINCT supplier FROM products ORDER BY 1")
                return self.send(200, {"status": st, "match": mc, "runs": runs, "suppliers": [s["supplier"] for s in sup],
                                       "library": self.ctx.library})
            if u.path == "/api/products":
                where, args = ["1=1"], []
                for col in ("status", "match_class", "supplier"):
                    if qs.get(col):
                        where.append(f"p.{col}=?"); args.append(qs[col])
                if not qs.get("status"):
                    where.append("p.status<>'merged'")  # combined into another product: shown only on request
                if qs.get("run"):
                    where.append("p.id IN (SELECT product_id FROM run_products WHERE run_id=?)"); args.append(qs["run"])
                if qs.get("q"):
                    where.append("(p.title LIKE ? OR p.description LIKE ? OR p.edits LIKE ? OR p.category_name LIKE ? "
                                 "OR p.ext_id LIKE ?)")
                    args += [f"%{qs['q']}%"] * 5
                order = {"score": "COALESCE(p.image_score,0)+COALESCE(p.text_score,0) DESC",
                         "new": "p.id DESC", "old": "p.id"}.get(qs.get("sort"), "p.id DESC")
                rows = db.q(f"SELECT p.id FROM products p WHERE {' AND '.join(where)} ORDER BY {order} LIMIT 2000", args)
                return self.send(200, [product_view(db, db.product(r["id"])) for r in rows])
            m = re.fullmatch(r"/api/products/(\d+)", u.path)
            if m:
                p = db.product(int(m.group(1)))
                return self.send(200, product_view(db, p, True)) if p else self.send(404, {"error": "not found"})
            m = re.fullmatch(r"/media/(\d+)", u.path)
            if m:
                im = db.one("SELECT path FROM images WHERE id=?", (int(m.group(1)),))
                path = im and im["path"]
                if not path or not os.path.isfile(path) or \
                        not os.path.abspath(path).startswith(os.path.abspath(self.ctx.library) + os.sep):
                    return self.send(404, {"error": "no file"})
                with open(path, "rb") as f:
                    return self.send(200, f.read(), mimetypes.guess_type(path)[0] or "application/octet-stream")
            if u.path == "/api/export":
                return self.export(qs)
            return self.send(404, {"error": "not found"})
        except Exception as e:
            return self.send(500, {"error": f"{type(e).__name__}: {e}"})

    def do_POST(self):
        if not self.local_request():
            return self.send(403, {"error": "local access only"})
        u = urlsplit(self.path)
        db = self.ctx.db
        try:
            data = self.body()
            m = re.fullmatch(r"/api/products/(\d+)", u.path)
            if m:
                pid = int(m.group(1))
                p = db.product(pid)
                if not p:
                    return self.send(404, {"error": "not found"})
                if p["status"] == "merged":
                    return self.send(400, {"error": f"this product was combined into #{p['merged_into']}; edit that one"})
                edits = dict(p["edits"] or {})
                for k, v in (data.get("values") or {}).items():
                    if k not in EDITABLE:
                        continue
                    v = (v or "").strip() if isinstance(v, str) else v
                    src = p["title"] if k == "title" else p["fields"].get(k)
                    src = ", ".join(src) if isinstance(src, list) else src
                    if v == (src or ""):
                        edits.pop(k, None)  # back to the supplier value
                    else:
                        edits[k] = v
                sets, args = ["edits=?", "updated=?"], [json.dumps(edits, ensure_ascii=False), time.time()]
                st = data.get("status")
                if st:
                    if st not in REVIEW_STATUSES:
                        return self.send(400, {"error": f"status must be one of {REVIEW_STATUSES}"})
                    if st == "approved" and p["image_ok"] == 0:
                        return self.send(400, {"error": "a product without downloaded photos cannot be approved"})
                    sets += ["status=?", "reviewed=?"]; args += [st, time.time()]
                db.x(f"UPDATE products SET {','.join(sets)} WHERE id=?", (*args, pid))
                self.ctx.log(f"review: product #{pid} saved" + (f", status -> {st}" if st else ""))
                self.write_info(pid)
                return self.send(200, product_view(db, db.product(pid), True))
            m = re.fullmatch(r"/api/images/(\d+)", u.path)
            if m:
                iid = int(m.group(1))
                im = db.one("SELECT * FROM images WHERE id=?", (iid,))
                if not im:
                    return self.send(404, {"error": "not found"})
                if "selected" in data:
                    db.x("UPDATE images SET selected=? WHERE id=?", (1 if data["selected"] else 0, iid))
                    if not data["selected"]:
                        db.x("UPDATE images SET featured=0 WHERE id=?", (iid,))
                if data.get("featured"):
                    if im["status"] != "ok":
                        return self.send(400, {"error": "only a downloaded photo can be featured"})
                    db.x("UPDATE images SET featured=0 WHERE product_id=?", (im["product_id"],))
                    db.x("UPDATE images SET featured=1, selected=1 WHERE id=?", (iid,))
                db.x("UPDATE products SET updated=? WHERE id=?", (time.time(), im["product_id"]))
                self.write_info(im["product_id"])
                return self.send(200, product_view(db, db.product(im["product_id"]), True))
            if u.path == "/api/merge":
                main_id = merge_products(self.ctx, data.get("ids") or [], data.get("main"))
                return self.send(200, product_view(db, db.product(main_id), True))
            m = re.fullmatch(r"/api/products/(\d+)/split", u.path)
            if m:
                ids = split_product(self.ctx, int(m.group(1)))
                return self.send(200, {"ids": ids})
            m = re.fullmatch(r"/api/products/(\d+)/retry", u.path)
            if m:
                from .download import Downloader
                pid = int(m.group(1))
                db.x("UPDATE images SET attempts=0 WHERE product_id=? AND status='failed'", (pid,))
                Downloader(self.ctx).product(pid)
                return self.send(200, product_view(db, db.product(pid), True))
            return self.send(404, {"error": "not found"})
        except ValueError as e:
            return self.send(400, {"error": str(e)})
        except Exception as e:
            return self.send(500, {"error": f"{type(e).__name__}: {e}"})

    def write_info(self, pid):
        from .download import Downloader
        try:
            Downloader(self.ctx).write_reports(pid)
        except OSError:
            pass

    def export(self, qs):
        db = self.ctx.db
        where, args = ["1=1"], []
        if qs.get("status"):
            where.append("status=?"); args.append(qs["status"])
        rows = []
        for r in db.q(f"SELECT id FROM products WHERE {' AND '.join(where)} ORDER BY id", args):
            rows.append(export_row(db, r["id"]))
        if qs.get("format") == "csv":
            buf = io.StringIO()
            cols = list(rows[0].keys()) if rows else ["id"]
            w = csv.DictWriter(buf, cols)
            w.writeheader()
            for r in rows:
                w.writerow({k: "; ".join(map(str, v)) if isinstance(v, list) else v for k, v in r.items()})
            return self.send(200, "﻿" + buf.getvalue(), "text/csv; charset=utf-8",
                             {"Content-Disposition": 'attachment; filename="products.csv"'})
        return self.send(200, rows, extra={"Content-Disposition": 'attachment; filename="products.json"'})


def export_row(db, pid):
    p = db.product(pid)
    v = product_view(db, p, True)
    imgs = [i for i in v["images"] if i["status"] == "ok"]
    sel = [i for i in imgs if i["selected"]]
    feat = next((i for i in sel if i["featured"]), sel[0] if sel else None)
    path = lambda i: db.one("SELECT path FROM images WHERE id=?", (i["id"],))["path"]
    return {"id": p["id"], "status": p["status"], "match_class": p["match_class"], "supplier": p["supplier"],
            "supplier_product_id": p["ext_id"], "source_url": p["url"], **v["values"],
            "photos_downloaded": len(imgs), "photos_selected": len(sel),
            "featured_photo": path(feat) if feat else None,
            "gallery_photos": [path(i) for i in sel if i is not feat],
            "original_image_urls": [i["url"].split("#dup-")[0] for i in v["images"]],
            "combined_from_urls": [m["url"] for m in v["merged_from"]], "folder": p["dir"]}


def serve(ctx, port=8765, open_browser=False):
    Handler.ctx = ctx
    httpd = ThreadingHTTPServer(("127.0.0.1", port), Handler)
    url = f"http://127.0.0.1:{port}/"
    ctx.log(f"review dashboard: {url}  (Ctrl+C to stop)")
    if open_browser:
        import webbrowser
        webbrowser.open(url)
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        httpd.server_close()
