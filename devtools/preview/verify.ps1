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
function Invoke-Req([string]$path, [string]$method = 'GET', [string]$body = '') {
    $tmpBody = [IO.Path]::GetTempFileName(); $tmpHead = [IO.Path]::GetTempFileName()
    $a = @('-s', '-o', $tmpBody, '-D', $tmpHead, '-w', '%{http_code}', '-X', $method, '--max-time', '60')
    if ($Local) { $a += @('-H', "Host: $hostName", '-H', 'X-Forwarded-Proto: https', "http://127.0.0.1:8091$path") }
    else { $a += @("https://$hostName$path") }
    if ($body) { $a = @('-H', 'Content-Type: application/json', '--data', $body) + $a }
    $code = & $curl @a
    $r = [pscustomobject]@{ Code = [int]$code; Body = [IO.File]::ReadAllText($tmpBody, [Text.Encoding]::UTF8); Head = [IO.File]::ReadAllText($tmpHead) }
    Remove-Item $tmpBody, $tmpHead -Force
    $r
}

if ($External) {
    Write-Host "External checks: https://$hostName (unauthenticated - Cloudflare Access must stop every request)"
    foreach ($p in '/', '/conceitos/', '/wp-admin/', '/wp-login.php', '/wp-json/wc/store/v1/products', '/wp-content/themes/grifes-luxe/style.css', '/robots.txt') {
        $r = Invoke-Req $p
        $toLogin = ($r.Code -in 302, 303, 401, 403) -and ($r.Head -match '(?im)^location:.*cloudflareaccess\.com' -or $r.Body -match 'cloudflareaccess|Cloudflare Access' -or $r.Head -match '(?im)^www-authenticate')
        Test-Result $toLogin ("{0,-48} -> {1} (Access login required)" -f $p, $r.Code)
    }
} else {
    Write-Host "Local checks: 127.0.0.1:8091 as https://$hostName"
    # Must work
    $homePage = Invoke-Req '/?intro=0'
    Test-Result ($homePage.Code -eq 200 -and $homePage.Body -match 'gl-header') 'home page renders (200)'
    foreach ($k in 'a', 'b', 'c') {
        $cls = @{ a = 'sp--vitrine'; b = 'sp--editorial'; c = 'sp--galeria' }[$k]
        $r = Invoke-Req "/?intro=1&conceito=$k"
        Test-Result ($r.Code -eq 200 -and $r.Body -match $cls) "concept $k renders ($cls)"
    }
    $sel = Invoke-Req '/conceitos/'
    Test-Result ($sel.Code -eq 200 -and $sel.Body -match 'Escolha a') 'concept selector /conceitos/ (pt-BR)'
    $prodUrl = ([regex]::Match($homePage.Body, "https://$([regex]::Escape($hostName))/produto/[^""'#?]+")).Value
    if (-not $prodUrl) { $prodUrl = ([regex]::Match($homePage.Body, "https://$([regex]::Escape($hostName))/product/[^""'#?]+")).Value }
    if ($prodUrl) { $pr = Invoke-Req ($prodUrl -replace "^https://[^/]+", ''); Test-Result ($pr.Code -eq 200 -and $pr.Body -match 'woocommerce-Price-amount') "product page renders with price ($($prodUrl -replace '^https://[^/]+',''))" }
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
}
Write-Host ("{0} passed, {1} failed" -f $script:pass, $script:fail)
exit [int]($script:fail -gt 0)
