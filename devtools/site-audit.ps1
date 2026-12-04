<#
  Customer-facing page audit (headless Chrome, CDP device emulation). Read-only: GET pages only; the cart/checkout
  pages get one jacket added to a throw-away cart session through the Store API and the cart is emptied afterwards.
  Never places an order.
    .\devtools\site-audit.ps1                         # local (coming-soon bypass), all pages x all widths
    .\devtools\site-audit.ps1 -Live -Label live        # production, same checks
    .\devtools\site-audit.ps1 -Widths 390 -Pages home,product -Shots
  Per page and width: horizontal overflow (+ offending elements), broken / distorted images, tap targets < 32 px,
  text < 12 px, blocking layers over the screen centre, JS errors, layout shift (CLS).
  Screenshots (-Shots, 390 + 1440): supplier handbag photos (file names "bolsa-*") are hidden before capture.
  Output: C:\devstack\screens\site-audit\<Label>\ (results.json + PNGs)
#>
param(
    [int[]]$Widths = @(320, 360, 375, 390, 414, 430, 768, 1024, 1440),
    [string[]]$Pages = @(),
    [switch]$Live,
    [switch]$ProdView,      # local: hide the local-only handbags/previews (devtools/local/production-view.php)
    [switch]$Shots,
    [int[]]$ShotWidths = @(390, 1440),
    [string]$Label = 'local',
    [int]$Port = 9861
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
$Site = if ($Live) { 'https://grifesdeluxo.com' } else { 'http://localhost:8080' }
$Query = if ($Live) { '' } elseif ($ProdView) { 'local-preview=1&local-prod=1' } else { 'local-preview=1' }
function Get-Url([string]$path) { if ($Query) { "$Site$path$(if ($path -match '\?') { '&' } else { '?' })$Query" } else { "$Site$path" } }
$Out = "C:\devstack\screens\site-audit\$Label"; New-Item -ItemType Directory -Force $Out | Out-Null

$all = [ordered]@{
    'home'          = '/'
    'category'      = '/product-category/jaquetas-femininas/'
    'category-ski'  = '/product-category/jaquetas-e-conjuntos-esqui/'
    'brand'         = '/marca/moncler/'
    'product'       = '/product/jaqueta-feminina-gola-pelo-natural-caramelo/'
    'product-many'  = '/product/jaqueta-masculina-meia-estacao-moncler-musgo/'
    'search'        = '/?s=moncler&post_type=product'
    'search-empty'  = '/?s=qwxyz&post_type=product'
    'cart-empty'    = '/cart/'
    'cart'          = '/cart/'
    'checkout'      = '/checkout/'
    'account'       = '/my-account/'
    'contact'       = '/contato/'
    'about'         = '/sobre/'
    'returns'       = '/politica-de-trocas/'
    'privacy'       = '/privacy-policy/'
    'notfound'      = '/pagina-que-nao-existe/'
}
if (-not $Live -and -not $ProdView) { $all['bags'] = '/product-category/bolsas/'; $all['bag-product'] = '/product/bolsa-prada-prata/' }
$names = if ($Pages.Count) { $Pages } else { @($all.Keys) }
$CartVariation = 986   # Jaqueta Moncler Boed Feminina Gola Pelo Natural - Caramelo, size P (same id on production)

$initJs = @'
window.__glErrs = []; window.__glCls = 0;
window.addEventListener('error', e => { if (e.target && e.target !== window && e.target.tagName) return; window.__glErrs.push((e.message || e.type) + ' @ ' + (e.filename || '').split('/').pop() + ':' + (e.lineno || '')); }, true);
window.addEventListener('unhandledrejection', e => window.__glErrs.push('promise: ' + (e.reason && (e.reason.message || e.reason))));
try { new PerformanceObserver(l => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__glCls += e.value; }).observe({ type: 'layout-shift', buffered: true }); } catch (e) {}
document.addEventListener('DOMContentLoaded', () => { const s = document.createElement('style'); s.textContent = 'img[src*="/bolsa-"],img[srcset*="/bolsa-"],img[data-src*="/bolsa-"]{visibility:hidden!important}'; document.head.appendChild(s); });
'@

