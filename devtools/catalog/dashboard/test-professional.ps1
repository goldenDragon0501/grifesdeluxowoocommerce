<#
  Test of the professional catalog V2 dashboard (priority-40/Review/professional.html), headless Chrome, own profile.
    .\devtools\catalog\dashboard\test-professional.ps1
  DOM checks only; the layout screenshot is taken with every photo hidden (supplier photos are never captured).
#>
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\lib\cdp.ps1"
$page = 'file:///C:/devstack/catalog/priority-40/Review/professional.html'
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d) { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(()=>{ $js })()" }
function Click([string]$sel) { J "const e=document.querySelector('$sel'); if(!e) return 'missing'; e.click(); return 'ok'" }
try {
    Start-CdpChrome 'C:\devstack\tmp\pro-dash-test' 9871
    Add-InitScript "window.__errs=[];window.addEventListener('error',e=>window.__errs.push(e.message));window.prompt=()=>null"
    Set-Viewport 1440; Open-Url $page; Wait-Ready | Out-Null; J "localStorage.removeItem('gl-pro-catalog-v2'); return 1" | Out-Null; Open-Url $page; Wait-Ready | Out-Null; Start-Sleep 1
    $s = J "return JSON.stringify({tabs:[...document.querySelectorAll('#tabs button')].map(b=>b.textContent), cards:document.querySelectorAll('.card').length, counters:document.querySelectorAll('#counters tr').length, report:document.querySelector('#report').textContent})" | ConvertFrom-Json
    Check 'default view: Gucci section, brand + extra sections' ($s.tabs.Count -eq 12 -and ($s.tabs -join '|') -match 'Mochilas' -and ($s.tabs -join '|') -match 'Modelos a confirmar' -and ($s.tabs -join '|') -match 'Produtos aprovados') ($s.tabs -join ' | ')
    Check 'counters table: 4 brands' ($s.counters -eq 5) "$($s.counters - 1) brand rows"
    Check 'report counters (supplier photos 25, backpacks 1)' ($s.report -match 'fornecedor: 25' -and $s.report -match 'secundária: 1') $s.report
    J "document.querySelector('[data-tab=""Louis Vuitton""]').click(); return 1" | Out-Null
    $c = J "const c=document.querySelector('.card'); return JSON.stringify({n:document.querySelectorAll('.card').length, slots:c.querySelectorAll('.ph').length, txt:c.textContent})" | ConvertFrom-Json
    Check 'LV card: 4 photo positions, model proposed, size/measure pending, sources, duplicate risk, status' ($c.n -eq 1 -and $c.slots -eq 4 -and $c.txt -match 'Neverfull' -and $c.txt -match 'proposto' -and $c.txt -match 'pendente' -and $c.txt -match 'canal WhatsApp' -and $c.txt -match 'Risco de duplicata' -and $c.txt -match 'Aguardando inspeção') ''
    J "document.querySelector('[data-tab=""Mochilas""]').click(); return 1" | Out-Null
    $m = J "return [...document.querySelectorAll('.card .cname')].map(x=>x.textContent).join('|')"
    Check 'Gucci Ophidia backpack (merged GL-GUC-001/002/004) listed under Mochilas' ($m -match 'GL-GUC-002' -and $m -match 'fundido de GL-GUC-001, GL-GUC-004') $m
    Check 'nothing approved automatically' ((J "return document.querySelectorAll('.card.approved').length") -eq 0 -and (J "return document.querySelector('[data-tab=""Produtos aprovados""] i').textContent") -eq '0') ''
    # approval is gated by the 8 manual checks
    J "document.querySelector('[data-tab=""Louis Vuitton""]').click(); document.querySelector('.card [data-act=""approve""]').click(); return 1" | Out-Null
    $g = J "return JSON.stringify({dlg:document.querySelector('#dlg').classList.contains('on'), tab:document.querySelector('.dtabs .on').textContent, checked:document.querySelectorAll('[data-ck]:checked').length, total:document.querySelectorAll('[data-ck]').length, approved:document.querySelectorAll('.card.approved').length})" | ConvertFrom-Json
    Check 'approve without checks -> refused, opens the 8-item checklist (all unchecked)' ($g.dlg -and $g.tab -match 'Verifica' -and $g.checked -eq 0 -and $g.total -eq 8 -and $g.approved -eq 0) ($g | ConvertTo-Json -Compress)
    for ($k = 0; $k -lt 8; $k++) { J "const c=document.querySelector('[data-ck]:not(:checked)'); if(!c) return 0; c.checked=true; c.dispatchEvent(new Event('change',{bubbles:true})); return 1" | Out-Null }
    J "document.querySelector('.dpanel [data-act=""approve""]').click(); return 1" | Out-Null
    $a = J "return JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-LV-008').review_status"
    Check 'approve after all 8 checks' ($a -eq 'aprovado') $a
    # changing the size invalidates the approval + related checks; size table fills or flags conflict
    J "document.querySelector('[data-dtab=""pesquisa""]').click(); return 1" | Out-Null
    J "[...document.querySelectorAll('[data-sact]')].find(b=>b.dataset.sact==='PM').click(); return 1" | Out-Null
    $p = J "const p=JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-LV-008'); return JSON.stringify({st:p.review_status, med:p.checklist.medidas, var:p.checklist.variante, marca:p.checklist.marca, L:p.specs.Largura.value, A:p.specs.Altura.value, P:p.specs.Profundidade.value, s:p.specs.Largura.status, size:p.size.status})" | ConvertFrom-Json
    Check 'size PM: official 29 x 21 x 12 filled as proposed; approval + size-related checks invalidated, brand check kept' ($p.st -eq 'aguardando_inspecao' -and -not $p.med -and -not $p.var -and $p.marca -and $p.L -eq '29' -and $p.A -eq '21' -and $p.P -eq '12' -and $p.s -eq 'proposto' -and $p.size -eq 'confirmado') ($p | ConvertTo-Json -Compress)
    J "[...document.querySelectorAll('[data-sact]')].find(b=>b.dataset.sact==='GM').click(); return 1" | Out-Null
    $p2 = J "const p=JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-LV-008'); return JSON.stringify({L:p.specs.Largura.value, s:p.specs.Largura.status})" | ConvertFrom-Json
    Check 'size GM (sources conflict): measurements left empty, status "conflito"' ($p2.L -eq '' -and $p2.s -eq 'conflito') ($p2 | ConvertTo-Json -Compress)
    # undo / redo
    J "document.querySelector('#dUndo').click(); return 1" | Out-Null
    $u = J "return JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-LV-008').specs.Largura.value"
    J "document.querySelector('#dRedo').click(); return 1" | Out-Null
    $r = J "return JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-LV-008').specs.Largura.value"
    Check 'undo restores PM measurements, redo re-applies GM' ($u -eq '29' -and $r -eq '') "undo=$u redo='$r'"
    # photos: reorder, featured, compare, split, suggestions
    J "document.querySelector('[data-dtab=""fotos""]').click(); return 1" | Out-Null
    $f = J "return JSON.stringify({n:document.querySelectorAll('.pgrid .pc').length, first:document.querySelector('.pgrid .pc img').getAttribute('src')})" | ConvertFrom-Json
    J "document.querySelectorAll('[data-pact=""right""]')[0].click(); return 1" | Out-Null
    $f2 = J "return document.querySelector('.pgrid .pc img').getAttribute('src')"
    Check 'photos tab: 8 supplier photos; reorder moves photo 1 to position 2' ($f.n -eq 8 -and $f2 -ne $f.first) "$($f.n) photos"
    J "document.querySelectorAll('[data-pact=""sel""]')[6].click(); return 1" | Out-Null
    J "document.querySelectorAll('[data-pact=""sel""]')[7].click(); return 1" | Out-Null
    J "document.querySelector('[data-pact=""compare""]').click(); return 1" | Out-Null
    $cmp = J "return document.querySelectorAll('#stage img').length"
    J "document.querySelector('#vClose').click(); return 1" | Out-Null
    Check 'compare 2 selected photos side by side' ($cmp -eq 2) "$cmp images"
    J "document.querySelector('[data-pact=""split""]').click(); return 1" | Out-Null
    $sp = J "const s=JSON.parse(localStorage.getItem('gl-pro-catalog-v2')); const a=s.products.find(p=>p.id==='GL-LV-008'); const n=s.products.find(p=>p.split_from==='GL-LV-008'); return JSON.stringify({a:a.photos.length, n:n?n.photos.length:0, id:n?n.id:'', ck:n?Object.values(n.checklist).filter(Boolean).length:-1})" | ConvertFrom-Json
    Check 'split 2 selected photos into a new product with a NEW SKU (checks reset)' ($sp.a -eq 6 -and $sp.n -eq 2 -and $sp.ck -eq 0 -and $sp.id -eq 'GL-LV-009') ($sp | ConvertTo-Json -Compress)
    J "document.querySelector('[data-pact=""suggest""]').click(); return 1" | Out-Null
    $sg = J "return document.querySelectorAll('#sugg .pc').length"
    Check 'automatic photo suggestions from free supplier photos' ([int]$sg -gt 0) "$sg suggestions"
    # merge + unmerge (GL-GUC-002 contains GL-GUC-001 / 004)
    J "document.querySelector('#dClose').click(); document.querySelector('[data-tab=""Mochilas""]').click(); document.querySelector('.card [data-act=""edit""]').click(); document.querySelector('[data-dtab=""gestao""]').click(); return 1" | Out-Null
    J "document.querySelector('[data-gact=""unmerge""]').click(); return 1" | Out-Null
    $um = J "const s=JSON.parse(localStorage.getItem('gl-pro-catalog-v2')); const a=s.products.find(p=>p.id==='GL-GUC-002'); const o=s.products.find(p=>p.id==='GL-GUC-001'); return JSON.stringify({a:a.photos.length, o:o?o.photos.length:0, from:a.merged_from})" | ConvertFrom-Json
    Check 'undo merge: GL-GUC-001 restored with its 3 photos (10 -> 7)' ($um.a -eq 7 -and $um.o -eq 3) ($um | ConvertTo-Json -Compress)
    J "document.querySelector('#mergeTo').value='GL-GUC-001'; document.querySelector('[data-gact=""merge""]').click(); return 1" | Out-Null
    $mg = J "const s=JSON.parse(localStorage.getItem('gl-pro-catalog-v2')); const o=s.products.find(p=>p.id==='GL-GUC-001'); const a=s.products.find(p=>p.id==='GL-GUC-002'); return JSON.stringify({o:o.photos.length, a:a.deleted, into:a.merged_into})" | ConvertFrom-Json
    Check 'manual merge GL-GUC-002 into GL-GUC-001 (logged, reversible)' ($mg.o -eq 10 -and $mg.a -and $mg.into -eq 'GL-GUC-001') ($mg | ConvertTo-Json -Compress)
    # edit field marks verified + invalidates; persistence after reload
    J "document.querySelector('[data-dtab=""info""]').click(); const i=document.querySelector('[data-spec=""Cor""]'); i.value='Bege'; i.dispatchEvent(new Event('change',{bubbles:true})); return 1" | Out-Null
    $ed = J "const p=JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-GUC-001'); return p.specs.Cor.value+'|'+p.specs.Cor.status"
    Check 'editing a field saves it as verified by the reviewer' ($ed -eq 'Bege|verificado') $ed
    Open-Url $page; Wait-Ready | Out-Null; Start-Sleep 1
    $pers = J "return JSON.parse(localStorage.getItem('gl-pro-catalog-v2')).products.find(p=>p.id==='GL-GUC-001').specs.Cor.value"
    Check 'changes persist after reload' ($pers -eq 'Bege') $pers
    Invoke-Js "(()=>{const s=document.createElement('style');s.textContent='img{visibility:hidden!important}.ph,.pc{background:repeating-linear-gradient(45deg,#ede4d6 0 10px,#e6ddcc 10px 20px)!important}';document.head.appendChild(s);return 1})()" | Out-Null
    J "localStorage.removeItem('gl-pro-catalog-v2'); return 1" | Out-Null; Open-Url $page; Wait-Ready | Out-Null; Start-Sleep 1
    Invoke-Js "(()=>{const s=document.createElement('style');s.textContent='img{visibility:hidden!important}.ph,.pc{background:repeating-linear-gradient(45deg,#ede4d6 0 10px,#e6ddcc 10px 20px)!important}';document.head.appendChild(s);document.querySelector('[data-tab=""Louis Vuitton""]').click();return 1})()" | Out-Null
    Save-Shot 'C:\devstack\tmp\pro-dash-1440.png' 1440 -Viewport
    Set-Viewport 390; Start-Sleep 1
    $mob = J "return JSON.stringify({over:document.documentElement.scrollWidth>innerWidth})" | ConvertFrom-Json
    Check 'mobile 390px: no horizontal overflow' (-not $mob.over) ''
    Check 'no JavaScript errors' ((J "return JSON.stringify(window.__errs)") -eq '[]') (J "return JSON.stringify(window.__errs)")
    J "localStorage.removeItem('gl-pro-catalog-v2'); return 1" | Out-Null
} finally { Stop-CdpChrome }
"$(@($res | Where-Object { $_ }).Count)/$($res.Count) checks passed"
