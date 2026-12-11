"""Revert a catalog import completely (products, their photos, tags created for them) - dry run by default.

  python -I devtools/catalog/revert-import.py <import-report.json> --site live --before-catalog <snapshot>/catalog.json
         [--created-tags 195,196,...] [--apply --approved-by "..."]

Safety:
- Touches ONLY ids listed in the import report (products, media) and in --created-tags.
- A product is deleted only if its SKU still matches the report and it is NOT published/private/pending
  (draft or trash only). Anything else is reported and left alone.
- A photo is deleted only if no product outside the report uses it, its parent is a report product (or none),
  and that product is being deleted now or is already gone.
- A tag is deleted only if no product (any status, trash included) uses it after the products are gone.
- Before anything is deleted, a full JSON copy of every affected product, photo and tag is written to
  <report-dir>/revert-<site>-<ts>/backup/ ; the log of the run goes to <report-dir>/revert-<site>-<ts>/revert.json.
- Compares the live catalog (same fingerprint as devtools/live/snapshot.ps1) with the snapshot taken before the
  import, so the result can be checked: only the report ids may differ.
"""
import argparse, json, os, sys, time, importlib.util

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("import_plan", os.path.join(HERE, "import-plan.py"))
ip = importlib.util.module_from_spec(spec); spec.loader.exec_module(ip)


def get(api, path):
    try:
        return api.call("GET", path)
    except RuntimeError as e:
        if "HTTP 404" in str(e):
            return None
        raise


def fingerprint(api):
    items, page = [], 1
    while True:
        batch = api.call("GET", f"/wc/v3/products?per_page=100&page={page}&status=any&orderby=id&order=asc")
        for p in batch:
            items.append({"id": p["id"], "parent": 0, "name": p["name"], "slug": p["slug"], "status": p["status"],
                          "type": p["type"], "sku": p["sku"], "regular": p["regular_price"], "sale": p["sale_price"],
                          "stock_status": p["stock_status"], "stock_qty": p["stock_quantity"],
                          "images": ",".join(str(i["id"]) for i in p["images"]),
                          "categories": ",".join(str(c["id"]) for c in p["categories"]),
                          "attributes": ";".join(f"{a['name']}={'|'.join(a['options'])}" for a in p["attributes"])})
            if p["type"] == "variable":
                for v in api.call("GET", f"/wc/v3/products/{p['id']}/variations?per_page=100&orderby=id&order=asc"):
                    items.append({"id": v["id"], "parent": p["id"], "name": "", "slug": "", "status": v["status"],
                                  "type": "variation", "sku": v["sku"], "regular": v["regular_price"],
                                  "sale": v["sale_price"], "stock_status": v["stock_status"],
                                  "stock_qty": v["stock_quantity"], "images": str((v.get("image") or {}).get("id", "")),
                                  "categories": "", "attributes": ";".join(f"{a['name']}={a['option']}" for a in v["attributes"])})
        if len(batch) < 100:
            return items
        page += 1


def norm(x):
    return {k: ("" if v is None else str(v)) for k, v in x.items()}


