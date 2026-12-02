<#
  LIVE checkout browser test (grifesdeluxo.com) - behaves like a customer, NEVER places an order.
    .\devtools\live\checkout-browser-test.ps1                    # 1440 + 390, screenshots to C:\devstack\screens\live
  Drives headless Chrome through the DevTools protocol (real mobile emulation at 390 px), puts one in-stock
  variation in a throw-away cart (Store API, same browser session), types CEPs into the classic checkout and
  the cart shipping calculator, reads back autofill / CPF / number / neighbourhood / shipping rates / totals /
  payment methods, and empties the cart at the end. Never clicks "Finalizar pedido". No credentials needed.
#>
param(
    [int[]]$Widths = @(1440, 390),
    [int]$VariationId = 859,
    [string]$Out = 'C:\devstack\screens\live'
)
$ErrorActionPreference = 'Stop'
$site = 'https://grifesdeluxo.com'
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
$prof = 'C:\devstack\tmp\live-checkout-profile'
$port = 9333
New-Item -ItemType Directory -Force $Out | Out-Null
if (Test-Path $prof) { Remove-Item -Recurse -Force $prof }

$proc = Start-Process $chrome -PassThru -ArgumentList @('--headless=new', "--remote-debugging-port=$port", "--user-data-dir=$prof",
    '--no-first-run', '--hide-scrollbars', '--remote-allow-origins=*', '--force-prefers-no-reduced-motion', '--window-size=1440,900', 'about:blank')
