<#
  Design-direction prototypes (LOCAL, production view): screenshots + a short animation GIF per direction.
    .\devtools\direction-shots.ps1                         # royal, a, b, c
    .\devtools\direction-shots.ps1 -Dirs silk -NoGif
  Output: C:\devstack\screens\directions\<dir>\*.png, <dir>-motion.gif, index.html
#>
param([string[]]$Dirs = @('royal', 'silk', 'arch', 'editorial'), [switch]$NoGif, [int]$Port = 9910)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
$root = 'C:\devstack\screens\directions'; New-Item -ItemType Directory -Force $root | Out-Null
$site = 'http://localhost:8080'
function U([string]$p, [string]$dir) { "$site$p$(if ($p -match '\?') { '&' } else { '?' })local-preview=1&local-prod=1&local-noswitch=1&local-dir=$dir" }
$cat = '/product-category/jaquetas-femininas/'
$i = 0
foreach ($dir in $Dirs) {
    $i++; $out = "$root\$dir"; New-Item -ItemType Directory -Force $out | Out-Null
    Write-Host "=== $dir"
    Start-CdpChrome "C:\devstack\tmp\dir-$dir-$([Environment]::TickCount)" ($Port + $i)
    try {
        Set-Viewport 1440
        Add-InitScript 'document.addEventListener("DOMContentLoaded", () => { const s = document.createElement("style"); s.textContent = "img[src*=\"/bolsa-\"],img[srcset*=\"/bolsa-\"]{visibility:hidden!important}"; document.head.appendChild(s); });'   # never capture supplier handbag photos
        
        Open-Url (U '/' $dir); Start-Sleep -Seconds 2; Save-Shot "$out\home-1440.png" 1440 -Viewport
        Open-Url (U $cat $dir); Start-Sleep -Seconds 2; Save-Shot "$out\category-1440.png" 1440 -Viewport
        # hover a card (mouse) to show the depth effect
        $pos = Invoke-Js "(() => { const c = document.querySelectorAll('ul.products > li.gl-card')[1] || document.querySelector('.gl-card'); c.scrollIntoView({block:'center', behavior:'instant'}); const r = c.getBoundingClientRect(); return JSON.stringify({ x: r.left + r.width * .78, y: r.top + r.height * .25 }); })()" | ConvertFrom-Json
        Start-Sleep -Milliseconds 600
        Send-Cdp 'Input.dispatchMouseEvent' @{ type = 'mouseMoved'; x = [int]$pos.x; y = [int]$pos.y } | Out-Null
        Start-Sleep -Milliseconds 900; Save-Shot "$out\cards-hover-1440.png" 1440 -Viewport
        Send-Cdp 'Input.dispatchMouseEvent' @{ type = 'mouseMoved'; x = 5; y = 5 } | Out-Null
        if (-not $NoGif) {
            Invoke-Js 'window.scrollTo(0,0); 1' | Out-Null; Start-Sleep -Milliseconds 800
            $frames = @(); $t = [Diagnostics.Stopwatch]::StartNew(); $k = 0
            $path = @(@(300, 250), @(700, 230), @(1100, 260), @(1350, 300), @(1000, 320), @(600, 280))
            while ($t.Elapsed.TotalSeconds -lt 7) {
                $p = $path[[int][math]::Floor($t.Elapsed.TotalSeconds) % $path.Count]
                Send-Cdp 'Input.dispatchMouseEvent' @{ type = 'mouseMoved'; x = $p[0]; y = $p[1] } | Out-Null
                $f = "$out\gif-$('{0:D3}' -f $k).png"
                $raw = Send-Cdp 'Page.captureScreenshot' @{ format = 'png'; clip = @{ x = 0; y = 0; width = 1440; height = 520; scale = 0.6 } }
                [IO.File]::WriteAllBytes($f, [Convert]::FromBase64String([regex]::Match($raw, '"data":"([^"]+)"').Groups[1].Value))
                $frames += [pscustomobject]@{ f = $f; ms = $t.ElapsedMilliseconds }; $k++
            }
            # card hover sequence
            $pos = Invoke-Js "(() => { const c = document.querySelectorAll('ul.products > li.gl-card')[1]; c.scrollIntoView({block:'center', behavior:'instant'}); const r = c.getBoundingClientRect(); return JSON.stringify({ l: r.left, t: r.top, w: r.width, h: r.height }); })()" | ConvertFrom-Json
            Start-Sleep -Milliseconds 500
            $t2 = [Diagnostics.Stopwatch]::StartNew(); $base = $t.ElapsedMilliseconds
            while ($t2.Elapsed.TotalSeconds -lt 4) {
                $a = $t2.Elapsed.TotalSeconds / 4 * 2 * [math]::PI
                Send-Cdp 'Input.dispatchMouseEvent' @{ type = 'mouseMoved'; x = [int]($pos.l + $pos.w * (0.5 + 0.38 * [math]::Cos($a))); y = [int]($pos.t + $pos.h * (0.5 + 0.38 * [math]::Sin($a))) } | Out-Null
                $f = "$out\gif-$('{0:D3}' -f $k).png"
                $raw = Send-Cdp 'Page.captureScreenshot' @{ format = 'png'; clip = @{ x = 0; y = 0; width = 1440; height = 900; scale = 0.5 } }
                [IO.File]::WriteAllBytes($f, [Convert]::FromBase64String([regex]::Match($raw, '"data":"([^"]+)"').Groups[1].Value))
                $frames += [pscustomobject]@{ f = $f; ms = $base + $t2.ElapsedMilliseconds; card = $true }; $k++
            }
            $lines = for ($j = 0; $j -lt $frames.Count; $j++) { $next = if ($j + 1 -lt $frames.Count) { $frames[$j + 1].ms } else { $frames[$j].ms + 400 }; "$($frames[$j].f)|$([math]::Max(4, [int](($next - $frames[$j].ms) / 10)))" }
            [IO.File]::WriteAllLines("$out\frames.txt", $lines)
        }
        Set-Viewport 390
        Open-Url (U '/' $dir); Start-Sleep -Seconds 2; Save-Shot "$out\home-390.png" 390 -Viewport
        Open-Url (U $cat $dir); Start-Sleep -Seconds 2; Save-Shot "$out\category-390.png" 390 -Viewport
        [void](Invoke-Tap '.gl-header__burger'); Start-Sleep -Milliseconds 1200; Save-Shot "$out\nav-390.png" 390 -Viewport
        Invoke-Js "document.querySelectorAll('[data-gl-close]').forEach(b => b.click()); 1" | Out-Null; Start-Sleep -Milliseconds 600
        Invoke-Js "(() => { const i = document.getElementById('gl-search-input'); i.focus(); return 1; })()" | Out-Null
        Send-Keys 'mon' 120; Start-Sleep -Milliseconds 700; Save-Shot "$out\search-390.png" 390 -Viewport
    } finally { Stop-CdpChrome }
    if (-not $NoGif) { & 'C:\devstack\php\php.exe' "$PSScriptRoot\gif\make-gif.php" "$out\frames.txt" "$root\$dir-motion.gif" 720 1 | Out-Null; Write-Host "  gif: $root\$dir-motion.gif"; Remove-Item "$out\gif-*.png" }
}
$names = @{ royal = 'R — Royal Emerald (combined)'; silk = 'A — Emerald Silk'; arch = 'B — Golden Architecture'; editorial = 'C — Luxury Editorial' }
$views = @('home-1440', 'category-1440', 'cards-hover-1440', 'home-390', 'category-390', 'nav-390', 'search-390')
$cols = foreach ($dir in @('royal', 'silk', 'arch', 'editorial')) { if (Test-Path "$root\$dir") { "<th>$($names[$dir])<br><a href=""http://localhost:8080/product-category/jaquetas-femininas/?local-preview=1&local-prod=1&local-dir=$dir"">open live prototype</a></th>" } }
$rows = foreach ($v in @('motion') + $views) {
    $cells = foreach ($dir in @('royal', 'silk', 'arch', 'editorial')) { if (Test-Path "$root\$dir") { $src = if ($v -eq 'motion') { "$dir-motion.gif" } else { "$dir/$v.png" }; "<td><a href=""$src""><img src=""$src"" loading=""lazy""></a></td>" } }
    "<tr><th class=""v"">$v</th>$($cells -join '')</tr>"
}
$html = "<!doctype html><html><head><meta charset=""utf-8""><title>Grifes de Luxo — design directions</title><style>body{margin:0;font:14px system-ui;background:#FAF7EF;color:#031A15}h1{margin:0;padding:16px 20px;background:#031A15;color:#E5CF9A;font-size:19px}table{border-collapse:collapse;width:100%}th,td{padding:8px;vertical-align:top;border-bottom:1px solid #e3d8c3}th{color:#062D24}th.v{width:110px;text-align:left;font-weight:500;color:#8A6A2F}img{width:100%;height:auto;display:block;border:1px solid #e3d8c3}a{color:#8A6A2F}</style></head><body><h1>Grifes de Luxo — design directions (local prototypes, actual storefront)</h1><table><tr><th></th>$($cols -join '')</tr>$($rows -join "`n")</table></body></html>"
[IO.File]::WriteAllText("$root\index.html", $html, [Text.UTF8Encoding]::new($true))
Write-Host "index: $root\index.html"
