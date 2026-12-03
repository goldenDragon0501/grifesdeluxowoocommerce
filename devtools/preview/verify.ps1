<#
  Security + functionality checks for the CLIENT PREVIEW. Exit code 1 on any failure.
    .\devtools\preview\verify.ps1 -Local      # against 127.0.0.1:8091 exactly as Cloudflare calls it (Host + X-Forwarded-Proto)
    .\devtools\preview\verify.ps1 -External   # against https://<hostname>: every path must be stopped by Cloudflare Access
#>
param([switch]$Local, [switch]$External)
. "$PSScriptRoot\..\_env.ps1"
$cfg = @{}; Get-Content "$Stack\preview\preview.env" | Where-Object { $_ -match '^([A-Z_]+)=(.*)$' } | ForEach-Object { $cfg[$Matches[1]] = $Matches[2] }
$hostName = $cfg['PREVIEW_HOSTNAME']
$curl = "$env:SystemRoot\System32\curl.exe"
$script:fail = 0; $script:pass = 0
function Test-Result([bool]$ok, [string]$label) {
    if ($ok) { $script:pass++; Write-Host ("  ok    {0}" -f $label) } else { $script:fail++; Write-Host ("  FAIL  {0}" -f $label) -ForegroundColor Red }
}
function Invoke-Ext([string]$url) {   # external HTTPS via .NET (Windows curl 8.8 + Schannel fails with error 43 here)
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $rq = [Net.WebRequest]::Create($url); $rq.AllowAutoRedirect = $false; $rq.Proxy = $null; $rq.Timeout = 30000
    try { $rs = $rq.GetResponse() } catch [Net.WebException] { $rs = $_.Exception.Response }
    if (-not $rs) { return [pscustomobject]@{ Code = 0; Body = ''; Head = '' } }
    $sr = New-Object IO.StreamReader($rs.GetResponseStream()); $b = $sr.ReadToEnd(); $sr.Close()
    $h = ($rs.Headers.AllKeys | ForEach-Object { "${_}: $($rs.Headers[$_])" }) -join "`n"; $code = [int]$rs.StatusCode; $rs.Close()
    [pscustomobject]@{ Code = $code; Body = $b; Head = $h }
}
function Invoke-Req([string]$path, [string]$method = 'GET', [string]$body = '') {
    if (-not $Local) { return Invoke-Ext "https://$hostName$path" }
    $tmpBody = [IO.Path]::GetTempFileName(); $tmpHead = [IO.Path]::GetTempFileName()
    $a = @('-s', '-o', $tmpBody, '-D', $tmpHead, '-w', '%{http_code}', '-X', $method, '--max-time', '60')
    if ($Local -and -not $script:noAuth) { $a += @('-u', $script:basic) }
    if ($Local) { $a += @('-H', "Host: $hostName", '-H', 'X-Forwarded-Proto: https', "http://127.0.0.1:8091$path") }
    else { $a += @('-4', '--noproxy', '*', "https://$hostName$path") }   # IPv4; ignore the local outbound-block proxy (wp.ps1)
    if ($body) { $a = @('-H', 'Content-Type: application/json', '--data', $body) + $a }
    $code = & $curl @a
    $r = [pscustomobject]@{ Code = [int]$code; Body = [IO.File]::ReadAllText($tmpBody, [Text.Encoding]::UTF8); Head = [IO.File]::ReadAllText($tmpHead) }
    Remove-Item $tmpBody, $tmpHead -Force
    $r
}

