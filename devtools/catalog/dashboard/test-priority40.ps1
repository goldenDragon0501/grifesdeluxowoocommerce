<#
  Functional test of priority-40\Review\index.html (headless Chrome; DOM only - no screenshots, no image leaves the
  machine). Clears its saved review state before and after.   .\devtools\catalog\dashboard\test-priority40.ps1
#>
param([string]$Page = 'C:\devstack\catalog\priority-40\Review\index.html')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\lib\cdp.ps1"
$url = 'file:///' + ($Page -replace '\\', '/')
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d) { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(()=>{ $js })()" }
try {
    Start-CdpChrome 'C:\devstack\tmp\p40-test' 9810
    Set-Viewport 1440; Add-InitScript "window.__errs=[];window.addEventListener('error',e=>window.__errs.push(e.message));"
    Open-Url $url; J "localStorage.removeItem('gl-p40-review-v1'); location.reload(); return 1" | Out-Null; Start-Sleep 3
    $sec = J "return [...document.querySelectorAll('section.brand h2')].map(h=>h.textContent).join('|')"
    Check 'four brand sections' ($sec -eq 'GUCCI|LOUIS VUITTON|PRADA|HERMÈS') $sec
    $nSel = [int](J "return window.P40.products.filter(p=>p.slot==='selected').length"); $nAll = [int](J "return window.P40.products.length")
    Check 'all candidates rendered (selected + reserve)' ([int](J "return document.querySelectorAll('.card').length") -eq $nAll) "cards=$nAll selected=$nSel"
    Check 'shortage shown, no false completion' ((J "return document.querySelector('#overall').textContent") -match 'Faltam' -and (J "return document.querySelector('#overall').textContent") -match '0/40') ''
    Check 'Hermès empty state explained' ((J "return document.querySelector('section[data-brand=""Hermès""]').textContent") -match 'Nenhum candidato') ''
    # approval gate on a complete product
    $cid = J "const p=window.P40.products.find(p=>p.slot==='selected'&&p.complete); return p?p.product_id:''"
    Check 'approve disabled before checklist' ((J "return document.querySelector('.card[data-id=""$cid""] [data-act=approve]').disabled") -eq $true) $cid
    for ($k = 0; $k -lt 6; $k++) { J "const c=[...document.querySelectorAll('.card[data-id=""$cid""] [data-chk]')].find(x=>!x.checked); if(c){ c.click(); } return 1" | Out-Null }
    Check 'approve enabled after 6 checks + 3 photos' ((J "return document.querySelector('.card[data-id=""$cid""] [data-act=approve]').disabled") -eq $false) ''
    J "document.querySelector('.card[data-id=""$cid""] [data-act=approve]').click(); return 1" | Out-Null
    Check 'product approved' ((J "return JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.find(p=>p.id==='$cid').status") -eq 'aprovado') ''
    # incomplete product can never be approved
    $iid = J "const p=window.P40.products.find(p=>p.slot==='selected'&&!p.complete); return p?p.product_id:''"
    if ($iid) {
        J "document.querySelectorAll('.card[data-id=""$iid""] [data-chk]').forEach(c=>{ if(!c.checked){ c.click(); } }); return 1" | Out-Null
        Check 'incomplete product stays non-approvable' ((J "return document.querySelector('.card[data-id=""$iid""] [data-act=approve]').disabled") -eq $true) $iid
    }
    # reorder + undo
    $before = J "return JSON.stringify(JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.find(p=>p.id==='$cid').photos)"
    J "document.querySelector('.card[data-id=""$cid""] [data-act=right][data-i=""0""]').click(); return 1" | Out-Null
    $after = J "return JSON.stringify(JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.find(p=>p.id==='$cid').photos)"
    Check 'reorder photos' ($before -ne $after) ''
    J "document.querySelector('#undo').click(); return 1" | Out-Null
    Check 'undo restores order' ((J "return JSON.stringify(JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.find(p=>p.id==='$cid').photos)") -eq $before) ''
    # reject photo -> product no longer complete -> approval lost
    J "document.querySelector('.card[data-id=""$cid""] [data-act=rejph][data-i=""2""]').click(); return 1" | Out-Null
    Check 'reject photo marks product incomplete' ((J "return document.querySelector('.card[data-id=""$cid""]').textContent") -match 'Incompleto') ''
    J "document.querySelector('#undo').click(); return 1" | Out-Null
    # replace photo via picker
    J "document.querySelector('.card[data-id=""$cid""] [data-act=pick][data-i=""2""]').click(); return 1" | Out-Null
    $nPool = [int](J "return document.querySelectorAll('#pkGrid figure').length")
    J "const f=[...document.querySelectorAll('#pkGrid figure')].find(x=>!x.textContent.includes('em uso')); f.click(); return 1" | Out-Null
    Check 'replace photo from matching pool' ($nPool -gt 3 -and (J "return document.querySelector('#picker').classList.contains('open')") -eq $false) "pool=$nPool"
    J "document.querySelector('#undo').click(); return 1" | Out-Null
    # viewer + zoom
    J "document.querySelector('.card[data-id=""$cid""] [data-act=compare]').click(); return 1" | Out-Null; Start-Sleep 2
    $panes = [int](J "return document.querySelectorAll('#stage .pane').length")
    $t1 = J "return document.querySelector('#stage .pane img').style.transform"; J "document.querySelector('[data-z=""1.25""]').click(); return 1" | Out-Null
    $t2 = J "return document.querySelector('#stage .pane img').style.transform"
    Check 'compare 3 side by side + zoom' ($panes -eq 3 -and $t1 -ne $t2) "panes=$panes"
    Check 'open original link' ((J "return document.querySelector('#vOrig').getAttribute('href')") -match 'raw/images/') ''
    J "document.querySelector('#vClose').click(); return 1" | Out-Null
    # split, swap with reserve, merge
    $n0 = [int](J "return JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.length")
    J "document.querySelector('.card[data-id=""$cid""] [data-act=split][data-i=""2""]').click(); return 1" | Out-Null
    Check 'split photo into new product' ([int](J "return JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.length") -eq $n0 + 1) ''
    $sw = J "const s=document.querySelector('select[data-act=swapres]'); if(!s||s.options.length<2){return 'none';} s.value=s.options[1].value; s.dispatchEvent(new Event('change',{bubbles:true})); return s.options[1].value"
    if ($sw -ne 'none') { Check 'replace product with reserve' ((J "return JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.find(p=>p.id==='$sw').slot") -eq 'selected') $sw }
    J "const c=[...document.querySelectorAll('[data-act=sel]')]; c[0].click(); document.querySelectorAll('[data-act=sel]')[1].click(); return 1" | Out-Null
    J "document.querySelector('#mergeBtn').click(); return 1" | Out-Null
    Check 'merge two products' ([int](J "return JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.filter(p=>p.merged).length") -ge 1) ''
    Check 'price empty, authenticity not verified by default' ((J "return JSON.parse(localStorage.getItem('gl-p40-review-v1')).products.every(p=>p.price===''&&p.auth==='não verificada')") -eq $true) ''
    Check 'save/restore + export controls' ((J "return !!document.querySelector('#saveFile')&&!!document.querySelector('#loadFile')&&!!document.querySelector('#exportApproved')") -eq $true) ''
    Check 'no JavaScript errors' ((J "return JSON.stringify(window.__errs)") -eq '[]') (J "return JSON.stringify(window.__errs)")
    Set-Viewport 390; Start-Sleep 1
    Check 'no horizontal overflow at 390 px' ((J "return document.documentElement.scrollWidth <= innerWidth") -eq $true) ''
    J "localStorage.removeItem('gl-p40-review-v1'); return 1" | Out-Null
} finally { Stop-CdpChrome }
"$(@($res | Where-Object { $_ }).Count)/$($res.Count) checks passed"
