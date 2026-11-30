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
    $argsList = @('--headless=new', '--disable-gpu', '--hide-scrollbars', "--user-data-dir=$browserProfile", '--no-first-run',
        '--virtual-time-budget=8000', "--window-size=$($s.Width),$Height", "--screenshot=$file", $url)
    if ($s.Kind -eq 'mobile') { $argsList = @('--force-device-scale-factor=1', '"--user-agent=Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1"') + $argsList }
    $p = Start-Process $chrome -ArgumentList $argsList -PassThru -WindowStyle Hidden
    if (-not $p.WaitForExit(90000)) { $p.Kill() }
    if (Test-Path $file) { Write-Host $file } else { Write-Warning "no screenshot for $($s[0])" }
}
