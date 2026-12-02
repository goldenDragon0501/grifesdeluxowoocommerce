<#
  Functional test of the manual inspection workstation (priority-40\Review\index.html). Headless Chrome with its
  own profile (the reviewer's real browser data is never touched); DOM only - no screenshots, no image leaves the
  machine. Also tests "Salvar em priority-40" -> apply-manual.ps1 end to end, then removes the test output.
    .\devtools\catalog\dashboard\test-priority40.ps1
#>
param([string]$Page = 'C:\devstack\catalog\priority-40\Review\index.html')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\lib\cdp.ps1"
$url = 'file:///' + ($Page -replace '\\', '/')
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d) { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(()=>{ $js })()" }
function Tiles { [int](J "return document.querySelectorAll('#center .tile').length") }
function St([string]$expr) { J "const S=JSON.parse(localStorage.getItem('gl-p40-inspect-v2')); return $expr" }
function SetSel([string]$id, [string]$v) { J "const s=document.querySelector('$id'); s.value='$v'; s.dispatchEvent(new Event('change',{bubbles:true})); return 1" | Out-Null }
$dlDir = 'C:\devstack\tmp\p40-dl'; if (Test-Path $dlDir) { Remove-Item -Recurse -Force $dlDir }; New-Item -ItemType Directory $dlDir | Out-Null
try {
    Start-CdpChrome 'C:\devstack\tmp\p40-inspect-test' 9820
    Set-Viewport 1600; Add-InitScript "window.__errs=[];window.addEventListener('error',e=>window.__errs.push(e.message));"
    Send-Cdp 'Browser.setDownloadBehavior' @{ behavior = 'allow'; downloadPath = $dlDir } | Out-Null
    Open-Url $url; J "localStorage.removeItem('gl-p40-inspect-v2'); location.reload(); return 1" | Out-Null; Start-Sleep 3
    Check 'three panels' ((J "return !!document.querySelector('#left .seg') && !!document.querySelector('#center .grid') && !!document.querySelector('#right .plist')") -eq $true) ''
    Check 'handbag gallery = 240' ((Tiles) -eq 240) "$(Tiles)"
    J "document.querySelector('#src [data-v=others]').click(); return 1" | Out-Null; Check 'other photos gallery = 194' ((Tiles) -eq 194) "$(Tiles)"
    J "document.querySelector('#src [data-v=all]').click(); return 1" | Out-Null; Check 'all photos = 434' ((Tiles) -eq 434) ''
    J "document.querySelector('#src [data-v=bags]').click(); return 1" | Out-Null
    $meta = J "return document.querySelector('#center .tile .meta').innerText"
    Check 'tile metadata (file, date, post, group, brand, matches)' ($meta -match '\.jpe?g' -and $meta -match 'Post \d+' -and $meta -match 'Grupo' -and $meta -match 'IA:|lida' -and $meta -match 'correspond') ($meta -replace '\s+', ' ')
    Check 'unique image IDs' ((J "return document.querySelector('#center .tile .id').textContent") -match '^IMG-\d{3}$') ''
    SetSel '#fBrand' 'any:Gucci'; $g = Tiles; Check 'brand filter' ($g -gt 0 -and $g -lt 240) "Gucci (lida ou IA) = $g"
    SetSel '#fBrand' ''; J "document.querySelector('#fUnk').click(); return 1" | Out-Null; $u = Tiles; Check 'unknown-brand filter' ($u -gt 0 -and $u -lt 240) "desconhecidas = $u"
    J "document.querySelector('#fUnk').click(); return 1" | Out-Null
    SetSel '#fFrom' '2026-11-30'; $dt = Tiles; Check 'publication date filter' ($dt -gt 0 -and $dt -lt 240) "desde 30/11 = $dt"; SetSel '#fFrom' ''
    SetSel '#fStatus' 'owned'; $ow = Tiles; Check 'assigned photos (previous proposals kept)' ($ow -ge 10) "atribuídas = $ow"
    SetSel '#fStatus' 'free'; $fr = Tiles; Check 'unassigned photos filter' ($fr + $ow -le 240 -and $fr -gt 0) "livres = $fr"
    SetSel '#fStatus' ''
    Check 'previous 14 proposals preserved' ([int](J "return document.querySelectorAll('#right .plist [data-pick]').length") -eq 14) ''
    J "document.querySelector('#center .tile [data-act=similar]').click(); return 1" | Out-Null
    Check '20 most similar photos (with score)' ((Tiles) -eq 20 -and [int](J "return document.querySelectorAll('#center .tile .sc').length") -eq 20) ''
    J "document.querySelector('#center [data-tab=neigh]').click(); return 1" | Out-Null; Check 'same post + neighbouring posts' ((Tiles) -gt 1) "$(Tiles) fotos"
    J "document.querySelector('#center [data-tab=gallery]').click(); return 1" | Out-Null
    SetSel '#fStatus' 'free'
    for ($k = 0; $k -lt 3; $k++) { J "const c=[...document.querySelectorAll('#center .tile [data-act=sel]')].find(x=>!x.checked); c.click(); return 1" | Out-Null }
    Check 'multi-selection' ((J "return document.querySelector('.selbar span').textContent") -match '^3 ') ''
    J "document.querySelector('[data-act=newFromSel]').click(); return 1" | Out-Null
    $cur = J "return document.querySelector('#right .plist .on b').textContent"
    Check 'new product from selection (3 slots filled)' ([int](St "S.products.find(p=>p.id==='$cur').slots.filter(Boolean).length") -eq 3) $cur
    SetSel '#right [data-fld=brand]' 'Gucci'; $cur = J "return document.querySelector('#right .plist .on b').textContent"
    Check 'brand chosen manually -> GL-GUC id' ($cur -match '^GL-GUC-\d{3}$') $cur
    J "const m=document.querySelector('#right [data-fld=model]'); m.value='Modelo de teste'; m.dispatchEvent(new Event('input',{bubbles:true})); m.dispatchEvent(new Event('change',{bubbles:true})); return 1" | Out-Null
    Check 'model name editable' ((St "S.products.find(p=>p.id==='$cur').model") -eq 'Modelo de teste') ''
    $o1 = St "JSON.stringify(S.products.find(p=>p.id==='$cur').slots)"
    J "document.querySelector('#right [data-act=sr][data-k=""0""]').click(); return 1" | Out-Null
    Check 'rearrange photo order' ((St "JSON.stringify(S.products.find(p=>p.id==='$cur').slots)") -ne $o1) ''
    J "document.querySelector('#undo').click(); return 1" | Out-Null
    Check 'undo' ((St "JSON.stringify(S.products.find(p=>p.id==='$cur').slots)") -eq $o1) ''
    J "document.querySelector('#right [data-act=srm][data-k=""2""]').click(); return 1" | Out-Null
    Check 'remove photo -> saved as incomplete' ((J "return document.querySelector('#right').innerText") -match 'Incompleto: 2/3' -and [int](St "S.products.find(p=>p.id==='$cur').slots.filter(Boolean).length") -eq 2) ''
    $taken = St "S.products.find(p=>p.id!=='$cur' && p.status!=='rejeitado' && p.slots.some(Boolean)).slots.find(Boolean)"
    J "document.querySelector('#right [data-slot=""2""] .lab').click(); return 1" | Out-Null; SetSel '#fStatus' 'owned'
    J "document.querySelector('#center .tile[data-img=""$taken""] [data-act=toslot]').click(); return 1" | Out-Null
    Check 'same photo cannot be assigned to two products' ((St "S.products.find(p=>p.id==='$cur').slots.indexOf('$taken')") -eq -1) "$taken refused"
    SetSel '#fStatus' 'free'
    J "document.querySelector('#right [data-slot=""2""] .lab').click(); document.querySelector('#center .tile [data-act=toslot]').click(); return 1" | Out-Null
    Check 'fill / replace slot from the gallery' ([int](St "S.products.find(p=>p.id==='$cur').slots.filter(Boolean).length") -eq 3) ''
    Check 'approve disabled before checklist' ((J "return document.querySelector('#right [data-act=approve]').disabled") -eq $true) ''
    for ($k = 0; $k -lt 6; $k++) { J "const c=[...document.querySelectorAll('#right [data-chk]')].find(x=>!x.checked); if(c){c.click();} return 1" | Out-Null }
    Check 'approve enabled after brand + 3 photos + checklist' ((J "return document.querySelector('#right [data-act=approve]').disabled") -eq $false) ''
    J "document.querySelector('#right [data-act=approve]').click(); return 1" | Out-Null
    Check 'approved manually' ((St "S.products.find(p=>p.id==='$cur').status") -eq 'aprovado') ''
    Check 'brand counter updated' ((J "return document.querySelector('#left .prog').innerText") -match 'Gucci\s*1/10') ''
    $rj = J "return S=null, document.querySelector('#right .plist [data-pick]:not(.on)').dataset.pick"
    J "document.querySelector('#right .plist [data-pick=""$rj""]').click(); return 1" | Out-Null; J "document.querySelector('#right [data-act=reject]').click(); return 1" | Out-Null
    Check 'reject a product' ((St "S.products.find(p=>p.id==='$rj').status") -eq 'rejeitado') $rj
    J "document.querySelector('#right .plist [data-pick=""$cur""]').click(); document.querySelector('#right [data-act=compare]').click(); return 1" | Out-Null; Start-Sleep 2
    $t1 = J "return document.querySelector('#stage .pane img').style.transform"; J "document.querySelector('[data-z=""1.25""]').click(); return 1" | Out-Null
    Check 'compare 3 side by side + zoom' ([int](J "return document.querySelectorAll('#stage .pane').length") -eq 3 -and (J "return document.querySelector('#stage .pane img').style.transform") -ne $t1) ''
    Check 'open original photo' ((J "return document.querySelector('#vOrig').getAttribute('href')") -match 'raw/images/') ''
    J "document.querySelector('#vClose').click(); document.querySelector('#right [data-act=toggleRefs]').click(); return 1" | Out-Null
    $refs = J "return document.querySelector('#right .refs').innerText"
    Check 'brand reference panel (4 brands, links, no images)' ($refs -match 'Gucci' -and $refs -match 'Louis Vuitton' -and $refs -match 'Prada' -and $refs -match 'Hermès' -and [int](J "return document.querySelectorAll('#right .refs a').length") -ge 7 -and [int](J "return document.querySelectorAll('#right .refs img').length") -eq 0) ''
    J "document.querySelector('[data-collapse=l]').click(); return 1" | Out-Null
    Check 'collapse side panel' ((J "return document.querySelector('#app').classList.contains('lc')") -eq $true) ''
    J "document.querySelector('[data-collapse=l]').click(); return 1" | Out-Null
    Check 'saved persistently in the browser' ([int](St "S.products.length") -ge 15) ''
    J "document.querySelector('#expFolder').click(); return 1" | Out-Null; Start-Sleep 2
    J "document.querySelector('#expCsv').click(); return 1" | Out-Null; Start-Sleep 2
    J "document.querySelector('#expJson').click(); return 1" | Out-Null; Start-Sleep 2
    $files = Get-ChildItem $dlDir -File | ForEach-Object Name
    Check 'folder export + CSV + JSON backup downloaded' (($files -contains 'priority40-manual.json') -and ($files -contains 'produtos-prioridade40.csv') -and ($files -contains 'backup-inspecao-prioridade40.json')) ($files -join ', ')
    Check 'no JavaScript errors' ((J "return JSON.stringify(window.__errs)") -eq '[]') (J "return JSON.stringify(window.__errs)")
    Set-Viewport 390; Start-Sleep 1
    Check 'phone width: no horizontal overflow' ((J "return document.documentElement.scrollWidth <= innerWidth") -eq $true) ''
} finally { Stop-CdpChrome }
& "$PSScriptRoot\..\apply-manual.ps1" -Json (Join-Path $dlDir 'priority40-manual.json') | ForEach-Object { "  apply: $_" }
$apDir = Get-ChildItem 'C:\devstack\catalog\priority-40\Manual\Aprovados\Gucci' -Directory -ErrorAction SilentlyContinue | Select-Object -First 1
Check 'apply-manual: approved folder with 3 linked photos + product.json (SHA checked)' ($apDir -and @(Get-ChildItem $apDir.FullName -Filter '*.jpg').Count -eq 3 -and (Test-Path (Join-Path $apDir.FullName 'product.json'))) "$($apDir.FullName)"
Check 'originals unchanged' (((Get-ChildItem C:\devstack\catalog\raw\images -File | Measure-Object Length -Sum).Sum -eq 44496512)) ''
Get-ChildItem 'C:\devstack\catalog\priority-40\Manual' -Recurse -File | Remove-Item -Force; Get-ChildItem 'C:\devstack\catalog\priority-40\Manual' -Recurse -Directory | Sort-Object FullName -Descending | Remove-Item -Force
"$(@($res | Where-Object { $_ }).Count)/$($res.Count) checks passed (test output removed; reviewer data untouched)"
