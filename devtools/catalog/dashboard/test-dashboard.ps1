<#
  Functional test of the local review dashboard (headless Chrome via DevTools; reads the DOM only - no screenshots,
  so no supplier image leaves the machine). Leaves no saved state behind (clears its localStorage key).
    .\devtools\catalog\dashboard\test-dashboard.ps1
#>
param([string]$Page = 'C:\devstack\catalog\dashboard\index.html')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\lib\cdp.ps1"
$url = 'file:///' + ($Page -replace '\\', '/')
$results = New-Object Collections.ArrayList
function Check([string]$name, [bool]$ok, [string]$detail) { [void]$results.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $name, $detail) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
$errJs = "window.__errs=[];window.addEventListener('error',e=>window.__errs.push(e.message));"
try {
    Start-CdpChrome 'C:\devstack\tmp\dash-test' 9800
    foreach ($w in 1440, 390) {
        Write-Host "--- $w px"
        Set-Viewport $w; Add-InitScript $errJs
        Open-Url $url; Invoke-Js "localStorage.removeItem('gl-curadoria-v1'); location.reload(); 1" | Out-Null; Start-Sleep 3
        $n = [int](Invoke-Js "window.CATALOG.products.length")
        $cards = [int](Invoke-Js "document.querySelectorAll('#grid .card').length")
        Check "cards rendered ($w)" ($cards -eq $n -and $n -gt 0) "cards=$cards products=$n"
        Check "PT-BR interface ($w)" ((Invoke-Js "document.documentElement.lang + '|' + document.querySelector('#q').placeholder") -match '^pt-BR\|Buscar') ''
        Check "no horizontal overflow ($w)" ((Invoke-Js 'document.documentElement.scrollWidth <= innerWidth') -eq $true) ''
        if ($w -eq 390) { Check 'two cards per row on phones' ((Invoke-Js "getComputedStyle(document.querySelector('#grid')).gridTemplateColumns.split(' ').length") -eq 2) ''; continue }
        $oc = [int](Invoke-Js "window.CATALOG.products.filter(p=>p.category==='Óculos').length")
        Invoke-Js "(()=>{ const s=document.querySelector('#fCat'); s.value='Óculos'; s.dispatchEvent(new Event('input')); return 1; })()" | Out-Null
        Check 'category filter' ([int](Invoke-Js "document.querySelectorAll('#grid .card').length") -eq $oc) "Óculos=$oc"
        Invoke-Js "(()=>{ const s=document.querySelector('#fCat'); s.value=''; s.dispatchEvent(new Event('input')); const q=document.querySelector('#q'); q.value=window.CATALOG.products[0].product_id; q.dispatchEvent(new Event('input')); return 1; })()" | Out-Null
        Check 'search by product ID' ([int](Invoke-Js "document.querySelectorAll('#grid .card').length") -eq 1) ''
        Invoke-Js "(()=>{ const q=document.querySelector('#q'); q.value=''; q.dispatchEvent(new Event('input')); return 1; })()" | Out-Null
        # merge two products
        Invoke-Js "(()=>{ window.alert=()=>{}; document.querySelectorAll('#grid [data-sel]')[0].click(); document.querySelectorAll('#grid [data-sel]')[1].click(); return document.querySelectorAll('#grid .card.sel').length; })()" | Out-Null
        Invoke-Js "(()=>{ window.confirm=()=>true; document.querySelector('#btnMerge').click(); return 1; })()" | Out-Null
        $after = [int](Invoke-Js "document.querySelectorAll('#grid .card').length")
        Check 'merge two groups' ($after -eq $n - 1) "cards $n -> $after"
        # split one photo out of the merged product into a new product
        Invoke-Js "document.querySelector('#grid .card [data-open]').click(); 1" | Out-Null; Start-Sleep -Milliseconds 400
        Invoke-Js "(()=>{ const s=document.querySelector('#dGallery select[data-move]'); s.value='__new'; s.dispatchEvent(new Event('change',{bubbles:true})); return 1; })()" | Out-Null
        Check 'split photo into a new product' ([int](Invoke-Js "document.querySelectorAll('#grid .card').length") -eq $n) ''
        # edit + approve + persistence
        Invoke-Js "(()=>{ const b=document.querySelector('#dForm [data-f=brand]'); b.value='Desconhecida'; b.dispatchEvent(new Event('input',{bubbles:true})); const pr=document.querySelector('#dForm [data-f=price]'); pr.value=''; document.querySelector('#dApprove').click(); return 1; })()" | Out-Null
        $st = Invoke-Js "JSON.parse(localStorage.getItem('gl-curadoria-v1')).products.filter(p=>p.status==='aprovado').length"
        Check 'approve + saved in browser' ([int]$st -ge 1) "approved=$st"
        Check 'price field empty by default' ((Invoke-Js "JSON.parse(localStorage.getItem('gl-curadoria-v1')).products.every(p=>p.price==='')") -eq $true) ''
        Check 'export buttons present' ((Invoke-Js "!!document.querySelector('#btnExportJson') && !!document.querySelector('#btnExportCsv')") -eq $true) ''
        $errs = Invoke-Js "JSON.stringify(window.__errs)"
        Check 'no JavaScript errors' ($errs -eq '[]') $errs
        Invoke-Js "localStorage.removeItem('gl-curadoria-v1'); 1" | Out-Null
    }
} finally { Stop-CdpChrome }
"$(@($results | Where-Object { $_ }).Count)/$($results.Count) checks passed"
