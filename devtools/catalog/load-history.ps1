<#
  Loads older channel updates in WhatsApp Web until the feed reaches posts older than the date boundary.
  (The media viewer only steps through media that WhatsApp Web has loaded into the feed.)
  Precondition: the channel conversation is open (feed, not the viewer).
    .\devtools\catalog\load-history.ps1 -Days 15
  Only scrolls the feed and clicks WhatsApp's own "load older updates" button (matched by its saved icon);
  reads the date chips with OCR. Sends nothing.
#>
param([int]$Days = 15, [string]$Root = 'C:\devstack\catalog', [int]$MaxRounds = 40)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\walib.ps1"
. "$PSScriptRoot\ocr.ps1"
$boundary = (Get-Date).Date.AddDays(-$Days)
$tpl = Join-Path $Root 'scripts\tpl-load-older.png'
function Test-Tpl([int]$cx, [int]$cy, [int]$tol = 40) {
    $t = [Drawing.Bitmap]::FromFile($tpl); $s = New-Object Drawing.Bitmap $t.Width, $t.Height; $g = [Drawing.Graphics]::FromImage($s)
    $g.CopyFromScreen($cx - [int]($t.Width / 2), $cy - [int]($t.Height / 2), 0, 0, $s.Size); $g.Dispose()
    $sum = 0; $n = 0
    for ($y = 0; $y -lt $t.Height; $y += 2) { for ($x = 0; $x -lt $t.Width; $x += 2) { $a = $t.GetPixel($x, $y); $b = $s.GetPixel($x, $y); $sum += [math]::Abs($a.R - $b.R) + [math]::Abs($a.G - $b.G) + [math]::Abs($a.B - $b.B); $n++ } }
    $t.Dispose(); $s.Dispose(); return (($sum / $n) -lt $tol)
}
function Get-TopChipDate {
    # Date chips: "Today", "Yesterday", weekday, or M/D/YYYY. Returns the oldest date readable in the upper feed.
    $txt = Read-ScreenText -X 640 -Y 150 -W 560 -H 300 -Scale 2
    $dates = @()
    foreach ($m in [regex]::Matches($txt, '\b(\d{1,2}/\d{1,2}/\d{4})\b')) { $dates += [datetime]::ParseExact($m.Value, 'M/d/yyyy', [Globalization.CultureInfo]::InvariantCulture) }
    return @{ text = ($txt -replace '\s+', ' '); oldest = $(if ($dates) { ($dates | Measure-Object -Minimum).Minimum } else { $null }) }
}
Assert-WaForeground
for ($round = 1; $round -le $MaxRounds; $round++) {
    if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
    # Scroll up until the top of the feed stops changing (older posts are inserted and shift the scroll position).
    $same = 0; $last = ''
    for ($i = 0; $i -lt 200 -and $same -lt 4; $i++) {
        Invoke-Wheel 925 450 15; Start-Sleep -Milliseconds 350
        $bmp = New-Object Drawing.Bitmap 560, 120; $g = [Drawing.Graphics]::FromImage($bmp); $g.CopyFromScreen(640, 155, 0, 0, $bmp.Size); $g.Dispose()
        $ms = New-Object IO.MemoryStream; $bmp.Save($ms, [Drawing.Imaging.ImageFormat]::Bmp); $bmp.Dispose()
        $h = [BitConverter]::ToString([Security.Cryptography.SHA1]::Create().ComputeHash($ms.ToArray())); $ms.Dispose()
        if ($h -eq $last) { $same++ } else { $same = 0; $last = $h }
    }
    Start-Sleep -Milliseconds 1500
    $chip = Get-TopChipDate
    Write-Host ("round {0}: top of feed reads '{1}'" -f $round, $(if ($chip.text.Length -gt 120) { $chip.text.Substring(0, 120) } else { $chip.text }))
    if ($chip.oldest -and $chip.oldest -lt $boundary) { Write-Host "Reached posts from $($chip.oldest.ToString('yyyy-MM-dd')) (older than $($boundary.ToString('yyyy-MM-dd'))) - enough history loaded."; break }
    # The button reappears a few seconds after each load: wait up to 20 s for it.
    $found = $false
    for ($w = 0; $w -lt 40 -and -not $found; $w++) { if (Test-Tpl 923 184) { $found = $true } else { Start-Sleep -Milliseconds 500 } }
    if (-not $found) { Write-Host 'No "load older updates" button at the top after 20 s - this is all the history WhatsApp Web offers.'; break }
    Invoke-Click 923 184; Move-Mouse 300 600; Start-Sleep -Seconds 4
}
