# grifesdeluxo.com — local development

Local copy of the WooCommerce store restored from the All-in-One WP Migration
backup taken 2026-11-30 (`grifesdeluxo-com-20261130-192317-*.wpress`, kept
read-only in this folder and never committed).

| | |
|---|---|
| Site | http://localhost:8080 |
| Admin | http://localhost:8080/wp-admin/ (same users as production) |
| WordPress | 7.1.5 · WooCommerce 11.3.1 · PHP 8.3.37 · MariaDB 11.8.9 |
| Theme | `blossom-woocommerce` (child) on `best-shop` (parent) |

## Start / stop

```powershell
.\devtools\start.ps1                     # MariaDB + PHP server, opens the browser
.\devtools\start.ps1 -NoBrowser
.\devtools\start.ps1 -AllowWordPressOrg  # also allow wordpress.org (install/update plugins)
.\devtools\stop.ps1                      # stops both cleanly
.\devtools\wp.ps1 <wp-cli command>       # e.g. .\devtools\wp.ps1 plugin list
```

If PowerShell blocks the scripts: `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned`.

## Layout

```
.                          (git repo)
├─ devtools/               start/stop/wp-cli wrapper, PHP router
├─ wordpress/              full WordPress install (core + wp-content)
│  └─ wp-content/
│     ├─ themes/best-shop, themes/blossom-woocommerce   (tracked)
│     ├─ themes/grifes-luxe, plugins/grifes-core        (tracked – our code)
│     └─ plugins/, uploads/ ...                         (NOT tracked)
└─ *.wpress                original backup (read-only, ignored)

C:\devstack\               outside the repo
├─ php\  mariadb\          portable runtimes
├─ data\                   MariaDB data dir (my.ini inside)
├─ secrets\db.env          local DB credentials (read by wp-config.php)
├─ logs\                   php-error.log, wp-debug.log, mariadb.err
└─ extract\                raw extraction of the .wpress (reference only)
```

## Local safety guards (production behaviour disabled)

Settings in the database are **unchanged** from production (prices, Envioecom
shipping, Mercado Pago credentials, webhooks all preserved). Instead, local runtime
guards stop anything from reaching the outside world:

| What | How |
|---|---|
| Payments | `devtools/local/safety.php` (loaded by the git-ignored `mu-plugins/000-local-loader.php`) only offers offline gateways (bacs/cheque/cod) at checkout and rejects any other `payment_method`. Mercado Pago stays configured but is never offered. To test checkout, enable *Cash on delivery* locally. |
| E-mail | `pre_wp_mail` short-circuits every e-mail; only recipient + subject are written to `C:\devstack\logs\wp-debug.log`. |
| Webhooks | `woocommerce_webhook_should_deliver` → false (the 2 EnvioEcom webhooks stay *active* in the DB). |
| Outbound HTTP | `WP_HTTP_BLOCK_EXTERNAL` + `pre_http_request` filter, **and** a black-hole proxy env (`HTTP(S)_PROXY=127.0.0.1:9`) for raw cURL used by payment/shipping SDKs. Consequence: Envioecom freight quotes and Mercado Pago admin checks fail locally — expected. |
| Cron | `DISABLE_WP_CRON`; run jobs manually: `.\devtools\wp.ps1 cron event run --due-now` |

All local-only code lives in `devtools/local/` (safety guards, `?local-preview=1` coming-soon bypass) and
only runs when `WP_ENVIRONMENT_TYPE === 'local'`; nothing local-only sits in a deployable folder.

Other tools: `.\devtools\catalog-verify.ps1` (catalog unchanged check), `.\devtools\screenshot.ps1 -Path / -Name home`.
Deployment and rollback: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). Project rules: [CLAUDE.md](CLAUDE.md).

## Deploying to production

* Deploy **code only** (the tracked theme / custom plugin folders) via SFTP or the host's
  file manager. **Never** push the local database: production has newer orders,
  customers and settings.
* Content/settings changes: make them in the live admin (or document them as steps).
* Take an All-in-One / hosting backup before every deploy.

## Re-syncing from a newer production backup

See `docs/restore.md`.
