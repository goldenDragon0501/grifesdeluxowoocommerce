<#
  Before/after screenshots of the customer journey, same views on both sides:
    .\devtools\compare-shots.ps1 -Live            # production (read-only; one jacket in a throw-away cart, emptied after)
    .\devtools\compare-shots.ps1                  # local, production view (?local-prod=1)
  Output: C:\devstack\screens\compare\<live|local>\*.png  (+ compare\index.html built by -Index)
#>
param([switch]$Live, [switch]$Index, [int]$Port = 9881)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
$root = 'C:\devstack\screens\compare'
$views = @(
    @{ id = 'home-desktop'; title = 'Homepage — desktop 1440 px' },
    @{ id = 'home-mobile'; title = 'Homepage — mobile 390 px' },
    @{ id = 'nav-mobile'; title = 'Mobile navigation (menu open)' },
    @{ id = 'footer-mobile'; title = 'Mobile footer' },
    @{ id = 'listing-mobile'; title = 'Product listing — mobile' },
    @{ id = 'listing-desktop'; title = 'Product listing — desktop' },
    @{ id = 'product-mobile'; title = 'Product page — mobile' },
    @{ id = 'product-desktop'; title = 'Product page — desktop' },
    @{ id = 'gallery-mobile'; title = 'Photo gallery — fullscreen viewer (mobile)' },
    @{ id = 'added-mobile'; title = 'Right after "Adicionar" on a phone' },
    @{ id = 'bag-mobile'; title = 'Shopping bag — mobile' },
    @{ id = 'checkout-mobile'; title = 'Checkout — mobile, CEP typed' }
)
if ($Index) {
    $rows = foreach ($v in $views) {
        "<section><h2>$($v.title)</h2><div class=""pair""><figure><figcaption>Production today (1.3.2)</figcaption><a href=""live/$($v.id).png""><img src=""live/$($v.id).png"" loading=""lazy""></a></figure><figure><figcaption>Local — proposed: Royal Emerald (core 1.3.3 + luxe 1.6.0)</figcaption><a href=""local/$($v.id).png""><img src=""local/$($v.id).png"" loading=""lazy""></a></figure></div></section>"
    }
    $html = @"
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Grifes de Luxo — before / after</title>
<style>body{margin:0;font:14px/1.5 system-ui,sans-serif;background:#FAF7EF;color:#1d1b17}header{background:#062D24;color:#E5CF9A;padding:18px 20px}h1{margin:0;font-size:20px}header p{margin:4px 0 0;color:#FAF7EF;opacity:.8}
section{padding:18px 20px;border-bottom:1px solid #e3d8c3}h2{margin:0 0 10px;font-size:16px;color:#062D24}.pair{display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start}
figure{margin:0;background:#fff;border:1px solid #e3d8c3;border-radius:6px;padding:8px}figcaption{font-weight:600;margin-bottom:6px;color:#8A6A2F}img{width:100%;height:auto;display:block;max-height:1600px;object-fit:contain;object-position:top}
@media(max-width:700px){.pair{grid-template-columns:1fr}}</style></head><body><header><h1>Grifes de Luxo — production vs proposed</h1><p>Actual screenshots, $(Get-Date -Format 'yyyy-MM-dd'). Left: grifesdeluxo.com today. Right: local copy without the unpublished handbags. Click an image for full size.</p></header>
$($rows -join "`n")
</body></html>
"@
    [IO.File]::WriteAllText("$root\index.html", $html, [Text.UTF8Encoding]::new($false)); Write-Host "index: $root\index.html"; return
}
$Site = if ($Live) { 'https://grifesdeluxo.com' } else { 'http://localhost:8080' }
$Query = if ($Live) { '' } else { 'local-preview=1&local-prod=1&local-noswitch=1' }
function Get-Url([string]$p) { if ($Query) { "$Site$p$(if ($p -match '\?') { '&' } else { '?' })$Query" } else { "$Site$p" } }
$out = "$root\$(if ($Live) { 'live' } else { 'local' })"; New-Item -ItemType Directory -Force $out | Out-Null
$product = '/product/jaqueta-feminina-gola-pelo-natural-caramelo/'
function Shot([string]$id, [int]$w, [switch]$Viewport) { if ($Viewport) { Save-Shot "$out\$id.png" $w -Viewport | Out-Null } else { Save-Shot "$out\$id.png" $w | Out-Null }; Write-Host "  $id" }
Start-CdpChrome "C:\devstack\tmp\compare-$([Environment]::TickCount)" $Port
try {
    Set-Viewport 1440
    Add-InitScript 'document.addEventListener("DOMContentLoaded", () => { const s = document.createElement("style"); s.textContent = "img[src*=\"/bolsa-\"],img[srcset*=\"/bolsa-\"]{visibility:hidden!important}"; document.head.appendChild(s); });'   # never capture supplier handbag photos
    ; Open-Url (Get-Url '/'); Shot 'home-desktop' 1440
    Open-Url (Get-Url '/product-category/jaquetas-femininas/'); Shot 'listing-desktop' 1440 -Viewport
    Open-Url (Get-Url $product); Shot 'product-desktop' 1440 -Viewport
    Set-Viewport 390
    Open-Url (Get-Url '/'); Shot 'home-mobile' 390
    [void](Invoke-Tap '.gl-header__burger'); Start-Sleep -Milliseconds 900; Shot 'nav-mobile' 390 -Viewport
    Invoke-Js "(() => { document.querySelectorAll('[data-gl-close]').forEach(b => b.click()); window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }); return 1; })()" | Out-Null; Start-Sleep -Milliseconds 900
    Shot 'footer-mobile' 390 -Viewport
    Open-Url (Get-Url '/product-category/jaquetas-femininas/'); Shot 'listing-mobile' 390
    Open-Url (Get-Url $product); Shot 'product-mobile' 390
    [void](Invoke-Tap '.woocommerce-product-gallery__trigger'); Start-Sleep -Seconds 3; Shot 'gallery-mobile' 390 -Viewport
    Open-Url (Get-Url $product)
    [void](Invoke-Tap '.gl-swatch:not([disabled])'); Start-Sleep -Milliseconds 900
    [void](Invoke-Tap '.single_add_to_cart_button'); Start-Sleep -Seconds 2; [void](Wait-Ready 'complete' 60); Start-Sleep -Seconds 2
    Invoke-Js 'window.scrollTo(0,0); 1' | Out-Null; Start-Sleep -Milliseconds 500; Shot 'added-mobile' 390 -Viewport
    Open-Url (Get-Url '/cart/'); Shot 'bag-mobile' 390
    Open-Url (Get-Url '/checkout/')
    Invoke-Js "(async () => { const f = document.getElementById('billing_postcode'); f.scrollIntoView({block:'center'}); f.focus(); for (const c of '01310100') { f.value += c; f.dispatchEvent(new Event('input', {bubbles:true})); await new Promise(r => setTimeout(r, 80)); } await new Promise(r => setTimeout(r, 6000)); return 1; })()" | Out-Null
    Shot 'checkout-mobile' 390
} finally { try { Set-TestCart 0 | Out-Null } catch {}; Stop-CdpChrome }
