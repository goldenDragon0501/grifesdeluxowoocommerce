<#
  Catalog baseline + verification (read-only).
    .\devtools\catalog-verify.ps1 -Baseline     # create a new baseline (C:\devstack\baselines\catalog-baseline-<ts>.json)
    .\devtools\catalog-verify.ps1               # compare current catalog with the newest baseline
  Baselines contain product data and live OUTSIDE the repo.
#>
param([switch]$Baseline, [string]$Against)
# Not 'Stop': PHP warnings from third-party plugins arrive on stderr and must not abort the run.
$ErrorActionPreference = 'Continue'
function Invoke-Snapshot([string]$Path) {
    & "$PSScriptRoot\wp.ps1" eval-file $snapPhp $Path 2>$null | Out-Null
    if (-not (Test-Path $Path)) { throw "Snapshot failed: $Path not written" }
}
. "$PSScriptRoot\_env.ps1"
$dir = "$Stack\baselines"; New-Item -ItemType Directory -Force $dir | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$snapPhp = "$PSScriptRoot\catalog-snapshot.php"

if ($Baseline) {
    $file = "$dir\catalog-baseline-$stamp.json"
    Invoke-Snapshot $file
    $file | Set-Content "$dir\LATEST_BASELINE.txt"
    (Get-Item $file).IsReadOnly = $true
    Write-Host "Baseline: $file  sha256 $((Get-FileHash $file).Hash)"
    return
}

$base = if ($Against) { $Against } else { (Get-Content "$dir\LATEST_BASELINE.txt" -ErrorAction Stop).Trim() }
$cur = "$dir\catalog-check-$stamp.json"
Invoke-Snapshot $cur
$enc = New-Object Text.UTF8Encoding $false
$a = [IO.File]::ReadAllText($base, $enc) | ConvertFrom-Json
$b = [IO.File]::ReadAllText($cur, $enc) | ConvertFrom-Json

$diffs = New-Object System.Collections.Generic.List[string]
$aIds = @($a.items.PSObject.Properties.Name); $bIds = @($b.items.PSObject.Properties.Name)
foreach ($id in $aIds) {
    if ($bIds -notcontains $id) { $diffs.Add("REMOVED  #$id $($a.items.$id.title)"); continue }
    $x = $a.items.$id; $y = $b.items.$id
    if ($x.hash -ne $y.hash) {
        foreach ($f in 'status','title','slug','content','excerpt','parent','menu_order') { if ("$($x.$f)" -ne "$($y.$f)") { $diffs.Add("CHANGED  #$id $f") } }
        foreach ($f in 'meta','taxonomies','image','gallery') {
            if (($x.$f | ConvertTo-Json -Depth 20 -Compress) -ne ($y.$f | ConvertTo-Json -Depth 20 -Compress)) {
                if ($f -eq 'meta') {
                    $keys = @($x.meta.PSObject.Properties.Name) + @($y.meta.PSObject.Properties.Name) | Sort-Object -Unique
                    foreach ($k in $keys) { if (($x.meta.$k | ConvertTo-Json -Depth 20 -Compress) -ne ($y.meta.$k | ConvertTo-Json -Depth 20 -Compress)) { $diffs.Add("CHANGED  #$id meta.$k : $($x.meta.$k | ConvertTo-Json -Compress) -> $($y.meta.$k | ConvertTo-Json -Compress)") } }
                } else { $diffs.Add("CHANGED  #$id $f") }
            }
        }
    }
}
foreach ($id in $bIds) { if ($aIds -notcontains $id) { $diffs.Add("ADDED    #$id $($b.items.$id.title)") } }
if (($a.terms | ConvertTo-Json -Depth 10 -Compress) -ne ($b.terms | ConvertTo-Json -Depth 10 -Compress)) { $diffs.Add('CHANGED  taxonomy terms (categories/brands/tags/attribute terms)') }
if (($a.attributes | ConvertTo-Json -Depth 10 -Compress) -ne ($b.attributes | ConvertTo-Json -Depth 10 -Compress)) { $diffs.Add('CHANGED  attribute definitions') }

Write-Host "Baseline : $base"
Write-Host "Current  : $cur"
Write-Host "Items    : baseline $($aIds.Count) / current $($bIds.Count)"
if ($diffs.Count) { Write-Host "RESULT   : $($diffs.Count) DIFFERENCE(S)" -ForegroundColor Red; $diffs | ForEach-Object { Write-Host "  $_" }; exit 1 }
Write-Host 'RESULT   : CATALOG UNCHANGED (IDs, titles, slugs, prices, SKUs, stock, attributes, variations, taxonomies, descriptions, photos)' -ForegroundColor Green
Remove-Item $cur
