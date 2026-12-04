<#
  Visual inspection set (LOCAL, production view): viewport screenshots of every customer-facing view at every width,
  plus a horizontal-overflow check. Supplier handbag photos are hidden before capture.
    .\devtools\visual-inspect.ps1                                  # default direction (Royal Emerald)
    .\devtools\visual-inspect.ps1 -Dir silk -Widths 390,1440 -Views home,category
  Views: home, category, brand, product, nav (phones/tablets: open drawer), cart, checkout, footer
  Output: C:\devstack\screens\inspect\<dir>\<view>-<width>.png, index.html
#>
param(
    [string]$Dir = 'royal',
    [int[]]$Widths = @(320, 390, 430, 768, 1024, 1440, 1920),
    [string[]]$Views = @('home', 'category', 'brand', 'product', 'nav', 'cart', 'checkout', 'footer'),
    [int]$Port = 9960
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
$site = 'http://localhost:8080'
$root = "C:\devstack\screens\inspect\$Dir"; New-Item -ItemType Directory -Force $root | Out-Null
function U([string]$p) { "$site$p$(if ($p -match '\?') { '&' } else { '?' })local-preview=1&local-prod=1&local-noswitch=1&local-dir=$Dir" }
$cat = '/product-category/jaquetas-femininas/'
$prod = '/product/jaqueta-feminina-gola-pelo-natural-caramelo/'
$mask = 'document.addEventListener("DOMContentLoaded", () => { const s = document.createElement("style"); s.textContent = "img[src*=\"/bolsa-\"],img[srcset*=\"/bolsa-\"]{visibility:hidden!important}"; document.head.appendChild(s); });'
$checkJs = "(() => JSON.stringify({ over: document.documentElement.scrollWidth - window.innerWidth, bolsa: [...document.images].filter(i => /\/bolsa-/.test(i.currentSrc || i.src)).length }))()"
$issues = @()
Start-CdpChrome "C:\devstack\tmp\inspect-$([Environment]::TickCount)" $Port
try {
    Add-InitScript $mask
    Set-Viewport 1440
    Open-Url (U $cat)
    $brand = Invoke-Js "(() => { const a = document.querySelector('.gl-chip--brand'); return a ? new URL(a.href).pathname : ''; })()"
    Set-TestCart 986 | Out-Null
    foreach ($w in $Widths) {
        Set-Viewport $w
        foreach ($v in $Views) {
            $path = switch ($v) { 'home' { '/' } 'category' { $cat } 'brand' { $brand } 'product' { $prod } 'nav' { $cat } 'cart' { '/cart/' } 'checkout' { '/checkout/' } 'footer' { $cat } }
            if ($v -eq 'nav' -and $w -ge 1024) { continue }
            Open-Url (U $path); Start-Sleep -Milliseconds 1500
            if ($v -eq 'nav') { [void](Invoke-Tap '.gl-header__burger'); Start-Sleep -Milliseconds 1000 }
            if ($v -eq 'footer') { Invoke-Js 'window.scrollTo(0, document.documentElement.scrollHeight); 1' | Out-Null; Start-Sleep -Milliseconds 1400 }
            $c = (Invoke-Js $checkJs) | ConvertFrom-Json
            if ($c.over -gt 0) { $issues += "$v-$w overflow $($c.over)px" }
            if ($c.bolsa -gt 0) { $issues += "$v-$w has $($c.bolsa) bolsa images (masked)" }
            Save-Shot "$root\$v-$w.png" $w -Viewport
        }
        Write-Host "  $w done"
    }
    Set-Viewport 1440; Open-Url (U '/'); Set-TestCart 0 | Out-Null
} finally { Stop-CdpChrome }
$rows = foreach ($v in $Views) {
    $cells = foreach ($w in $Widths) { if (Test-Path "$root\$v-$w.png") { "<td><div>$w px</div><a href=""$v-$w.png""><img src=""$v-$w.png"" loading=""lazy""></a></td>" } else { '<td></td>' } }
    "<tr><th>$v</th>$($cells -join '')</tr>"
}
$html = "<!doctype html><html><head><meta charset=""utf-8""><title>Visual inspection — $Dir</title><style>body{margin:0;font:13px system-ui;background:#FAF7EF;color:#031A15}h1{margin:0;padding:14px 18px;background:#031A15;color:#E5CF9A;font-size:18px}table{border-collapse:collapse}th,td{padding:6px;vertical-align:top;border-bottom:1px solid #e3d8c3}th{text-align:left;color:#8A6A2F;font-weight:500}td div{color:#8A6A2F;margin-bottom:4px}img{width:240px;height:auto;display:block;border:1px solid #e3d8c3}</style></head><body><h1>Visual inspection — $Dir (local, production view)</h1><table>$($rows -join "`n")</table></body></html>"
[IO.File]::WriteAllText("$root\index.html", $html, [Text.UTF8Encoding]::new($true))
if ($issues) { $issues | ForEach-Object { Write-Host "ISSUE $_" } } else { Write-Host 'no overflow, no handbag images' }
Write-Host "index: $root\index.html"
