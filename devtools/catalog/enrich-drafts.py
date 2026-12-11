"""Add brand and tags to the drafts created by one import-plan.py run (nothing else).

  python -I devtools/catalog/enrich-drafts.py <import-report.json> --site live --brand YSL \
      --tags "YSL bag" "saint laurent bag" "bolsa YSL"                         # dry run
  ... --apply --approved-by "<name, date>"

- Only products listed in the report, and only while they are still drafts with the same SKU.
- Only the fields `brands` and `tags`. Existing tags on the product are kept; nothing else is sent.
- Brand and tags must already exist on the site (resolved by exact name); nothing is created.
- Writes <report>.enrich-<site>-<ts>.json with each product's tags/brands before and after (for rollback).
"""
import argparse
import datetime as dt
import importlib.util
import json
import os
import sys
import urllib.parse

spec = importlib.util.spec_from_file_location("ip", os.path.join(os.path.dirname(__file__), "import-plan.py"))
ip = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ip)


def find_term(api, kind, name):
    res = api.call("GET", f"/wc/v3/products/{kind}?" + urllib.parse.urlencode({"search": name, "per_page": 100, "hide_empty": "false"}))
    hit = [t for t in res if t["name"].strip().lower() == name.strip().lower()]
    if len(hit) != 1:
        raise SystemExit(f"{kind[:-1]} '{name}' not found exactly once ({[t['name'] for t in res]})")
    return hit[0]["id"]


TYPE_WORDS = ["jamie", "gaby", "sunset", "icare", "envelope", "tote", "crossbody"]   # first match wins


def type_tag(prefix, name):
    """'[COMPLETAR] Bolsa Saint Laurent Jamie 4.3 Bag' -> 'YSL jamie bag' (None if no known type word)."""
    low = name.lower()
    for w in TYPE_WORDS:
        if w in low:
            return f"{prefix} {w} bag"
    return None


def get_or_create_tag(api, name, apply, created):
    res = api.call("GET", "/wc/v3/products/tags?" + urllib.parse.urlencode({"search": name, "per_page": 100, "hide_empty": "false"}))
    hit = [t for t in res if t["name"].strip().lower() == name.strip().lower()]
    if hit:
        return hit[0]["id"]
    if not apply:
        return f"new:{name}"
    t = api.call("POST", "/wc/v3/products/tags", body={"name": name})
    created.append({"id": t["id"], "name": name})
    return t["id"]


def strip_titles(api, a, rep):
    """Title-only change: drafts of the report whose title starts with the prefix lose it. Logged before/after."""
    pre = a.strip_title_prefix
    log = {"site": a.site, "report": os.path.basename(a.report), "approved_by": a.approved_by, "applied": a.apply,
           "change": f"strip title prefix {pre!r}", "items": []}
    for c in rep["created"]:
        p = api.call("GET", f"/wc/v3/products/{c['product_id']}")
        if p.get("status") != "draft" or p.get("sku") != c["sku"] or not p["name"].startswith(pre):
            print(f"  keep {c['sku']} #{c['product_id']}: status={p.get('status')} name={p['name'][:40]!r} - left alone")
            continue
        new = p["name"][len(pre):].strip()
        if a.apply:
            r = api.call("PUT", f"/wc/v3/products/{c['product_id']}", body={"name": new})
            new = r["name"]
            print(f"  renamed {c['sku']} #{c['product_id']}: {new}  (status {r['status']})")
        else:
            print(f"  would rename {c['sku']} #{c['product_id']}: {p['name']!r} -> {new!r}")
        log["items"].append({"sku": c["sku"], "id": c["product_id"], "name_before": p["name"], "name_after": new})
    if a.apply:
        out = f"{a.report}.title-{a.site}-{dt.datetime.now():%Y%m%d-%H%M%S}.json"
        json.dump(log, open(out, "w", encoding="utf-8"), ensure_ascii=False, indent=2)
        print("log", out)
    print(f"{len(log['items'])} product(s)")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("report")
    ap.add_argument("--site", choices=ip.SITES, required=True)
    ap.add_argument("--brand")
    ap.add_argument("--tags", nargs="+")
    ap.add_argument("--strip-title-prefix", default="",
                    help="title-only mode: remove this prefix (e.g. '[COMPLETAR] ') from the draft titles; nothing else is sent")
    ap.add_argument("--type-tag-prefix", default="",
                    help="also add one model tag per product, e.g. 'YSL' -> 'YSL crossbody bag' (created if missing)")
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--approved-by", default="")
    a = ap.parse_args()
    if a.site == "live" and a.apply and not a.approved_by:
        sys.exit("live --apply needs --approved-by")

    rep = json.load(open(a.report, encoding="utf-8"))
    if rep.get("site") != a.site:
        sys.exit(f"report is for site '{rep.get('site')}', not '{a.site}'")
    api = ip.Api(a.site)
    if a.strip_title_prefix:
        return strip_titles(api, a, rep)
    if not a.brand or not a.tags:
        sys.exit("--brand and --tags are required (or use --strip-title-prefix)")
    brand_id = find_term(api, "brands", a.brand)
    tag_ids = [find_term(api, "tags", t) for t in a.tags]
    print(f"site={a.site} apply={a.apply} brand={a.brand}#{brand_id} tags={dict(zip(a.tags, tag_ids))}")

    log = {"site": a.site, "report": os.path.basename(a.report), "approved_by": a.approved_by, "applied": a.apply,
           "created_tags": [], "items": []}
    tag_cache = {}
    for c in rep["created"]:
        p = api.call("GET", f"/wc/v3/products/{c['product_id']}")
        if p.get("status") != "draft" or p.get("sku") != c["sku"]:
            print(f"  keep {c['sku']} #{c['product_id']}: status={p.get('status')} sku={p.get('sku')} - left alone")
            continue
        before_tags = [t["id"] for t in p["tags"]]
        before_brands = [b["id"] for b in p.get("brands", [])]
        extra = list(tag_ids)
        tt = type_tag(a.type_tag_prefix, p["name"]) if a.type_tag_prefix else None
        if tt:
            if tt not in tag_cache:
                tag_cache[tt] = get_or_create_tag(api, tt, a.apply, log["created_tags"])
            extra.append(tag_cache[tt])
        new_tags = before_tags + [t for t in extra if t not in before_tags]
        body = {"tags": [{"id": t} for t in new_tags], "brands": [{"id": brand_id}]}
        if a.apply:
            r = api.call("PUT", f"/wc/v3/products/{c['product_id']}", body=body)
            after = ([t["id"] for t in r["tags"]], [b["id"] for b in r.get("brands", [])])
            print(f"  updated {c['sku']} #{c['product_id']}: tags {after[0]} brands {after[1]}")
        else:
            after = (new_tags, [brand_id])
            print(f"  would update {c['sku']} #{c['product_id']}: tags {before_tags}->{new_tags} brands {before_brands}->{[brand_id]}")
        log["items"].append({"sku": c["sku"], "id": c["product_id"], "tags_before": before_tags, "brands_before": before_brands,
                             "tags_after": after[0], "brands_after": after[1]})
    if a.apply:
        out = f"{a.report}.enrich-{a.site}-{dt.datetime.now():%Y%m%d-%H%M%S}.json"
        json.dump(log, open(out, "w", encoding="utf-8"), indent=2)
        print("log", out)
    print(f"{len(log['items'])} product(s); new tags: {log['created_tags'] or sorted(v for v in tag_cache.values() if isinstance(v, str))}")


if __name__ == "__main__":
    main()
