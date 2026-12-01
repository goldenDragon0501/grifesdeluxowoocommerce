<#
  Stops the CLIENT PREVIEW: the Cloudflare Tunnel first (preview immediately unreachable), then the preview
  PHP server on 8091. The local development site (8080) and MariaDB keep running.
#>
. "$PSScriptRoot\..\_env.ps1"
foreach ($name in 'cloudflared', 'preview-php') {
    $pidFile = "$RunDir\$name.pid"
    if (Test-Path $pidFile) {
        $procId = [int](Get-Content $pidFile)
        Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        Remove-Item $pidFile -Force
        Write-Host "stopped $name (pid $procId)"
    }
}
# Safety net: no stray tunnel process may keep the preview reachable.
Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
$listener = Get-NetTCPConnection -LocalPort 8091 -State Listen -ErrorAction SilentlyContinue
if ($listener) { Stop-Process -Id $listener.OwningProcess -Force -ErrorAction SilentlyContinue }
Write-Host 'Preview stopped (tunnel down, port 8091 closed).'
