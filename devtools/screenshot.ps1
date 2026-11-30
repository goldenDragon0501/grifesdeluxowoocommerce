<#
  Headless screenshots + horizontal-overflow audit of the LOCAL site only.
    .\devtools\screenshot.ps1 -Path / -Name home                       # desktop 1440 + mobile 390
    .\devtools\screenshot.ps1 -Path / -Name home -Widths 320,390,1920   # any widths
    .\devtools\screenshot.ps1 -Path / -Name nav -Widths 390 -Open gl-side   # click a [data-gl-open] trigger first
    .\devtools\screenshot.ps1 -Path / -AuditOnly -Widths 320,390,430,768,1024,1280,1440,1920
  Pages are rendered inside an exact-width same-origin iframe (devtools/local/responsive-frame.php),
  because headless Chrome cannot make windows narrower than ~500 px.
  Output: C:\devstack\screens\<name>-<width>.png (outside the repo)
#>
param(
    [string]$Path = '/',
    [string]$Name = 'page',
    [int[]]$Widths = @(1440, 390),
    [int]$Height = 2600,
    [string]$Open = '',
    [switch]$AuditOnly
)
. "$PSScriptRoot\_env.ps1"
$out = "$Stack\screens"; New-Item -ItemType Directory -Force $out | Out-Null
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
if (-not (Test-Path $chrome)) { $chrome = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe' }
$browserProfile = "$Stack\tmp\chrome-profile"

foreach ($w in $Widths) {
    $frame = "$SiteUrl/?local-frame=$w&h=$Height&src=" + [uri]::EscapeDataString($Path)
    if ($Open) { $frame += "&open=$Open" }
    $win = [math]::Max($w, 520)
    # Overflow audit (DOM dump after scripts ran)
    $dump = "$Stack\tmp\audit-$w.html"
    $p = Start-Process $chrome -ArgumentList @('--headless=new', '--disable-gpu', "--user-data-dir=$browserProfile", '--no-first-run',
        '--virtual-time-budget=15000', "--window-size=$win,900", '--dump-dom', "`"$frame`"") -RedirectStandardOutput $dump -RedirectStandardError "$Stack\tmp\chrome-stderr.log" -PassThru -WindowStyle Hidden
    if (-not $p.WaitForExit(90000)) { $p.Kill() }
    $audit = ([regex]::Match((Get-Content $dump -Raw -ErrorAction SilentlyContinue), '<pre id="gl-audit">([^<]*)</pre>')).Groups[1].Value
    Write-Host ("{0,-6} {1}" -f $w, $audit)
    if ($AuditOnly) { continue }
    $file = "$out\$Name-$w.png"
    $p = Start-Process $chrome -ArgumentList @('--headless=new', '--disable-gpu', '--hide-scrollbars', "--user-data-dir=$browserProfile", '--no-first-run',
        '--virtual-time-budget=20000', '--run-all-compositor-stages-before-draw', "--window-size=$win,$Height", "--screenshot=$file", "`"$frame`"") -RedirectStandardError "$Stack\tmp\chrome-stderr.log" -PassThru -WindowStyle Hidden
    if (-not $p.WaitForExit(90000)) { $p.Kill() }
    if (Test-Path $file) { Write-Host "       $file" } else { Write-Warning "no screenshot for $w" }
}
