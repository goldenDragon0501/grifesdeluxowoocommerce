# Runs the product acquisition tool with the local Python (C:\devstack\ai\python). Usage: .\acquire.ps1 <command> ...
$py = 'C:\devstack\ai\python\python.exe'
if (-not (Test-Path $py)) { throw "Python not found at $py" }
$env:PYTHONIOENCODING = 'utf-8'
Push-Location $PSScriptRoot
try { & $py (Join-Path $PSScriptRoot "acquire_cli.py") @args } finally { Pop-Location }
exit $LASTEXITCODE
