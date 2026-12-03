<#
  READ-ONLY check of the REAL review app through the public tunnel (headless Chrome, outside-in):
  client + admin login, all photos/products listed, thumbnails and originals load, admin view and export reachable.
  Nothing is modified (no clicks on actions; the client account opens no product so "continue" is not touched).
    .\devtools\catalog\review-app\test-review-external.ps1
#>
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\_env.ps1"
. "$PSScriptRoot\..\..\lib\cdp.ps1"
$hostName = ((Get-Content "$Stack\preview\preview.env") -match '^PREVIEW_HOSTNAME=' -replace '^PREVIEW_HOSTNAME=', '')
$base = "https://$hostName/catalogo-revisao"
$logins = @{}; Get-Content "$Stack\secrets\review-login.txt" | Where-Object { $_ -match '^([a-z]+)\s+\S+\s+(\S+)$' } | ForEach-Object { $logins[$Matches[1]] = $Matches[2] }
foreach ($n in 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY') { Remove-Item "Env:$n" -ErrorAction SilentlyContinue }
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d = '') { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(async()=>{ $js })()" }
function Wait-For([string]$cond, [int]$sec = 60) { for ($i = 0; $i -lt $sec * 4; $i++) { if ((J "return !!($cond)") -eq $true) { return $true }; Start-Sleep -Milliseconds 250 }; $false }
function Sign-In([string]$user) {
    Open-Url "$base/"
    J "document.querySelector('#u').value='$user'; document.querySelector('#p').value='$($logins[$user])'; document.querySelector('form').submit(); return 1" | Out-Null
    Start-Sleep 2; Wait-For "document.querySelector('.top')" | Out-Null
}
try {
    Start-CdpChrome 'C:\devstack\tmp\review-external-profile' 9853
    Send-Cdp 'Network.clearBrowserCookies' @{} | Out-Null
    Set-Viewport 390
    Open-Url "$base/api/state"
    Check 'outside: data refused without login' ((J "return document.body.innerText") -match '"error":"login"')
    Open-Url "$base/"
    J "document.querySelector('#u').value='flavia'; document.querySelector('#p').value='senha-errada-123'; document.querySelector('form').submit(); return 1" | Out-Null; Start-Sleep 3
    Check 'outside: wrong password refused' ((J "return document.body.innerText") -match 'incorretos')
    $sw = [Diagnostics.Stopwatch]::StartNew(); Sign-In 'flavia'; $t = $sw.Elapsed.TotalSeconds
    $s = J "const st=await (await fetch('$base/api/state')).json(); const act=st.products.filter(p=>p.d.status!=='mesclado'); const own={}; act.forEach(p=>p.d.photos.forEach(f=>own[f]=1));
      const cats={}; act.forEach(p=>{const c=p.d.category; cats[c]=(cats[c]||0)+1});
      const th=[]; let k=0; async function w(){ while(k<st.photos.length){ const p=st.photos[k++]; th.push(await fetch('$base/img/t/'+encodeURIComponent(p.id)).then(r=>r.status).catch(e=>0)); } } await Promise.all([w(),w(),w(),w(),w(),w()]);
      const o=await fetch('$base/img/o/'+encodeURIComponent(st.photos[0].id));
      return JSON.stringify({role:st.role, photos:st.photos.length, products:act.length, owned:Object.keys(own).length, cats, thumbsOk:th.filter(x=>x===200).length, orig:o.status, origType:o.headers.get('content-type'), cards:document.querySelectorAll('.card').length, over:document.documentElement.scrollWidth>innerWidth})" | ConvertFrom-Json
    Check 'outside: client login (mobile 390px)' ($s.role -eq 'cliente' -and $s.cards -eq 40 -and -not $s.over) ("{0:n1}s to the product list" -f $t)
    Check 'outside: all 434 photographs available to the client' ($s.photos -eq 434 -and $s.owned -eq 434 -and $s.thumbsOk -eq 434 -and $s.orig -eq 200) ("{0} photos, {1} thumbnails served, original {2} {3}" -f $s.photos, $s.thumbsOk, $s.orig, $s.origType)
    Check 'outside: product groups' ($s.products -ge 200) ("{0} groups: {1}" -f $s.products, (($s.cats.PSObject.Properties | ForEach-Object { "$($_.Name) $($_.Value)" }) -join ', '))
    $x = J "const r=await fetch('$base/export/preliminar.json'); return r.status"
    Check 'outside: client cannot export / open admin data' ($x -in 403, 404) "HTTP $x"
    Send-Cdp 'Network.clearBrowserCookies' @{} | Out-Null
    Set-Viewport 1440
    Sign-In 'admin'
    $a = J "await new Promise(r=>setTimeout(r,1500)); const e=await fetch('$base/export/preliminar.csv'); const tx=await e.text(); return JSON.stringify({url:location.pathname, tabs:[...document.querySelectorAll('.modes button')].map(b=>b.textContent).join('|'), exp:e.status, rows:tx.split('\n').length-2})" | ConvertFrom-Json
    Check 'outside: administrator view + export' ($a.url -match '/catalogo-revisao/admin/' -and $a.tabs -match 'Revis' -and $a.exp -eq 200) ("{0}; CSV export {1} rows" -f $a.tabs, $a.rows)
    J "location.hash='#p/GL-GUC-002'; return 1" | Out-Null; Wait-For "document.querySelector('.sheet .acts')" | Out-Null
    $p = J "await new Promise(r=>setTimeout(r,4000)); const g=[...document.querySelectorAll('.gal img')]; return JSON.stringify({n:g.length, loaded:g.filter(i=>i.complete&&i.naturalWidth>0).length})" | ConvertFrom-Json
    J "history.back(); return 1" | Out-Null; Start-Sleep 1
    J "document.querySelector('[data-a=tab][data-v=fotos]').click(); return 1" | Out-Null; Start-Sleep 15
    $g = J "const im=[...document.querySelectorAll('.pgrid img')]; const r=im.map(i=>i.getBoundingClientRect()); const vis=im.filter((i,k)=>r[k].top<innerHeight); return JSON.stringify({tiles:im.length, vis:vis.length, ok:vis.filter(i=>i.complete&&i.naturalWidth>0).length, broken:im.filter(i=>!i.getAttribute('data-src')&&i.complete&&i.naturalWidth===0&&i.src).length})" | ConvertFrom-Json
    Check 'outside: Todas as fotos grid at 1440px (queued loading, no broken images)' ($g.ok -eq $g.vis -and $g.broken -eq 0) ("{0} tiles, {1}/{2} visible loaded, {3} broken" -f $g.tiles, $g.ok, $g.vis, $g.broken)
    Check 'outside: product sheet loads original photos' ($p.n -ge 4 -and $p.loaded -ge 2) ("{0} photos in gallery, {1} loaded (others lazy)" -f $p.n, $p.loaded)
} finally { Stop-CdpChrome }
$f = @($res | Where-Object { -not $_ }).Count
Write-Host ("{0} passed, {1} failed" -f ($res.Count - $f), $f)
exit [int]($f -gt 0)