$ws = $null
try {
    $list = $null
    for ($i = 0; $i -lt 60 -and -not $list; $i++) { try { $list = Invoke-RestMethod "http://127.0.0.1:$port/json/list" } catch { Start-Sleep -Milliseconds 300 } }
    $wsUrl = (@($list) | Where-Object { $_.type -eq 'page' } | Select-Object -First 1).webSocketDebuggerUrl
    $ws = New-Object Net.WebSockets.ClientWebSocket
    $ws.ConnectAsync([uri]$wsUrl, [Threading.CancellationToken]::None).Wait()
    $script:cdpId = 0
    $buf = New-Object byte[] 1048576

    function Send-Cdp([string]$method, $params = @{}) {
        $script:cdpId++; $myId = $script:cdpId
        $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -InputObject @{ id = $myId; method = $method; params = $params } -Depth 10 -Compress))
        $ws.SendAsync([ArraySegment[byte]]::new($bytes), [Net.WebSockets.WebSocketMessageType]::Text, $true, [Threading.CancellationToken]::None).Wait()
        while ($true) {
            $ms = New-Object IO.MemoryStream
            do {
                $t = $ws.ReceiveAsync([ArraySegment[byte]]::new($buf), [Threading.CancellationToken]::None)
                if (-not $t.Wait(120000)) { throw "CDP timeout: $method" }
                $ms.Write($buf, 0, $t.Result.Count)
            } while (-not $t.Result.EndOfMessage)
            $txt = [Text.Encoding]::UTF8.GetString($ms.ToArray())
            if ($txt -match "^\{`"id`":$myId,") { return $txt }   # skip events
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
    }
    function Save-Shot([string]$file, [int]$w) {
        Invoke-Js 'window.scrollTo(0,0); 1' | Out-Null; Start-Sleep -Milliseconds 400
        $h = [int](Invoke-Js 'Math.ceil(document.documentElement.scrollHeight)')
        $raw = Send-Cdp 'Page.captureScreenshot' @{ format = 'png'; captureBeyondViewport = $true; clip = @{ x = 0; y = 0; width = $w; height = [Math]::Min($h, 7000); scale = 1 } }
        $m = [regex]::Match($raw, '"data":"([^"]+)"')
        [IO.File]::WriteAllBytes($file, [Convert]::FromBase64String($m.Groups[1].Value))
        Write-Host "  screenshot: $file"
    }
    function ConvertFrom-Brl([string]$s) {
        $m = [regex]::Match([string]$s, 'R\$\s*([\d\.]+,\d{2})'); if (-not $m.Success) { return $null }
        return [decimal](($m.Groups[1].Value -replace '\.', '') -replace ',', '.')
    }

    $storeJs = @'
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
    # Shared helpers injected into each test.
    $helpers = @'
const sleep = ms => new Promise(r => setTimeout(r, ms));
const q = id => document.getElementById(id);
const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : null;
const val = id => { const e = q(id); if (!e) return null; return e.tagName === 'SELECT' ? (e.options[e.selectedIndex] ? e.options[e.selectedIndex].text : '') : e.value; };
const busy = () => !!document.querySelector('.blockUI.blockOverlay, .gl-cep-msg.is-busy, .processing');
const waitIdle = async (t) => { const s = Date.now(); await sleep(1000); while (Date.now() - s < t) { if (!busy()) { await sleep(900); if (!busy()) return true; } await sleep(250); } return false; };
const typeCep = async (f, cep) => {
  f.scrollIntoView({ block: 'center' }); f.focus(); f.value = ''; f.dispatchEvent(new Event('input', { bubbles: true }));
  for (const ch of cep) { f.value += ch; f.dispatchEvent(new Event('input', { bubbles: true })); await sleep(70); }
  if (cep.replace(/\D/g, '').length < 8) { f.dispatchEvent(new Event('focusout', { bubbles: true })); f.blur(); }
};
const rates = () => [...document.querySelectorAll('#shipping_method li')].map(li => { const i = li.querySelector('input'); return txt(li.querySelector('label')) + ((i && (i.checked || i.type === 'hidden')) ? ' [selected]' : ''); });
const selectedRate = () => { const i = document.querySelector('#shipping_method input.shipping_method:checked') || document.querySelector('#shipping_method input[type=hidden]'); const l = i ? document.querySelector('label[for="' + i.id + '"]') : null; return l ? txt(l.querySelector('.amount') || l) : null; };
'@
    $checkoutJs = @'
(async (cep) => {
  %HELPERS%
  const f = q('billing_postcode'); if (!f) return JSON.stringify({ error: 'no billing_postcode field (page: ' + location.pathname + ')' });
  await typeCep(f, cep);
  const idle = await waitIdle(30000);
  const msg = document.querySelector('.gl-cep-msg');
  return JSON.stringify({
    cep, idle, message: txt(msg), messageClass: msg ? msg.className : null,
    street: val('billing_address_1'), number: val('billing_number'), neighbourhood: val('billing_neighborhood'), city: val('billing_city'), state: val('billing_state'),
    focusedField: document.activeElement ? document.activeElement.id : null,
    brazilFields: ['billing_cpf', 'billing_number', 'billing_neighborhood'].filter(id => !!q(id)),
    rates: rates(), selectedShipping: selectedRate(),
    subtotal: txt(document.querySelector('#order_review .cart-subtotal td')), total: txt(document.querySelector('#order_review .order-total td')),
    payments: [...document.querySelectorAll('.wc_payment_methods > li > label')].map(txt),
    boletoTextOnPage: /boleto|lot[eé]rica/i.test(document.body.innerText),
    horizontalOverflow: document.documentElement.scrollWidth > window.innerWidth
  });
})('%CEP%')
'@
    $cartJs = @'
(async (cep) => {
  %HELPERS%
  const btn = document.querySelector('.shipping-calculator-button'); const form = document.querySelector('.shipping-calculator-form');
  if (btn && form && getComputedStyle(form).display === 'none') { btn.click(); await sleep(900); }
  const f = q('calc_shipping_postcode'); if (!f) return JSON.stringify({ error: 'no shipping calculator on ' + location.pathname });
  await typeCep(f, cep); await waitIdle(15000);
  const filled = { city: val('calc_shipping_city'), state: val('calc_shipping_state'), message: txt(document.querySelector('.gl-cep-msg')) };
  const up = document.querySelector('button[name="calc_shipping"]'); if (up) up.click();
  await waitIdle(30000);
  return JSON.stringify({ cep, calculatorAutofill: filled, rates: rates(), selectedShipping: selectedRate(),
    subtotal: txt(document.querySelector('.cart_totals .cart-subtotal td')), total: txt(document.querySelector('.cart_totals .order-total td')),
    boletoTextOnPage: /boleto|lot[eé]rica/i.test(document.body.innerText),
    horizontalOverflow: document.documentElement.scrollWidth > window.innerWidth });
})('%CEP%')
'@
    function Test-Checkout([string]$cep) {
        $r = Invoke-Js ($checkoutJs.Replace('%HELPERS%', $helpers).Replace('%CEP%', $cep)) | ConvertFrom-Json
        $sub = ConvertFrom-Brl $r.subtotal; $ship = ConvertFrom-Brl $r.selectedShipping; $tot = ConvertFrom-Brl $r.total
        $r | Add-Member totalsCheck $(if ($sub -and $ship -and $tot) { "$sub + $ship = $($sub + $ship) -> " + $(if ($sub + $ship -eq $tot) { 'OK' } else { "MISMATCH (total $tot)" }) } else { 'n/a' })
        return $r
    }

    $summary = @()
    foreach ($w in $Widths) {
        $tag = if ($w -lt 768) { 'mobile' } else { 'desktop' }
        Write-Host "`n===== $tag $w px"
        Set-Viewport $w
        Open-Url "$site/"
        Write-Host ('  cart: ' + (Invoke-Js ($storeJs.Replace('%VAR%', "$VariationId"))))

        Open-Url "$site/checkout/"
        Save-Shot "$Out\checkout-empty-$w.png" $w
        foreach ($cep in '01310100', '30130010', '00000000', '0131') {
            $r = Test-Checkout $cep
            Write-Host "  -- checkout CEP $cep"; Write-Host ('     ' + ($r | ConvertTo-Json -Compress -Depth 4))
            $summary += [pscustomobject]@{ width = $w; test = "checkout $cep"; result = $r }
            if ($cep -eq '01310100') { Save-Shot "$Out\checkout-sp-filled-$w.png" $w }
        }
        Open-Url "$site/checkout/"
        $r = Test-Checkout '40010000'
        Write-Host '  -- checkout CEP 40010000 (fresh page)'; Write-Host ('     ' + ($r | ConvertTo-Json -Compress -Depth 4))
        $summary += [pscustomobject]@{ width = $w; test = 'checkout 40010000'; result = $r }
        Save-Shot "$Out\checkout-ba-filled-$w.png" $w

        Open-Url "$site/cart/"
        $r = Invoke-Js ($cartJs.Replace('%HELPERS%', $helpers).Replace('%CEP%', '01310100')) | ConvertFrom-Json
        Write-Host '  -- cart calculator CEP 01310100'; Write-Host ('     ' + ($r | ConvertTo-Json -Compress -Depth 4))
        $summary += [pscustomobject]@{ width = $w; test = 'cart 01310100'; result = $r }
        Save-Shot "$Out\cart-calc-$w.png" $w
        Write-Host ('  cleanup: ' + (Invoke-Js ($storeJs.Replace('%VAR%', '0'))))
    }
    $summary | ConvertTo-Json -Depth 6 | Out-File -Encoding utf8 "$Out\results.json"
    Write-Host "`nResults: $Out\results.json"
}
finally {
    if ($ws) { try { $ws.Dispose() } catch {} }
    Get-CimInstance Win32_Process -Filter "Name='chrome.exe'" | Where-Object { $_.CommandLine -like "*$prof*" } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
}
