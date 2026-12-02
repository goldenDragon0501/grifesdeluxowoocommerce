<#
  Minimal Chrome DevTools Protocol driver for PowerShell 5.1 (no Node/Python on this machine).
  Dot-source it, then:  Start-CdpChrome 'C:\devstack\tmp\some-profile' ; ... ; Stop-CdpChrome
  Gives real mobile emulation (any width, unlike headless --window-size which stops at ~500 px).
#>
$script:cdpChromeExe = 'C:\Program Files\Google\Chrome\Application\chrome.exe'

function Start-CdpChrome([string]$ProfileDir, [int]$Port = 9333) {
    if (Test-Path $ProfileDir) { Remove-Item -Recurse -Force $ProfileDir }
    $script:cdpProfile = $ProfileDir
    Start-Process $script:cdpChromeExe -ArgumentList @('--headless=new', "--remote-debugging-port=$Port", "--user-data-dir=$ProfileDir",
        '--no-first-run', '--hide-scrollbars', '--remote-allow-origins=*', '--force-prefers-no-reduced-motion', '--window-size=1440,900', 'about:blank') | Out-Null
    $list = $null
    for ($i = 0; $i -lt 60 -and -not $list; $i++) { try { $list = Invoke-RestMethod "http://127.0.0.1:$Port/json/list" } catch { Start-Sleep -Milliseconds 300 } }
    if (-not $list) { throw 'Chrome DevTools endpoint did not come up' }
    $wsUrl = (@($list) | Where-Object { $_.type -eq 'page' } | Select-Object -First 1).webSocketDebuggerUrl
    $script:cdpWs = New-Object Net.WebSockets.ClientWebSocket
    $script:cdpWs.ConnectAsync([uri]$wsUrl, [Threading.CancellationToken]::None).Wait()
    $script:cdpId = 0
    $script:cdpBuf = New-Object byte[] 1048576
}

function Stop-CdpChrome {
    if ($script:cdpWs) { try { $script:cdpWs.Dispose() } catch {} }
    if ($script:cdpProfile) {
        Get-CimInstance Win32_Process -Filter "Name='chrome.exe'" | Where-Object { $_.CommandLine -like "*$($script:cdpProfile)*" } |
            ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    }
}

