"""Command line.  Run from devtools/acquire:  python -m acquire <command> ...   (or .\\acquire.ps1 <command> ...)

  suppliers                         list configured suppliers
  categories SUPPLIER               print a supplier's category tree
  search [criteria options]         Mode A: search now, download originals, queue for review
  batch FILE.json                   Mode C: several searches in one go
  monitor [--interval S] [--once]   Mode B: re-run saved searches (searches/*.json with "monitor": true), new albums only
  resume RUN_ID                     continue an interrupted / blocked run
  download [--product ID] [--retry-failed]   download pending photos
  status [RUN_ID]                   run summary
  dashboard [--port N] [--open]     review UI
  export [--status S] [--format csv|json] [--out FILE]
  merge ID ID [ID ...] [--main ID]  combine products (one item posted as several albums) into one
  split ID                          undo a merge
"""
import argparse, glob, json, os, sys, time

from .context import SEARCH_DIR, Context, setup_console


def criteria_from_args(a):
    c = {}
    if a.criteria:
        with open(a.criteria, encoding="utf-8") as f:
            c = json.load(f)
        c = c.get("criteria", c)
    for k in ("brand", "category", "product_type", "name", "model", "sku", "color", "material", "style"):
        v = getattr(a, k)
        if v:
            c[k] = v if len(v) > 1 else v[0]
    for k in ("keywords", "any_keywords", "exclude", "reference_images"):
        v = getattr(a, k)
        if v:
            c[k] = list(c.get(k, [])) + v
    for kv in a.attr or []:
        k, _, v = kv.partition("=")
        c.setdefault("attributes", {})[k.strip()] = [x.strip() for x in v.split("|")]
    if c.get("reference_images"):
        c["reference_images"] = [os.path.abspath(p) for p in c["reference_images"]]
    return c


def options_from_args(a, base=None):
    o = dict(base or {})
    if a.supplier:
        o["suppliers"] = a.supplier
    if a.categories:
        o["categories"] = [x for c in a.categories for x in c.split(",") if x]
    if a.scope:
        o["scope"] = a.scope
    if a.max_pages:
        o["max_pages"] = a.max_pages
    if a.deep:
        o["deep"] = True
    if a.no_download:
        o["no_download"] = True
    return o


def add_search_args(p):
    g = p.add_argument_group("criteria (combine freely; repeat an option for alternatives)")
    for k in ("brand", "category", "product-type", "name", "model", "sku", "color", "material", "style"):
        g.add_argument(f"--{k}", action="append", dest=k.replace("-", "_"))
    g.add_argument("--keyword", action="append", dest="keywords", help="must appear (repeat: all must appear)")
    g.add_argument("--any", action="append", dest="any_keywords", help="at least one must appear")
    g.add_argument("--exclude", action="append", help="listings containing this are excluded")
    g.add_argument("--attr", action="append", help="custom attribute, e.g. --attr size=PM|MM")
    g.add_argument("--ref-image", action="append", dest="reference_images", help="reference photo or folder (image search)")
    g.add_argument("--criteria", help="JSON file with criteria (and optional options)")
    s = p.add_argument_group("scope")
    s.add_argument("--supplier", action="append", help="supplier key (default: all configured)")
    s.add_argument("--categories", action="append", help="supplier category ids (comma separated)")
    s.add_argument("--scope", choices=["auto", "all"], help="auto: categories named after the brand/category (default)")
    s.add_argument("--max-pages", type=int, help="testing only: stop each category after N pages (default: all pages)")
    s.add_argument("--deep", action="store_true", help="open every album in scope, not only those whose card matches")
    s.add_argument("--no-download", action="store_true", help="discover and match only")
    p.add_argument("--save", metavar="NAME", help="also save these criteria as searches/NAME.json")
    p.add_argument("--monitor", action="store_true", help="with --save: include in monitoring")


def cmd_search(ctx, a):
    from .discover import start_run
    crit = criteria_from_args(a)
    base_opts = {}
    if a.criteria:
        with open(a.criteria, encoding="utf-8") as f:
            base_opts = json.load(f).get("options", {})
    opts = options_from_args(a, base_opts)
    if a.save:
        os.makedirs(SEARCH_DIR, exist_ok=True)
        path = os.path.join(SEARCH_DIR, f"{a.save}.json")
        with open(path, "w", encoding="utf-8") as f:
            json.dump({"name": a.save, "monitor": bool(a.monitor), "criteria": crit, "options": opts}, f,
                      ensure_ascii=False, indent=2)
        ctx.log(f"saved search {path}")
    print_summary(start_run(ctx, "search", a.save or "", crit, opts))


