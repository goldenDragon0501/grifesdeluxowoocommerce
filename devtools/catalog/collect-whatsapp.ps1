<#
  Grifes de Luxo - WhatsApp channel media collector (native WhatsApp Web "Download"; free tools only).

  Precondition: the channel's media viewer is open in the authenticated WhatsApp Web tab (Chrome, maximised,
  1280x800 screen) - open the channel and click a photo of its newest post.

    .\devtools\catalog\collect-whatsapp.ps1 -GoToNewest -OnlyCurrentAlbum      # test: one complete album
    .\devtools\catalog\collect-whatsapp.ps1 -Days 15 -MaxDownloads 40          # one batch, newest -> older
    .\devtools\catalog\collect-whatsapp.ps1 -Days 15 -DryRun                   # walk + log only, no downloads

  Walks the channel timeline from the current item to OLDER items (viewer "previous" arrow) and stops at the
  date boundary, at the batch limit, at the start of the channel, or on request.
  Per item it reads (Windows OCR) the post date/time and "N of M" (album position / real album size), then:
    - skips items already in the manifest (resume; nothing is downloaded twice),
    - downloads with WhatsApp's own Download: the three-dot menu item when OCR finds the word "Download" there,
      otherwise the toolbar download icon when it matches the saved icon template; never clicks anything else,
    - verifies the file (complete, non-empty, decodable image / MP4 signature), SHA-256 de-duplicates it,
      stores it under raw\images or raw\videos with a collision-free name, and appends a manifest row at once.
  Controls: PAUSE key (or file <Root>\PAUSE) pauses/resumes; holding Esc or pushing the mouse into the
  top-left screen corner stops immediately. Never sends, reacts, forwards or reports; reads no credentials.
