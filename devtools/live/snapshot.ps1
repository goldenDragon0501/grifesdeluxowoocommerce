<#
  READ-ONLY production snapshot (before/after a deployment). Credentials: C:\devstack\secrets\live-wp.txt.
    .\devtools\live\snapshot.ps1 -Label before-1.3.3
    .\devtools\live\snapshot.ps1 -Label after-1.3.3 -Compare C:\devstack\backups\snapshot-...-before-1.3.3
  Records: active theme + plugin versions; WooCommerce settings (general, products, tax, shipping, account,
  checkout groups - values only, no secrets); payment gateways (id/title/enabled only); shipping zones + methods;
  cart/checkout page content hash; catalog fingerprint of every product and variation (id, name, slug, status,
  SKU, prices, stock, image IDs, categories, attributes) with one SHA-256 over all of it.
  Also checks that the rollback zips match the files currently served (grifes-core cep.js, theme CSS/JS).
  Never writes anything to the site.
#>
param([string]$Label = 'snapshot', [string]$Compare = '', [string]$RollbackCore = 'C:\devstack\releases\grifes-core-1.3.2.zip', [string]$RollbackTheme = 'C:\devstack\releases\grifes-luxe-1.3.2.zip')
$ErrorActionPreference = 'Stop'
$site = 'https://grifesdeluxo.com'
$lines = @(Get-Content 'C:\devstack\secrets\live-wp.txt' | Where-Object { $_.Trim() })
$auth = 'Basic ' + [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($lines[0].Trim() + ':' + ($lines[1] -replace '\s', '')))
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
function Get-Api([string]$path) {
    $r = Invoke-WebRequest -UseBasicParsing -Uri "$site/wp-json$path" -Headers @{ Authorization = $auth } -TimeoutSec 90
    $t = [regex]::Replace([Text.Encoding]::UTF8.GetString($r.RawContentStream.ToArray()), '([{,]\s*)"":', '$1"_empty_key":')
    $o = $t | ConvertFrom-Json; return $o
}
function Get-Sha([string]$s) { [BitConverter]::ToString([Security.Cryptography.SHA256]::Create().ComputeHash([Text.Encoding]::UTF8.GetBytes($s))).Replace('-', '') }
$dir = "C:\devstack\backups\snapshot-$(Get-Date -Format yyyyMMdd-HHmmss)-$Label"; New-Item -ItemType Directory -Force $dir | Out-Null

# --- code versions
$plugins = @(Get-Api '/wp/v2/plugins') | ForEach-Object { [pscustomobject]@{ plugin = $_.plugin; version = $_.version; status = $_.status } }
$theme = @(Get-Api '/wp/v2/themes?status=active')[0]
# --- settings (values only; option groups that hold no credentials)
$settings = [ordered]@{}
foreach ($g in 'general', 'products', 'tax', 'shipping', 'account') {
    try { foreach ($s in @(Get-Api "/wc/v3/settings/$g")) { if ($s.id -and $s.type -ne 'title' -and $s.type -ne 'sectionend') { $settings["$g/$($s.id)"] = (@($s.value) -join ',') } } } catch { $settings["$g/_error"] = $_.Exception.Message }
}
$gateways = @(Get-Api '/wc/v3/payment_gateways') | ForEach-Object { [pscustomobject]@{ id = $_.id; title = $_.title; enabled = $_.enabled } }
$zones = foreach ($z in @(Get-Api '/wc/v3/shipping/zones')) {
    [pscustomobject]@{ id = $z.id; name = $z.name
        locations = (@(Get-Api "/wc/v3/shipping/zones/$($z.id)/locations") | ForEach-Object { "$($_.type):$($_.code)" }) -join ','
        methods = (@(Get-Api "/wc/v3/shipping/zones/$($z.id)/methods") | ForEach-Object { "$($_.method_id)#$($_.instance_id)($(if ($_.enabled) {'on'} else {'off'}))" }) -join ',' }
}
$cartId = [int](Get-Api '/wc/v3/settings/advanced/woocommerce_cart_page_id').value
$coId = [int](Get-Api '/wc/v3/settings/advanced/woocommerce_checkout_page_id').value
$pages = foreach ($id in $cartId, $coId) { $p = Get-Api "/wp/v2/pages/$($id)?context=edit"; [pscustomobject]@{ id = $id; slug = $p.slug; content_sha256 = (Get-Sha $p.content.raw); content = $p.content.raw } }
# --- catalog fingerprint
$catalog = New-Object Collections.ArrayList
$page = 1
do {
    $batch = @(Get-Api "/wc/v3/products?per_page=100&page=$page&status=any&orderby=id&order=asc")
    foreach ($p in $batch) {
        [void]$catalog.Add([pscustomobject][ordered]@{ id = $p.id; parent = 0; name = $p.name; slug = $p.slug; status = $p.status; type = $p.type; sku = $p.sku
            regular = $p.regular_price; sale = $p.sale_price; stock_status = $p.stock_status; stock_qty = $p.stock_quantity
            images = (@($p.images) | ForEach-Object id) -join ','; categories = (@($p.categories) | ForEach-Object id) -join ','
            attributes = (@($p.attributes) | ForEach-Object { "$($_.name)=$((@($_.options)) -join '|')" }) -join ';' })
        if ($p.type -eq 'variable') {
            foreach ($v in @(Get-Api "/wc/v3/products/$($p.id)/variations?per_page=100&orderby=id&order=asc")) {
                [void]$catalog.Add([pscustomobject][ordered]@{ id = $v.id; parent = $p.id; name = ''; slug = ''; status = $v.status; type = 'variation'; sku = $v.sku
                    regular = $v.regular_price; sale = $v.sale_price; stock_status = $v.stock_status; stock_qty = $v.stock_quantity
                    images = "$($v.image.id)"; categories = ''; attributes = (@($v.attributes) | ForEach-Object { "$($_.name)=$($_.option)" }) -join ';' })
            }
        }
    }
    $page++
} while ($batch.Count -eq 100)
$catalogJson = $catalog | ConvertTo-Json -Depth 4 -Compress
$catalogSha = Get-Sha $catalogJson

