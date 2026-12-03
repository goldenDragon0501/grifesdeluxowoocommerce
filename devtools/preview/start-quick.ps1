<#
  TEMPORARY password-protected client preview through a Cloudflare QUICK tunnel (random *.trycloudflare.com URL,
  no Cloudflare account). Works only while this computer is on.
    .\devtools\preview\start-quick.ps1          # start (rebuilds the sanitized preview DB from the LOCAL DB)
    .\devtools\preview\start-quick.ps1 -NewPassword
    .\devtools\preview\stop.ps1                 # stop server + tunnel (link dies immediately)
  Order: credentials -> tunnel (nothing behind it yet = 502) -> sanitized DB for that URL -> server + local
  security self-check (password gate, blocked paths, no personal data) -> external check. Any failure stops all.
  Login: C:\devstack\secrets\preview-login.txt ("user:password", outside the repo).
#>
param([switch]$NewPassword)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\_env.ps1"
$login = "$Stack\secrets\preview-login.txt"; $authPhp = "$Stack\secrets\preview-auth.php"
New-Item -ItemType Directory -Force "$Stack\preview", $LogDir, $RunDir | Out-Null

# 1. credentials (random password; only its hash is read by the router)
if ($NewPassword -or -not (Test-Path $login)) {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'.ToCharArray()
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create(); $b = New-Object byte[] 14; $rng.GetBytes($b)
    $pw = -join ($b | ForEach-Object { $chars[$_ % $chars.Length] })
    "cliente:$pw" | Set-Content -Encoding ascii $login
}
$u, $p = (Get-Content $login -TotalCount 1).Trim() -split ':', 2
$hashPhp = "$Stack\tmp\mkhash.php"
"<?php `$s = bin2hex(random_bytes(16)); echo `$s, ' ', hash_hmac('sha256', getenv('GL_PW'), `$s);" | Set-Content -Encoding ascii $hashPhp
$env:GL_PW = $p; $salt, $hash = (& $Php $hashPhp) -split ' '; Remove-Item Env:GL_PW, $hashPhp
if ($hash -notmatch '^[0-9a-f]{64}$') { throw 'could not hash the preview password' }
"<?php return array( 'user' => '$u', 'salt' => '$salt', 'sha' => '$hash' );" | Set-Content -Encoding ascii $authPhp

# 2. quick tunnel (clean environment: no proxy variables)
& "$PSScriptRoot\stop.ps1" 2>$null | Out-Null
Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force
$cf = 'C:\Program Files (x86)\cloudflared\cloudflared.exe'
foreach ($n in 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY', 'NO_PROXY') { Remove-Item "Env:$n" -ErrorAction SilentlyContinue }
$cfLog = "$LogDir\cloudflared-quick.log"; Remove-Item $cfLog -ErrorAction SilentlyContinue
$t = Start-Process $cf -ArgumentList '--no-autoupdate', 'tunnel', '--url', 'http://127.0.0.1:8091' -WindowStyle Hidden -PassThru -RedirectStandardError $cfLog -RedirectStandardOutput "$LogDir\cloudflared-quick.out.log"
$t.Id | Set-Content "$RunDir\cloudflared.pid"
$hostName = $null
for ($i = 0; $i -lt 60 -and -not $hostName; $i++) {
    Start-Sleep 1
    if (Test-Path $cfLog) { $m = [regex]::Match([string](Get-Content $cfLog -Raw), 'https://([a-z0-9-]+\.trycloudflare\.com)'); if ($m.Success) { $hostName = $m.Groups[1].Value } }
    if ($t.HasExited) { throw "cloudflared exited - see $cfLog" }
}
if (-not $hostName) { Stop-Process -Id $t.Id -Force; throw "no quick-tunnel URL - see $cfLog" }
"PREVIEW_HOSTNAME=$hostName`nTUNNEL_NAME=quick" | Set-Content -Encoding ascii "$Stack\preview\preview.env"
Write-Host "Tunnel URL: https://$hostName (nothing served yet)"

try {
    # 3. sanitized preview DB for this URL, 4. server + local security self-check
    & "$PSScriptRoot\build.ps1" -Url "https://$hostName"
    & "$PSScriptRoot\start.ps1" -LocalOnly
    # 5. external check through Cloudflare: unauthenticated requests must get 401
    # wait until the new hostname resolves and reaches this server (.NET: Windows curl 8.8 fails on HTTPS here)
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    for ($i = 0; $i -lt 24; $i++) {
        Start-Sleep 5; $rq = [Net.WebRequest]::Create("https://$hostName/robots.txt"); $rq.Proxy = $null; $rq.Timeout = 15000
        try { $rs = $rq.GetResponse(); $c = [int]$rs.StatusCode; $rs.Close() } catch [Net.WebException] { $c = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 } }
        if ($c -ne 0) { break }
    }
    Write-Host "Tunnel reachable after ~$(5 * ($i + 1)) s (HTTP $c without password)"
    & "$PSScriptRoot\verify.ps1" -External
    if ($LASTEXITCODE) { throw 'external check failed' }
} catch {
    & "$PSScriptRoot\stop.ps1" 2>$null | Out-Null; Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force
    throw "Preview NOT started (everything stopped): $_"
}
Write-Host ''
Write-Host "Client preview : https://$hostName/shop/?departamento=bolsas"
Write-Host "Login          : see $login"
