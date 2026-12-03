<#
  Real-browser check of the CLIENT PREVIEW through the public tunnel (headless Chrome, own profile).
    .\devtools\preview\test-browser.ps1
  Logs in with the preview password (Authorization header), loads the Bolsas page and the product pages at
  1440 px and 390 px, and measures load time. DOM checks only; photos are counted, never captured.
#>
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\_env.ps1"
. "$PSScriptRoot\..\lib\cdp.ps1"
$hostName = ((Get-Content "$Stack\preview\preview.env") -match '^PREVIEW_HOSTNAME=' -replace '^PREVIEW_HOSTNAME=', '')
$basic = (Get-Content "$Stack\secrets\preview-login.txt" -TotalCount 1).Trim()
$auth = 'Basic ' + [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($basic))
foreach ($n in 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY') { Remove-Item "Env:$n" -ErrorAction SilentlyContinue }
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d) { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(()=>{ $js })()" }
function Go([string]$u) { $sw = [Diagnostics.Stopwatch]::StartNew(); Open-Url $u; Wait-Ready -timeoutSec 120 | Out-Null; [Math]::Round($sw.Elapsed.TotalSeconds, 1) }
$imgJs = "await Promise.all([...document.images].map(i=>i.complete?0:new Promise(r=>{i.onload=i.onerror=r;setTimeout(r,30000)})));"
try {
    Start-CdpChrome 'C:\devstack\tmp\preview-browser-test' 9851
    Send-Cdp 'Network.enable' @{} | Out-Null
    Send-Cdp 'Network.setExtraHTTPHeaders' @{ headers = @{ Authorization = $auth } } | Out-Null
    Add-InitScript "window.__errs=[];window.addEventListener('error',e=>window.__errs.push(String(e.message||e.target&&e.target.src||'')),true);"
    foreach ($w in 1440, 390) {
        Set-Viewport $w
        $t = Go "https://$hostName/shop/?departamento=bolsas"
        $s = Invoke-Js "(async()=>{ $imgJs const cs=[...document.querySelectorAll('li.gl-card')]; const ids=new Set(); cs.forEach(c=>{const a=c.querySelector('a[href*=""/product/""],a[href*=""/produto/""]'); if(a) ids.add(a.href)});
 const imgs=[...document.querySelectorAll('li.gl-card img')]; return JSON.stringify({n:cs.length, links:[...ids], imgs:imgs.length, broken:imgs.filter(i=>i.complete&&i.naturalWidth===0).length, consult:cs.filter(c=>/Preço sob consulta/.test(c.textContent)).length, over:document.documentElement.scrollWidth>innerWidth})})()" | ConvertFrom-Json
        Check "${w}px Bolsas page through the tunnel" ($s.n -eq 16 -and $s.consult -eq 16 -and $s.broken -eq 0 -and -not $s.over) ("{0} cards, {1} sob consulta, {2} images ({3} broken), load {4}s, overflow {5}" -f $s.n, $s.consult, $s.imgs, $s.broken, $t, $s.over)
        if ($w -eq 1440) {
            $photos = 0; $bad = @(); $slow = 0
            foreach ($u in $s.links) {
                $tp = Go $u; if ($tp -gt $slow) { $slow = $tp }
                $p = Invoke-Js "(async()=>{ $imgJs const g=[...document.querySelectorAll('.woocommerce-product-gallery__image img')]; return JSON.stringify({g:document.querySelectorAll('.woocommerce-product-gallery__image').length, ok:[...document.querySelectorAll('.woocommerce-product-gallery__image')].filter(d=>{const i=d.querySelector('img');return i&&i.complete&&i.naturalWidth>0}).length})})()" | ConvertFrom-Json
                $photos += $p.ok; if ($p.g -ne 3 -or $p.ok -ne 3) { $bad += "$u $($p | ConvertTo-Json -Compress)" }
            }
            Check 'all 16 product pages: 3 photos each, all loaded' ($s.links.Count -eq 16 -and $photos -eq 48 -and $bad.Count -eq 0) ("{0} pages, {1} photos loaded, slowest {2}s {3}" -f $s.links.Count, $photos, $slow, ($bad -join ' | '))
        } else {
            $tp = Go $s.links[0]
            $m = J "return JSON.stringify({over:document.documentElement.scrollWidth>innerWidth, g:document.querySelectorAll('.woocommerce-product-gallery__image').length})" | ConvertFrom-Json
            Check '390px product page fits, 3-photo gallery' (-not $m.over -and $m.g -eq 3) ("load {0}s {1}" -f $tp, ($m | ConvertTo-Json -Compress))
        }
    }
    $e = J "return JSON.stringify(window.__errs)"
    Check 'no JavaScript / resource errors (last page)' ($e -eq '[]') $e
} finally { Stop-CdpChrome }
"$(@($res | Where-Object { $_ }).Count)/$($res.Count) browser checks passed via https://$hostName"
