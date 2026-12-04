<#
  Internal link check: collects every same-site link from the main customer pages (header, menu, footer, cards,
  product pages, policy pages) and requests each once. GET only; cart-changing links are skipped.
    .\devtools\link-check.ps1                 # local, production view
    .\devtools\link-check.ps1 -Live           # production (read-only)
#>
param([switch]$Live)
$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$Site = if ($Live) { 'https://grifesdeluxo.com' } else { 'http://localhost:8080' }
$Query = if ($Live) { '' } else { 'local-preview=1&local-prod=1' }
function Add-Q([string]$u) { if (-not $Query) { return $u }; if ($u -match '\?') { "$($u)&$($Query)" } else { "$($u)?$($Query)" } }
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) link-check'
function Get-Status([string]$u) {
    try { $r = Invoke-WebRequest -UseBasicParsing -Uri (Add-Q $u) -WebSession $session -UserAgent $ua -TimeoutSec 90 -MaximumRedirection 5; return @($r.StatusCode, [Text.Encoding]::UTF8.GetString($r.RawContentStream.ToArray())) }
    catch { $c = 0; try { $c = [int]$_.Exception.Response.StatusCode } catch {}; return @($c, '') }
}
$seeds = @('/', '/product-category/jaquetas-femininas/', '/product-category/jaquetas-masculinas/', '/product-category/jaquetas-e-conjuntos-esqui/',
    '/marca/moncler/', '/product/jaqueta-feminina-gola-pelo-natural-caramelo/', '/cart/', '/my-account/', '/contato/', '/sobre/', '/politica-de-trocas/', '/?s=moncler&post_type=product')
$host_ = ([uri]$Site).Host
$links = @{}
foreach ($s in $seeds) {
    $res = Get-Status "$Site$s"
    if ($res[0] -ne 200) { Write-Host "SEED $($res[0]) $s" -ForegroundColor Red; continue }
    foreach ($m in [regex]::Matches($res[1], '<a\s[^>]*href="([^"#]+)')) {
        $h = [Net.WebUtility]::HtmlDecode($m.Groups[1].Value)
        if ($h -match '^(mailto|tel|javascript|whatsapp):') { continue }
        try { $u = [uri]::new([uri]"$Site$s", $h) } catch { continue }
        if ($u.Host -ne $host_) { continue }
        if ($u.Query -match 'add-to-cart|remove_item|undo_item|wc-ajax|customer-logout|_wpnonce|local-') { continue }
        if ($u.AbsolutePath -match '^/(wp-admin|wp-login|feed|wp-json)') { continue }
        $key = $u.AbsolutePath + $u.Query
        if (-not $links.ContainsKey($key)) { $links[$key] = $s }
    }
}
$bad = 0
foreach ($k in ($links.Keys | Sort-Object)) {
    $res = Get-Status "$Site$k"
    if ($res[0] -ne 200) { $bad++; Write-Host ("  {0}  {1}   (linked from {2})" -f $res[0], $k, $links[$k]) -ForegroundColor Red }
}
Write-Host "checked $($links.Count) unique internal links from $($seeds.Count) pages: $bad not OK"