#>
param(
    [int]$Days = 15,
    [int]$MaxDownloads = 40,
    [string]$Root = 'C:\devstack\catalog',
    [switch]$GoToNewest,
    [switch]$OnlyCurrentAlbum,
    [switch]$DryRun,
    [switch]$OpenChannel,      # open the channel from the chat list (OCR), scroll to the newest post, open its first photo
    [switch]$SaveShots,        # save a small screenshot of every item visited (inventory / review)
    [switch]$ImagesOnly,       # skip videos/GIFs (detected on screen BEFORE any Download click)
    [switch]$OldestFirst,      # walk older -> newer from the oldest loaded media (use after load-history.ps1)
    [datetime]$Until           # with -OldestFirst: stop after posts newer than this
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\walib.ps1"
. "$PSScriptRoot\ocr.ps1"

$now = Get-Date
$boundary = $now.Date.AddDays(-$Days)          # e.g. 15 days on 2026-12-02 -> keep posts from 2026-11-17 00:00
$downloads = (New-Object -ComObject Shell.Application).NameSpace('shell:Downloads').Self.Path
$dirImg = Join-Path $Root 'raw\images'; $dirVid = Join-Path $Root 'raw\videos'; $dirRep = Join-Path $Root 'reports'
foreach ($d in $dirImg, $dirVid, $dirRep) { New-Item -ItemType Directory -Force $d | Out-Null }
$manifestPath = Join-Path $dirRep 'manifest.csv'
$statePath = Join-Path $dirRep 'collector-state.json'
$logPath = Join-Path $dirRep ("collector-{0:yyyyMMdd-HHmmss}.log" -f $now)
$tplDownload = Join-Path $Root 'scripts\tpl-download.png'

# Screen layout (1280x800, Chrome maximised, WhatsApp viewer).
$L = @{ Menu = @(1193, 117); Prev = @(76, 396); Next = @(1203, 396)
        Header = @(80, 95, 420, 42); Counter = @(540, 612, 200, 30); MenuArea = @(1000, 135, 280, 230)
        ToolbarIcons = @(905, 953, 1001, 1049, 1097, 1145); Image = [Drawing.Rectangle]::new(300, 150, 680, 470) }

function Write-Log([string]$m) { $line = "{0:HH:mm:ss} {1}" -f (Get-Date), $m; Write-Host $line; Add-Content -Path $logPath -Value $line -Encoding utf8 }

# ---------------------------------------------------------------- manifest
$manifest = New-Object Collections.ArrayList
if (Test-Path $manifestPath) { Import-Csv $manifestPath | ForEach-Object { [void]$manifest.Add($_) } }
$doneKeys = @{}; $shaSeen = @{}
foreach ($r in $manifest) {
    if ($r.status -in 'ok', 'duplicate') { $doneKeys[$r.item_key] = $true }   # 'skipped-video' rows are re-checked on every run
    if ($r.status -eq 'ok' -and $r.sha256) { $shaSeen[$r.sha256] = $r.stored_filename }
}
function Add-ManifestRow($row) {
    $o = [pscustomobject][ordered]@{
        item_key = $row.item_key; album_id = $row.album_id; album_index = $row.album_index; album_count = $row.album_count
        publication_datetime = $row.publication_datetime; date_source = $row.date_source
        original_filename = $row.original_filename; stored_filename = $row.stored_filename; media_type = $row.media_type
        file_type = $row.file_type; bytes = $row.bytes; resolution = $row.resolution; sha256 = $row.sha256
        status = $row.status; note = $row.note; local_path = $row.local_path; download_seconds = $row.download_seconds
        collected_at = (Get-Date).ToString('s')
    }
    [void]$manifest.Add($o)
    $o | Export-Csv -Path $manifestPath -Append -NoTypeInformation -Encoding UTF8
}

# ---------------------------------------------------------------- screen reading
function Get-RegionHash([Drawing.Rectangle]$r) {
    $bmp = New-Object Drawing.Bitmap $r.Width, $r.Height; $g = [Drawing.Graphics]::FromImage($bmp)
    $g.CopyFromScreen($r.Location, [Drawing.Point]::Empty, $r.Size); $g.Dispose()
    $ms = New-Object IO.MemoryStream; $bmp.Save($ms, [Drawing.Imaging.ImageFormat]::Bmp); $bmp.Dispose()
    $h = [BitConverter]::ToString([Security.Cryptography.SHA1]::Create().ComputeHash($ms.ToArray())); $ms.Dispose(); return $h
}
function ConvertFrom-WaDate([string]$text) {
    $m = [regex]::Match($text, '(?i)(Today|Yesterday|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday|\d{1,2}/\d{1,2}/\d{4})\s+at\s+(\d{1,2}:\d{2})\s*([AP]M)')
    if (-not $m.Success) { return $null }
    $time = [datetime]::ParseExact(($m.Groups[2].Value + ' ' + $m.Groups[3].Value.ToUpper()), 'h:mm tt', [Globalization.CultureInfo]::InvariantCulture).TimeOfDay
    $day = $m.Groups[1].Value
    switch -Regex ($day) {
        '(?i)^today$' { $date = $now.Date }
        '(?i)^yesterday$' { $date = $now.Date.AddDays(-1) }
        '^\d' { $date = [datetime]::ParseExact($day, 'M/d/yyyy', [Globalization.CultureInfo]::InvariantCulture) }
        default {
            $target = [DayOfWeek]([Enum]::Parse([DayOfWeek], $day, $true)); $date = $now.Date.AddDays(-1)
            while ($date.DayOfWeek -ne $target) { $date = $date.AddDays(-1) }
        }
    }
    return $date.Add($time)
}
function Get-ItemInfo {
    for ($try = 1; $try -le 5; $try++) {
        Assert-WaForeground   # OCR must read WhatsApp, not whatever window is in front
        Move-Mouse 640 745
        $h = Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]
        $dt = ConvertFrom-WaDate $h
        if ($dt) {
            $c = Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3]
            $cm = [regex]::Match($c, '(\d+)\s*(?:of|0f|ot)\s*(\d+)')
            $idx = 1; $cnt = 1
            if ($cm.Success) { $idx = [int]$cm.Groups[1].Value; $cnt = [int]$cm.Groups[2].Value }
            $album = $dt.ToString('yyyyMMdd-HHmm')
            return [pscustomobject]@{ Posted = $dt; AlbumId = $album; Index = $idx; Count = $cnt; Key = "$album#$idx/$cnt"; Header = $h; Counter = $c }
        }
        Write-Log "      date not readable (try $try): '$($h -replace '\s+', ' ')'"
        if ($try -eq 3) { Show-WaWindow | Out-Null }
        Start-Sleep -Milliseconds 700
    }
    Save-Screen (Join-Path $dirRep ("fail-date-{0:HHmmss}.png" -f (Get-Date)))
    return $null
}
function Test-Template([string]$tplPath, [int]$cx, [int]$cy, [int]$tolerance = 40) {
    # Mean absolute RGB difference between the saved icon and the 28x28 screen box centred on (cx, cy).
    $tpl = [Drawing.Bitmap]::FromFile($tplPath)
    $scr = New-Object Drawing.Bitmap $tpl.Width, $tpl.Height; $g = [Drawing.Graphics]::FromImage($scr)
    $g.CopyFromScreen($cx - 14, $cy - 14, 0, 0, $scr.Size); $g.Dispose()
    $sum = 0; $n = 0
    for ($y = 0; $y -lt $tpl.Height; $y += 2) { for ($x = 0; $x -lt $tpl.Width; $x += 2) {
        $a = $tpl.GetPixel($x, $y); $b = $scr.GetPixel($x, $y)
        $sum += [math]::Abs($a.R - $b.R) + [math]::Abs($a.G - $b.G) + [math]::Abs($a.B - $b.B); $n++ } }
    $tpl.Dispose(); $scr.Dispose()
    return (($sum / $n) -lt $tolerance)
}
function Wait-Pause {
    $flag = Join-Path $Root 'PAUSE'
    $byKey = (([WaNative]::GetAsyncKeyState(0x13) -band 0x8000) -ne 0)
    if ($byKey -or (Test-Path $flag)) {
        Write-Log 'PAUSED (press Pause again, or delete the PAUSE file, to resume)'; Start-Sleep -Milliseconds 800
        while ($true) {
            if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
            if ($byKey -and (([WaNative]::GetAsyncKeyState(0x13) -band 0x8000) -ne 0)) { break }
            if (-not $byKey -and -not (Test-Path $flag)) { break }
            Start-Sleep -Milliseconds 300
        }
        Write-Log 'RESUMED'; Start-Sleep -Milliseconds 800
        Show-WaWindow | Out-Null
    }
}