if ($External) {
    Write-Host "External checks: https://$hostName (unauthenticated - Cloudflare Access must stop every request)"
    foreach ($p in '/', '/shop/?departamento=bolsas', '/wp-admin/', '/wp-login.php', '/wp-json/wc/store/v1/products', '/wp-content/themes/grifes-luxe/style.css', '/robots.txt') {
        $r = Invoke-Req $p
        if ($p -eq '/robots.txt' -and $r.Code -eq 200) {   # Cloudflare may answer robots.txt itself: only crawler rules allowed
            $txt = ($r.Body -split "`n" | Where-Object { $_ -match '\S' -and $_ -notmatch '^\s*#' }) -join ' | '
            Test-Result ($r.Body -match '(?im)^\s*Disallow:\s*/\s*$' -and $r.Body -notmatch '<|wp-|grifes|sitemap') ("/robots.txt answered by Cloudflare (crawler rules only): {0}" -f $txt.Substring(0, [Math]::Min(120, $txt.Length)))
            continue
        }
        $toLogin = ($r.Code -in 302, 303, 401, 403) -and ($r.Head -match '(?im)^location:.*cloudflareaccess\.com' -or $r.Body -match 'cloudflareaccess|Cloudflare Access' -or $r.Head -match '(?im)^www-authenticate')
        Test-Result $toLogin ("{0,-48} -> {1} (login required)" -f $p, $r.Code)
    }
    # with the client login the store opens through the tunnel
    $basic = (Get-Content "$Stack\secrets\preview-login.txt" -TotalCount 1).Trim()
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $rq = [Net.WebRequest]::Create("https://$hostName/shop/?departamento=bolsas"); $rq.Proxy = $null; $rq.Timeout = 60000
    $rq.Headers['Authorization'] = 'Basic ' + [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($basic))
    try { $rs = $rq.GetResponse(); $sr = New-Object IO.StreamReader($rs.GetResponseStream(), [Text.Encoding]::UTF8); $b = $sr.ReadToEnd(); $sr.Close(); $code = [int]$rs.StatusCode } catch { $code = 0; $b = '' }
    $nb = ([regex]::Matches($b, 'class="[^"]*gl-card[ "]')).Count
    Test-Result ($code -eq 200 -and $nb -eq 16) "with login: Bolsas page through the tunnel ($code, $nb cards)"
} else {
    Write-Host "Local checks: 127.0.0.1:8091 as https://$hostName"
    # Password gate: without (or with wrong) credentials every path answers 401
    $script:basic = (Get-Content "$Stack\secrets\preview-login.txt" -TotalCount 1).Trim()   # "user:password"
    $script:noAuth = $true
    foreach ($p in '/', '/shop/', '/wp-json/wc/store/v1/products', '/wp-content/themes/grifes-luxe/style.css', '/robots.txt') {
        $r = Invoke-Req $p; Test-Result ($r.Code -eq 401 -and $r.Head -match '(?im)^www-authenticate: Basic') ("no password -> 401: {0}" -f $p)
    }
    $script:noAuth = $false; $saved = $script:basic; $script:basic = ($saved -split ':')[0] + ':wrong-password'
    $r = Invoke-Req '/'; Test-Result ($r.Code -eq 401) 'wrong password -> 401'
    $script:basic = $saved
    # Must work
    $homePage = Invoke-Req '/?intro=0'
    Test-Result ($homePage.Code -eq 200 -and $homePage.Body -match 'gl-header') 'home page renders (200)'
    $sel = Invoke-Req '/shop/?departamento=bolsas'
    $nb = ([regex]::Matches($sel.Body, 'class="[^"]*gl-card[ "]')).Count
    Test-Result ($sel.Code -eq 200 -and $nb -eq 16 -and ([regex]::Matches($sel.Body, 'Preço sob consulta')).Count -ge 16) "Bolsas: 16 handbags, 'Preço sob consulta' ($nb cards)"
    Test-Result (-not ($sel.Body -match 'data-gl-add=')) 'Bolsas: no add-to-bag buttons'
    $prodUrl = ([regex]::Match($homePage.Body, "https://$([regex]::Escape($hostName))/produto/[^""'#?]+")).Value
    if (-not $prodUrl) { $prodUrl = ([regex]::Match($homePage.Body, "https://$([regex]::Escape($hostName))/product/[^""'#?]+")).Value }
    if ($prodUrl) { $pr = Invoke-Req ($prodUrl -replace "^https://[^/]+", ''); Test-Result ($pr.Code -eq 200 -and $pr.Body -match 'woocommerce-Price-amount|Preço sob consulta') "product page renders with price or 'sob consulta' ($($prodUrl -replace '^https://[^/]+',''))" }
    else { Test-Result $false 'found a product link on the home page' }
    $api = Invoke-Req '/wp-json/wc/store/v1/products?per_page=1'
    Test-Result ($api.Code -eq 200) 'Store API product listing (cart/quick add) works'
    foreach ($asset in ([regex]::Matches($homePage.Body, "https://$([regex]::Escape($hostName))(/wp-content/[^""'\s)]+?\.(css|js|webp|woff2|jpg|png))") | Select-Object -First 12)) {
        $r = Invoke-Req ($asset.Groups[1].Value -replace '&#038;', '&' -replace '&amp;', '&')
        Test-Result ($r.Code -eq 200) ("asset 200: {0}" -f ($asset.Groups[1].Value -replace '\?.*$', ''))
    }
    # HTTPS / URL correctness
    $all = $homePage.Body + $sel.Body
    Test-Result (-not ($all -match "http://$([regex]::Escape($hostName))")) 'no http:// (mixed-content) URLs to the preview host'
    Test-Result (-not ($all -match 'localhost:8080|127\.0\.0\.1:8091|localhost:8091')) 'no localhost/origin URLs in the HTML'
    Test-Result (-not ($all -match 'https?://(www\.)?grifesdeluxo\.com')) 'no links to the production website'
    # No-index
    Test-Result ($homePage.Head -match '(?im)^x-robots-tag:.*noindex') 'X-Robots-Tag noindex on pages'
    $css = Invoke-Req '/wp-content/themes/grifes-luxe/style.css'
    Test-Result ($css.Head -match '(?im)^x-robots-tag:.*noindex') 'X-Robots-Tag noindex on static files'
    Test-Result ($homePage.Body -match "<meta name=['""]robots['""][^>]*noindex") 'robots meta noindex'
    $rob = Invoke-Req '/robots.txt'
    Test-Result ($rob.Body -match 'Disallow: /\s*$') 'robots.txt disallows everything'
    # Orders / payments off
    $co = Invoke-Req '/wp-json/wc/store/v1/checkout' 'POST' '{}'
    Test-Result ($co.Code -in 401, 403) "Store API checkout POST refused ($($co.Code))"
    # Must be blocked
    $blocked = '/wp-admin/', '/wp-admin/admin-ajax.php', '/wp-login.php', '/xmlrpc.php', '/wp-cron.php', '/wp-json/',
        '/wp-json/wp/v2/users', '/?rest_route=/wp/v2/users', '/wp-json/wc/v3/orders', '/?author=1', '/wp-config.php',
        '/wp-config-sample.php', '/.git/config', '/.env', '/readme.html', '/license.txt', '/wp-content/debug.log',
        '/wp-content/uploads/wc-logs/', '/wp-content/plugins/woocommerce/woocommerce.php', '/wp-content/mu-plugins/000-local-loader.php',
        '/wp-includes/version.php', '/feed/', '/wp-sitemap.xml', '/devtools/preview/build.ps1', '/backup.sql',
        '/grifesdeluxo-com-20261130-192317-5dugjtn35r9j.wpress', '/?local-frame=390&src=/'
    foreach ($p in $blocked) {
        $r = Invoke-Req $p
        $ok = $r.Code -in 401, 403, 404, 405
        Test-Result $ok ("blocked {0,-55} {1}" -f $p, $r.Code)
    }
    # No personal data / dev markers in public output
    Test-Result (-not ($all -match 'preview@example\.invalid')) 'placeholder admin e-mail not printed'
    Test-Result (-not ($all -match 'LOCAL – pagamentos')) 'no local admin bar'
    # Demonstration notice + no unsupported authenticity statements (banner, side menu, home, product page)
    $prodBody = if ($prodUrl) { (Invoke-Req ($prodUrl -replace "^https://[^/]+", '')).Body } else { '' }
    Test-Result ($homePage.Body -match 'gl-demo-note' -and $sel.Body -match 'gl-demo-note') 'demonstration notice on every page'
    $claims = [regex]::Matches($all + $prodBody, '(?i)originais com tags|QR code|Produtos originais|dust bag da marca').Count
    Test-Result ($claims -eq 0) "no authenticity claims on home / Bolsas / product page ($claims found)"
}
# Client catalog review app (/catalogo-revisao/): own login; without a session only the login form is served
$script:noAuth = $true
$lp = Invoke-Req '/catalogo-revisao/'
Test-Result ($lp.Code -eq 200 -and $lp.Body -match 'name="senha"' -and $lp.Body -notmatch '\.jpe?g|GL-[A-Z]+-\d' -and $lp.Head -match '(?im)^x-robots-tag:.*noindex') 'review app: login form only, noindex'
foreach ($p in '/catalogo-revisao/api/state', '/catalogo-revisao/assets/app.js', '/catalogo-revisao/img/o/20261117-1659_s01_350720E066.jpeg',
    '/catalogo-revisao/img/t/20261117-1659_s01_350720E066.jpeg', '/catalogo-revisao/export/preliminar.json', '/catalogo-revisao/api/admin/changes', '/catalogo-revisao/admin/') {
    $r = Invoke-Req $p
    Test-Result (($r.Code -eq 401 -or ($p -eq '/catalogo-revisao/admin/' -and $r.Code -eq 200 -and $r.Body -match 'name="senha"')) -and $r.Body -notmatch 'GL-[A-Z]+-\d|sha256') ("review app without login: {0,-58} {1}" -f $p, $r.Code)
}
$r = Invoke-Req '/catalogo-revisao/api/action' 'POST' '{"op":"status","id":"GL-BOL-0001","status":"selecionado"}'
Test-Result ($r.Code -eq 401) "review app without login: POST /api/action refused ($($r.Code))"
$script:noAuth = $false
Write-Host ("{0} passed, {1} failed" -f $script:pass, $script:fail)
exit [int]($script:fail -gt 0)
