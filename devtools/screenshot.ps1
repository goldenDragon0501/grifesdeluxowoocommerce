<#
  Headless screenshots of the LOCAL site only (desktop + mobile).
    .\devtools\screenshot.ps1 -Path / -Name home
  Output: C:\devstack\screens\<name>-desktop.png / -mobile.png  (outside the repo)
#>
param([string]$Path = '/', [string]$Name = 'page', [int]$DesktopWidth = 1440, [int]$Height = 2600, [int]$MobileWidth = 390, [switch]$DesktopOnly)
. "$PSScriptRoot\_env.ps1"
$out = "$Stack\screens"; New-Item -ItemType Directory -Force $out | Out-Null
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
if (-not (Test-Path $chrome)) { $chrome = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe' }
# Store is in WooCommerce "Coming soon" mode (same as production). devtools/local/preview.php bypasses
# it for ?local-preview=1 on the local site only, without changing the setting.
$url = "$SiteUrl$Path"
$url += $(if ($url.Contains('?')) { '&' } else { '?' }) + 'local-preview=1'
if ($url -notmatch '^http://(localhost|127\.0\.0\.1)[:/]') { throw 'screenshot.ps1 only targets the local site' }
$browserProfile = "$Stack\tmp\chrome-profile"
$sizes = @([pscustomobject]@{ Kind = 'desktop'; Width = $DesktopWidth })
if (-not $DesktopOnly) { $sizes += [pscustomobject]@{ Kind = 'mobile'; Width = $MobileWidth } }
foreach ($s in $sizes) {
    $file = "$out\$Name-$($s.Kind).png"
    $target = $url; $winWidth = $s.Width
    if ($s.Kind -eq 'mobile') {
        # Headless Chrome enforces a ~500 px minimum window width, so render the page in an exact-width iframe.
        $frame = "$Stack\tmp\mobile-frame.html"
        [IO.File]::WriteAllText($frame, "<!doctype html><html><body style=`"margin:0;background:#888`"><iframe src=`"$url`" style=`"border:0;width:$($s.Width)px;height:$($Height)px;display:block`"></iframe></body></html>")
        $target = 'file:///' + ($frame -replace '\\', '/'); $winWidth = 520
    }
    $argsList = @('--headless=new', '--disable-gpu', '--hide-scrollbars', "--user-data-dir=$browserProfile", '--no-first-run', '--allow-file-access-from-files',
        '--virtual-time-budget=20000', '--run-all-compositor-stages-before-draw', "--window-size=$winWidth,$Height", "--screenshot=$file", $target)
    $p = Start-Process $chrome -ArgumentList $argsList -PassThru -WindowStyle Hidden
    if (-not $p.WaitForExit(90000)) { $p.Kill() }
    if (Test-Path $file) { Write-Host $file } else { Write-Warning "no screenshot for $($s[0])" }
}