# The media viewer is open when its header shows a post date ("... at h:mm AM/PM"). Checked before every click
# inside the viewer, so a closed viewer (e.g. someone used the PC) never receives clicks meant for it.
function Assert-ViewerOpen {
    Assert-WaForeground
    $h = Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]
    if (-not (ConvertFrom-WaDate $h)) { throw "media viewer is not open (header read '$($h -replace '\s+', ' ')') - stopped for safety" }
}
function Save-ItemShot([string]$key) {
    $b = [System.Windows.Forms.Screen]::PrimaryScreen.Bounds
    $bmp = New-Object Drawing.Bitmap $b.Width, $b.Height; $g = [Drawing.Graphics]::FromImage($bmp)
    $g.CopyFromScreen($b.Location, [Drawing.Point]::Empty, $b.Size); $g.Dispose()
    $sm = New-Object Drawing.Bitmap 640, 400; $g = [Drawing.Graphics]::FromImage($sm); $g.DrawImage($bmp, 0, 0, 640, 400); $g.Dispose(); $bmp.Dispose()
    $d = Join-Path $dirRep 'inventory'; New-Item -ItemType Directory -Force $d | Out-Null
    $sm.Save((Join-Path $d (($key -replace '[#/]', '_') + '.png'))); $sm.Dispose()
}
function Open-ChannelViewer {
    Assert-WaForeground
    $h0 = Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]
    if ($h0 -match 'Grifes' -and (ConvertFrom-WaDate $h0)) { return }   # the channel's media viewer is already open
    # 1) channel row in the chat list (OCR for the channel name; only that row is clicked)
    $w = Find-ScreenWord -Word 'Grifes' -X 70 -Y 240 -W 500 -H 460
    if (-not $w) { throw 'channel "Grifes de Luxo" not found in the chat list' }
    Invoke-Click ($w.X + 60) $w.Y; Start-Sleep -Seconds 2
    $hdr = Read-ScreenText -X 640 -Y 95 -W 450 -H 40
    if ($hdr -notmatch 'Grifes') { throw "the opened conversation is not the channel ('$hdr')" }
    # 2) newest post: scroll the conversation to the bottom
    for ($i = 0; $i -lt 40; $i++) { Invoke-Wheel 925 450 -15; Start-Sleep -Milliseconds 250 }
    Start-Sleep -Seconds 1.5
    # 3) open the newest post's first photo and confirm the viewer shows a post date
    Invoke-Click 805 321; Start-Sleep -Seconds 3; Move-Mouse 640 745
    Assert-ViewerOpen
}

