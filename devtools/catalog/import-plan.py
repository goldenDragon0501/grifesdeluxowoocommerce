"""Create the products of a plan (sheet-to-plan.py) as WooCommerce DRAFTS through the REST API.

  python -I devtools/catalog/import-plan.py <plan-dir> --site local            # dry run (default)
  python -I devtools/catalog/import-plan.py <plan-dir> --site local --apply
  python -I devtools/catalog/import-plan.py <plan-dir> --site live  --apply --approved-by "<name, date>"

Credentials (never printed, never in the repo), two lines: user, application password
  local: C:/devstack/secrets/local-wp-write.txt     live: C:/devstack/secrets/live-wp-write.txt

Safety
- Only CREATES: status is forced to draft; existing products (matched by SKU, any status) are skipped and never
  modified; no category, attribute, setting, price or stock of any existing item is touched.
- Categories are resolved by slug/name and must already exist (nothing is created).
- live requires --apply, --approved-by, and a successful local --apply of the identical plan (same SHA-256).
- If product creation fails, the photos just uploaded for it are deleted again.
- Report: <plan-dir>/import-<site>-<timestamp>.json (ids of everything created, for rollback).
Rollback: python -I devtools/catalog/import-plan.py <plan-dir> --site <site> --rollback <report.json> [--apply]
  (deletes exactly the products and media listed in that report, after checking each is still a draft).
"""
import argparse
import base64
import datetime as dt
import hashlib
import json
import os
import sys
import urllib.error
import urllib.parse
import urllib.request

SITES = {
    "local": ("http://localhost:8080", "C:/devstack/secrets/local-wp-write.txt"),
    "live": ("https://grifesdeluxo.com", "C:/devstack/secrets/live-wp-write.txt"),
}


class Api:
    def __init__(self, site):
        self.base, cred = SITES[site]
        lines = [l.strip() for l in open(cred, encoding="utf-8-sig") if l.strip()]
        token = base64.b64encode(f"{lines[0]}:{lines[1].replace(' ', '')}".encode()).decode()
        self.h = {"Authorization": "Basic " + token, "User-Agent": "grifes-import/1.0"}

    def call(self, method, path, body=None, raw=None, headers=None):
        url = self.base + "/wp-json" + path
        h = dict(self.h, **(headers or {}))
        data = raw
        if body is not None:
            data = json.dumps(body, ensure_ascii=False).encode("utf-8")
            h["Content-Type"] = "application/json; charset=utf-8"
        req = urllib.request.Request(url, data=data, method=method, headers=h)
        try:
            with urllib.request.urlopen(req, timeout=120) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            msg = e.read().decode("utf-8", "replace")[:300]
            raise RuntimeError(f"{method} {path} -> HTTP {e.code}: {msg}") from None


def plan_sha(plan_dir):
    return hashlib.sha256(open(os.path.join(plan_dir, "plan.json"), "rb").read()).hexdigest()


def local_ok_for(plan_dir, sha):
    for f in os.listdir(plan_dir):
        if f.startswith("import-local-") and f.endswith(".json"):
            r = json.load(open(os.path.join(plan_dir, f), encoding="utf-8"))
            if r.get("plan_sha256") == sha and r.get("applied") and not r.get("failed"):
                return True
    return False


def resolve_category(api, slug, sub_name):
    parent = api.call("GET", "/wc/v3/products/categories?" + urllib.parse.urlencode({"slug": slug}))
    if len(parent) != 1:
        raise RuntimeError(f"category slug '{slug}' not found")
    pid = parent[0]["id"]
    kids = api.call("GET", f"/wc/v3/products/categories?parent={pid}&per_page=100&hide_empty=false")
    sub = [c for c in kids if c["name"].strip().lower() == sub_name.strip().lower()]
    if len(sub) != 1:
        raise RuntimeError(f"sub-category '{sub_name}' under '{slug}' not found (have: {[c['name'] for c in kids]})")
    return [pid, sub[0]["id"]]


