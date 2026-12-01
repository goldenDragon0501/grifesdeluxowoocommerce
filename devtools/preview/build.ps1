<#
  Builds the SANITIZED client-preview database `grifes_preview` from the LOCAL database (never production).
    .\devtools\preview\build.ps1 -Url https://preview.example.com
  1. Dumps the local DB and loads it into grifes_preview (dropped and recreated each time).
  2. Runs devtools/preview/sanitize.php against grifes_preview: removes orders, customers/users, sessions,
     webhooks, API keys, payment/shipping/hosting credentials, notes, logs; disables indexing.
  3. Runs devtools/preview/audit.php: fails if any personal data or credential pattern remains.
  The local DB (and the production site) are not modified. Credentials are read from C:\devstack\secrets\db.env.
#>
param([Parameter(Mandatory)][string]$Url)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\_env.ps1"
if ($Url -notmatch '^https?://[a-z0-9.-]+(:\d+)?$') { throw "Url must look like https://preview.example.com (no path)" }

$envFile = "$Stack\secrets\db.env"
$cfg = @{}; Get-Content $envFile | Where-Object { $_ -match '^\s*([A-Z_]+)\s*=\s*(.*)$' } | ForEach-Object { $cfg[$Matches[1]] = $Matches[2].Trim('"') }
$src = $cfg['DB_NAME']; $dst = 'grifes_preview'
if (-not $src -or $src -eq $dst) { throw 'Unexpected source database name' }

# Root credentials only in a temp defaults file (never on the command line), removed afterwards.
$tmp = "$Stack\tmp"; New-Item -ItemType Directory -Force $tmp | Out-Null
$rootCnf = "$tmp\preview-root.cnf"; $dumpFile = "$tmp\preview-dump.sql"
"[client]`nuser=root`npassword=$($cfg['DB_ROOT_PASSWORD'])`nhost=127.0.0.1`nport=3306" | Set-Content -Encoding ascii $rootCnf
try {
    Write-Host "1/3 copying local DB '$src' -> '$dst'"
    & "$MariaDb\mariadb-dump.exe" "--defaults-extra-file=$rootCnf" --single-transaction --skip-triggers --default-character-set=utf8mb4 "--result-file=$dumpFile" $src
    if ($LASTEXITCODE) { throw 'dump failed' }
    "DROP DATABASE IF EXISTS ``$dst``; CREATE DATABASE ``$dst`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON ``$dst``.* TO '$($cfg['DB_USER'])'@'localhost'; GRANT ALL PRIVILEGES ON ``$dst``.* TO '$($cfg['DB_USER'])'@'127.0.0.1'; FLUSH PRIVILEGES;" |
        & "$MariaDb\mariadb.exe" "--defaults-extra-file=$rootCnf" 2>$null
    if ($LASTEXITCODE) {   # user may exist for only one host form – retry the grants one by one
        "DROP DATABASE IF EXISTS ``$dst``; CREATE DATABASE ``$dst`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" | & "$MariaDb\mariadb.exe" "--defaults-extra-file=$rootCnf"
        foreach ($h in 'localhost', '127.0.0.1', '%') { "GRANT ALL PRIVILEGES ON ``$dst``.* TO '$($cfg['DB_USER'])'@'$h';" | & "$MariaDb\mariadb.exe" "--defaults-extra-file=$rootCnf" 2>$null }
        'FLUSH PRIVILEGES;' | & "$MariaDb\mariadb.exe" "--defaults-extra-file=$rootCnf"
    }
    # `source` reads the file itself (piping through PowerShell 5 would re-encode UTF-8 text as ASCII).
    & "$MariaDb\mariadb.exe" "--defaults-extra-file=$rootCnf" --default-character-set=utf8mb4 $dst -e "source $($dumpFile -replace '\\','/')"
    if ($LASTEXITCODE) { throw 'import failed' }
} finally {
    Remove-Item $rootCnf, $dumpFile -Force -ErrorAction SilentlyContinue   # the dump contains customer data
}

# WP-CLI against the preview DB (wp-config switches on GRIFES_PREVIEW).
$env:GRIFES_PREVIEW = '1'; $env:GRIFES_PREVIEW_URL = $Url
$ErrorActionPreference = 'Continue'   # third-party plugin warnings on stderr must not abort; exit codes are checked
try {
    Write-Host '2/3 sanitizing'
    & "$PSScriptRoot\..\wp.ps1" eval-file "$PSScriptRoot\sanitize.php"
    if ($LASTEXITCODE) { throw 'sanitize failed' }
    Write-Host '3/3 auditing'
    & "$PSScriptRoot\..\wp.ps1" eval-file "$PSScriptRoot\audit.php"
    if ($LASTEXITCODE) { throw 'AUDIT FAILED - do not expose the preview' }
} finally {
    Remove-Item Env:GRIFES_PREVIEW, Env:GRIFES_PREVIEW_URL -ErrorAction SilentlyContinue
}