# ---------------------------------------------------------------- download one item
function Get-DownloadSet { @(Get-ChildItem -LiteralPath $downloads -File -ErrorAction SilentlyContinue | ForEach-Object FullName) }
function Wait-NewDownload($before, [int]$timeoutSec) {
    $sw = [Diagnostics.Stopwatch]::StartNew()
    while ($sw.Elapsed.TotalSeconds -lt $timeoutSec) {
        if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
        $all = Get-DownloadSet
        $partial = @($all | Where-Object { $_ -match '\.(crdownload|tmp)$' -and $before -notcontains $_ })
        $new = @($all | Where-Object { $before -notcontains $_ -and $_ -notmatch '\.(crdownload|tmp)$' })
        if ($new.Count -ge 1 -and $partial.Count -eq 0) {
            $f = Get-Item -LiteralPath $new[0]; $s1 = $f.Length; Start-Sleep -Milliseconds 800; $f.Refresh()
            if ($f.Length -eq $s1 -and $f.Length -gt 0) { return $f }
        }
        Start-Sleep -Milliseconds 300
    }
    return $null
}
function Invoke-NativeDownload([string]$key) {
    # 1) toolbar download icon (single posts / videos), only where it matches the saved icon
    Assert-ViewerOpen
    foreach ($x in $L.ToolbarIcons) {
        if (Test-Template $tplDownload $x $L.Menu[1]) { Invoke-Click $x $L.Menu[1]; return 'toolbar' }
    }
    # 2) three-dot menu -> the item OCR reads as "Download" (album items); two attempts, longer wait on the second
    foreach ($wait in 900, 1800) {
        Assert-ViewerOpen
        Invoke-Click $L.Menu[0] $L.Menu[1]; Start-Sleep -Milliseconds $wait
        $w = Find-ScreenWord -Word 'Download' -X $L.MenuArea[0] -Y $L.MenuArea[1] -W $L.MenuArea[2] -H $L.MenuArea[3]
        if ($w) { Invoke-Click $w.X $w.Y; return 'menu' }
        $menuText = (Read-ScreenText -X $L.MenuArea[0] -Y $L.MenuArea[1] -W $L.MenuArea[2] -H $L.MenuArea[3] -Scale 2) -replace '\s+', ' '
        Save-Screen (Join-Path $dirRep ("fail-{0}-{1}.png" -f ($key -replace '[#/]', '_'), $wait))
        Write-Log "      menu attempt ($wait ms) read: '$menuText'"
        Invoke-Click $L.Menu[0] $L.Menu[1]; Start-Sleep -Milliseconds 700   # close the menu again (toggle)
    }
    return $null
}
function Test-MediaFile([IO.FileInfo]$f) {
    $ext = $f.Extension.ToLower()
    if ($ext -in '.jpg', '.jpeg', '.png', '.webp', '.gif') {
        try { $img = [Drawing.Image]::FromFile($f.FullName); $res = "$($img.Width)x$($img.Height)"; $img.Dispose(); return @{ ok = $true; type = 'image'; res = $res } }
        catch { if ($ext -eq '.webp') { return @{ ok = $true; type = 'image'; res = '' } }; return @{ ok = $false; type = 'image'; res = '' } }
    }
    if ($ext -in '.mp4', '.mov', '.3gp', '.m4v') {
        $fs = [IO.File]::OpenRead($f.FullName); $buf = New-Object byte[] 12; [void]$fs.Read($buf, 0, 12); $fs.Dispose()
        return @{ ok = ([Text.Encoding]::ASCII.GetString($buf, 4, 4) -eq 'ftyp'); type = 'video'; res = '' }
    }
    return @{ ok = $true; type = 'other'; res = '' }
}
function Get-FilenameTimestamp([string]$name) {
    $m = [regex]::Match($name, '(\d{4}-\d{2}-\d{2}) at (\d{1,2})\.(\d{2})\.(\d{2}) ([AP]M)')
    if (-not $m.Success) { return $null }
    return [datetime]::ParseExact("$($m.Groups[1].Value) $($m.Groups[2].Value):$($m.Groups[3].Value):$($m.Groups[4].Value) $($m.Groups[5].Value)", 'yyyy-MM-dd h:mm:ss tt', [Globalization.CultureInfo]::InvariantCulture)
}


