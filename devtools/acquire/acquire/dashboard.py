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
from . import store_export as SE  # noqa: E402

STORE_KEYS = {"name", "brand", "main_category", "model", "color", "material", "regular_price", "sale_price",
              "description", "weight_kg", "pkg_length", "pkg_width", "pkg_height", "stock_status", "stock_quantity",
              "sku", "bag_width", "bag_height", "bag_depth", "strap_drop", "includes", "availability",
              "facts_confirmed", "photos_checked", "variation_attribute", "variations"}
VAR_KEYS = {"value", "image_id", "regular_price", "sale_price", "stock_status"}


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
    if with_images:
        sc = SE.store_cfg(Handler.ctx)
        st = SE.listing(db, p, sc)
        ordered = SE.photos(db, p["id"])
        out["store"] = st
        out["store_issues"] = SE.validate(db, p, sc, st, ordered)
        out["store_order"] = [i["id"] for i in ordered]
        out["store_options"] = {"brands": list(sc["brands"]), "categories": list(sc["categories"]),
                                "roles": SE.ROLES, "price_ranges": sc["price_ranges"]}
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
                                             "near_duplicate_of", "similarity", "source_product_id", "kind",
                                             "role", "sort")} |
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
        self.send_header("Cache-Control", "no-store" if ctype.startswith(("application/json", "text/html")) else "max-age=3600")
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
            if u.path == "/api/refruns":
                return self.send(200, db.q(
                    "SELECT r.id, r.name, r.kind, r.status, r.created, COUNT(rr.ref_id) refs FROM runs r "
                    "JOIN run_refs rr ON rr.run_id=r.id GROUP BY r.id ORDER BY r.id DESC"))
            if u.path == "/api/refs":
                return self.send(200, self.refs_view(qs))
            m = re.fullmatch(r"/refmedia/(\d+)", u.path)
            if m:
                ri = db.one("SELECT path FROM ref_images WHERE id=?", (int(m.group(1)),))
                path = ri and ri["path"]
                root = os.path.abspath(os.path.join(self.ctx.library, "_refs")) + os.sep
                if not path or not os.path.isfile(path) or not os.path.abspath(path).startswith(root):
                    return self.send(404, {"error": "no file"})
                with open(path, "rb") as f:
                    return self.send(200, f.read(), mimetypes.guess_type(path)[0] or "application/octet-stream")
            m = re.fullmatch(r"/exports/([A-Za-z0-9_-]+)/products\.json", u.path)
            if m:
                path = os.path.join(self.ctx.library, "exports", m.group(1), "products.json")
                if not os.path.isfile(path):
                    return self.send(404, {"error": "no such export"})
                with open(path, "rb") as f:
                    return self.send(200, f.read(), "application/json; charset=utf-8",
                                     {"Content-Disposition": f'attachment; filename="{m.group(1)}-products.json"'})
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
                    if st == "approved" and not db.one("SELECT 1 FROM images WHERE product_id=? AND status='ok' "
                                                       "AND selected=1", (pid,)):
                        return self.send(400, {"error": "select at least one downloaded photo before approving"})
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
                if "role" in data:
                    role = data["role"] or None
                    if role and role not in SE.ROLES:
                        return self.send(400, {"error": f"role must be one of {SE.ROLES}"})
                    db.x("UPDATE images SET role=? WHERE id=?", (role, iid))
                    if role == "front" and im["status"] == "ok":  # the front photo is the main image
                        db.x("UPDATE images SET featured=0 WHERE product_id=?", (im["product_id"],))
                        db.x("UPDATE images SET featured=1, selected=1 WHERE id=?", (iid,))
                if data.get("move") in (-1, 1):
                    order = [r["id"] for r in db.q(
                        "SELECT id FROM images WHERE product_id=? ORDER BY featured DESC, COALESCE(sort, position), "
                        "position, id", (im["product_id"],))]
                    i = order.index(iid)
                    j = i + int(data["move"])
                    if 0 <= j < len(order):
                        order[i], order[j] = order[j], order[i]
                        for n, x in enumerate(order):
                            db.x("UPDATE images SET sort=? WHERE id=?", (n * 10, x))
                        if j == 0 or i == 0:  # moving into/out of first place changes the main image
                            db.x("UPDATE images SET featured=0 WHERE product_id=?", (im["product_id"],))
                            db.x("UPDATE images SET featured=1, selected=1 WHERE id=?", (order[0],))
                if data.get("featured"):
                    if im["status"] != "ok":
                        return self.send(400, {"error": "only a downloaded photo can be featured"})
                    db.x("UPDATE images SET featured=0 WHERE product_id=?", (im["product_id"],))
                    db.x("UPDATE images SET featured=1, selected=1 WHERE id=?", (iid,))
                db.x("UPDATE products SET updated=? WHERE id=?", (time.time(), im["product_id"]))
                self.write_info(im["product_id"])
                return self.send(200, product_view(db, db.product(im["product_id"]), True))
            if u.path == "/api/export/store":
                path, doc = SE.export_approved(self.ctx)
                name = os.path.basename(os.path.dirname(path))
                return self.send(200, {"path": path, "download": f"/exports/{name}/products.json",
                                       "count": doc["count"], "ready": doc["ready"],
                                       "products": [{"library_id": x["library_id"], "name": x["name"], "sku": x["sku"],
                                                     "ready": x["ready"],
                                                     "errors": sum(i["level"] == "error" for i in x["issues"]),
                                                     "warnings": sum(i["level"] == "warning" for i in x["issues"])}
                                                    for x in doc["products"]]})
            m = re.fullmatch(r"/api/products/(\d+)/store", u.path)
            if m:
                pid = int(m.group(1))
                p = db.product(pid)
                if not p:
                    return self.send(404, {"error": "not found"})
                if p["status"] == "merged":
                    return self.send(400, {"error": f"combined into #{p['merged_into']}; edit that one"})
                edits = dict(p["edits"] or {})
                st = dict(edits.get("store") or {})
                for k, v in (data.get("store") or {}).items():
                    if k not in STORE_KEYS:
                        continue
                    if k == "variations":
                        v = [{kk: vv for kk, vv in (x or {}).items() if kk in VAR_KEYS} for x in (v or [])][:30]
                    elif k == "includes":
                        v = [str(x).strip() for x in (v or []) if str(x).strip()][:10]
                    elif k in ("facts_confirmed", "photos_checked"):
                        v = bool(v)
                    elif isinstance(v, str):
                        v = v.strip()
                    if v in ("", None, []) and k not in ("facts_confirmed", "photos_checked"):
                        st.pop(k, None)
                    else:
                        st[k] = v
                if st.get("sku"):
                    sc = SE.store_cfg(self.ctx)
                    if st["sku"] in SE.all_taken_skus(db, sc, pid):
                        return self.send(400, {"error": f"SKU {st['sku']} is already used"})
                edits["store"] = st
                db.x("UPDATE products SET edits=?, updated=? WHERE id=?",
                     (json.dumps(edits, ensure_ascii=False), time.time(), pid))
                self.write_info(pid)
                return self.send(200, product_view(db, db.product(pid), True))
            m = re.fullmatch(r"/api/products/(\d+)/suggest", u.path)
            if m:
                p = db.product(int(m.group(1)))
                sc = SE.store_cfg(self.ctx)
                st = dict(SE.listing(db, p, sc), **{k: v for k, v in (data.get("store") or {}).items() if k in STORE_KEYS})
                what = data.get("what")
                if what == "name":
                    return self.send(200, {"text": SE.suggest_name(st, p)})
                if what == "description":
                    return self.send(200, {"text": SE.draft_description(st)})
                if what == "sku":
                    return self.send(200, {"text": SE.propose_sku(db, p["id"], st, sc, SE.all_taken_skus(db, sc, p["id"]))})
                return self.send(400, {"error": "what must be name, description or sku"})
            if u.path == "/api/merge":
                main_id = merge_products(self.ctx, data.get("ids") or [], data.get("main"))
                return self.send(200, product_view(db, db.product(main_id), True))
            m = re.fullmatch(r"/api/refs/(\d+)", u.path)
            if m:
                rid = int(m.group(1))
                ri = db.one("SELECT path FROM ref_images WHERE id=? AND ref_id=?", (int(data.get("thumb_image_id") or 0), rid))
                if not ri:
                    return self.send(400, {"error": "pick one of this reference's own frames"})
                db.x("UPDATE refs SET thumb=? WHERE id=?", (ri["path"], rid))
                return self.send(200, {"ok": True})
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

    def refs_view(self, qs):
        db = self.ctx.db
        run = qs.get("run")
        if not run:
            r = db.one("SELECT MAX(run_id) m FROM run_refs")
            run = r and r["m"]
        if not run:
            return {"run": None, "refs": []}
        run = int(run)
        floor = float(qs.get("min") or self.ctx.cfg.get("vision", {}).get("uncertain", 0.65))
        limit = int(qs.get("limit") or 40)
        out = []
        for ref in db.q("SELECT f.* FROM refs f JOIN run_refs rr ON rr.ref_id=f.id WHERE rr.run_id=? ORDER BY f.name",
                        (run,)):
            imgs = db.q("SELECT id, path FROM ref_images WHERE ref_id=? ORDER BY id", (ref["id"],))
            thumb = next((i["id"] for i in imgs if i["path"] == ref["thumb"]), imgs[0]["id"] if imgs else None)
            rows = db.q("""SELECT s.product_id, s.score, s.image_id FROM ref_scores s JOIN products p ON p.id=s.product_id
                           WHERE s.run_id=? AND s.ref_id=? AND s.score>=? AND p.status<>'merged'
                           ORDER BY s.score DESC LIMIT ?""", (run, ref["id"], floor, limit))
            matches = []
            for r in rows:
                pv = product_view(db, db.product(r["product_id"]))
                matches.append({"id": pv["id"], "title": pv["values"]["title"], "status": pv["status"],
                                "match_class": pv["match_class"], "score": r["score"], "image": r["image_id"],
                                "photos": pv["image_ok"], "brand": pv["values"]["brand"]})
            out.append({"id": ref["id"], "name": ref["name"], "kind": ref["kind"], "thumb": thumb,
                        "frames": [i["id"] for i in imgs] if ref["kind"] == "video" else [],
                        "duration": ref["duration"], "best": matches[0]["score"] if matches else None,
                        "matches": matches})
        order = qs.get("order", "best")
        if order == "best":
            out.sort(key=lambda r: (r["best"] is None, -(r["best"] or 0)))
        return {"run": run, "floor": floor, "refs": out}

    def write_info(self, pid):
        from .download import Downloader
        try:
            Downloader(self.ctx).write_reports(pid)
        except OSError:
            pass

    def export(self, qs):
        db = self.ctx.db
        if qs.get("format") != "csv":  # JSON export = store export: APPROVED products only
            path, doc = SE.export_approved(self.ctx)
            return self.send(200, doc, extra={"Content-Disposition": 'attachment; filename="products.json"'})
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