# Returns the raw JSON reply text (events are skipped).
function Send-Cdp([string]$method, $params = @{}) {
    $script:cdpId++; $myId = $script:cdpId
    $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -InputObject @{ id = $myId; method = $method; params = $params } -Depth 10 -Compress))
    $script:cdpWs.SendAsync([ArraySegment[byte]]::new($bytes), [Net.WebSockets.WebSocketMessageType]::Text, $true, [Threading.CancellationToken]::None).Wait()
    while ($true) {
        $ms = New-Object IO.MemoryStream
        do {
            $t = $script:cdpWs.ReceiveAsync([ArraySegment[byte]]::new($script:cdpBuf), [Threading.CancellationToken]::None)
            if (-not $t.Wait(120000)) { throw "CDP timeout: $method" }
            $ms.Write($script:cdpBuf, 0, $t.Result.Count)
        } while (-not $t.Result.EndOfMessage)
        $txt = [Text.Encoding]::UTF8.GetString($ms.ToArray())
        if ($txt -match "^\{`"id`":$myId,") { return $txt }
    }
}

function Invoke-Js([string]$expr) {
    $raw = Send-Cdp 'Runtime.evaluate' @{ expression = $expr; awaitPromise = $true; returnByValue = $true; timeout = 90000 }
    $r = ($raw | ConvertFrom-Json).result
    if ($r.exceptionDetails) { throw "JS error: $($r.exceptionDetails.exception.description)" }
    return $r.result.value
}

function Open-Url([string]$url) {
    Send-Cdp 'Page.navigate' @{ url = $url } | Out-Null
    Start-Sleep -Milliseconds 800
    for ($i = 0; $i -lt 120; $i++) { try { if ((Invoke-Js 'document.readyState') -eq 'complete') { break } } catch {}; Start-Sleep -Milliseconds 500 }
    Start-Sleep -Seconds 3
}

function Set-Viewport([int]$w) {
    $mobile = $w -lt 768
    Send-Cdp 'Emulation.setDeviceMetricsOverride' @{ width = $w; height = $(if ($mobile) { 844 } else { 900 }); deviceScaleFactor = 1; mobile = $mobile } | Out-Null
    $ua = if ($mobile) { 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1' }
          else { 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' }
    Send-Cdp 'Emulation.setUserAgentOverride' @{ userAgent = $ua } | Out-Null
    Send-Cdp 'Emulation.setTouchEmulationEnabled' @{ enabled = $mobile } | Out-Null
    # Headless pages are not "focused": without this, element.blur() fires no blur/focusout events.
    Send-Cdp 'Emulation.setFocusEmulationEnabled' @{ enabled = $true } | Out-Null
}

function Save-Shot([string]$file, [int]$w, [switch]$Viewport) {
    if ($Viewport) {
        $raw = Send-Cdp 'Page.captureScreenshot' @{ format = 'png' }
    } else {
        Invoke-Js 'window.scrollTo(0,0); 1' | Out-Null; Start-Sleep -Milliseconds 400
        $h = [int](Invoke-Js 'Math.ceil(document.documentElement.scrollHeight)')
        $raw = Send-Cdp 'Page.captureScreenshot' @{ format = 'png'; captureBeyondViewport = $true; clip = @{ x = 0; y = 0; width = $w; height = [Math]::Min($h, 7000); scale = 1 } }
    }
    $m = [regex]::Match($raw, '"data":"([^"]+)"')
    [IO.File]::WriteAllBytes($file, [Convert]::FromBase64String($m.Groups[1].Value))
    Write-Host "  screenshot: $file"
}

function ConvertFrom-Brl([string]$s) {
    $m = [regex]::Match([string]$s, 'R\$\s*([\d\.]+,\d{2})'); if (-not $m.Success) { return $null }
    return [decimal](($m.Groups[1].Value -replace '\.', '') -replace ',', '.')
}

# Store API cart reset (+ optional add) from inside the page, so the browser session owns the cart.
$script:cdpCartJs = @'
(async (variation) => {
  const r = await fetch('/wp-json/wc/store/v1/cart', { credentials: 'same-origin' });
  const n = r.headers.get('Nonce'); const c = await r.json();
  for (const it of c.items) { await fetch('/wp-json/wc/store/v1/cart/remove-item', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Nonce: n }, body: JSON.stringify({ key: it.key }) }); }
  if (!variation) return JSON.stringify({ emptied: c.items.length });
  const a = await fetch('/wp-json/wc/store/v1/cart/add-item', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Nonce: n }, body: JSON.stringify({ id: variation, quantity: 1 }) });
  const j = await a.json();
  return JSON.stringify({ status: a.status, items: (j.items || []).map(i => i.name + ' x' + i.quantity) });
})(%VAR%)
'@
function Set-TestCart([int]$VariationId) { return Invoke-Js ($script:cdpCartJs.Replace('%VAR%', "$VariationId")) }

# In-page helpers shared by the checkout tests (prepend to an async IIFE body).
$script:cdpHelpersJs = @'
const sleep = ms => new Promise(r => setTimeout(r, ms));
const q = id => document.getElementById(id);
const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : null;
const val = id => { const e = q(id); if (!e) return null; return e.tagName === 'SELECT' ? (e.value ? e.options[e.selectedIndex].text : '') : e.value; };
const busy = () => !!document.querySelector('.blockUI.blockOverlay, .gl-cep-msg.is-busy, .processing');
const waitIdle = async (t) => { const s = Date.now(); await sleep(1000); while (Date.now() - s < t) { if (!busy()) { await sleep(900); if (!busy()) return true; } await sleep(250); } return false; };
const typeInto = async (f, value, blur) => {
  f.scrollIntoView({ block: 'center' }); f.focus(); f.value = ''; f.dispatchEvent(new Event('input', { bubbles: true }));
  for (const ch of value) { f.value += ch; f.dispatchEvent(new Event('input', { bubbles: true })); await sleep(60); }
  if (blur) { f.dispatchEvent(new Event('change', { bubbles: true })); f.blur(); }
};
const rates = () => [...document.querySelectorAll('#shipping_method li')].map(li => { const i = li.querySelector('input'); return txt(li.querySelector('label')) + ((i && (i.checked || i.type === 'hidden')) ? ' [selected]' : ''); });
const selectedRate = () => { const i = document.querySelector('#shipping_method input.shipping_method:checked') || document.querySelector('#shipping_method input[type=hidden]'); const l = i ? document.querySelector('label[for="' + i.id + '"]') : null; return l ? txt(l.querySelector('.amount') || l) : null; };
'@