def rollback(api, report_path, apply):
    rep = json.load(open(report_path, encoding="utf-8"))
    for c in rep["created"]:
        p = api.call("GET", f"/wc/v3/products/{c['product_id']}")
        if p.get("status") != "draft" or p.get("sku") != c["sku"]:
            print(f"  keep {c['sku']} #{c['product_id']}: status={p.get('status')} (no longer a draft) - left alone")
            continue
        print(f"  {'delete' if apply else 'would delete'} {c['sku']} #{c['product_id']} + {len(c['media'])} photos")
        if apply:
            api.call("DELETE", f"/wc/v3/products/{c['product_id']}?force=true")
            for m in c["media"]:
                api.call("DELETE", f"/wp/v2/media/{m}?force=true")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("plan_dir")
    ap.add_argument("--site", choices=SITES, required=True)
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--approved-by", default="")
    ap.add_argument("--rollback")
    a = ap.parse_args()

    if a.site == "live" and (a.apply or a.rollback) and not a.approved_by:
        sys.exit("live --apply / --rollback needs --approved-by")
    api = Api(a.site)
    if a.rollback:
        rollback(api, a.rollback, a.apply)
        return 0

    plan = json.load(open(os.path.join(a.plan_dir, "plan.json"), encoding="utf-8"))
    sha = plan_sha(a.plan_dir)
    if a.site == "live" and a.apply:
        if not a.approved_by:
            sys.exit("live --apply needs --approved-by")
        if not local_ok_for(a.plan_dir, sha):
            sys.exit("live --apply refused: this exact plan has not been applied to local successfully")

    cats = resolve_category(api, plan["products"][0]["category_slug"], plan["products"][0]["subcategory_name"])
    print(f"site={a.site} apply={a.apply} plan={sha[:12]} products={plan['count']} categories={cats}")
    report = {"site": a.site, "plan_sha256": sha, "applied": a.apply, "approved_by": a.approved_by,
              "started": dt.datetime.now().isoformat(timespec="seconds"), "created": [], "skipped": [], "failed": []}

    for p in plan["products"]:
        found = api.call("GET", "/wc/v3/products?" + urllib.parse.urlencode({"sku": p["sku"], "status": "any"}))
        if found:
            report["skipped"].append({"sku": p["sku"], "existing_id": found[0]["id"]})
            print(f"  skip {p['sku']}: already exists (#{found[0]['id']}, {found[0]['status']})")
            continue
        if not a.apply:
            print(f"  would create {p['sku']}  {p['name']}  {len(p['photos'])} photos")
            continue
        media = []
        try:
            for ph in p["photos"]:
                path = os.path.join(a.plan_dir, ph["file"])
                fname = f"{p['sku'].lower()}-{os.path.basename(path)}"
                m = api.call("POST", "/wp/v2/media", raw=open(path, "rb").read(), headers={
                    "Content-Type": "image/jpeg", "Content-Disposition": f'attachment; filename="{fname}"'})
                media.append(m["id"])
                api.call("POST", f"/wp/v2/media/{m['id']}", body={"alt_text": ph["alt"], "title": p["name"]})
            body = {k: p[k] for k in ("sku", "name", "type", "regular_price", "sale_price", "manage_stock",
                                      "stock_quantity", "weight", "dimensions", "description", "short_description")}
            body.update(status="draft", categories=[{"id": c} for c in cats],
                        images=[{"id": m} for m in media])
            prod = api.call("POST", "/wc/v3/products", body=body)
            report["created"].append({"sku": p["sku"], "product_id": prod["id"], "media": media})
            print(f"  created {p['sku']} #{prod['id']} (draft) + {len(media)} photos")
        except Exception as e:  # noqa: BLE001
            for m in media:
                try:
                    api.call("DELETE", f"/wp/v2/media/{m}?force=true")
                except Exception:  # noqa: BLE001
                    pass
            report["failed"].append({"sku": p["sku"], "error": str(e)})
            print(f"  FAILED {p['sku']}: {e}")

    report["finished"] = dt.datetime.now().isoformat(timespec="seconds")
    if a.apply:
        out = os.path.join(a.plan_dir, f"import-{a.site}-{dt.datetime.now():%Y%m%d-%H%M%S}.json")
        json.dump(report, open(out, "w", encoding="utf-8"), ensure_ascii=False, indent=2)
        print("report", out)
    print(f"created {len(report['created'])}, skipped {len(report['skipped'])}, failed {len(report['failed'])}")
    return 1 if report["failed"] else 0


if __name__ == "__main__":
    sys.exit(main())
