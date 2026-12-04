<#
  Page-load measurement like a first-time phone visitor: fresh Chrome profile, cache disabled, 4x CPU slowdown,
  simulated mobile network. Read-only (GET only; cart/checkout get one jacket through the Store API, emptied after).
    .\devtools\perf-measure.ps1                              # local, fast3g, 390 px, 3 runs per page
    .\devtools\perf-measure.ps1 -Live -Network slow3g -Runs 1
  Reports the median of FCP, LCP, CLS, DOMContentLoaded, load, transferred KB (total / images / JS / CSS / fonts),
  request count. Output: C:\devstack\screens\perf\<Label>.json
#>
param(
    [switch]$Live,
    [switch]$ProdView,      # local: hide the local-only handbags/previews (devtools/local/production-view.php)
    [ValidateSet('none', 'fast3g', 'slow3g', '4g')][string]$Network = 'fast3g',
    [int]$Width = 390,
    [int]$Runs = 3,
    [string[]]$Pages = @('home', 'category', 'product', 'cart', 'checkout'),
    [string]$Label = '',
    [int]$Port = 9871
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
$Site = if ($Live) { 'https://grifesdeluxo.com' } else { 'http://localhost:8080' }
$Query = if ($Live) { '' } elseif ($ProdView) { 'local-preview=1&local-prod=1' } else { 'local-preview=1' }
if (-not $Label) { $Label = "$(if ($Live) { 'live' } else { 'local' })-$Network-$Width" }
function Get-Url([string]$path) { if ($Query) { "$Site$path$(if ($path -match '\?') { '&' } else { '?' })$Query" } else { "$Site$path" } }
$paths = @{ home = '/'; category = '/product-category/jaquetas-femininas/'; product = '/product/jaqueta-feminina-gola-pelo-natural-caramelo/'; cart = '/cart/'; checkout = '/checkout/'; search = '/?s=moncler&post_type=product' }
$Out = 'C:\devstack\screens\perf'; New-Item -ItemType Directory -Force $Out | Out-Null

$initJs = @'
window.__p = { lcp: 0, cls: 0 };
try { new PerformanceObserver(l => { const e = l.getEntries(); window.__p.lcp = e[e.length - 1].startTime; }).observe({ type: 'largest-contentful-paint', buffered: true }); } catch (e) {}
try { new PerformanceObserver(l => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__p.cls += e.value; }).observe({ type: 'layout-shift', buffered: true }); } catch (e) {}
'@
$readJs = @'
(() => {
  const n = performance.getEntriesByType('navigation')[0] || {};
  const fcp = (performance.getEntriesByName('first-contentful-paint')[0] || {}).startTime || 0;
  const res = performance.getEntriesByType('resource');
  const kb = f => Math.round(res.filter(f).reduce((s, r) => s + (r.transferSize || 0), 0) / 1024);
  const ext = (r, re) => re.test(r.name.split('?')[0]);
  return JSON.stringify({ fcp: Math.round(fcp), lcp: Math.round(window.__p.lcp), cls: Math.round(window.__p.cls * 1000) / 1000,
    dcl: Math.round(n.domContentLoadedEventEnd || 0), load: Math.round(n.loadEventEnd || 0),
    kb: Math.round(((n.transferSize || 0) + res.reduce((s, r) => s + (r.transferSize || 0), 0)) / 1024),
    img: kb(r => r.initiatorType === 'img' || ext(r, /\.(jpe?g|png|webp|avif|gif|svg)$/i)), js: kb(r => ext(r, /\.js$/i)), css: kb(r => ext(r, /\.css$/i)),
    font: kb(r => ext(r, /\.(woff2?|ttf|otf)$/i)), html: Math.round((n.transferSize || 0) / 1024), req: res.length + 1 });
})()
'@
$all = @()
foreach ($pg in $Pages) {
    $rows = @()
    for ($i = 1; $i -le $Runs; $i++) {
        $script:runNo++
        Start-CdpChrome "C:\devstack\tmp\perf-$Port-$pg-$i-$([Environment]::TickCount)" ($Port + ($script:runNo % 40))
        try {
            Add-InitScript $initJs
            Send-Cdp 'Network.enable' @{} | Out-Null
            Send-Cdp 'Network.setCacheDisabled' @{ cacheDisabled = $true } | Out-Null
            Set-Viewport $Width
            if ($pg -in 'cart', 'checkout') { Set-Network 'none'; Open-Url (Get-Url '/'); Set-TestCart 986 | Out-Null }
            Set-Network $(if ($Network -eq '4g') { 'none' } else { $Network })
            if ($Network -eq '4g') { Send-Cdp 'Network.emulateNetworkConditions' @{ offline = $false; latency = 85; downloadThroughput = 1200000; uploadThroughput = 600000 } | Out-Null }
            Send-Cdp 'Emulation.setCPUThrottlingRate' @{ rate = 4 } | Out-Null
            Send-Cdp 'Page.navigate' @{ url = (Get-Url $paths[$pg]) } | Out-Null
            Start-Sleep -Milliseconds 800
            Wait-Ready 'complete' 240 | Out-Null
            Start-Sleep -Seconds 3
            $r = (Invoke-Js $readJs) | ConvertFrom-Json
            $rows += $r
            if ($pg -in 'cart', 'checkout') { Set-Network 'none'; Send-Cdp 'Emulation.setCPUThrottlingRate' @{ rate = 1 } | Out-Null; Set-TestCart 0 | Out-Null }
        } finally { Stop-CdpChrome }
    }
    $med = [ordered]@{ page = $pg }
    foreach ($k in 'fcp', 'lcp', 'cls', 'dcl', 'load', 'kb', 'img', 'js', 'css', 'font', 'html', 'req') {
        $v = @($rows | ForEach-Object { $_.$k } | Sort-Object); $med[$k] = $v[[int][math]::Floor(($v.Count - 1) / 2)]
    }
    $all += [pscustomobject]$med
    Write-Host ("{0,-9} FCP {1,6} ms  LCP {2,6} ms  CLS {3,5}  DCL {4,6}  load {5,6} ms  {6,5} KB (img {7}, js {8}, css {9}, font {10}, html {11})  req {12}" -f $pg, $med.fcp, $med.lcp, $med.cls, $med.dcl, $med.load, $med.kb, $med.img, $med.js, $med.css, $med.font, $med.html, $med.req)
}
$all | ConvertTo-Json | Out-File -Encoding utf8 "$Out\$Label.json"
Write-Host "saved $Out\$Label.json"
