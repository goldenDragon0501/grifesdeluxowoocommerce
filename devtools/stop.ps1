# Stops the PHP web server and shuts MariaDB down cleanly.
. "$PSScriptRoot\_env.ps1"

if (Test-Path "$RunDir\php.pid") {
    $id = [int](Get-Content "$RunDir\php.pid")
    Stop-Process -Id $id -Force -ErrorAction SilentlyContinue
    Remove-Item "$RunDir\php.pid"
    Write-Host "PHP server stopped"
}

if (Test-Port 3306) {
    $s = @{}; Get-Content "$Stack\secrets\db.env" | ForEach-Object { $k, $v = $_ -split '=', 2; $s[$k] = $v }
    $env:MYSQL_PWD = $s.DB_ROOT_PASSWORD
    & "$MariaDb\mariadb-admin.exe" --host=127.0.0.1 --port=3306 --user=root shutdown
    Remove-Item Env:MYSQL_PWD
    Write-Host "MariaDB stopped"
}
Remove-Item "$RunDir\mariadb.pid" -ErrorAction SilentlyContinue
