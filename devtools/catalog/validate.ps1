<#
  Phase 1 - data validation of the downloaded catalog images (read-only: originals are never modified).
    .\devtools\catalog\validate.ps1
  For every 'ok' manifest row: file exists, SHA-256 matches, JPEG structure (SOI/EOI markers), full decode,
  dimensions. Perceptual hash (dHash 64-bit) for every image -> near-duplicate pairs (different SHA-256,
  Hamming distance <= threshold). Writes reports\validation.json, reports\near-duplicates.csv, reports\phash.csv.
#>
param([string]$Root = 'C:\devstack\catalog', [int]$NearDupBits = 6)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
if (-not ('PHash' -as [type])) {
Add-Type -ReferencedAssemblies System.Drawing @'
using System; using System.Drawing; using System.Drawing.Drawing2D;
public static class PHash {
  // dHash: 9x8 grayscale, compare horizontal neighbours -> 64 bits
  public static ulong DHash(string path) {
    using (var src = (Bitmap)Image.FromFile(path))
    using (var small = new Bitmap(9, 8)) {
      using (var g = Graphics.FromImage(small)) { g.InterpolationMode = InterpolationMode.HighQualityBicubic; g.DrawImage(src, 0, 0, 9, 8); }
      ulong h = 0; int bit = 0;
      for (int y = 0; y < 8; y++) for (int x = 0; x < 8; x++) {
        Color a = small.GetPixel(x, y), b = small.GetPixel(x + 1, y);
        double la = 0.299 * a.R + 0.587 * a.G + 0.114 * a.B, lb = 0.299 * b.R + 0.587 * b.G + 0.114 * b.B;
        if (la > lb) h |= (1UL << bit); bit++;
      }
      return h;
    }
  }
  public static int Hamming(ulong a, ulong b) { ulong x = a ^ b; int c = 0; while (x != 0) { x &= x - 1; c++; } return c; }
}
'@
}
$rep = Join-Path $Root 'reports'
$manifest = Import-Csv (Join-Path $rep 'manifest.csv')
$latest = $manifest | Group-Object item_key | ForEach-Object { $_.Group[-1] }
$ok = @($latest | Where-Object status -eq 'ok')
$sw = [Diagnostics.Stopwatch]::StartNew()
$rows = New-Object Collections.ArrayList
foreach ($r in $ok) {
    $res = [ordered]@{ file = $r.stored_filename; path = $r.local_path; exists = $false; sha_ok = $false; jpeg_markers = $false; decodes = $false; width = 0; height = 0; dhash = '' ; problem = '' }
    try {
        if (-not (Test-Path -LiteralPath $r.local_path)) { throw 'missing' }
        $res.exists = $true
        $res.sha_ok = ((Get-FileHash -LiteralPath $r.local_path -Algorithm SHA256).Hash -eq $r.sha256)
        $b = [IO.File]::ReadAllBytes($r.local_path)
        $res.jpeg_markers = ($b.Length -gt 4 -and $b[0] -eq 0xFF -and $b[1] -eq 0xD8 -and $b[$b.Length - 2] -eq 0xFF -and $b[$b.Length - 1] -eq 0xD9)
        $img = [Drawing.Image]::FromFile($r.local_path); $res.width = $img.Width; $res.height = $img.Height
        # full decode: draw into a bitmap (forces every scan line to be read)
        $bm = New-Object Drawing.Bitmap $img.Width, $img.Height; $g = [Drawing.Graphics]::FromImage($bm); $g.DrawImage($img, 0, 0); $g.Dispose(); $bm.Dispose(); $img.Dispose()
        $res.decodes = $true
        $res.dhash = '{0:X16}' -f [PHash]::DHash($r.local_path)
    } catch { $res.problem = $_.Exception.Message }
    if (-not $res.sha_ok -and -not $res.problem) { $res.problem = 'SHA-256 mismatch' }
    if (-not $res.jpeg_markers -and -not $res.problem) { $res.problem = 'JPEG start/end marker missing (truncated?)' }
    [void]$rows.Add([pscustomobject]$res)
}
# near-duplicates (different SHA, small dHash distance)
$pairs = New-Object Collections.ArrayList
$hashes = @($rows | Where-Object dhash | ForEach-Object { [pscustomobject]@{ f = $_.file; h = [Convert]::ToUInt64($_.dhash, 16) } })
for ($i = 0; $i -lt $hashes.Count; $i++) { for ($j = $i + 1; $j -lt $hashes.Count; $j++) {
    $d = [PHash]::Hamming($hashes[$i].h, $hashes[$j].h)
    if ($d -le $NearDupBits) { [void]$pairs.Add([pscustomobject]@{ file_a = $hashes[$i].f; file_b = $hashes[$j].f; dhash_distance = $d }) }
} }
$sw.Stop()
$bad = @($rows | Where-Object { $_.problem })
$summary = [ordered]@{ checked = $rows.Count; missing = @($rows | Where-Object { -not $_.exists }).Count; sha_mismatch = @($rows | Where-Object { $_.exists -and -not $_.sha_ok }).Count
    truncated_or_bad_markers = @($rows | Where-Object { $_.exists -and -not $_.jpeg_markers }).Count; decode_failures = @($rows | Where-Object { $_.exists -and -not $_.decodes }).Count
    unique_sha256 = ($ok | Select-Object -ExpandProperty sha256 -Unique).Count; files_in_raw_images = (Get-ChildItem (Join-Path $Root 'raw\images') -File).Count
    near_duplicate_pairs = $pairs.Count; near_duplicate_threshold_bits = $NearDupBits; seconds = [math]::Round($sw.Elapsed.TotalSeconds, 1); problems = $bad }
$summary | ConvertTo-Json -Depth 4 | Out-File -Encoding utf8 (Join-Path $rep 'validation.json')
$pairs | Sort-Object dhash_distance | Export-Csv (Join-Path $rep 'near-duplicates.csv') -NoTypeInformation -Encoding UTF8
$rows | Select-Object file, width, height, dhash | Export-Csv (Join-Path $rep 'phash.csv') -NoTypeInformation -Encoding UTF8
$summary.GetEnumerator() | Where-Object { $_.Key -ne 'problems' } | ForEach-Object { "{0,-30} {1}" -f $_.Key, $_.Value }
if ($bad) { $bad | ForEach-Object { "PROBLEM: $($_.file) - $($_.problem)" } }
