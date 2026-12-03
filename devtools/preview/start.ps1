<#
  Starts the protected CLIENT PREVIEW:
    1. MariaDB (if not running)
    2. PHP server for the sanitized preview on 127.0.0.1:8091 (DB grifes_preview, outbound HTTP blocked)
    3. Local security self-check (devtools/preview/verify.ps1 -Local) – aborts if anything fails
    4. Cloudflare Tunnel (only after step 3 passed)
  Usage:  .\devtools\preview\start.ps1            # everything
          .\devtools\preview\start.ps1 -LocalOnly # no tunnel (nothing exposed)
  Settings (hostname, tunnel) live outside the repo in C:\devstack\preview\preview.env (setup-tunnel.ps1).
#>
param([switch]$LocalOnly, [switch]$NoCheck)   # -NoCheck only together with -LocalOnly (debugging; never exposes)
if ($NoCheck -and -not $LocalOnly) { throw '-NoCheck is only allowed with -LocalOnly' }
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\_env.ps1"
$PreviewPort = 8091
$cfgFile = "$Stack\preview\preview.env"
if (-not (Test-Path $cfgFile)) { throw "Missing $cfgFile - run setup-tunnel.ps1 first" }
$cfg = @{}; Get-Content $cfgFile | Where-Object { $_ -match '^([A-Z_]+)=(.*)$' } | ForEach-Object { $cfg[$Matches[1]] = $Matches[2] }
$url = "https://$($cfg['PREVIEW_HOSTNAME'])"
New-Item -ItemType Directory -Force $RunDir, $LogDir | Out-Null

# 1. Database
if (-not (Test-Port 3306)) {
    $db = Start-Process "$MariaDb\mariadbd.exe" -ArgumentList "--defaults-file=`"$MyIni`"" -WindowStyle Hidden -PassThru
    $db.Id | Set-Content "$RunDir\mariadb.pid"
    for ($i = 0; $i -lt 60 -and -not (Test-Port 3306); $i++) { Start-Sleep -Milliseconds 500 }
    if (-not (Test-Port 3306)) { throw 'MariaDB did not start' }
}

# 2. Preview web server (environment only for this process: preview DB/URL + outbound black-hole)
if (Test-Port $PreviewPort) { Write-Host "Preview server already listening on $PreviewPort" }
else {
    $saved = @{}; foreach ($n in 'GRIFES_PREVIEW', 'GRIFES_PREVIEW_URL', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY', 'NO_PROXY', 'LOCAL_ALLOW_WPORG') { $saved[$n] = [Environment]::GetEnvironmentVariable($n) }
    try {
        $env:GRIFES_PREVIEW = '1'; $env:GRIFES_PREVIEW_URL = $url
        Set-OutboundBlock
        $web = Start-Process $Php -ArgumentList '-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.memory_consumption=256', '-d', 'opcache.max_accelerated_files=20000', '-d', 'extension=pdo_sqlite', '-d', 'max_file_uploads=40', '-S', "127.0.0.1:$PreviewPort", '-t', "`"$WebRoot`"", "`"$PSScriptRoot\router.php`"" `
            -WorkingDirectory $WebRoot -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput "$LogDir\preview-server.out.log" -RedirectStandardError "$LogDir\preview-server.log"
        $web.Id | Set-Content "$RunDir\preview-php.pid"
    } finally {
        foreach ($n in $saved.Keys) { [Environment]::SetEnvironmentVariable($n, $saved[$n]) }
    }
    for ($i = 0; $i -lt 20 -and -not (Test-Port $PreviewPort); $i++) { Start-Sleep -Milliseconds 250 }
    if (-not (Test-Port $PreviewPort)) { throw "Preview server did not start - see $LogDir\preview-server.log" }
    Write-Host "Preview server started on 127.0.0.1:$PreviewPort (pid $($web.Id))"
    # warm-up: the first WordPress request after a cold start (OPcache empty) can outlast the self-check timeouts,
    # which then failed and stopped the tunnel. One authenticated request first, result ignored.
    $basic = (Get-Content "$Stack\secrets\preview-login.txt" -TotalCount 1).Trim()
    & "$env:SystemRoot\System32\curl.exe" -s -o NUL --max-time 180 -u $basic -H "Host: $($cfg['PREVIEW_HOSTNAME'])" -H 'X-Forwarded-Proto: https' "http://127.0.0.1:$PreviewPort/?intro=0" | Out-Null
    & "$env:SystemRoot\System32\curl.exe" -s -o NUL --max-time 120 -u $basic -H "Host: $($cfg['PREVIEW_HOSTNAME'])" -H 'X-Forwarded-Proto: https' "http://127.0.0.1:$PreviewPort/shop/?departamento=bolsas" | Out-Null
}

# 3. Security self-check before anything is exposed
if ($NoCheck) { Write-Host "Local only, checks skipped: $url is NOT exposed."; return }
& "$PSScriptRoot\verify.ps1" -Local
if ($LASTEXITCODE) { & "$PSScriptRoot\stop.ps1"; throw 'Security self-check FAILED - preview stopped, nothing exposed.' }
if ($LocalOnly) { Write-Host "Local only: $url is NOT exposed."; return }

# 4. Tunnel (clean environment: no proxy variables)
$cf = 'C:\Program Files (x86)\cloudflared\cloudflared.exe'
if (Get-Process cloudflared -ErrorAction SilentlyContinue) { Write-Host 'cloudflared already running' }
else {
    foreach ($n in 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY', 'NO_PROXY') { Remove-Item "Env:$n" -ErrorAction SilentlyContinue }
    $t = Start-Process $cf -ArgumentList '--no-autoupdate', '--config', "`"$Stack\preview\cloudflared.yml`"", 'tunnel', 'run' `
        -WindowStyle Hidden -PassThru -RedirectStandardError "$LogDir\cloudflared.log" -RedirectStandardOutput "$LogDir\cloudflared.out.log"
    $t.Id | Set-Content "$RunDir\cloudflared.pid"
    Start-Sleep -Seconds 6
    if ($t.HasExited) { throw "cloudflared exited - see $LogDir\cloudflared.log" }
    Write-Host "Tunnel running (pid $($t.Id))"
}
Write-Host ''
Write-Host "Client preview:  $url/conceitos/"
Write-Host 'Stop with:       .\devtools\preview\stop.ps1'
