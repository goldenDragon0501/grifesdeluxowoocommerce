<#
  "Atualizar catálogo" - incremental supplier synchronisation for the professional catalog V2.
    .\devtools\catalog\update-catalog.ps1                  # download new channel photos, then reprocess
    .\devtools\catalog\update-catalog.ps1 -SkipDownload    # only reprocess (photos already downloaded)
  1. WhatsApp: the existing collector (collect-whatsapp.ps1) opens ONLY the supplier channel in the logged-in
     WhatsApp Web tab and downloads posts newer than -Days; files already in the manifest are skipped (SHA-256).
     Needs Chrome with WhatsApp Web open on this PC (it drives the screen: do not use the mouse while it runs).
  2. OCR (Windows OCR, whole image + tiles), local classification with cached embeddings (new photos only cost time).
  3. Dashboard data (similar photos), professional catalog rebuild, and matching of NEW photos to EXISTING
     products (suggestions only: no product is created or changed automatically; manual corrections in the
     dashboard are kept in the browser and in exported JSON).
#>
param([int]$Days = 3, [switch]$SkipDownload, [int]$MaxDownloads = 60)
$ErrorActionPreference = 'Stop'
$py = 'C:\devstack\ai\python\python.exe'; $ai = "$PSScriptRoot\ai"
$since = (Get-Date).AddDays(-$Days).ToString('s')
$t0 = Get-Date
function Step([string]$name, [scriptblock]$b) { $s = Get-Date; Write-Host "== $name" -ForegroundColor Cyan; & $b; if ($LASTEXITCODE) { throw "$name failed ($LASTEXITCODE)" }; Write-Host ("   {0:n0} s" -f ((Get-Date) - $s).TotalSeconds) }
if (-not $SkipDownload) {
    Step 'download new supplier photos (WhatsApp channel)' { & "$PSScriptRoot\collect-whatsapp.ps1" -OpenChannel -GoToNewest -Days $Days -MaxDownloads $MaxDownloads -ImagesOnly }
}
Step 'OCR (whole image)'          { & "$PSScriptRoot\ocr-images.ps1" }
Step 'OCR (tiles)'                { & "$PSScriptRoot\ocr-tiles.ps1" }
Step 'classification (local AI)'  { & $py "$ai\classify.py" }
Step 'review data (similarity)'   { & $py "$ai\auto_review.py"; & $py "$ai\inspect_data.py" }
Step 'professional catalog'       { & $py "$ai\pilot_identify.py"; & $py "$ai\build_catalog.py" }
Step 'match new photos'           { & $py "$ai\match_new.py" --since $since }
Write-Host ("Done in {0:n0} s. Open C:\devstack\catalog\priority-40\Review\professional.html (new photos: professional-catalog\new-photos.csv;" -f ((Get-Date) - $t0).TotalSeconds)
Write-Host "they also appear under 'Sugerir fotos' of the matching product)."
