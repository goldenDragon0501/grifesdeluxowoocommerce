# Shared settings for the local stack. Dot-sourced by the other scripts.
$Stack    = 'C:\devstack'                       # binaries, DB data, logs, secrets (outside the repo)
$Project  = Split-Path $PSScriptRoot -Parent
$WebRoot  = Join-Path $Project 'wordpress'
$Php      = "$Stack\php\php.exe"
$MariaDb  = "$Stack\mariadb\bin"
$MyIni    = "$Stack\data\my.ini"
$RunDir   = "$Stack\run"
$LogDir   = "$Stack\logs"
$WpCli    = "$Stack\downloads\wp-cli.phar"
$SiteHost = '127.0.0.1'
$SitePort = 8080
$SiteUrl  = "http://localhost:$SitePort"
if ($env:PATH -notlike "*$MariaDb*") { $env:PATH = "$MariaDb;$env:PATH" }   # wp db ... needs the mariadb client

# Black-hole all outbound HTTP(S) made by PHP through libcurl (payment SDKs, shipping APIs, webhooks),
# while still allowing localhost. Inherited by the PHP processes started from these scripts.
function Set-OutboundBlock([switch]$AllowWordPressOrg) {
    $env:HTTP_PROXY  = 'http://127.0.0.1:9'
    $env:HTTPS_PROXY = 'http://127.0.0.1:9'
    $env:ALL_PROXY   = 'http://127.0.0.1:9'
    $env:NO_PROXY    = 'localhost,127.0.0.1'
    if ($AllowWordPressOrg) {
        $env:NO_PROXY += ',wordpress.org,.wordpress.org,.w.org'
        $env:LOCAL_ALLOW_WPORG = '1'
    } else {
        Remove-Item Env:LOCAL_ALLOW_WPORG -ErrorAction SilentlyContinue
    }
}

function Test-Port([int]$Port) {
    [bool](Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}
