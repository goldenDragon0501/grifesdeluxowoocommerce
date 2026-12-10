"""Combine several discovered products (e.g. one item the supplier posted as several albums) into one, and split
them back. Non-destructive: photo files stay where they were downloaded; every photo keeps its source product id;
merged products keep their row (status 'merged', merged_into = main product) so a split restores them exactly."""
import json, time

from .criteria import RANK


def _best_class(classes):
    known = [c for c in classes if c in RANK]
    if known:
        return max(known, key=lambda c: RANK[c])
    return classes[0] if classes else "not_evaluated"


def merge_products(ctx, ids, main_id=None):
    db = ctx.db
    ids = list(dict.fromkeys(int(i) for i in ids))
    if len(ids) < 2:
        raise ValueError("select at least two products to combine")
    main_id = int(main_id) if main_id else ids[0]
    if main_id not in ids:
        raise ValueError("the main product must be one of the selected products")
    rows = {i: db.product(i) for i in ids}
    missing = [i for i, p in rows.items() if not p]
    if missing:
        raise ValueError(f"unknown product(s): {missing}")
    already = [i for i, p in rows.items() if p["status"] == "merged"]
    if already:
        raise ValueError(f"product(s) {already} are already merged into another product")
    others = [i for i in ids if i != main_id]
    now = time.time()
    with db.lock:
        pos = (db.one("SELECT MAX(position) m FROM images WHERE product_id=?", (main_id,))["m"] or 0)
        have_url = {r["url"] for r in db.q("SELECT url FROM images WHERE product_id=?", (main_id,))}
        have_sha = {r["sha256"]: r["id"] for r in db.q(
            "SELECT id, sha256 FROM images WHERE product_id=? AND status='ok' AND sha256 IS NOT NULL", (main_id,))}
        for oid in others:
            for im in db.images(oid):
                pos += 1
                if im["url"] in have_url:  # same photo URL in both albums: keep it once
                    db.x("UPDATE images SET product_id=?, position=?, source_product_id=?, status='duplicate', "
                         "selected=0, featured=0, url=url||'#dup-'||id WHERE id=?", (main_id, pos, oid, im["id"]))
                    continue
                dup = im["status"] == "ok" and im["sha256"] in have_sha
                db.x("UPDATE images SET product_id=?, position=?, source_product_id=?, featured=0 WHERE id=?",
                     (main_id, pos, oid, im["id"]))
                if dup:
                    db.x("UPDATE images SET status='duplicate', duplicate_of=?, selected=0 WHERE id=?",
                         (have_sha[im["sha256"]], im["id"]))
                elif im["status"] == "ok" and im["sha256"]:
                    have_sha[im["sha256"]] = im["id"]
                have_url.add(im["url"])
            db.x("UPDATE products SET status='merged', merged_into=?, pre_merge_status=?, updated=? WHERE id=?",
                 (main_id, rows[oid]["status"], now, oid))
        main = rows[main_id]
        group = [rows[i] for i in ids]
        cls = _best_class([p["match_class"] for p in group])
        status = "pending_review" if main["status"] in ("approved", "pending_review", "rejected") else main["status"]
        if all(p["image_failed"] == 0 for p in group) and main["status"] not in ("discovered", "downloading"):
            status = "pending_review"
        db.x("UPDATE products SET match_class=?, status=?, updated=? WHERE id=?", (cls, status, now, main_id))
    for i in ids:
        db.refresh_counts(i)
    _reports(ctx, ids)
    ctx.log(f"merged products {others} into #{main_id}")
    return main_id


def split_product(ctx, main_id):
    db = ctx.db
    main_id = int(main_id)
    merged = db.q("SELECT id, pre_merge_status FROM products WHERE merged_into=?", (main_id,))
    if not merged:
        raise ValueError("this product has no merged products to split")
    now = time.time()
    with db.lock:
        for m in merged:
            imgs = db.q("SELECT id, url FROM images WHERE product_id=? AND source_product_id=?", (main_id, m["id"]))
            for im in imgs:
                url = im["url"].split("#dup-")[0]
                db.x("UPDATE images SET product_id=?, source_product_id=NULL, url=?, "
                     "selected=CASE WHEN status='duplicate' AND path IS NOT NULL THEN 1 ELSE selected END, "
                     "status=CASE WHEN path IS NOT NULL THEN 'ok' WHEN sha256 IS NOT NULL THEN 'duplicate' ELSE status END, "
                     "duplicate_of=CASE WHEN path IS NOT NULL THEN NULL ELSE duplicate_of END "
                     "WHERE id=?", (m["id"], url, im["id"]))
            # restore original order inside the split product
            for n, im in enumerate(db.q("SELECT id FROM images WHERE product_id=? ORDER BY position, id", (m["id"],)), 1):
                db.x("UPDATE images SET position=? WHERE id=?", (n, im["id"]))
            status = m["pre_merge_status"] if m["pre_merge_status"] not in (None, "merged", "approved") else "pending_review"
            db.x("UPDATE products SET status=?, merged_into=NULL, pre_merge_status=NULL, updated=? WHERE id=?",
                 (status, now, m["id"]))
        # main product's own photos: duplicates that pointed at a moved photo become normal again
        db.x("UPDATE products SET status=CASE WHEN status='approved' THEN 'pending_review' ELSE status END, updated=? "
             "WHERE id=?", (now, main_id))
    ids = [main_id] + [m["id"] for m in merged]
    for i in ids:
        db.refresh_counts(i)
    _reports(ctx, ids)
    ctx.log(f"split product #{main_id} back into {[m['id'] for m in merged]}")
    return ids


def _reports(ctx, ids):
    from .download import Downloader
    dl = Downloader(ctx)
    for i in ids:
        try:
            dl.write_reports(i)
        except OSError:
            pass


def merged_sources(db, pid):
    return db.q("SELECT id, url, title, ext_id, supplier FROM products WHERE merged_into=? ORDER BY id", (pid,))
