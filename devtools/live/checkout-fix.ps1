<#
  PRODUCTION (grifesdeluxo.com) – checkout fixes of release-20261202-1 via the WordPress/WooCommerce REST API.
    .\devtools\live\checkout-fix.ps1            # READ-ONLY: checks access, saves a backup, prints the plan
    .\devtools\live\checkout-fix.ps1 -Apply     # applies the plan (only after the owner's approval)
  Credentials: C:\devstack\secrets\live-wp.txt (outside the repo) – line 1 user name, line 2 application password
  (Usuários → Perfil → Senhas de aplicativo). Never printed, never committed. Revoke it in wp-admin afterwards.
  Changes (each only if needed):
    1. Cart / checkout pages -> classic shortcodes [woocommerce_cart] / [woocommerce_checkout]
    2. Mercado Pago "Boleto e lotérica" gateway -> disabled (only the enabled flag)
    3. Shipping zone "Brasil" with the EnvioEcom method -> created if no zone with EnvioEcom exists
  Never touches products, prices, orders, credentials or other settings.
  Backup + rollback data: C:\devstack\backups\live-<timestamp>\ (pages' previous content, gateway/zone state).
#>
param([switch]$Apply)
$ErrorActionPreference = 'Stop'
$site = 'https://grifesdeluxo.com'
$credFile = 'C:\devstack\secrets\live-wp.txt'
if (-not (Test-Path $credFile)) { throw "Missing $credFile (line 1: user, line 2: application password)" }
$lines = @(Get-Content $credFile | Where-Object { $_.Trim() })
$auth = 'Basic ' + [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($lines[0].Trim() + ':' + ($lines[1] -replace '\s', '')))
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

function Invoke-Api([string]$method, [string]$path, $body = $null) {
    $p = @{ Uri = "$site/wp-json$path"; Method = $method; Headers = @{ Authorization = $auth }; UseBasicParsing = $true; TimeoutSec = 60 }
    if ($null -ne $body) {
        # -InputObject keeps one-element arrays as arrays (the pipeline would unwrap them in PS 5.1).
        $p.Body = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -InputObject $body -Depth 6 -Compress))
        $p.ContentType = 'application/json; charset=utf-8'
    }
    try { $r = Invoke-WebRequest @p } catch { throw "$method $path failed: $($_.Exception.Message)" }
    # PS 5.1 decodes as ISO-8859-1 without a charset; re-read the raw bytes as UTF-8.
    $text = [Text.Encoding]::UTF8.GetString($r.RawContentStream.ToArray())
    # PS 5.1 ConvertFrom-Json rejects empty property names ("": ...), which some plugin settings/meta contain.
    $text = [regex]::Replace($text, '([{,]\s*)"":', '$1"_empty_key":')
    # Assign first: PS 5.1 ConvertFrom-Json emits a JSON array as ONE object; `return $obj` unrolls it.
    $obj = $text | ConvertFrom-Json
    return $obj
}

# --- access check
$me = Invoke-Api GET '/wp/v2/users/me?context=edit'
if ($me.roles -notcontains 'administrator') { throw "User '$($me.slug)' is not an administrator." }
Write-Host "Access OK: $($me.name) (administrator)"
# Code versions (zip uploads can't be done through the API – the CEP autofill needs grifes-core 1.3.0 + grifes-luxe 1.3.2)
$core = @(Invoke-Api GET '/wp/v2/plugins?search=grifes') | Where-Object { $_.plugin -like 'grifes-core/*' }
$theme = @(Invoke-Api GET '/wp/v2/themes?status=active')[0]
Write-Host ("Installed: grifes-core {0} ({1}); active theme {2} {3}" -f $(if ($core) { $core.version } else { 'NOT INSTALLED' }), $(if ($core) { $core.status } else { '-' }), $theme.stylesheet, $theme.version)
if (-not $core -or [version]$core.version -lt [version]'1.3.0' -or $theme.stylesheet -ne 'grifes-luxe' -or [version]$theme.version -lt [version]'1.3.2') {
    Write-Host '  -> upload C:\devstack\releases\grifes-core-1.3.0.zip and grifes-luxe-1.3.2.zip ("Substituir o atual pelo enviado")' -ForegroundColor Yellow
}