$measureJs = @'
(async () => {
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  const d = el => (el.id ? '#' + el.id : el.tagName.toLowerCase()) + (el.classList.length ? '.' + [...el.classList].slice(0, 2).join('.') : '');
  const H = document.documentElement.scrollHeight;
  for (let y = 0; y < H; y += innerHeight * 0.8) { scrollTo({ top: y, behavior: 'instant' }); await sleep(90); }
  scrollTo({ top: 0, behavior: 'instant' }); await sleep(700);
  const vw = document.documentElement.clientWidth, vh = innerHeight;
  const visible = el => { const cs = getComputedStyle(el); if (cs.display === 'none' || cs.visibility === 'hidden' || +cs.opacity === 0) return false; const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
  const clippedBy = el => { let p = el.parentElement; while (p && p !== document.documentElement) { const o = getComputedStyle(p); if (/(hidden|clip|auto|scroll)/.test(o.overflowX)) { const pr = p.getBoundingClientRect(); if (pr.right <= vw + 1 && pr.left >= -1) return true; } p = p.parentElement; } return false; };
  const offscreenDrawer = el => { let p = el; while (p && p !== document.body) { const cs = getComputedStyle(p); if (cs.position === 'fixed' && (cs.visibility === 'hidden' || p.getAttribute('aria-hidden') === 'true' || p.hidden)) return true; p = p.parentElement; } return false; };
  const wide = [];
  for (const el of document.querySelectorAll('body *')) {
    const r = el.getBoundingClientRect(); if (!r.width) continue;
    if ((r.right > vw + 1 || r.left < -1) && visible(el) && !offscreenDrawer(el) && !clippedBy(el)) wide.push(d(el) + ' [' + Math.round(r.left) + '..' + Math.round(r.right) + ']');
  }
  const imgs = [...document.images].filter(visible);
  const broken = imgs.filter(i => i.complete && i.naturalWidth === 0 && !/bolsa-/.test(i.currentSrc || i.src)).map(i => (i.currentSrc || i.src || i.dataset.src || '').split('/').pop());
  const distorted = imgs.filter(i => { if (!i.naturalWidth) return false; const cs = getComputedStyle(i); if (cs.objectFit !== 'fill') return false; const r = i.getBoundingClientRect(); if (r.width < 30) return false; return Math.abs((i.naturalWidth / i.naturalHeight) / (r.width / r.height) - 1) > 0.04; }).map(i => (i.currentSrc || i.src).split('/').pop());
  const small = [];
  for (const el of document.querySelectorAll('a[href],button,input:not([type=hidden]),select,textarea,[role=button],summary')) {
    if (!visible(el) || offscreenDrawer(el)) continue;
    const r = el.getBoundingClientRect();
    const inline = el.tagName === 'A' && getComputedStyle(el).display === 'inline' && el.closest('p,li,td,.woocommerce-privacy-policy-text,.woocommerce-terms-and-conditions-wrapper') && el.parentElement.textContent.trim().length > el.textContent.trim().length + 8;
    if (inline) continue;
    const isRadio = el.type === 'radio' || el.type === 'checkbox';
    const lab = isRadio && el.id ? document.querySelector('label[for="' + el.id + '"]') : null;
    const h = lab ? Math.max(r.height, lab.getBoundingClientRect().height) : r.height;
    const w = lab ? Math.max(r.width, lab.getBoundingClientRect().width) : r.width;
    if (h < 32 || w < 32) small.push(d(el) + ' ' + Math.round(w) + 'x' + Math.round(h) + ' "' + (el.textContent || el.value || el.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim().slice(0, 24) + '"');
  }
  let tiny = 0; const tinyEx = [];
  for (const el of document.querySelectorAll('body *')) {
    if (![...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim().length > 1) || !visible(el) || offscreenDrawer(el)) continue;
    const fs = parseFloat(getComputedStyle(el).fontSize); if (fs < 12) { tiny++; if (tinyEx.length < 4) tinyEx.push(d(el) + ' ' + fs + 'px "' + el.textContent.trim().slice(0, 20) + '"'); }
  }
  const layers = [];
  for (const el of document.querySelectorAll('body *')) {
    const cs = getComputedStyle(el); if (!['fixed', 'absolute'].includes(cs.position) || !visible(el) || cs.pointerEvents === 'none') continue;
    const r = el.getBoundingClientRect(); if (r.width * r.height < vw * vh * 0.5 || r.bottom <= 0 || r.top >= vh) continue;
    if (cs.backgroundColor === 'rgba(0, 0, 0, 0)' && cs.backdropFilter === 'none') continue;
    layers.push(d(el) + ' bg=' + cs.backgroundColor);
  }
  const c = document.elementFromPoint(vw / 2, vh / 2);
  const h1 = [...document.querySelectorAll('h1')].filter(visible).map(h => h.textContent.replace(/\s+/g, ' ').trim().slice(0, 60));
  return JSON.stringify({ title: document.title, h1, status: document.body.classList.contains('error404') ? 404 : 200,
    overflow: document.documentElement.scrollWidth - vw, wide: wide.slice(0, 6), wideCount: wide.length,
    broken, distorted: distorted.slice(0, 5), small: small.slice(0, 8), smallCount: small.length, tiny, tinyEx,
    layers, centre: c ? d(c) : null, errs: window.__glErrs, cls: Math.round(window.__glCls * 1000) / 1000, height: document.documentElement.scrollHeight });
})()
'@

Start-CdpChrome "C:\devstack\tmp\site-audit-$Label" $Port
$results = @()
try {
    Add-InitScript $initJs
    Send-Cdp 'Network.enable' @{} | Out-Null
    Send-Cdp 'Network.setCacheDisabled' @{ cacheDisabled = $false } | Out-Null
    Set-Viewport 390; Open-Url (Get-Url '/')   # session cookie for the Store API
    foreach ($n in $names) {
        $path = $all[$n]
        if ($n -in 'cart', 'checkout') { Set-Viewport 1440; Open-Url (Get-Url '/'); Set-TestCart $CartVariation | Out-Null }
        if ($n -eq 'cart-empty') { Set-Viewport 1440; Open-Url (Get-Url '/'); Set-TestCart 0 | Out-Null }
        foreach ($w in $Widths) {
            Set-Viewport $w
            Open-Url (Get-Url $path)
            $m = (Invoke-Js $measureJs) | ConvertFrom-Json
            $m | Add-Member page $n; $m | Add-Member width $w
            $flag = @()
            if ($m.overflow -gt 0 -or $m.wideCount) { $flag += "OVERFLOW $($m.overflow)px/$($m.wideCount)el" }
            if ($m.broken.Count) { $flag += "BROKEN-IMG $($m.broken.Count)" }
            if ($m.distorted.Count) { $flag += "DISTORTED $($m.distorted.Count)" }
            if ($m.smallCount) { $flag += "small-tap $($m.smallCount)" }
            if ($m.tiny) { $flag += "tiny-text $($m.tiny)" }
            if ($m.layers.Count) { $flag += "LAYER $($m.layers -join ';')" }
            if ($m.errs.Count) { $flag += "JS-ERR $($m.errs.Count)" }
            if ($m.cls -gt 0.1) { $flag += "CLS $($m.cls)" }
            Write-Host ("{0,-13} {1,5}  {2}" -f $n, $w, $(if ($flag) { $flag -join ' | ' } else { 'ok' }))
            if ($Shots -and $w -in $ShotWidths) { Save-Shot "$Out\$n-$w.png" $w | Out-Null }
            $results += $m
        }
    }
    Set-Viewport 1440; Open-Url (Get-Url '/'); Set-TestCart 0 | Out-Null
} finally { Stop-CdpChrome }
$results | ConvertTo-Json -Depth 6 | Out-File -Encoding utf8 "$Out\results.json"
Write-Host "results: $Out\results.json"