# ---------------------------------------------------------------- image / video detection (BEFORE any click)
$tplZoom = Join-Path $Root 'scripts\tpl-zoomin.png'
# Photos have zoom icons in the viewer toolbar (single-post layout x=953, album layout x=1049); videos and GIFs
# have none. Read from the screen only - nothing is clicked to find out.
# The zoom icons only appear once the photo has finished loading, so a photo still loading looks like a video:
# wait up to 10 s for a zoom icon (any toolbar position) before calling an item a video.
function Test-IsImageItem([int]$waitSec = 10) {
    $sw2 = [Diagnostics.Stopwatch]::StartNew()
    do {
        foreach ($x in 857, 905, 953, 1001, 1049, 1097) { if (Test-Template $tplZoom $x $L.Menu[1] 45) { return $true } }
        Start-Sleep -Milliseconds 500
    } while ($sw2.Elapsed.TotalSeconds -lt $waitSec)
    return $false
}
function Move-ToNewest {
    # Press "next" until neither the post/counter nor the image changes in 3 consecutive tries.
    $still = 0
    for ($i = 0; $i -lt 600 -and $still -lt 3; $i++) {
        if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
        $before = (Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]) + (Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3])
        Assert-ViewerOpen
        Invoke-Click $L.Next[0] $L.Next[1]; Move-Mouse 640 745; Start-Sleep -Milliseconds (1200 + 600 * $still)
        $after = (Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]) + (Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3])
        if ($after -eq $before) { $still++ } else { $still = 0 }
    }
    Start-Sleep -Milliseconds 800
    $n = Get-ItemInfo
    if ($n) { Write-Log "At the newest item: posted $($n.Posted.ToString('yyyy-MM-dd HH:mm'))" } else { Write-Log 'At the newest item.' }
}

# ---------------------------------------------------------------- main loop
$stats = @{ ok = 0; dup = 0; fail = 0; skipped = 0; items = 0; videos = 0; recoveries = 0 }
$albumsSeen = @{}; $postDates = New-Object Collections.ArrayList; $inaccessible = New-Object Collections.ArrayList
$lossAt = @{}; $script:lastKey = ''
$stopReason = ''
$sw = [Diagnostics.Stopwatch]::StartNew()
Write-Log "Collector start. Boundary: posts on/after $($boundary.ToString('yyyy-MM-dd')). Batch limit: $MaxDownloads. ImagesOnly: $ImagesOnly. DryRun: $DryRun. Manifest rows: $($manifest.Count)"