def cmd_batch(ctx, a):
    from .discover import start_run
    with open(a.file, encoding="utf-8") as f:
        jobs = json.load(f)
    jobs = jobs.get("searches", jobs) if isinstance(jobs, dict) else jobs
    for i, job in enumerate(jobs, 1):
        ctx.log(f"batch {i}/{len(jobs)}: {job.get('name', '')}")
        print_summary(start_run(ctx, "batch", job.get("name", f"batch-{i}"), job.get("criteria", {}),
                                job.get("options", {})))


def cmd_monitor(ctx, a):
    from .discover import start_run
    while True:
        files = sorted(glob.glob(os.path.join(SEARCH_DIR, "*.json")))
        jobs = []
        for fp in files:
            with open(fp, encoding="utf-8") as f:
                j = json.load(f)
            if j.get("monitor"):
                jobs.append(j)
        if not jobs:
            ctx.log("no saved search has \"monitor\": true (use search --save NAME --monitor)", "warn")
        for j in jobs:
            opts = dict(j.get("options", {}), new_only=True)
            print_summary(start_run(ctx, "monitor", j.get("name", ""), j.get("criteria", {}), opts))
        if a.once:
            return
        ctx.log(f"next monitoring pass in {a.interval}s")
        time.sleep(a.interval)


def cmd_resume(ctx, a):
    from .discover import Discovery
    run = ctx.db.one("SELECT * FROM runs WHERE id=?", (a.run,))
    if not run:
        raise SystemExit(f"no run {a.run}")
    ctx.log(f"resuming run {a.run} (was {run['status']})")
    print_summary(Discovery(ctx, a.run).execute())


def cmd_download(ctx, a):
    from .download import Downloader
    dl = Downloader(ctx)
    if a.retry_failed:
        ctx.db.x("UPDATE images SET attempts=0 WHERE status='failed'" + (" AND product_id=?" if a.product else ""),
                 (a.product,) if a.product else ())
    pids = [a.product] if a.product else [r["id"] for r in ctx.db.q(
        "SELECT id FROM products WHERE status IN ('discovered','downloading','download_incomplete') ORDER BY id")]
    for pid in pids:
        dl.product(pid)
        p = ctx.db.one("SELECT image_ok, image_total, status FROM products WHERE id=?", (pid,))
        ctx.log(f"#{pid}: {p['image_ok']}/{p['image_total']} photos, {p['status']}")
        if dl.blocked:
            ctx.log(dl.blocked, "error")
            break


def cmd_status(ctx, a):
    from .discover import Discovery
    if a.run:
        print_summary(Discovery(ctx, a.run).summary())
        return
    for r in ctx.db.q("SELECT id, kind, name, status, created, stats, error FROM runs ORDER BY id DESC LIMIT 20"):
        s = json.loads(r["stats"] or "{}")
        print(f"run {r['id']:>4}  {r['kind']:7s} {r['status']:11s} {time.strftime('%Y-%m-%d %H:%M', time.localtime(r['created']))}"
              f"  pages {s.get('pages', 0):>4}  listings {s.get('listings_evaluated', 0):>5}  "
              f"new products {s.get('products_new', 0):>4}  {r['name'] or ''} {('! ' + r['error'][:80]) if r['error'] else ''}")
    for r in ctx.db.q("SELECT status, COUNT(*) n FROM products GROUP BY status"):
        print(f"products {r['status']:20s} {r['n']}")