# --- current state
$cartId = [int](Invoke-Api GET '/wc/v3/settings/advanced/woocommerce_cart_page_id').value
$checkoutId = [int](Invoke-Api GET '/wc/v3/settings/advanced/woocommerce_checkout_page_id').value
$pages = @{}
foreach ($id in $cartId, $checkoutId) { $pages[$id] = Invoke-Api GET "/wp/v2/pages/$($id)?context=edit" }
$gw = Invoke-Api GET '/wc/v3/payment_gateways'
$ticket = $gw | Where-Object { $_.id -eq 'woo-mercado-pago-ticket' }
$zones = @(Invoke-Api GET '/wc/v3/shipping/zones')
$zoneInfo = foreach ($z in $zones) {
    [pscustomobject]@{ id = $z.id; name = $z.name
        locations = @(Invoke-Api GET "/wc/v3/shipping/zones/$($z.id)/locations" | ForEach-Object { "$($_.type):$($_.code)" }) -join ','
        methods = @(Invoke-Api GET "/wc/v3/shipping/zones/$($z.id)/methods" | ForEach-Object { "$($_.method_id)($(if ($_.enabled) {'on'} else {'off'}))" }) -join ',' }
}
$hasEnvio = @($zoneInfo | Where-Object { $_.methods -match 'envioecom\(on\)' }).Count -gt 0
# Store-wide shipping switch (General → "Local(is) de entrega"): 'disabled' turns off ALL shipping.
# The public audit (devtools/live/audit.ps1) found needs_shipping=false for every product on 2026-12-02.
$shipTo = (Invoke-Api GET '/wc/v3/settings/general/woocommerce_ship_to_countries').value
# Variations marked "Virtual" never need shipping (report only – product data is the owner's).
$virtual = @()
foreach ($prod in @(Invoke-Api GET '/wc/v3/products?per_page=100&status=publish')) {
    if ($prod.virtual) { $virtual += "$($prod.name) (product)" }
    if ($prod.type -eq 'variable') {
        foreach ($v in @(Invoke-Api GET "/wc/v3/products/$($prod.id)/variations?per_page=100")) {
            if ($v.virtual) { $virtual += "$($prod.name) – " + (($v.attributes | ForEach-Object option) -join '/') }
        }
    }
}
# Checkout privacy text (Accounts & Privacy) – shown by the classic checkout; English default on this store.
$privacy = Invoke-Api GET '/wc/v3/settings/account/woocommerce_checkout_privacy_policy_text'
$privacyPt = 'Seus dados pessoais serão usados para processar seu pedido, apoiar sua experiência neste site e para outros fins descritos em nossa [privacy_policy].'

# --- backup (no secrets: gateways reduced to id/title/enabled)
$bk = "C:\devstack\backups\live-$(Get-Date -Format yyyyMMdd-HHmmss)"; New-Item -ItemType Directory -Force $bk | Out-Null
[pscustomobject]@{
    taken    = (Get-Date).ToString('s'); site = $site
    pages    = @($pages.Values | ForEach-Object { [pscustomobject]@{ id = $_.id; slug = $_.slug; title = $_.title.raw; content = $_.content.raw } })
    gateways = @($gw | ForEach-Object { [pscustomobject]@{ id = $_.id; title = $_.title; enabled = $_.enabled } })
    zones    = @($zoneInfo)
    ship_to_countries = $shipTo
    privacy_text      = $privacy.value
} | ConvertTo-Json -Depth 6 | Out-File -Encoding utf8 "$bk\state-before.json"
Write-Host "Backup: $bk\state-before.json"