function Invoke-ItemDownload($info) {
        if ($ImagesOnly -and -not (Test-IsImageItem)) {
            $stats.videos++
            Add-ManifestRow @{ item_key = $info.Key; album_id = $info.AlbumId; album_index = $info.Index; album_count = $info.Count
                publication_datetime = $info.Posted.ToString('yyyy-MM-ddTHH:mm'); date_source = 'viewer header (OCR)'; media_type = 'video'
                status = 'skipped-video'; note = 'no zoom control in the viewer = video/GIF; nothing clicked' }
            $doneKeys[$info.Key] = $true
            Write-Log "video $($info.Key) - skipped (detected before any click)"
        } else {
            if ($stats.ok -ge $MaxDownloads) { return "batch limit of $MaxDownloads downloads reached" }
            $t = [Diagnostics.Stopwatch]::StartNew()
            $before = Get-DownloadSet
            $how = Invoke-NativeDownload $info.Key
            Move-Mouse 640 745
            $row = @{ item_key = $info.Key; album_id = $info.AlbumId; album_index = $info.Index; album_count = $info.Count
                      publication_datetime = $info.Posted.ToString('yyyy-MM-ddTHH:mm'); date_source = 'viewer header (OCR)' }
            if (-not $how) {
                $stats.fail++; $row.status = 'failed'; $row.note = 'no Download control found (menu OCR + icon template)'
                Write-Log "FAIL  $($info.Key) - no Download control found"; Add-ManifestRow $row
            } else {
                $f = Wait-NewDownload $before 180
                $t.Stop(); $row.download_seconds = [math]::Round($t.Elapsed.TotalSeconds, 2)
                if (-not $f) {
                    $stats.fail++; $row.status = 'failed'; $row.note = "no completed file within 180 s (via $how)"
                    Write-Log "FAIL  $($info.Key) - download did not complete"; Add-ManifestRow $row
                } else {
                    $chk = Test-MediaFile $f
                    $sha = (Get-FileHash -LiteralPath $f.FullName -Algorithm SHA256).Hash
                    $row.original_filename = $f.Name; $row.file_type = $f.Extension.TrimStart('.').ToLower(); $row.bytes = $f.Length
                    $row.sha256 = $sha; $row.media_type = $chk.type; $row.resolution = $chk.res
                    $ts = Get-FilenameTimestamp $f.Name
                    if ($ts) { $row.publication_datetime = $ts.ToString('yyyy-MM-ddTHH:mm:ss'); $row.date_source = 'WhatsApp filename (exact)' }
                    if ($ImagesOnly -and $chk.type -ne 'image') {
                        # safety net: not an image after all -> not kept
                        Remove-Item -LiteralPath $f.FullName; $stats.videos++; $row.status = 'skipped-video'; $row.note = "downloaded file was $($row.file_type) - deleted (images only)"
                        Write-Log "video $($info.Key) - file was $($row.file_type), deleted"
                    } elseif (-not $chk.ok) {
                        $stats.fail++; $row.status = 'failed'; $row.note = 'file failed verification (not a valid image)'
                        $bad = Join-Path $dirRep ('rejected-' + $f.Name); Move-Item -LiteralPath $f.FullName -Destination $bad -Force; $row.local_path = $bad
                        Write-Log "FAIL  $($info.Key) - verification failed ($($f.Name))"
                    } elseif ($shaSeen.ContainsKey($sha)) {
                        $stats.dup++; $row.status = 'duplicate'; $row.note = "same SHA-256 as $($shaSeen[$sha])"
                        Remove-Item -LiteralPath $f.FullName; Write-Log "dup   $($info.Key) = $($shaSeen[$sha]) (discarded)"
                    } else {
                        $idxTxt = if ($info.Count) { '{0:D2}of{1:D2}' -f $info.Index, $info.Count } else { 's{0:D2}' -f $info.Index }
                        $stored = '{0}_{1}_{2}{3}' -f $info.AlbumId, $idxTxt, $sha.Substring(0, 10), $f.Extension.ToLower()
                        $dest = Join-Path $(if ($chk.type -eq 'video') { $dirVid } else { $dirImg }) $stored
                        Move-Item -LiteralPath $f.FullName -Destination $dest
                        $row.stored_filename = $stored; $row.local_path = $dest; $row.status = 'ok'; $row.note = "via $how"
                        $shaSeen[$sha] = $stored; $stats.ok++
                        Write-Log ("ok    {0} {1} {2:N0} B {3} {4}s -> {5}" -f $info.Key, $chk.type, $f.Length, $chk.res, $row.download_seconds, $stored)
                    }
                    Add-ManifestRow $row
                    if ($row.status -in 'ok', 'duplicate') { $doneKeys[$info.Key] = $true }
                }
            }
            [pscustomobject]@{ last_item = $info.Key; posted = $info.Posted.ToString('s'); updated = (Get-Date).ToString('s') } | ConvertTo-Json | Out-File -Encoding utf8 $statePath
        }
}

