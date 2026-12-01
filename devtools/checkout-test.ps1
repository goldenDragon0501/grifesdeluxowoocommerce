<#
  LOCAL checkout tests (headless Chrome + devtools/local/checkout-test.php). Never places an order.
    .\devtools\checkout-test.ps1                                  # default scenarios, JSON results
    .\devtools\checkout-test.ps1 -Screens                         # also screenshots 1440 + 390 -> C:\devstack\screens\co-*.png
  Puts one in-stock product variation in a dedicated test cart, then types CEPs into the checkout / cart
  calculator. Real shipping quotes are replaced by devtools/local/envioecom-mock.php ("simulado").
#>
param(
    [string]$AddToCart = 'add-to-cart=817&variation_id=859&attribute_tamanho=P',
    [switch]$Screens,
    [string[]]$Only = @()          # scenario names to run, e.g. -Only checkout-valid-ba,cart-calc-sp
)
. "$PSScriptRoot\_env.ps1"
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
$prof = "$Stack\tmp\checkout-test-profile"
$out = "$Stack\screens"; New-Item -ItemType Directory -Force $out | Out-Null

function Invoke-Chrome([string[]]$extra, [string]$url, [int]$w = 1440, [int]$h = 900) {
    $al = @('--headless=new', '--hide-scrollbars', '--force-prefers-no-reduced-motion', "--user-data-dir=$prof", '--no-first-run',
        '--virtual-time-budget=25000', "--window-size=$w,$h") + $extra + @("`"$url`"")
    $psi = New-Object Diagnostics.ProcessStartInfo $chrome, ($al -join ' ')
    $psi.RedirectStandardOutput = $true; $psi.RedirectStandardError = $true; $psi.UseShellExecute = $false
    $p = [Diagnostics.Process]::Start($psi); $o = $p.StandardOutput.ReadToEndAsync()
    if (-not $p.WaitForExit(90000)) {
        # Headless Chrome can wait forever on a stalled request under virtual time: kill this profile's processes.
        Get-CimInstance Win32_Process -Filter "Name='chrome.exe'" | Where-Object { $_.CommandLine -like "*$prof*" } |
            ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
        return '<pre id="local-test-result" hidden="">{"stage":"TIMEOUT (killed after 90 s)"}</pre>'
    }
    return $o.Result
}
function Get-Result([string]$dom) {
    $m = [regex]::Match($dom, '<pre id="local-test-result" hidden="">([\s\S]*?)</pre>')
    if (-not $m.Success) { return '{"stage":"NO RESULT"}' }
    return [Net.WebUtility]::HtmlDecode($m.Groups[1].Value)
}

if (Test-Path $prof) { Remove-Item -Recurse -Force $prof }
Invoke-Chrome @('--dump-dom') "$SiteUrl/?local-preview=1&intro=0&$AddToCart" | Out-Null

$scenarios = @(
    @{ Name = 'checkout-valid-sp';   Url = '/checkout/?local-preview=1&local-cep=01310100' },
    @{ Name = 'checkout-valid-ba';   Url = '/checkout/?local-preview=1&local-cep=40010000&local-ship=1' },
    @{ Name = 'checkout-change-cep'; Url = '/checkout/?local-preview=1&local-cep=01310100,30130010' },
    @{ Name = 'checkout-invalid';    Url = '/checkout/?local-preview=1&local-cep=01310100,00000000' },
    @{ Name = 'checkout-short';      Url = '/checkout/?local-preview=1&local-cep=0131' },
    @{ Name = 'cart-calc-sp';        Url = '/cart/?local-preview=1&local-cep=01310100&local-calc=1' }
)
foreach ($s in $scenarios) {
    if ($Only.Count -and $Only -notcontains $s.Name) { continue }
    Write-Host "=== $($s.Name)"
    Get-Result (Invoke-Chrome @('--dump-dom') "$SiteUrl$($s.Url)")
    if ($Screens) {
        foreach ($sz in @(@(1440, 1400), @(390, 2400))) {
            $f = "$out\co-$($s.Name)-$($sz[0]).png"
            # Headless windows can't be narrower than ~500 px: render through the exact-width frame harness.
            $u = "$SiteUrl/?local-preview=1&local-frame=$($sz[0])&h=$($sz[1])&src=" + [uri]::EscapeDataString($s.Url)
            Invoke-Chrome @("--screenshot=$f") $u ([math]::Max($sz[0], 520)) $sz[1] | Out-Null
            Write-Host "  $f"
        }
    }
}