# --- do the rollback zips match what production serves?
Add-Type -AssemblyName System.IO.Compression.FileSystem
function Test-ZipMatch([string]$zip, [string]$entry, [string]$url) {
    $z = [IO.Compression.ZipFile]::OpenRead($zip)
    try {
        $e = $z.GetEntry($entry); if (-not $e) { return "entry $entry missing" }
        $ms = New-Object IO.MemoryStream; $s = $e.Open(); $s.CopyTo($ms); $s.Dispose()
        $local = [BitConverter]::ToString([Security.Cryptography.SHA256]::Create().ComputeHash($ms.ToArray())).Replace('-', '')
    } finally { $z.Dispose() }
    $live = (Invoke-WebRequest -UseBasicParsing -Uri $url -TimeoutSec 60).RawContentStream.ToArray()
    $liveSha = [BitConverter]::ToString([Security.Cryptography.SHA256]::Create().ComputeHash($live)).Replace('-', '')
    return $(if ($liveSha -eq $local) { 'MATCH' } else { "DIFFERENT (zip $($local.Substring(0,12)) / live $($liveSha.Substring(0,12)))" })
}
$rollback = [ordered]@{}
if (Test-Path $RollbackCore) { $rollback['grifes-core assets/js/cep.js'] = Test-ZipMatch $RollbackCore 'grifes-core/assets/js/cep.js' "$site/wp-content/plugins/grifes-core/assets/js/cep.js?nocache=$(Get-Random)" }
if (Test-Path $RollbackTheme) {
    foreach ($f in 'style.css', 'assets/css/main.css', 'assets/js/theme.js') { $rollback["grifes-luxe $f"] = Test-ZipMatch $RollbackTheme "grifes-luxe/$f" "$site/wp-content/themes/grifes-luxe/$($f)?nocache=$(Get-Random)" }
}

$snap = [ordered]@{ taken = (Get-Date).ToString('s'); label = $Label; theme = "$($theme.stylesheet) $($theme.version)"; plugins = $plugins
    settings = $settings; gateways = $gateways; zones = @($zones); pages = @($pages | Select-Object id, slug, content_sha256)
    catalog_items = $catalog.Count; catalog_sha256 = $catalogSha; rollback_zip_check = $rollback }
$snap | ConvertTo-Json -Depth 6 | Out-File -Encoding utf8 "$dir\snapshot.json"
$catalogJson | Out-File -Encoding utf8 "$dir\catalog.json"
$pages | ConvertTo-Json -Depth 3 | Out-File -Encoding utf8 "$dir\pages.json"

Write-Host "Snapshot: $dir"
Write-Host "  theme: $($snap.theme)"
$plugins | Where-Object { $_.plugin -match 'grifes|woocommerce/|mercadopago|envioecom|extra-checkout' } | ForEach-Object { Write-Host ("  plugin: {0,-60} {1,-8} {2}" -f $_.plugin, $_.version, $_.status) }
Write-Host ("  gateways on: {0}" -f (($gateways | Where-Object enabled | ForEach-Object title) -join ', '))
$zones | ForEach-Object { Write-Host "  zone #$($_.id) '$($_.name)' [$($_.locations)] $($_.methods)" }
Write-Host ("  default customer location: '{0}'  calc taxes: {1}  ship to: '{2}'  allowed: {3}" -f $settings['general/woocommerce_default_customer_address'], $settings['general/woocommerce_calc_taxes'], $settings['general/woocommerce_ship_to_countries'], $settings['general/woocommerce_allowed_countries'])
Write-Host "  settings recorded: $($settings.Count)   catalog items (products + variations): $($catalog.Count)   catalog sha256: $catalogSha"
$rollback.GetEnumerator() | ForEach-Object { Write-Host ("  rollback zip vs live: {0,-34} {1}" -f $_.Key, $_.Value) }

if ($Compare) {
    $old = Get-Content (Join-Path $Compare 'snapshot.json') -Raw | ConvertFrom-Json
    Write-Host "`nComparison with $Compare"
    Write-Host ("  catalog: {0}" -f $(if ($old.catalog_sha256 -eq $catalogSha) { "UNCHANGED ($($catalog.Count) items)" } else { 'CHANGED - investigate' }))
    $diff = @(); foreach ($k in $settings.Keys) { $o = $old.settings.$k; if ("$o" -ne "$($settings[$k])") { $diff += "$k : '$o' -> '$($settings[$k])'" } }
    Write-Host "  settings changed: $($diff.Count)"; $diff | ForEach-Object { Write-Host "    $_" }
    Write-Host ("  gateways: {0}" -f $(if (($old.gateways | ConvertTo-Json -Compress) -eq ($gateways | ConvertTo-Json -Compress)) { 'UNCHANGED' } else { 'CHANGED' }))
    Write-Host ("  shipping zones: {0}" -f $(if (($old.zones | ConvertTo-Json -Compress) -eq (@($zones) | ConvertTo-Json -Compress)) { 'UNCHANGED' } else { 'CHANGED' }))
    Write-Host ("  cart/checkout pages: {0}" -f $(if (($old.pages | ConvertTo-Json -Compress) -eq (@($pages | Select-Object id, slug, content_sha256) | ConvertTo-Json -Compress)) { 'UNCHANGED' } else { 'CHANGED' }))
}
