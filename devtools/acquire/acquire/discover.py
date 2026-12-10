"""Discovery runs: scope -> every catalog page -> match each listing -> open candidates -> queue -> download.

Every listing seen is recorded with its verdict (confirmed / potential / uncertain / no_match / excluded /
not_evaluated), so nothing is dropped silently. Progress is stored per category page; `resume` continues a run.
"""
import json, time

from .adapters.base import Category, Listing
from .criteria import RANK, Criteria, Text, combine, extract_fields, image_class
from .download import Downloader
from .net import Blocked, FetchError


class Discovery:
    def __init__(self, ctx, run_id):
        self.ctx, self.db, self.run_id = ctx, ctx.db, run_id
        run = self.db.one("SELECT * FROM runs WHERE id=?", (run_id,))
        self.run = run
        self.opts = json.loads(run["options"] or "{}")
        self.crit = Criteria(json.loads(run["criteria"] or "{}"), ctx.cfg.get("brand_aliases"))
        self.open_classes = set(self.opts.get("open_classes") or ctx.cfg.get("open_classes"))
        self.download_classes = set(self.opts.get("download_classes") or ctx.cfg.get("download_classes"))
        self.vision = None
        self.stats = json.loads(run["stats"] or "{}")
        ctx.run_id = run_id

    # ---- helpers --------------------------------------------------------------------------------------
    def bump(self, key, n=1):
        self.stats[key] = self.stats.get(key, 0) + n

    def save_stats(self, status=None, error=None):
        self.db.set_run(self.run_id, status=status, stats=self.stats, error=error)

    def image_eval(self, data_fn, url=None):
        if not self.crit.has_images:
            return None, None, None
        try:
            emb = self.vision.embed_url(url, data_fn) if url else self.vision.embed_bytes(data_fn())
        except Blocked:
            raise
        except Exception as e:
            return "not_evaluated", None, f"{type(e).__name__}: {e}"[:200]
        score, ref = self.vision.best(emb)
        return image_class(score, self.vision.th), round(score, 4), ref

    # ---- scope ----------------------------------------------------------------------------------------
    def plan(self, supplier):
        adapter = self.ctx.adapter(supplier)
        scope = self.opts.get("scope", "auto")
        if self.db.one("SELECT 1 FROM crawl WHERE run_id=? AND supplier=?", (self.run_id, supplier)):
            return  # already planned (resume)
        explicit = self.opts.get("categories") or []
        if explicit:
            cats = [adapter.category(c) for c in explicit]
            try:  # use real names / parent info when the menu is available
                known = {c.id: c for c in adapter.categories()}
                cats = [known.get(c.id, c) for c in cats]
            except (FetchError, NotImplementedError):
                pass
        else:
            all_cats = adapter.categories()
            cats = all_cats
            if scope == "auto" and self.crit.scope_terms():
                terms = self.crit.scope_terms()
                hit = {c.id for c in all_cats if any(Text(c.name).has(t) for t in terms)}
                hit |= {c.id for c in all_cats if c.parent_id in hit}
                if hit:
                    cats = [c for c in all_cats if c.id in hit]
                    # a parent whose children are all in scope is crawled through the children only
                    parents = {c.parent_id for c in cats if c.parent_id}
                    cats = [c for c in cats if c.id not in parents] or cats
                    self.ctx.log(f"[{supplier}] auto scope: {len(cats)} of {len(all_cats)} categories match "
                                 f"{', '.join(terms[:6])}")
                else:
                    self.ctx.log(f"[{supplier}] no category name matches the criteria; scanning all "
                                 f"{len(all_cats)} categories")
        for c in cats:
            self.db.x("INSERT OR IGNORE INTO crawl(run_id,supplier,category_id,category_name,next_page) "
                      "VALUES(?,?,?,?,1)", (self.run_id, supplier, c.id, c.name + ("\x1fsub" if c.parent_id else "")))

    # ---- one listing --------------------------------------------------------------------------------
    def handle(self, supplier, adapter, lst: Listing):
        now = time.time()
        prev = self.db.one("SELECT first_seen FROM listings WHERE supplier=? AND ext_id=?", (supplier, lst.ext_id))
        self.db.x("""INSERT INTO listings(supplier,ext_id,url,title,cover_url,photo_count,category_names,first_seen,last_seen)
                     VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(supplier,ext_id) DO UPDATE SET url=excluded.url,
                     title=excluded.title, cover_url=excluded.cover_url, photo_count=excluded.photo_count,
                     last_seen=excluded.last_seen""",
                  (supplier, lst.ext_id, lst.url, lst.title, lst.cover_url, lst.photo_count, lst.category_name, now, now))
        if self.db.one("SELECT 1 FROM evaluations WHERE run_id=? AND supplier=? AND ext_id=?",
                       (self.run_id, supplier, lst.ext_id)):
            self.bump("listings_repeated")  # same album listed in another category of this run
            return
        if self.opts.get("new_only") and prev and prev["first_seen"] < self.run["created"]:
            self.bump("listings_known")
            return
        self.bump("listings_evaluated")

        # stage 1: listing card (title + category, cover photo)
        t_cls, t_score, matched, missing = self.crit.text_eval(Text(lst.title, lst.category_name))
        i_cls, i_score, i_ref = (None, None, None)
        if self.crit.has_images:
            if lst.cover_url:
                i_cls, i_score, i_ref = self.image_eval(lambda: adapter.fetch_bytes(lst.cover_url, lst.cover_referer),
                                                        lst.cover_url if "://" in lst.cover_url else None)
            else:
                i_cls = "not_evaluated"
        cls = combine(t_cls, i_cls)
        if self.crit.has_text and not self.crit.has_images and t_cls == "no_match":
            # the card text is short: brand/colour/model may only appear in the album text
            cls = "no_match"
        detail = {"stage": "listing", "matched": matched, "missing": missing, "closest_reference": i_ref}
        open_it = self.opts.get("deep") or cls in self.open_classes or cls == "not_evaluated"
        pid = None
        if open_it and cls != "excluded":
            pid, cls, t_cls, i_cls, t_score, i_score, detail = self.open_product(
                supplier, adapter, lst, (cls, t_cls, i_cls, t_score, i_score, detail))
        self.db.x("""INSERT OR REPLACE INTO evaluations(run_id,supplier,ext_id,stage,match_class,text_class,image_class,
                     text_score,image_score,detail,product_id,ts) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)""",
                  (self.run_id, supplier, lst.ext_id, detail.get("stage"), cls, t_cls, i_cls, t_score, i_score,
                   json.dumps(detail, ensure_ascii=False), pid, time.time()))
        self.bump(f"class_{cls}")
        if pid:
            self.ctx.log(f"  {cls:13s} #{pid} {lst.title[:60]!r} ({lst.photo_count or '?'} photos)")

    def open_product(self, supplier, adapter, lst, first):
        cls, t_cls, i_cls, t_score, i_score, detail = first
        try:
            d = adapter.product(lst)
        except Blocked:
            raise
        except FetchError as e:
            detail = dict(detail, stage="listing", error=str(e)[:300])
            self.bump("albums_failed")
            return None, "not_evaluated" if cls == "no_match" else cls, t_cls, i_cls, t_score, i_score, detail
        self.bump("albums_opened")
        if not d.accessible:
            detail = dict(detail, stage="album", error=d.note)
            self.bump("albums_inaccessible")
            return None, "not_evaluated", t_cls, i_cls, t_score, i_score, detail
        # stage 2: full album text
        t2 = self.crit.text_eval(Text(d.title, d.description, lst.category_name))
        if t2[0] is not None:
            t_cls, t_score = t2[0], t2[1]
            detail = dict(detail, matched=t2[2], missing=t2[3])
        cls = combine(t_cls, i_cls)
        detail["stage"] = "album"
        if cls not in self.download_classes and cls != "not_evaluated":
            return None, cls, t_cls, i_cls, t_score, i_score, detail
        fields = extract_fields(d.title, d.description, lst.category_name, self.ctx.cfg)
        now = time.time()
        old = self.db.one("SELECT id, status, merged_into FROM products WHERE supplier=? AND ext_id=?",
                          (supplier, d.ext_id))
        if old and old["status"] == "merged":  # already combined into another product by the reviewer
            self.bump("products_already_merged")
            detail = dict(detail, merged_into=old["merged_into"])
            return old["id"], cls, t_cls, i_cls, t_score, i_score, detail
        common = (d.url, d.title, d.description, lst.category_name, json.dumps(fields, ensure_ascii=False), cls, t_cls,
                  i_cls, t_score, i_score, json.dumps(detail, ensure_ascii=False),
                  json.dumps([v.__dict__ for v in d.videos]), self.run_id, now)
        if old:
            pid = old["id"]
            self.db.x("""UPDATE products SET url=?,title=?,description=?,category_name=?,fields=?,match_class=?,text_class=?,
                         image_class=?,text_score=?,image_score=?,match_detail=?,videos=?,last_run=?,updated=? WHERE id=?""",
                      (*common, pid))
            self.bump("products_already_known")
        else:
            pid = self.db.x("""INSERT INTO products(url,title,description,category_name,fields,match_class,text_class,
                              image_class,text_score,image_score,match_detail,videos,last_run,updated,supplier,ext_id,
                              status,first_run,created) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)""",
                            (*common, supplier, d.ext_id, "discovered", self.run_id, now))
            self.bump("products_new")
        for pos, im in enumerate(d.images, 1):
            self.db.x("""INSERT INTO images(product_id,position,url,referer,orig_name,kind,width,height)
                         VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(product_id,url) DO UPDATE SET position=excluded.position,
                         referer=excluded.referer""",
                      (pid, pos, im.url, im.referer, im.orig_name, im.kind, im.width, im.height))
        if lst.photo_count and lst.photo_count > len(d.images) + len(d.videos):
            detail["photo_count_mismatch"] = f"card says {lst.photo_count}, album shows {len(d.images) + len(d.videos)}"
            self.ctx.log(f"product #{pid}: {detail['photo_count_mismatch']}", "warn", pid)
        self.db.x("INSERT OR REPLACE INTO run_products(run_id,product_id,match_class) VALUES(?,?,?)",
                  (self.run_id, pid, cls))
        self.db.refresh_counts(pid)
        return pid, cls, t_cls, i_cls, t_score, i_score, detail

    # ---- run ------------------------------------------------------------------------------------------
    def crawl(self):
        suppliers = self.opts.get("suppliers") or self.ctx.supplier_keys()
        max_pages = self.opts.get("max_pages")
        if self.crit.has_images:
            from .references import prepare
            items = prepare(self.ctx, self.crit.reference_images)
            for rid, _ in items:
                self.db.x("INSERT OR IGNORE INTO run_refs(run_id, ref_id) VALUES(?,?)", (self.run_id, rid))
            self.vision = self.ctx.vision()
            self.vision.set_references(items)
        for s in suppliers:
            self.plan(s)
        for row in self.db.q("SELECT * FROM crawl WHERE run_id=? AND done=0 ORDER BY rowid", (self.run_id,)):
            s = row["supplier"]
            adapter = self.ctx.adapter(s)
            name, _, sub = row["category_name"].partition("\x1fsub")
            cat = adapter.category(row["category_id"], name)
            if "\x1f" in row["category_name"]:
                cat.parent_id = "?"
            self.ctx.log(f"[{s}] category {cat.name!r} ({cat.id}) from page {row['next_page']}")
            try:
                for page in adapter.iter_pages(cat, row["next_page"]):
                    known_before = self.stats.get("listings_known", 0)
                    for lst in page.listings:
                        self.handle(s, adapter, lst)
                    self.bump("pages")
                    done = page.total is not None and page.number >= page.total or not page.listings
                    if max_pages and page.number >= max_pages and not done:
                        self.ctx.log(f"[{s}] stopped {cat.name!r} at page {page.number}/{page.total} (--max-pages)", "warn")
                        self.stats.setdefault("truncated_categories", []).append(f"{s}:{cat.id}")
                        done = True
                    if self.opts.get("new_only") and page.listings and \
                            self.stats.get("listings_known", 0) - known_before == len(page.listings):
                        done = True  # monitoring: a page of only known albums means the rest is known
                    self.db.x("UPDATE crawl SET next_page=?, pages_total=?, listings=listings+?, done=? WHERE run_id=? "
                              "AND supplier=? AND category_id=?", (page.number + 1, page.total, len(page.listings),
                                                                  int(done), self.run_id, s, cat.id))
                    self.ctx.log(f"[{s}] {cat.name!r} page {page.number}/{page.total}: {len(page.listings)} listings")
                    self.save_stats()
                    if done:
                        break
            except FetchError as e:
                self.db.x("UPDATE crawl SET error=? WHERE run_id=? AND supplier=? AND category_id=?",
                          (str(e)[:500], self.run_id, s, cat.id))
                self.ctx.log(f"[{s}] category {cat.id} stopped: {e}", "error")

    def download_all(self):
        dl = Downloader(self.ctx)
        pids = [r["product_id"] for r in self.db.q(
            "SELECT rp.product_id FROM run_products rp JOIN products p ON p.id=rp.product_id "
            "WHERE rp.run_id=? AND p.status IN ('discovered','downloading','download_incomplete') ORDER BY rp.product_id",
            (self.run_id,))]
        for n, pid in enumerate(pids, 1):
            dl.product(pid)
            p = self.db.one("SELECT image_ok, image_total, title FROM products WHERE id=?", (pid,))
            self.ctx.log(f"download {n}/{len(pids)}: #{pid} {p['image_ok']}/{p['image_total']} photos  {p['title'][:50]!r}")
            if dl.blocked:
                raise Blocked(dl.blocked)
        return len(pids)

    def rescore_with_photos(self):
        """With reference images: compare every downloaded original (not only the cover) and refine the class."""
        if not self.crit.has_images:
            return
        for r in self.db.q("SELECT product_id FROM run_products WHERE run_id=?", (self.run_id,)):
            pid = r["product_id"]
            p = self.db.product(pid)
            best, best_img, best_ref, per_ref = None, None, None, {}
            for im in self.db.images(pid):
                if im["status"] != "ok" or not im["path"]:
                    continue
                try:
                    sc = self.vision.scores(self.vision.embed_file(im["path"]))
                except Exception:
                    continue
                rid = max(sc, key=sc.get)
                s = sc[rid]
                self.db.x("UPDATE images SET similarity=? WHERE id=?", (round(s, 4), im["id"]))
                for r, v in sc.items():
                    if v > per_ref.get(r, (-1, None))[0]:
                        per_ref[r] = (v, im["id"])
                if best is None or s > best:
                    best, best_img, best_ref = s, im["id"], rid
            if best is None:
                continue
            for r, (v, iid) in per_ref.items():
                self.db.x("INSERT OR REPLACE INTO ref_scores(run_id,product_id,ref_id,score,image_id) VALUES(?,?,?,?,?)",
                          (self.run_id, pid, r, round(v, 4), iid))
            i_cls = image_class(best, self.vision.th)
            cls = combine(p["text_class"], i_cls)
            det = dict(p["match_detail"], stage="photos", best_photo=best_img, closest_reference=best_ref)
            self.db.x("UPDATE products SET image_score=?, image_class=?, match_class=?, match_detail=? WHERE id=?",
                      (round(best, 4), i_cls, cls, json.dumps(det, ensure_ascii=False), pid))
            self.db.x("UPDATE run_products SET match_class=? WHERE run_id=? AND product_id=?", (cls, self.run_id, pid))

    def execute(self):
        try:
            self.save_stats(status="crawling")
            self.crawl()
            if not self.opts.get("no_download"):
                self.save_stats(status="downloading")
                self.download_all()
                self.rescore_with_photos()
            self.save_stats(status="finished")
        except Blocked as e:
            self.ctx.log(str(e), "error")
            self.save_stats(status="blocked", error=str(e))
        except KeyboardInterrupt:
            self.save_stats(status="interrupted", error="stopped by user")
            self.ctx.log(f"interrupted - continue with: acquire resume {self.run_id}", "warn")
            raise
        except Exception as e:
            self.save_stats(status="failed", error=f"{type(e).__name__}: {e}")
            raise
        return self.summary()

    def summary(self):
        rows = self.db.q("SELECT match_class, COUNT(*) n FROM evaluations WHERE run_id=? GROUP BY match_class",
                         (self.run_id,))
        by = {r["match_class"]: r["n"] for r in rows}
        prods = self.db.q("SELECT p.status, COUNT(*) n, SUM(p.image_ok) ok, SUM(p.image_total) tot FROM run_products rp "
                          "JOIN products p ON p.id=rp.product_id WHERE rp.run_id=? GROUP BY p.status", (self.run_id,))
        return {"run": self.run_id, "verdicts": by, "products": prods,
                "status": self.db.one("SELECT status FROM runs WHERE id=?", (self.run_id,))["status"],
                "stats": self.stats}


def start_run(ctx, kind, name, criteria, options):
    crit = Criteria(criteria, ctx.cfg.get("brand_aliases"))  # validates reference image paths
    if not crit.has_text and not crit.has_images and not options.get("deep"):
        raise SystemExit("Give at least one criterion (brand, keyword, reference image, ...) or --deep to take "
                         "every product in scope.")
    run_id = ctx.db.new_run(kind, name, criteria, options)
    ctx.log(f"run {run_id} started ({kind}{': ' + name if name else ''})")
    return Discovery(ctx, run_id).execute()
