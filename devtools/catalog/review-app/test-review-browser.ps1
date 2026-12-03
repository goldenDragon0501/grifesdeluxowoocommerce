<#
  Real-browser test of the client review app (headless Chrome) on a SEPARATE test instance (port 8095, data in
  C:\devstack\tmp\review-browser-data) - the real review database is never touched.
    .\devtools\catalog\review-app\test-review-browser.ps1            # local test instance
  Mobile 390 px + desktop 1440 px, slow connection, persistence after refresh, admin view of client changes.
  Screenshots hide every photo (layout only): C:\devstack\tmp\review-*.png
#>
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\_env.ps1"
. "$PSScriptRoot\..\..\lib\cdp.ps1"
$port = 8095; $base = "http://127.0.0.1:$port/catalogo-revisao"; $data = "$Stack\tmp\review-browser-data"
$logins = @{}; Get-Content "$Stack\secrets\review-login.txt" | Where-Object { $_ -match '^([a-z]+)\s+\S+\s+(\S+)$' } | ForEach-Object { $logins[$Matches[1]] = $Matches[2] }
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d = '') { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(async()=>{ $js })()" }
function Wait-For([string]$cond, [int]$sec = 30) { for ($i = 0; $i -lt $sec * 4; $i++) { if ((J "return !!($cond)") -eq $true) { return $true }; Start-Sleep -Milliseconds 250 }; $false }
function Sign-In([string]$user) {
    Open-Url "$base/"
    $pw = $logins[$user]
    J "document.querySelector('#u').value='$user'; document.querySelector('#p').value='$pw'; document.querySelector('form').submit(); return 1" | Out-Null
    Start-Sleep 2; Wait-For "document.querySelector('.top')" 60 | Out-Null
}
$hide = "(function(){var s=document.createElement('style');s.textContent='img{visibility:hidden!important}figure,.slot,.vf,.card .im{background-image:none!important}';document.documentElement.appendChild(s)})();"

Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match "127\.0\.0\.1:$port" } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
Remove-Item $data -Recurse -Force -ErrorAction SilentlyContinue; New-Item -ItemType Directory -Force $data | Out-Null
Copy-Item 'C:\devstack\catalog\review\seed.json' $data
$env:GL_REVIEW_DATA = $data
$srv = Start-Process $Php -ArgumentList '-d', 'extension=pdo_sqlite', '-S', "127.0.0.1:$port", '-t', "`"$WebRoot`"", "`"$PSScriptRoot\..\..\preview\router.php`"" -WindowStyle Hidden -PassThru -RedirectStandardError "$Stack\tmp\review-browser-server.log" -RedirectStandardOutput "$Stack\tmp\review-browser-server.out.log"
Remove-Item Env:GL_REVIEW_DATA
for ($i = 0; $i -lt 40 -and -not (Test-Port $port); $i++) { Start-Sleep -Milliseconds 250 }
try {
    Start-CdpChrome 'C:\devstack\tmp\review-browser-profile' 9852
    Add-InitScript ("window.__errs=[];window.addEventListener('error',e=>window.__errs.push(String(e.message||'')));window.addEventListener('unhandledrejection',e=>window.__errs.push(String(e.reason)));document.addEventListener('DOMContentLoaded',function(){" + $hide + "});")

    # ---------------- mobile 390 px, client
    Set-Viewport 390
    Sign-In 'flavia'
    $s = J "await new Promise(r=>setTimeout(r,1500)); const imgs=[...document.querySelectorAll('.card img')]; return JSON.stringify({cards:document.querySelectorAll('.card').length, total:document.querySelector('.prog b')&&document.querySelector('.prog b').textContent, title:document.title, over:document.documentElement.scrollWidth>innerWidth, loaded:imgs.filter(i=>i.complete&&i.naturalWidth>0).length, imgs:imgs.length, nav:[...document.querySelectorAll('.cats button')].map(b=>b.textContent.replace(/\d+$/,'')).join('|'), modes:[...document.querySelectorAll('.modes button')].map(b=>b.textContent).join('|')})" | ConvertFrom-Json
    Check '390px: client logs in and sees the app' ($s.title -match 'Central de Sele' -and $s.cards -eq 40) ("{0} cards on the first page, total photos shown: {1}" -f $s.cards, $s.total)
    Check '390px: progress shows 434 photos' ($s.total -eq '434')
    Check '390px: navigation + both viewing modes' ($s.nav -match 'Bolsas\|.*Óculos' -and $s.nav -match 'Marca a confirmar' -and $s.nav -match 'Produtos rejeitados' -and $s.modes -eq 'Produtos agrupados|Todas as fotos') $s.nav
    Check '390px: no horizontal scrolling (list)' (-not $s.over)
    Check '390px: thumbnails lazy-loaded (not all at once)' ($s.loaded -lt $s.imgs -or $s.imgs -le 40) ("{0}/{1} card images loaded in view" -f $s.loaded, $s.imgs)
    J "document.querySelector('[data-a=cat][data-v=""Bolsas""]').click(); return 1" | Out-Null; Start-Sleep -Milliseconds 400
    $c = J "return document.querySelector('.count').textContent + ' / req:' + document.querySelectorAll('.req button').length"
    Check '390px: Bolsas category + requested-collection block (Gucci/LV/Prada/Hermès)' ($c -match '^\d+ produtos' -and $c -match 'req:4') $c
    Save-Shot "$Stack\tmp\review-390-list.png" 390 -Viewport

    # open a product, select it, edit price, autosave
    J "location.hash='#p/GL-LV-008'; window.dispatchEvent(new PopStateEvent('popstate')); return 1" | Out-Null
    Wait-For "document.querySelector('.sheet .acts')" | Out-Null
    $p = J "return JSON.stringify({fig:document.querySelectorAll('.gal figure').length, slots:[...document.querySelectorAll('.slot span')].map(s=>s.textContent).join('|'), acts:[...document.querySelectorAll('.acts .big')].map(b=>b.textContent).join('|'), save:!!document.querySelector('.foot .big.save'), over:document.documentElement.scrollWidth>innerWidth||document.querySelector('.sheet').scrollWidth>innerWidth, unc:document.querySelector('#uncert').textContent})" | ConvertFrom-Json
    Check '390px: product sheet with swipe gallery + 4 positions' ($p.fig -ge 4 -and $p.slots -match 'Frente\|Verso ou lateral\|Interior\|Detalhes') ("{0} photos; {1}" -f $p.fig, $p.slots)
    Check '390px: large action buttons' ($p.acts -eq 'Quero este produto|Precisa de correção|Não quero este produto' -and $p.save) $p.acts
    Check '390px: uncertain information labelled' ($p.unc -match 'Modelo a confirmar' -and $p.unc -match 'Medidas a confirmar') $p.unc
    Check '390px: no horizontal scrolling (product)' (-not $p.over)
    Invoke-Tap '.acts .big.yes' | Out-Null; Start-Sleep 2
    Check '390px: "Quero este produto" saved' ((J "return document.querySelector('.acts .big.yes').classList.contains('on')") -eq $true)
    Invoke-Tap '.sheet input[data-k=price]' | Out-Null; Send-Keys '7500' 60; Start-Sleep 3
    $sv = J "return document.querySelector('#footMsg').textContent"
    Check '390px: autosave of a typed field' ($sv -match 'Salvo') $sv
    Invoke-Tap '.prio button[data-v="Alta prioridade"]' | Out-Null; Start-Sleep 2
    Save-Shot "$Stack\tmp\review-390-product.png" 390 -Viewport
    # refresh: data comes back from the server
    Open-Url "$base/#p/GL-LV-008"; Wait-For "document.querySelector('.sheet input[data-k=price]')" | Out-Null
    $r = J "return JSON.stringify({price:document.querySelector('.sheet input[data-k=price]').value, yes:document.querySelector('.acts .big.yes').classList.contains('on'), prio:(document.querySelector('.prio button.on')||{}).textContent})" | ConvertFrom-Json
    Check 'after browser refresh: price, selection and priority restored' ($r.price -eq '7500' -and $r.yes -and $r.prio -eq 'Alta prioridade') ($r | ConvertTo-Json -Compress)

    # fullscreen viewer + zoom
    J "document.querySelector('.gal .zoom').click(); return 1" | Out-Null
    Wait-For "(()=>{const i=document.querySelector('.viewer .vf img');return i&&i.complete&&i.naturalWidth>0})()" 30 | Out-Null
    $w1 = J "return document.querySelector('.viewer .vf img').getBoundingClientRect().width"
    J "document.querySelector('.viewer [data-v=zoom]').click(); return 1" | Out-Null; Start-Sleep -Milliseconds 600
    $w2 = J "return document.querySelector('.viewer .vf.z img') ? document.querySelector('.viewer .vf.z img').getBoundingClientRect().width : 0"
    Check 'fullscreen viewer (original photo) + zoom' ($w1 -gt 100 -and $w2 -gt $w1 * 1.8) ("{0:n0}px -> {1:n0}px" -f $w1, $w2)
    J "document.querySelector('.viewer [data-v=close]').click(); return 1" | Out-Null

    # photo management: main photo, add from collection, separate
    $first = J "return document.querySelectorAll('.sheet .ph[data-a=pmenu]')[1].getAttribute('data-f')"
    J "document.querySelectorAll('.sheet .ph[data-a=pmenu]')[1].click(); return 1" | Out-Null; Start-Sleep -Milliseconds 400
    J "document.querySelector('.modal [data-o=main]').click(); return 1" | Out-Null; Start-Sleep 2
    Check 'photo menu: choose main photo' ((J "return document.querySelectorAll('.sheet .ph[data-a=pmenu]')[0].getAttribute('data-f')") -eq $first)
    $n0 = [int](J "return document.querySelectorAll('.sheet .ph[data-a=pmenu]').length")
    J "document.querySelector('[data-a=addphotos]').click(); return 1" | Out-Null; Start-Sleep -Milliseconds 500
    $sug = [int](J "return document.querySelectorAll('.modal [data-c]').length")
    J "document.querySelector('.modal [data-c]').click(); document.querySelector('.modal .mf .big').click(); return 1" | Out-Null; Start-Sleep 2.5
    $n1 = [int](J "return document.querySelectorAll('.sheet .ph[data-a=pmenu]').length")
    Check 'add photo from the collection (automatic suggestions)' ($sug -gt 0 -and $n1 -eq $n0 + 1) ("{0} suggested, photos {1} -> {2}" -f $sug, $n0, $n1)
    J "document.querySelector('[data-a=selstart]').click(); return 1" | Out-Null; Start-Sleep -Milliseconds 500
    J "document.querySelectorAll('.sheet .ph[data-a=pick]')[$n1 - 1].click(); return 1" | Out-Null; Start-Sleep -Milliseconds 300
    J "document.querySelector('.selbar [data-s=split]').click(); return 1" | Out-Null; Start-Sleep 2.5
    $n2 = [int](J "return document.querySelectorAll('.sheet .ph[data-a=pmenu]').length")
    Check 'select photos + "Separar fotos" (new product)' ($n2 -eq $n1 - 1) ("photos {0} -> {1}" -f $n1, $n2)
    # undo button in the header
    J "history.back(); return 1" | Out-Null; Start-Sleep 1
    J "document.querySelector('[data-a=undo]').click(); return 1" | Out-Null; Start-Sleep -Milliseconds 400
    J "document.querySelector('.modal .mf .big.save').click(); return 1" | Out-Null; Start-Sleep 2
    $t = J "return [...document.querySelectorAll('.toast')].map(t=>t.textContent).join('|')"
    Check '"Desfazer" (undo last change)' ($t -match 'desfeita') $t

    # all photos mode
    J "document.querySelector('[data-a=tab][data-v=fotos]').click(); return 1" | Out-Null; Start-Sleep 1
    $f = J "return JSON.stringify({count:document.querySelector('.count').textContent, tiles:document.querySelectorAll('.pgrid .ph').length, over:document.documentElement.scrollWidth>innerWidth})" | ConvertFrom-Json
    Check '390px: "Todas as fotos" lists the whole collection' ($f.count -match '^434 fotos' -and -not $f.over) ("{0}; {1} tiles on the first page" -f $f.count, $f.tiles)
    Save-Shot "$Stack\tmp\review-390-photos.png" 390 -Viewport

    # ---------------- slow mobile connection (fast 3G ~1.6 Mbit/s, 150 ms; slow 3G ~400 kbit/s, 400 ms)
    foreach ($net in 'fast3g', 'slow3g') {
        Set-Network $net
        Send-Cdp 'Network.clearBrowserCache' @{} | Out-Null; Send-Cdp 'Network.setCacheDisabled' @{ cacheDisabled = $true } | Out-Null
        $sw = [Diagnostics.Stopwatch]::StartNew()
        Send-Cdp 'Page.navigate' @{ url = "$base/" } | Out-Null; Start-Sleep -Milliseconds 300
        Wait-For "document.querySelectorAll('.card').length>=40" 120 | Out-Null; $tList = $sw.Elapsed.TotalSeconds
        Wait-For "[...document.querySelectorAll('.card img')].slice(0,4).every(i=>i.complete&&i.naturalWidth>0)" 120 | Out-Null; $tImg = $sw.Elapsed.TotalSeconds
        $kb = J "return Math.round(performance.getEntriesByType('resource').reduce((a,e)=>a+(e.transferSize||0),0)/1024)"
        Check "$net`: product list usable" ($tList -lt 30) ("list {0:n1}s, first photos {1:n1}s, {2} KB transferred" -f $tList, $tImg, $kb)
    }
    Set-Network 'none'; Send-Cdp 'Network.setCacheDisabled' @{ cacheDisabled = $false } | Out-Null

    # ---------------- desktop 1440 px
    Set-Viewport 1440
    Open-Url "$base/"; Wait-For "document.querySelector('.card')" | Out-Null
    $d = J "return JSON.stringify({over:document.documentElement.scrollWidth>innerWidth, cols:getComputedStyle(document.querySelector('.grid')).gridTemplateColumns.split(' ').length})" | ConvertFrom-Json
    Check '1440px: grid layout, no horizontal scrolling' (-not $d.over -and $d.cols -ge 5) ("{0} columns" -f $d.cols)
    Save-Shot "$Stack\tmp\review-1440-list.png" 1440 -Viewport
    J "location.hash='#p/GL-GUC-002'; window.dispatchEvent(new PopStateEvent('popstate')); return 1" | Out-Null; Wait-For "document.querySelector('.sheet .acts')" | Out-Null; Start-Sleep 1
    Save-Shot "$Stack\tmp\review-1440-product.png" 1440 -Viewport
    $errs = J "return JSON.stringify(window.__errs)"
    Check 'no JavaScript errors (client)' ($errs -eq '[]') $errs

    # ---------------- administrator sees the client's changes
    J "fetch('$base/logout',{method:'POST',headers:{'X-CSRF':''}}); return 1" | Out-Null
    Send-Cdp 'Network.clearBrowserCookies' @{} | Out-Null
    Sign-In 'admin'
    Wait-For "document.querySelector('#achg .batch')" 30 | Out-Null
    $a = J "return JSON.stringify({url:location.pathname, tabs:[...document.querySelectorAll('.modes button')].map(b=>b.textContent).join('|'), batches:document.querySelectorAll('#achg .batch').length, client:document.querySelectorAll('#achg .tag.cliente').length, text:document.querySelector('#achg').textContent.slice(0,4000)})" | ConvertFrom-Json
    Check 'admin view: client changes with before/after' ($a.url -match '/admin/' -and $a.client -ge 3 -and $a.text -match '7500' -and $a.text -match 'Quero este produto') ("{0} changes to review, {1} by the client" -f $a.batches, $a.client)
    Save-Shot "$Stack\tmp\review-1440-admin.png" 1440 -Viewport
    J "document.querySelector('[data-a=atab][data-v=exportar]').click(); return 1" | Out-Null; Start-Sleep -Milliseconds 400
    $e = [int](J "return document.querySelectorAll('.exp a').length")
    Check 'admin: export links (JSON + CSV + WooCommerce draft)' ($e -ge 19) "$e links"
    $errs = J "return JSON.stringify(window.__errs)"
    Check 'no JavaScript errors (admin)' ($errs -eq '[]') $errs
} finally {
    Stop-CdpChrome
    Stop-Process -Id $srv.Id -Force -ErrorAction SilentlyContinue
}
$f = @($res | Where-Object { -not $_ }).Count
Write-Host ("{0} passed, {1} failed" -f ($res.Count - $f), $f)
exit [int]($f -gt 0)
