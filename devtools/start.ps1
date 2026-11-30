<#
  Starts MariaDB (127.0.0.1:3306) and the PHP web server (http://localhost:8080).
  Usage:  .\devtools\start.ps1                    # outbound internet blocked for PHP (default)
          .\devtools\start.ps1 -AllowWordPressOrg # also allow wordpress.org (plugin/theme installs)
          .\devtools\start.ps1 -NoBrowser
#>
param([switch]$AllowWordPressOrg, [switch]$NoBrowser)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\_env.ps1"
New-Item -ItemType Directory -Force $RunDir, $LogDir | Out-Null

if (Test-Port 3306) { Write-Host 'MariaDB already listening on 3306' }
else {
    $db = Start-Process "$MariaDb\mariadbd.exe" -ArgumentList "--defaults-file=`"$MyIni`"" -WindowStyle Hidden -PassThru
    $db.Id | Set-Content "$RunDir\mariadb.pid"
    for ($i = 0; $i -lt 60 -and -not (Test-Port 3306); $i++) { Start-Sleep -Milliseconds 500 }
    if (-not (Test-Port 3306)) { throw "MariaDB did not start - see $LogDir\mariadb.err" }
    Write-Host "MariaDB started (pid $($db.Id))"
}

if (Test-Port $SitePort) { Write-Host "Port $SitePort already in use - web server probably running" }
else {
    Set-OutboundBlock -AllowWordPressOrg:$AllowWordPressOrg
    $web = Start-Process $Php -ArgumentList '-S', "${SiteHost}:$SitePort", '-t', "`"$WebRoot`"", "`"$PSScriptRoot\router.php`"" `
        -WorkingDirectory $WebRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput "$LogDir\php-server.out.log" -RedirectStandardError "$LogDir\php-server.log"
    $web.Id | Set-Content "$RunDir\php.pid"
    for ($i = 0; $i -lt 20 -and -not (Test-Port $SitePort); $i++) { Start-Sleep -Milliseconds 250 }
    if (-not (Test-Port $SitePort)) { throw "PHP server did not start - see $LogDir\php-server.log" }
    Write-Host "PHP server started (pid $($web.Id))  outbound: $(if($AllowWordPressOrg){'wordpress.org only'}else{'blocked'})"
}

Write-Host ""
Write-Host "Site:  $SiteUrl"
Write-Host "Admin: $SiteUrl/wp-admin/"
if (-not $NoBrowser) { Start-Process $SiteUrl }