def compare(before, now, ours):
    b = {i["id"]: norm(i) for i in before}
    n = {i["id"]: norm(i) for i in now}
    out = {"only_now": [], "only_before": [], "changed": []}
    for k in n.keys() - b.keys():
        out["only_now"].append({"id": k, "ours": k in ours, "sku": n[k]["sku"], "name": n[k]["name"], "status": n[k]["status"]})
    for k in b.keys() - n.keys():
        out["only_before"].append({"id": k, "sku": b[k]["sku"], "name": b[k]["name"]})
    for k in b.keys() & n.keys():
        diff = {f: [b[k][f], n[k][f]] for f in b[k] if b[k][f] != n[k].get(f, "")}
        if diff:
            out["changed"].append({"id": k, "sku": n[k]["sku"], "diff": diff})
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("report")
    ap.add_argument("--site", choices=ip.SITES, required=True)
    ap.add_argument("--before-catalog", required=True)
    ap.add_argument("--created-tags", default="")
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--approved-by", default="")
    a = ap.parse_args()
    if a.site == "live" and a.apply and not a.approved_by:
        sys.exit("live --apply needs --approved-by")
    api = ip.Api(a.site)
    rep = json.load(open(a.report, encoding="utf-8"))
    ours = {c["product_id"]: c for c in rep["created"]}
    our_media = {m: c["product_id"] for c in rep["created"] for m in c["media"]}
    tags = [int(t) for t in a.created_tags.split(",") if t.strip()]

    out_dir = os.path.join(os.path.dirname(os.path.abspath(a.report)), f"revert-{a.site}-{time.strftime('%Y%m%d-%H%M%S')}")
    bdir = os.path.join(out_dir, "backup"); os.makedirs(bdir)
    dump = lambda name, obj: json.dump(obj, open(os.path.join(bdir, name), "w", encoding="utf-8"), ensure_ascii=False, indent=1)

    before = json.load(open(a.before_catalog, encoding="utf-8-sig"))
    now = fingerprint(api)
    dump("catalog-now.json", now)
    used_elsewhere = {int(x) for i in now if i["id"] not in ours and i["parent"] not in ours
                      for x in i["images"].split(",") if x}

    log = {"site": a.site, "report": a.report, "applied": a.apply, "approved_by": a.approved_by,
           "products": [], "media": [], "tags": [], "compare_before_run": compare(before, now, ours)}

    del_products = []
    for pid, c in ours.items():
        p = get(api, f"/wc/v3/products/{pid}")
        if p is None:
            log["products"].append({"id": pid, "sku": c["sku"], "action": "already gone"}); continue
        dump(f"product-{pid}.json", p)
        if p["sku"] != c["sku"] or p["status"] not in ("draft", "trash"):
            log["products"].append({"id": pid, "sku": c["sku"], "action": f"KEEP (status={p['status']} sku={p['sku']})"}); continue
        del_products.append(pid)
        log["products"].append({"id": pid, "sku": c["sku"], "status": p["status"], "name": p["name"],
                                "modified_gmt": p["date_modified_gmt"], "action": "delete"})

    del_media = []
    for m, pid in our_media.items():
        md = get(api, f"/wp/v2/media/{m}?context=edit")
        if md is None:
            log["media"].append({"id": m, "action": "already gone"}); continue
        dump(f"media-{m}.json", md)
        gone = any(x["id"] == pid and x["action"] == "already gone" for x in log["products"])
        if m in used_elsewhere or md.get("post") not in (pid, 0, None) or not (pid in del_products or gone):
            log["media"].append({"id": m, "action": f"KEEP (parent={md.get('post')} used_elsewhere={m in used_elsewhere})"}); continue
        del_media.append(m)
        log["media"].append({"id": m, "product": pid, "action": "delete"})

    for t in tags:
        tg = get(api, f"/wc/v3/products/tags/{t}")
        if tg:
            dump(f"tag-{t}.json", tg)
        log["tags"].append({"id": t, "name": tg and tg["name"], "count": tg and tg["count"]})

    verb = "delete" if a.apply else "would delete"
    print(f"products: {verb} {len(del_products)}; kept/gone: {[x for x in log['products'] if x['action'] != 'delete']}")
    print(f"photos:   {verb} {len(del_media)}; kept/gone: {[x for x in log['media'] if x['action'] != 'delete']}")
    cb = log["compare_before_run"]
    print(f"catalog vs before-import snapshot: new={len(cb['only_now'])} (ours={sum(x['ours'] for x in cb['only_now'])}) "
          f"removed={len(cb['only_before'])} changed={len(cb['changed'])}")
    for x in cb["only_now"]:
        if not x["ours"]:
            print("   NEW, not ours (left alone):", x)
    for x in cb["only_before"] + cb["changed"]:
        print("   pre-existing item differs (left alone):", x)

    if a.apply:
        for pid in del_products:
            api.call("DELETE", f"/wc/v3/products/{pid}?force=true")
        for m in del_media:
            api.call("DELETE", f"/wp/v2/media/{m}?force=true")
        for t in log["tags"]:
            tg = get(api, f"/wc/v3/products/tags/{t['id']}")
            users = api.call("GET", f"/wc/v3/products?tag={t['id']}&status=any&per_page=5") if tg else []
            if tg and not users and not get(api, f"/wc/v3/products?tag={t['id']}&status=trash&per_page=5"):
                api.call("DELETE", f"/wc/v3/products/tags/{t['id']}?force=true"); t["action"] = "deleted"
            else:
                t["action"] = f"KEEP (still used by {[u['id'] for u in users]})"
        after = fingerprint(api)
        log["compare_after_run"] = compare(before, after, ours)
        ca = log["compare_after_run"]
        print(f"AFTER: items={len(after)} (before-import snapshot: {len(before)}) new={len(ca['only_now'])} "
              f"removed={len(ca['only_before'])} changed={len(ca['changed'])}")
    print("tags:", log["tags"])
    json.dump(log, open(os.path.join(out_dir, "revert.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    print("log:", out_dir)


if __name__ == "__main__":
    main()
