# Product acquisition (local test tool)

Discovers products in supplier catalogs, downloads every original photo of each matching product to this PC,
and lets you inspect, edit, approve or reject them in a local dashboard.

**Scope:** local only. There is **no WordPress / WooCommerce upload or publish module**. Nothing here talks to the
store, and the photo library lives outside the repository (`C:\devstack\product-library`), so it is never committed.

```
.\acquire.ps1 <command> ...          # runs C:\devstack\ai\python\python.exe acquire_cli.py <command> ...
```

## Commands

| Mode | Command |
|---|---|
| list suppliers / categories | `.\acquire.ps1 suppliers` · `.\acquire.ps1 categories ivy` |
| **A: manual search** | `.\acquire.ps1 search --supplier ivy --brand "Louis Vuitton" --product-type bag --color black` |
| image search | `.\acquire.ps1 search --supplier ivy --categories 62774 --ref-image C:\path\photo.jpg` (file or folder) |
| save a search | add `--save lv-black --monitor` (writes `searches\lv-black.json`) |
| **C: batch** | `.\acquire.ps1 batch searches\batch-example.json` |
| **B: monitoring** | `.\acquire.ps1 monitor --once` (Task Scheduler) or `.\acquire.ps1 monitor --interval 21600` |
| resume | `.\acquire.ps1 resume <run id>` (after Ctrl+C, a block or a crash) |
| downloads | `.\acquire.ps1 download --retry-failed` |
| progress | `.\acquire.ps1 status` · `.\acquire.ps1 status <run id>` |
| review | `.\acquire.ps1 dashboard --open` → http://127.0.0.1:8765 |
| export | `.\acquire.ps1 export --status approved --format csv` |
| combine albums | dashboard: tick **select** on 2+ cards → **Combine into one product**; CLI: `.\acquire.ps1 merge 46 47 48 --main 46` |
| undo combine | dashboard: **Split back** in the product; CLI: `.\acquire.ps1 split 46` |

### Criteria
`--brand --category --product-type --name --model --sku --color --material --style` (repeat an option for
alternatives, e.g. `--color black --color noir`), `--keyword` (all required), `--any` (at least one),
`--exclude`, `--attr key=a|b`, `--ref-image` (image similarity), or a JSON file with `--criteria`.
Brand names are matched with aliases (`config.json → brand_aliases`) and obfuscated spellings in supplier text
("Gi\*ven\*chy", "L\*V") are normalised before matching.

### Scope
* default `auto`: categories whose names match the brand/category/product type (all categories if none match);
* `--scope all`: every category of the supplier; `--categories 62774,63179`: exactly these;
* every page of every category in scope is processed (`--max-pages` exists for quick tests only and is reported);
* `--deep` opens every album in scope instead of only those whose catalog card matches.

## Match classes (never an approval)
`confirmed` all text criteria and/or image ≥ 0.80 · `potential` · `uncertain` · `no_match` · `excluded`
· `not_evaluated` (no text and no usable cover, or album inaccessible). Every listing seen gets a verdict in the
database (`evaluations` table); confirmed, potential and uncertain products are downloaded for review.
With reference images, all downloaded originals are compared after download and the class is refined.
Image similarity uses the locally cached SigLIP + DINOv2 models (CPU, offline).

## Statuses
`discovered → downloading → pending_review` (all photos stored) or `download_incomplete` (failures listed in
`download-report.json` and the dashboard) `→ approved | rejected` (manual, in the dashboard only).
A product without downloaded photos cannot be approved.

## Combining albums (one item posted as several albums)
Tick **select** on the cards, choose whose title and details to keep, press **Combine into one product**.
All photos move into that product's gallery (each tagged "from #id"; identical photos are kept once), the other
cards get status `merged` and are hidden unless you filter by it, and `product-info.json` lists every source album.
Nothing is deleted or moved on disk; **Split back** restores the separate products. Combining sends an approved
product back to `pending_review`. Later searches that meet a merged album leave it merged.

## Library layout
```
C:\devstack\product-library\
  library.sqlite                    runs, crawl progress, verdicts, products, images, embeddings
  acquire.log
  <supplier>\<brand>\<category>\<id>-<title>\
     images\NNN_<original name>     original bytes as served (sha256 recorded)
     product-info.json              extracted fields (missing = null), user edits, match, all source URLs
     source-url.txt
     download-report.json           per-photo status, size, sha256, errors, duplicates
```
Identical files inside a product are stored once; identical files across products and near-duplicates
(dHash) are flagged, not deleted.

## Adding a supplier
1. Create `acquire/adapters/<name>.py` with a `SupplierAdapter` subclass: `categories()`, `iter_pages()`,
   `product()` (and `download()` if the site needs something special).
2. Register it in `acquire/adapters/__init__.py`.
3. Add an entry to `config.json → suppliers` (and per-host delays in `host_delay_s`).

Adapters available: `yupoo` (public Yupoo catalogs) and `localfolder` (a folder tree on this PC).

## Access rules built in
* Throttled requests (per-host delays in `config.json`), retries with backoff, configurable worker count.
* Only what a normal browser visit sends; no CAPTCHA solving, no access-code guessing, no identity rotation.
  If a host refuses access the run stops with status `blocked` and can be resumed later.
* Albums protected by an access code are recorded as `not_evaluated` with a note, never opened.
* No credentials are stored or logged.
