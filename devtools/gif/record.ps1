<#
  Records frame-exact PNG frames of the home intro concepts + the visit into the store (LOCAL site only),
  then builds one animated GIF per concept with devtools/gif/make-gif.php (PHP GD – no extra software).
    .\devtools\gif\record.ps1                       # concepts a,b,c at 1280x720 -> GIFs 800 px wide
    .\devtools\gif\record.ps1 -Concepts b -Width 1280 -Height 720 -GifWidth 960
  Timeline per GIF (10 fps):
    0.0–5.2 s  the intro (concept-specific)          5.2–7.4 s  exit + home components arriving
    7.4–8.6 s  hold on the home page                 8.6–12.6 s smooth scroll through the home page, 1.6 s hold
  Output: C:\devstack\gif\<concept>\*.png (frames) and C:\devstack\gif\grifes-abertura-<concept>.gif
#>
param(
    [string[]]$Concepts = @('a', 'b', 'c'),
    [int]$Width = 1280, [int]$Height = 720, [int]$GifWidth = 800,
    [int]$Fps = 10, [int]$ScrollTo = 520, [int]$Parallel = 6,
    [string]$Suffix = ''          # e.g. '-celular' -> grifes-abertura-a-celular.gif
)
# Mobile: .\devtools\gif\record.ps1 -Width 390 -Height 844 -GifWidth 360 -ScrollTo 1100 -Suffix '-celular'
# Every frame is rendered inside the exact-size iframe harness (devtools/local/responsive-frame.php):
# headless screenshots ignore window scrolling, but scrolling inside the frame is captured.
function Get-FrameUrl([string]$page) { "$SiteUrl/?local-preview=1&local-frame=$Width&h=$Height&src=" + [uri]::EscapeDataString($page) }
. "$PSScriptRoot\..\_env.ps1"
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
$base = "$Stack\gif"; New-Item -ItemType Directory -Force $base | Out-Null
$step = [int](1000 / $Fps)

function Invoke-Capture([object[]]$jobs) {
    # $jobs: @{ Url; File }. Each capture uses its own profile dir so parallel instances don't collide.
    $running = @()
    for ($i = 0; $i -lt $jobs.Count; $i++) {
        $j = $jobs[$i]
        if (Test-Path $j.File) { continue }
        $prof = "$Stack\tmp\rec-profile-$($i % $Parallel)"
        $p = Start-Process $chrome -PassThru -WindowStyle Hidden -ArgumentList @('--headless=new', '--hide-scrollbars', '--force-prefers-no-reduced-motion',
            "--user-data-dir=$prof", '--no-first-run', '--virtual-time-budget=6000', '--run-all-compositor-stages-before-draw',
            "--window-size=$Width,$Height", "--screenshot=$($j.File)", "`"$($j.Url)`"")
        $running += $p
        if ($running.Count -ge $Parallel) { $running[0].WaitForExit(120000) | Out-Null; $running = @($running | Select-Object -Skip 1) }
    }
    $running | ForEach-Object { $_.WaitForExit(120000) | Out-Null }
}

# Shared home-page scroll frames (identical for every concept).
$scrollDir = "$base\scroll-$Width"; New-Item -ItemType Directory -Force $scrollDir | Out-Null
$scrollFrames = [int](4000 / $step)
$jobs = for ($k = 0; $k -le $scrollFrames; $k++) {
    $t = $k / $scrollFrames; $e = if ($t -lt .5) { 4 * $t * $t * $t } else { 1 - [math]::Pow(-2 * $t + 2, 3) / 2 }   # ease-in-out cubic
    @{ Url = (Get-FrameUrl "/?intro=0&local-preview=1&local-scroll=$([int]($e * $ScrollTo))"); File = ('{0}\s{1:d3}.png' -f $scrollDir, $k) }
}
Write-Host "scroll frames: $($jobs.Count)"; Invoke-Capture $jobs

foreach ($c in $Concepts) {
    $dir = "$base\$c-$Width"; New-Item -ItemType Directory -Force $dir | Out-Null
    $jobs = for ($ms = 0; $ms -le 7400; $ms += $step) {
        @{ Url = (Get-FrameUrl "/?intro=1&local-preview=1&local-concept=$c&local-rec=$ms"); File = ('{0}\f{1:d5}.png' -f $dir, $ms) }
    }
    Write-Host "concept $c frames: $($jobs.Count)"; Invoke-Capture $jobs

    # Frame list with per-frame delays (centiseconds) for the GIF builder.
    $list = @()
    $intro = Get-ChildItem $dir -Filter 'f*.png' | Sort-Object Name
    foreach ($f in $intro) { $list += "$($f.FullName)|$([int]($step / 10))" }
    $list[-1] = ($list[-1] -replace '\|\d+$', '|120')                       # hold on the arrived home page
    $sf = Get-ChildItem $scrollDir -Filter 's*.png' | Sort-Object Name
    foreach ($f in ($sf | Select-Object -Skip 1)) { $list += "$($f.FullName)|$([int]($step / 10))" }
    $list[-1] = ($list[-1] -replace '\|\d+$', '|160')                       # final hold
    $listFile = "$dir\frames.txt"; $list | Set-Content -Encoding ascii $listFile
    $gif = "$base\grifes-abertura-$c$Suffix.gif"
    & $Php -d memory_limit=2048M "$PSScriptRoot\make-gif.php" $listFile $gif $GifWidth
}