def cmd_export(ctx, a):
    if a.format == "json":  # store export: APPROVED products only, photos prepared next to products.json
        from .store_export import export_approved
        path, doc = export_approved(ctx)
        print(f"{doc['count']} approved product(s), {doc['ready']} ready -> {path}")
        for p in doc["products"]:
            errs = [i["message"] for i in p["issues"] if i["level"] == "error"]
            print(f"  #{p['library_id']} {p['sku']} {'READY' if p['ready'] else 'NOT READY'} {p['name'] or '(no name)'}"
                  + (f"  - {len(errs)} error(s): " + "; ".join(errs[:3]) if errs else ""))
        return
    from .dashboard import export_row
    import csv
    where, args = "", ()
    if a.status:
        where, args = " WHERE status=?", (a.status,)
    rows = [export_row(ctx.db, r["id"]) for r in ctx.db.q(f"SELECT id FROM products{where} ORDER BY id", args)]
    out = a.out or os.path.join(ctx.library, f"export-{a.status or 'all'}-{time.strftime('%Y%m%d-%H%M%S')}.{a.format}")
    with open(out, "w", encoding="utf-8-sig" if a.format == "csv" else "utf-8", newline="") as f:
        if a.format == "csv":
            w = csv.DictWriter(f, list(rows[0].keys()) if rows else ["id"])
            w.writeheader()
            for r in rows:
                w.writerow({k: "; ".join(map(str, v)) if isinstance(v, list) else v for k, v in r.items()})
        else:
            json.dump(rows, f, ensure_ascii=False, indent=2)
    print(f"{len(rows)} product(s) -> {out}")


def print_summary(s):
    print("\n=== run", s["run"], "-", s["status"], "===")
    st = s["stats"]
    print(f"pages {st.get('pages', 0)} · listings evaluated {st.get('listings_evaluated', 0)} · albums opened "
          f"{st.get('albums_opened', 0)} · inaccessible {st.get('albums_inaccessible', 0)} · failed {st.get('albums_failed', 0)}")
    print("verdicts:", ", ".join(f"{k} {v}" for k, v in sorted(s["verdicts"].items())) or "none")
    for p in s["products"]:
        print(f"products {p['status']:20s} {p['n']:>4}  photos {p['ok'] or 0}/{p['tot'] or 0}")
    if st.get("truncated_categories"):
        print("NOTE: --max-pages stopped these categories early:", ", ".join(st["truncated_categories"]))


def main(argv=None):
    setup_console()
    ap = argparse.ArgumentParser(prog="acquire", description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--config")
    ap.add_argument("--library", help="override library_dir from config.json")
    sub = ap.add_subparsers(dest="cmd", required=True)
    sub.add_parser("suppliers")
    p = sub.add_parser("categories"); p.add_argument("supplier")
    p = sub.add_parser("search"); add_search_args(p)
    p = sub.add_parser("batch"); p.add_argument("file")
    p = sub.add_parser("monitor"); p.add_argument("--interval", type=int, default=6 * 3600); p.add_argument("--once", action="store_true")
    p = sub.add_parser("resume"); p.add_argument("run", type=int)
    p = sub.add_parser("download"); p.add_argument("--product", type=int); p.add_argument("--retry-failed", action="store_true")
    p = sub.add_parser("status"); p.add_argument("run", type=int, nargs="?")
    p = sub.add_parser("dashboard"); p.add_argument("--port", type=int, default=8765); p.add_argument("--open", action="store_true")
    p = sub.add_parser("merge"); p.add_argument("ids", type=int, nargs="+"); p.add_argument("--main", type=int)
    p = sub.add_parser("split"); p.add_argument("id", type=int)
    p = sub.add_parser("export"); p.add_argument("--status"); p.add_argument("--format", choices=["csv", "json"], default="csv"); p.add_argument("--out")
    a = ap.parse_args(argv)
    ctx = Context(a.config, a.library)
    if a.cmd == "suppliers":
        for k, v in ctx.cfg["suppliers"].items():
            print(f"{k:14s} {v['adapter']:12s} {v.get('label', '')}")
    elif a.cmd == "categories":
        for c in ctx.adapter(a.supplier).categories():
            print(f"{'    ' if c.parent_id else ''}{c.id:>10}  {c.name}")
    elif a.cmd in ("merge", "split"):
        from .merge import merge_products, split_product
        try:
            if a.cmd == "merge":
                print(f"combined into product #{merge_products(ctx, a.ids, a.main)}")
            else:
                print(f"split into products {split_product(ctx, a.id)}")
        except ValueError as e:
            raise SystemExit(str(e))
    elif a.cmd == "dashboard":
        from .dashboard import serve
        serve(ctx, a.port, a.open)
    else:
        {"search": cmd_search, "batch": cmd_batch, "monitor": cmd_monitor, "resume": cmd_resume,
         "download": cmd_download, "status": cmd_status, "export": cmd_export}[a.cmd](ctx, a)


if __name__ == "__main__":
    main()
