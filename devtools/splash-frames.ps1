<#
  Frame-exact screenshots of the home intro (LOCAL site only).
    .\devtools\splash-frames.ps1                                   # 1920x1080 at 0.6/1.4/2.4/3.6/5.0 s
    .\devtools\splash-frames.ps1 -Sizes 1366x768,1440x900 -Times 5000
    .\devtools\splash-frames.ps1 -Sizes 390x844 -Times 5000        # < 520 px wide: rendered in the exact-width iframe
  Output: C:\devstack\screens\splash-<W>x<H>-<ms>.png
#>
param(
    [string[]]$Sizes = @('1920x1080'),
    [int[]]$Times = @(600, 1400, 2400, 3600, 5000),
    [ValidateSet('a', 'b', 'c')][string]$Concept = 'a',   # a = Vitrine Dourada, b = Editorial, c = Galeria 3D
    [switch]$ReducedMotion   # default: force full motion (Windows Server reports "reduce" when OS animations are off)
)
$motion = if ($ReducedMotion) { '--force-prefers-reduced-motion' } else { '--force-prefers-no-reduced-motion' }
. "$PSScriptRoot\_env.ps1"
$out = "$Stack\screens"; New-Item -ItemType Directory -Force $out | Out-Null
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
if (-not (Test-Path $chrome)) { $chrome = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe' }
$browserProfile = "$Stack\tmp\chrome-profile"

foreach ($size in $Sizes) {
    $w, $h = $size -split 'x' | ForEach-Object { [int]$_ }
    foreach ($t in $Times) {
        $page = "/?intro=1&local-preview=1&local-concept=$Concept&local-sp=$t"
        if ($w -lt 520) {
            $url = "$SiteUrl/?local-frame=$w&h=$h&src=" + [uri]::EscapeDataString($page); $win = 520
        } else {
            $url = "$SiteUrl$page"; $win = $w
        }
        $file = "$out\splash-$Concept-$size-$t.png"
        if ($ReducedMotion) { $file = $file -replace '\.png$', '-reduced.png' }
        $p = Start-Process $chrome -ArgumentList @('--headless=new', '--hide-scrollbars', $motion, "--user-data-dir=$browserProfile", '--no-first-run',
            '--virtual-time-budget=8000', '--run-all-compositor-stages-before-draw', "--window-size=$win,$h", "--screenshot=$file", "`"$url`"") -RedirectStandardError "$Stack\tmp\chrome-stderr.log" -PassThru -WindowStyle Hidden
        if (-not $p.WaitForExit(90000)) { $p.Kill() }
        if (Test-Path $file) { Write-Host $file } else { Write-Warning "no screenshot for $size @ $t" }
    }
}
