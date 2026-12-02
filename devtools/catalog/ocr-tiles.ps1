<#
  Localized OCR: every image is cut into overlapping tiles (3x3, 30% overlap), each tile upscaled 3x and read with
  Windows' built-in OCR - small engravings, plaques and stamps the whole-image pass missed. Local, read-only.
    .\devtools\catalog\ocr-tiles.ps1
  Output: reports\ocr-tiles.csv  (file, tile, text, brand_hits, words)  - brand hits are literal printed/engraved names.
#>
param([string]$Root = 'C:\devstack\catalog', [int]$Grid = 3, [double]$Scale = 3.0)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\ocr.ps1"
Add-Type -AssemblyName System.Drawing
# Literal brand markings (as printed/engraved) incl. typical OCR confusions; short tokens need word boundaries.
$brands = [ordered]@{
    'Gucci' = '\bGUCCI\b|\bGUCC1\b|\bGUCCl\b'
    'Louis Vuitton' = 'LOUIS\s*VUITTON|\bVUITTON\b|\bVU1TTON\b|LOUIS\s*VUlTTON'
    'Prada' = '\bPRADA\b|\bPRAOA\b|PRADA\s*MILANO|\bMILANO\b'
    'Hermès' = '\bHERM[EÈÉ]S\b|\bHERMES\b|HERMES\s*PARIS|\bHERMÉS\b'
    'Chanel' = '\bCHANEL\b'; 'Dior' = '\bDIOR\b'; 'Saint Laurent' = 'SAINT\s*LAURENT|\bYSL\b'; 'Celine' = '\bC[EÉ]LINE\b'
    'Balenciaga' = 'BALENCIAGA'; 'Loewe' = '\bLOEWE\b'; 'Fendi' = '\bFENDI\b'; 'Bottega Veneta' = 'BOTTEGA\s*VENETA'; 'Goyard' = 'GOYARD'
    'Miu Miu' = 'MIU\s*MIU'; 'Valentino' = 'VALENTINO'; 'Tiffany & Co.' = 'TIFFANY'; 'Burberry' = 'BURBERRY'; 'Moncler' = 'MONCLER'
}
$files = Get-ChildItem (Join-Path $Root 'raw\images') -File | Sort-Object Name
$out = New-Object Collections.ArrayList
$tmp = Join-Path $env:TEMP 'gl-ocr-tile.png'
$sw = [Diagnostics.Stopwatch]::StartNew()
foreach ($f in $files) {
    $img = [Drawing.Image]::FromFile($f.FullName)
    try {
        $tw = [int]($img.Width / $Grid * 1.3); $th = [int]($img.Height / $Grid * 1.3)
        for ($gy = 0; $gy -lt $Grid; $gy++) { for ($gx = 0; $gx -lt $Grid; $gx++) {
            $x = [int][Math]::Min($img.Width - $tw, [Math]::Max(0, $gx * $img.Width / $Grid - $tw * 0.15))
            $y = [int][Math]::Min($img.Height - $th, [Math]::Max(0, $gy * $img.Height / $Grid - $th * 0.15))
            $s = [Math]::Min($Scale, 3800.0 / [Math]::Max($tw, $th))
            $bm = New-Object Drawing.Bitmap ([int]($tw * $s)), ([int]($th * $s)); $g = [Drawing.Graphics]::FromImage($bm)
            $g.InterpolationMode = [Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
            $g.DrawImage($img, [Drawing.Rectangle]::new(0, 0, $bm.Width, $bm.Height), [Drawing.Rectangle]::new($x, $y, $tw, $th), [Drawing.GraphicsUnit]::Pixel)
            $g.Dispose(); $bm.Save($tmp, [Drawing.Imaging.ImageFormat]::Png); $bm.Dispose()
            $text = ''; try { $text = ((Read-ImageText $tmp) -replace '\s+', ' ').Trim() } catch {}
            if ($text) {
                $hits = @(); foreach ($b in $brands.Keys) { if ($text -match "(?i)$($brands[$b])") { $hits += $b } }
                [void]$out.Add([pscustomobject]@{ file = $f.Name; tile = "$gx,$gy"; text = $text.Substring(0, [Math]::Min(200, $text.Length)); brand_hits = ($hits -join ';') })
            }
        } }
    } finally { $img.Dispose() }
}
$sw.Stop()
$out | Export-Csv (Join-Path $Root 'reports\ocr-tiles.csv') -NoTypeInformation -Encoding UTF8
$byFile = $out | Where-Object brand_hits | Group-Object file
"tile OCR: $($files.Count) images, $([math]::Round($sw.Elapsed.TotalSeconds)) s; tiles with text: $($out.Count); images with a brand marking: $($byFile.Count)"
$out | Where-Object brand_hits | ForEach-Object { $_.brand_hits -split ';' } | Group-Object | Sort-Object Count -Descending | ForEach-Object { "  $($_.Name): $($_.Count) tiles" }
