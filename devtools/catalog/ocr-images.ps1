<#
  OCR of every catalog image with Windows' built-in OCR (local; nothing leaves the machine). Read-only.
    .\devtools\catalog\ocr-images.ps1
  Images are read at full size and, for text on boxes/tags, also at 2x. Output: reports\ocr.csv
  (file, text, brand_hits). Brand hits = brand names found in the OCR text (word match, OCR-tolerant spellings).
#>
param([string]$Root = 'C:\devstack\catalog')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\ocr.ps1"
Add-Type -AssemblyName System.Drawing
# Brand spellings as printed on boxes, tags, dust bags (plus frequent OCR confusions).
$brands = [ordered]@{
    'Chanel' = 'CHANEL|CHANFL|CHANEI'; 'Louis Vuitton' = 'LOUIS\s*VUITTON|VUITTON|LOUISVUITTON'; 'Gucci' = 'GUCCI'; 'Prada' = 'PRADA'
    'Hermès' = 'HERM[EÈÉ]S|HERMES'; 'Tiffany & Co.' = 'TIFFANY'; 'Dior' = '\bDIOR\b|CHRISTIAN\s*DIOR'; 'Saint Laurent' = 'SAINT\s*LAURENT|\bYSL\b'
    'Burberry' = 'BURBERRY'; 'Moncler' = 'MONCLER'; 'Fendi' = '\bFENDI\b'; 'Balenciaga' = 'BALENCIAGA'; 'Bottega Veneta' = 'BOTTEGA|VENETA'
    'Celine' = 'C[EÉ]LINE'; 'Miu Miu' = 'MIU\s*MIU'; 'Valentino' = 'VALENTINO'; 'Loewe' = 'LOEWE'; 'Versace' = 'VERSACE'; 'Givenchy' = 'GIVENCHY'
    'Goyard' = 'GOYARD'; 'Cartier' = 'CARTIER'; 'Bvlgari' = 'BVLGARI|BULGARI'; 'Ray-Ban' = 'RAY[\s-]*BAN'; 'Off-White' = 'OFF[\s-]*WHITE'; 'Alexander McQueen' = 'MCQUEEN'
    'Jimmy Choo' = 'JIMMY\s*CHOO'; 'Christian Louboutin' = 'LOUBOUTIN'; 'Dolce & Gabbana' = 'DOLCE|GABBANA'; 'Armani' = 'ARMANI'; 'Coach' = '\bCOACH\b'; 'Michael Kors' = 'MICHAEL\s*KORS'
}
$files = Get-ChildItem (Join-Path $Root 'raw\images') -File | Sort-Object Name
$out = New-Object Collections.ArrayList
$sw = [Diagnostics.Stopwatch]::StartNew(); $tmp = Join-Path $env:TEMP 'gl-ocr-img.png'
foreach ($f in $files) {
    $texts = @()
    try { $texts += (Read-ImageText $f.FullName) } catch {}
    try {
        # 2x upscale helps the small print on boxes and tags (WinRT OCR limit ~ 10000 px per side)
        $img = [Drawing.Image]::FromFile($f.FullName); $s = [math]::Min(2.0, 4000.0 / [math]::Max($img.Width, $img.Height))
        $bm = New-Object Drawing.Bitmap ([int]($img.Width * $s)), ([int]($img.Height * $s)); $g = [Drawing.Graphics]::FromImage($bm)
        $g.InterpolationMode = [Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic; $g.DrawImage($img, 0, 0, $bm.Width, $bm.Height); $g.Dispose(); $img.Dispose()
        $bm.Save($tmp, [Drawing.Imaging.ImageFormat]::Png); $bm.Dispose()
        $texts += (Read-ImageText $tmp)
    } catch {}
    $text = (($texts -join ' ') -replace '\s+', ' ').Trim()
    $hits = @(); foreach ($b in $brands.Keys) { if ($text -match "(?i)$($brands[$b])") { $hits += $b } }
    [void]$out.Add([pscustomobject]@{ file = $f.Name; text = $text; brand_hits = ($hits -join ';') })
}
$sw.Stop()
$out | Export-Csv (Join-Path $Root 'reports\ocr.csv') -NoTypeInformation -Encoding UTF8
"OCR done: $($out.Count) images in $([math]::Round($sw.Elapsed.TotalSeconds,1)) s; with any text: $(@($out | Where-Object text).Count); with a brand hit: $(@($out | Where-Object brand_hits).Count)"
$out | Where-Object brand_hits | Group-Object brand_hits | Sort-Object Count -Descending | ForEach-Object { "  $($_.Name): $($_.Count)" }
