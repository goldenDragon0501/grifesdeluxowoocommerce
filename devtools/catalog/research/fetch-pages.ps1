<#
  Professional catalog V2 - public web research reader (local Chrome, own profile, one page at a time).
    .\devtools\catalog\research\fetch-pages.ps1 -Urls <url>[,<url>...] [-Delay 6]
  Opens each PUBLIC product page like a normal visitor, waits for it to render and caches:
  title, visible text, JSON-LD product data, og:image and product image URLs, HTTP status.
  Cache: C:\devstack\catalog\professional-catalog\_work\web\<sha1>.json (pages are fetched once; delete to refresh).
  Respects access controls: a page that answers with a block / challenge / CAPTCHA is recorded as "blocked" and
  never retried or worked around. No supplier photo is ever uploaded anywhere.
#>
param([Parameter(Mandatory)][string[]]$Urls, [int]$Delay = 6)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\lib\cdp.ps1"
foreach ($n in 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY') { Remove-Item "Env:$n" -ErrorAction SilentlyContinue }
$dir = 'C:\devstack\catalog\professional-catalog\_work\web'; New-Item -ItemType Directory -Force $dir | Out-Null
$sha = [Security.Cryptography.SHA1]::Create()
$todo = @($Urls | ForEach-Object { $_ -split ',' } | Where-Object { $_ } | Where-Object {
    $h = -join ($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($_)) | ForEach-Object { $_.ToString('x2') }); -not (Test-Path "$dir\$h.json") })
if (-not $todo) { Write-Host 'all cached'; return }
$js = @'
(()=>{ const ld=[...document.querySelectorAll('script[type="application/ld+json"]')].map(s=>s.textContent).join('\n');
 const og=(document.querySelector('meta[property="og:image"]')||{}).content||'';
 const imgs=[...new Set([...document.images].filter(i=>i.naturalWidth>=500||(i.currentSrc||'').match(/\d{3,4}x\d{3,4}|w_\d{3,4}|_\d{3,4}\./)).map(i=>i.currentSrc||i.src))].slice(0,40);
 const txt=document.body?document.body.innerText:''; const blocked=/access denied|captcha|are you a robot|verify you are human|request unsuccessful|pardon our interruption|blocked|reference bot|something went wrong|access denied/i.test(document.title+' '+txt.slice(0,600));
 return JSON.stringify({title:document.title, url:location.href, ld, og, imgs, text:txt.slice(0,30000), blocked}); })()
'@
try {
    Start-CdpChrome 'C:\devstack\tmp\research-chrome' 9861
    Send-Cdp 'Network.enable' @{} | Out-Null
    foreach ($u in $todo) {
        $h = -join ($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($u)) | ForEach-Object { $_.ToString('x2') })
        try {
            Open-Url $u; Wait-Ready -timeoutSec 45 | Out-Null; Start-Sleep 4
            Invoke-Js 'window.scrollTo(0, document.body.scrollHeight/2)' | Out-Null; Start-Sleep 2
            $r = Invoke-Js $js | ConvertFrom-Json
        } catch { $r = [pscustomobject]@{ title = ''; url = $u; ld = ''; og = ''; imgs = @(); text = ''; blocked = $true; error = "$_" } }
        $r | Add-Member -NotePropertyName requested -NotePropertyValue $u -Force
        $r | Add-Member -NotePropertyName fetched -NotePropertyValue (Get-Date -Format s) -Force
        [IO.File]::WriteAllText("$dir\$h.json", ($r | ConvertTo-Json -Depth 4 -Compress), (New-Object Text.UTF8Encoding $false))
        Write-Host ("{0} {1} | {2} | text {3} | imgs {4}" -f $(if ($r.blocked -or -not $r.text) { 'BLOCKED' } else { 'ok     ' }), $u, $r.title, $r.text.Length, @($r.imgs).Count)
        Start-Sleep $Delay
    }
} finally { Stop-CdpChrome }