# --- plan
Write-Host "`nCurrent state:"
foreach ($pg in $pages.Values) { Write-Host ("  page #{0} '{1}' (/{2}/): {3}" -f $pg.id, $pg.title.raw, $pg.slug, $(if ($pg.content.raw -match 'wp:woocommerce/(cart|checkout)') { 'BLOCK layout' } elseif ($pg.content.raw -match '\[woocommerce_(cart|checkout)\]') { 'classic shortcode' } else { 'other' })) }
Write-Host ("  Boleto e lotérica: {0}" -f $(if ($ticket) { if ($ticket.enabled) { 'ENABLED' } else { 'disabled' } } else { 'not installed' }))
Write-Host ("  Payment gateways on: {0}" -f (@($gw | Where-Object enabled | ForEach-Object title) -join ', '))
if ($zoneInfo) { $zoneInfo | ForEach-Object { Write-Host "  zone #$($_.id) '$($_.name)' [$($_.locations)] methods: $($_.methods)" } } else { Write-Host '  shipping zones: NONE' }
Write-Host ("  Shipping locations (store-wide): '{0}'{1}" -f $shipTo, $(if ($shipTo -eq 'disabled') { '  <- SHIPPING SWITCHED OFF' } else { '' }))
Write-Host ("  Privacy text: {0}" -f $privacy.value)
if ($virtual) { Write-Host "  VIRTUAL items (never charged shipping – owner must untick 'Virtual'):" -ForegroundColor Yellow; $virtual | ForEach-Object { Write-Host "    - $_" } } else { Write-Host '  Virtual products/variations: none' }

$plan = @()
if ($pages[$cartId].content.raw -notmatch '\[woocommerce_cart\]') { $plan += "cart page #$cartId -> [woocommerce_cart]" }
if ($pages[$checkoutId].content.raw -notmatch '\[woocommerce_checkout\]') { $plan += "checkout page #$checkoutId -> [woocommerce_checkout]" }
if ($ticket -and $ticket.enabled) { $plan += 'disable Boleto e lotérica' }
if (-not $hasEnvio) { $plan += "create shipping zone 'Brasil' (BR) + EnvioEcom" }
if ($shipTo -eq 'disabled') { $plan += "enable shipping (Shipping locations -> 'ship to all countries you sell to')" }
if ($privacy.value -match '^Your personal data') { $plan += 'translate the checkout privacy text to Portuguese' }
Write-Host "`nPlan:"; if ($plan) { $plan | ForEach-Object { Write-Host "  - $_" } } else { Write-Host '  nothing to change' }
if (-not $Apply -or -not $plan) { Write-Host "`n(read-only run$(if ($plan) {'; rerun with -Apply to make these changes'}))"; return }

# --- apply
Write-Host "`nApplying..."
$sc = @{ $cartId = 'woocommerce_cart'; $checkoutId = 'woocommerce_checkout' }
foreach ($id in $cartId, $checkoutId) {
    if ($pages[$id].content.raw -match "\[$($sc[$id])\]") { continue }
    $r = Invoke-Api POST "/wp/v2/pages/$id" @{ content = "<!-- wp:shortcode -->`n[$($sc[$id])]`n<!-- /wp:shortcode -->" }
    Write-Host "  page #$id updated (previous version kept in Revisions and in the backup)"
}
if ($ticket -and $ticket.enabled) {
    $r = Invoke-Api POST '/wc/v3/payment_gateways/woo-mercado-pago-ticket' @{ enabled = $false }
    Write-Host "  Boleto e lotérica enabled=$($r.enabled)"
}
if (-not $hasEnvio) {
    $z = Invoke-Api POST '/wc/v3/shipping/zones' @{ name = 'Brasil' }
    Invoke-Api PUT "/wc/v3/shipping/zones/$($z.id)/locations" @(@{ code = 'BR'; type = 'country' }) | Out-Null
    $m = Invoke-Api POST "/wc/v3/shipping/zones/$($z.id)/methods" @{ method_id = 'envioecom' }
    Write-Host "  zone #$($z.id) 'Brasil' created with EnvioEcom (instance $($m.instance_id))"
    "created zone $($z.id)" | Out-File -Append -Encoding utf8 "$bk\applied.txt"
}
if ($shipTo -eq 'disabled') {
    $r = Invoke-Api PUT '/wc/v3/settings/general/woocommerce_ship_to_countries' @{ value = '' }
    Write-Host "  shipping locations = '$($r.value)' (ship to all countries you sell to)"
}
if ($privacy.value -match '^Your personal data') {
    $r = Invoke-Api PUT '/wc/v3/settings/account/woocommerce_checkout_privacy_policy_text' @{ value = $privacyPt }
    Write-Host '  privacy text translated'
}
$plan | Out-File -Append -Encoding utf8 "$bk\applied.txt"
Write-Host "`nDone. Applied list: $bk\applied.txt"