# Walks OLDER -> NEWER (viewer "next") from the item that is open: items before the boundary are passed without
# any click, items from the boundary up to -Until are collected (images only), stops after -Until or at the newest.
# Keys use an "n" ordinal (oldest-first) so they never collide with the newest-first keys; overlaps with media
# collected by a newest-first pass are caught by the SHA-256 check.
function Invoke-WalkNewer {
    $ord = @{}
    while ($true) {
        Wait-Pause
        if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
        $info = Get-ItemInfo
        if (-not $info) { throw 'VIEWER_LOST: post date not readable' }
        if ($info.Counter -notmatch '\d+\s*(?:of|0f|ot)\s*\d+') {
            $ord[$info.AlbumId] = 1 + [int]$ord[$info.AlbumId]
            $info.Index = $ord[$info.AlbumId]; $info.Count = 0; $info.Key = "$($info.AlbumId)#n$($info.Index)"
        }
        $script:lastKey = $info.Key
        $stats.items++
        if ($Until -and $info.Posted -gt $Until) { return "reached $($Until.ToString('yyyy-MM-dd HH:mm')) (collected from there on by the newest-first passes)" }
        if ($info.Posted -lt $boundary) {
            Write-Log "pass  $($info.Key) posted $($info.Posted.ToString('yyyy-MM-dd HH:mm')) (before the boundary)"
        } else {
            $albumsSeen[$info.AlbumId] = $true; [void]$postDates.Add($info.Posted)
            if ($doneKeys.ContainsKey($info.Key)) { $stats.skipped++; Write-Log "skip  $($info.Key) (already in manifest)" }
            elseif ($DryRun) { Write-Log ("dry   {0} posted {1} {2}" -f $info.Key, $info.Posted.ToString('yyyy-MM-dd HH:mm'), $(if (Test-IsImageItem) { 'image' } else { 'VIDEO/GIF' })) }
            else {
                if ($stats.ok -ge $MaxDownloads) { return "batch limit of $MaxDownloads downloads reached" }
                Invoke-ItemDownload $info | Out-Null
            }
        }
        $sig = (Get-RegionHash $L.Image) + $info.Header + $info.Counter
        Assert-ViewerOpen
        Invoke-Click $L.Next[0] $L.Next[1]; Move-Mouse 640 745; Start-Sleep -Milliseconds 1500
        $c2 = Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3]
        $h2 = Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]
        if (((Get-RegionHash $L.Image) + $h2 + $c2) -eq $sig) { return 'newest item reached' }
    }
}
function Move-ToOldestLoaded {
    # From the open viewer, press "previous" until nothing changes (oldest media WhatsApp Web has loaded).
    $still = 0
    for ($i = 0; $i -lt 800 -and $still -lt 3; $i++) {
        if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
        $before = (Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]) + (Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3])
        Assert-ViewerOpen
        Invoke-Click $L.Prev[0] $L.Prev[1]; Move-Mouse 640 745; Start-Sleep -Milliseconds (900 + 600 * $still)
        $after = (Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]) + (Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3])
        if ($after -eq $before) { $still++ } else { $still = 0 }
        $d = ConvertFrom-WaDate $after
        if ($d -and $d -lt $boundary) { break }   # far enough: just before the 15-day boundary
    }
    $n = Get-ItemInfo
    if ($n) { Write-Log "Start point: posted $($n.Posted.ToString('yyyy-MM-dd HH:mm')) (oldest loaded, or just before the boundary)" }
}
# Walks newest -> older. Returns the stop reason; throws VIEWER_LOST when the viewer closed under us.
function Invoke-Walk {
    $ord = @{}             # posts without a counter (separate photos in the same minute): ordinal from the newest
    $firstAlbum = $null
    while ($true) {
        Wait-Pause
        if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
        $info = Get-ItemInfo
        if (-not $info) { throw 'VIEWER_LOST: post date not readable' }
        if ($info.Counter -notmatch '\d+\s*(?:of|0f|ot)\s*\d+') {
            $ord[$info.AlbumId] = 1 + [int]$ord[$info.AlbumId]
            $info.Index = $ord[$info.AlbumId]; $info.Count = 0; $info.Key = "$($info.AlbumId)#s$($info.Index)"
        }
        $script:lastKey = $info.Key
        $stats.items++
        $albumsSeen[$info.AlbumId] = $true
        if (-not $firstAlbum) { $firstAlbum = $info.AlbumId }
        if ($OnlyCurrentAlbum -and $info.AlbumId -ne $firstAlbum) { return "album $firstAlbum complete" }
        if ($info.Posted -lt $boundary) { $albumsSeen.Remove($info.AlbumId); return "date boundary reached ($($info.Posted.ToString('yyyy-MM-dd HH:mm')) is older than $($boundary.ToString('yyyy-MM-dd')))" }
        [void]$postDates.Add($info.Posted)

        if ($doneKeys.ContainsKey($info.Key)) {
            $stats.skipped++; Write-Log "skip  $($info.Key) (already in manifest)"
        } elseif ($DryRun) {
            Write-Log ("dry   {0} posted {1} {2}" -f $info.Key, $info.Posted.ToString('yyyy-MM-dd HH:mm'), $(if (Test-IsImageItem) { 'image' } else { 'VIDEO/GIF' }))
            if ($SaveShots) { Save-ItemShot $info.Key }
        } else {
            if ($stats.ok -ge $MaxDownloads) { return "batch limit of $MaxDownloads downloads reached" }
            Invoke-ItemDownload $info | Out-Null
        }
        if ($OnlyCurrentAlbum -and $info.Count -and $info.Index -eq 1) { return "album $firstAlbum complete (reached item 1 of $($info.Count))" }
        # previous (older) item; stop when nothing changes (start of the channel)
        $sig = (Get-RegionHash $L.Image) + $info.Header + $info.Counter
        Assert-ViewerOpen
        Invoke-Click $L.Prev[0] $L.Prev[1]; Move-Mouse 640 745; Start-Sleep -Milliseconds 1500
        $c2 = Read-ScreenText -X $L.Counter[0] -Y $L.Counter[1] -W $L.Counter[2] -H $L.Counter[3]
        $h2 = Read-ScreenText -X $L.Header[0] -Y $L.Header[1] -W $L.Header[2] -H $L.Header[3]
        if (((Get-RegionHash $L.Image) + $h2 + $c2) -eq $sig) { return 'start of the channel reached' }
    }
}

try {
    Assert-WaForeground
    Move-Mouse 640 745; Start-Sleep -Milliseconds 500
    for ($attempt = 0; ; $attempt++) {
        try {
            if ($OldestFirst) {
                if ($attempt -gt 0) { throw 'viewer closed during an oldest-first walk - reload history and run again' }
                Move-ToOldestLoaded; $postDates.Clear(); $albumsSeen.Clear(); $stopReason = Invoke-WalkNewer; break
            }
            if ($OpenChannel -or $attempt -gt 0) { Open-ChannelViewer; Write-Log 'Channel media viewer open.' }
            if ($GoToNewest -or $attempt -gt 0) { Move-ToNewest }
            $postDates.Clear(); $albumsSeen.Clear()
            $stopReason = Invoke-Walk
            break
        } catch {
            $msg = $_.Exception.Message
            if ($msg -notmatch 'VIEWER_LOST|media viewer is not open') { throw }
            $lossAt[$script:lastKey] = 1 + [int]$lossAt[$script:lastKey]
            if ($lossAt[$script:lastKey] -ge 2) {
                [void]$inaccessible.Add($script:lastKey)
                $stopReason = "the viewer closes repeatedly after item $($script:lastKey) - stopped there (reported as inaccessible)"; break
            }
            if ($attempt -ge 6) { $stopReason = "viewer closed too often - stopped"; break }
            $stats.recoveries++
            Write-Log "viewer closed after $($script:lastKey) - reopening from the newest post (recovery $($stats.recoveries))"
            Start-Sleep -Seconds 2
        }
    }
} catch {
    $stopReason = "STOPPED: $($_.Exception.Message)"
}
$sw.Stop()
$range = if ($postDates.Count) { '{0} .. {1}' -f ($postDates | Measure-Object -Minimum).Minimum.ToString('yyyy-MM-dd HH:mm'), ($postDates | Measure-Object -Maximum).Maximum.ToString('yyyy-MM-dd HH:mm') } else { '-' }
Write-Log ("Collector end: {0}." -f $stopReason)
Write-Log ("  items seen {0} | images downloaded {1} | videos skipped {2} | duplicates {3} | failed {4} | already had {5} | posts/albums {6} | dates {7} | recoveries {8} | inaccessible: {9} | {10:N1} s" -f `
    $stats.items, $stats.ok, $stats.videos, $stats.dup, $stats.fail, $stats.skipped, $albumsSeen.Count, $range, $stats.recoveries, ($(if ($inaccessible.Count) { $inaccessible -join ', ' } else { 'none' })), $sw.Elapsed.TotalSeconds)
