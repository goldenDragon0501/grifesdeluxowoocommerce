<#
  LOCAL test of CEP state transitions in the classic checkout and the cart shipping calculator (grifes-core cep.js +
  includes/cep.php). Never places an order: the client-side block is asserted, and the server-side check is called
  directly with the form data (it must answer "failure").
    .\devtools\cep-transition-test.ps1                 # 1440 + 390, screenshots + results in C:\devstack\screens\cep
  Shipping quotes come from devtools/local/envioecom-mock.php, which quotes ANY CEP – so an unknown CEP still
  getting a quote would show up here.
#>
param(
    [int[]]$Widths = @(1440, 390),
    [int]$VariationId = 859,
    [string]$Site = 'http://localhost:8080',
    [string]$Query = 'local-preview=1',
    [string]$Out = 'C:\devstack\screens\cep'
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
New-Item -ItemType Directory -Force $Out | Out-Null
$H = $script:cdpHelpersJs

$observeJs = @'
(() => {
  window.__glPosts = 0;
  const o = XMLHttpRequest.prototype.open, s = XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.open = function (m, u) { this.__u = String(u); return o.apply(this, arguments); };
  XMLHttpRequest.prototype.send = function () { if (/wc-ajax=checkout\b/.test(this.__u)) window.__glPosts++; return s.apply(this, arguments); };
  // Delay chosen ViaCEP answers (and ignore aborts) to prove an older answer can't overwrite a newer CEP.
  const f = window.fetch; window.__glDelay = {};
  window.fetch = function (u, opt) {
    const m = String(u).match(/viacep\.com\.br\/ws\/(\d{8})/); const d = m && window.__glDelay[m[1]];
    if (!d) return f.apply(this, arguments);
    const p = f.call(this, u, Object.assign({}, opt, { signal: undefined }));
    return new Promise((res, rej) => setTimeout(() => p.then(res, rej), d));
  };
  return 'observers installed';
})()
'@
$probeJs = @'
(() => {
  %H%
  const pc = q('%PC%'); const row = pc ? pc.closest('.form-row') : null; const msg = row ? row.querySelector('.gl-cep-msg') : null;
  const totals = document.querySelector('#order_review') || document.querySelector('.cart_totals');
  return JSON.stringify({
    cep: pc ? pc.value : null, message: txt(msg), kind: msg ? msg.className.replace('gl-cep-msg', '').trim() : '', ariaInvalid: pc ? pc.getAttribute('aria-invalid') : null,
    street: val('%P%_address_1'), number: val('%P%_number'), complement: val('%P%_address_2'), neighbourhood: val('%P%_neighborhood'), city: val('%P%_city'), state: val('%P%_state'),
    rates: rates(), selectedShipping: selectedRate(),
    shippingRow: totals ? txt(totals.querySelector('.woocommerce-shipping-totals td')) : null,
    subtotal: totals ? txt(totals.querySelector('.cart-subtotal td')) : null, total: totals ? txt(totals.querySelector('.order-total td')) : null,
    checkoutPosts: window.__glPosts || 0, focused: document.activeElement ? document.activeElement.id : null,
    notices: txt(document.querySelector('.woocommerce-error, .woocommerce-NoticeGroup-checkout')),
    overflowX: document.documentElement.scrollWidth > window.innerWidth
  });
})()
'@
function Get-State([string]$prefix) {
    $o = Invoke-Js ($probeJs.Replace('%H%', $H).Replace('%PC%', "$($prefix)_postcode").Replace('%P%', $prefix)) | ConvertFrom-Json
    $sub = ConvertFrom-Brl $o.subtotal; $ship = ConvertFrom-Brl $o.selectedShipping; $tot = ConvertFrom-Brl $o.total
    $o | Add-Member sub $sub; $o | Add-Member ship $ship; $o | Add-Member tot $tot
    return $o
}
function Step([string]$body) { Invoke-Js ("(async () => { $H`n $body `n return 'ok'; })()") | Out-Null }

$results = New-Object Collections.ArrayList
function Check([int]$w, [string]$name, [bool]$ok, [string]$detail) {
    [void]$results.Add([pscustomobject]@{ width = $w; check = $name; pass = $ok; detail = $detail })
    Write-Host ("  [{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $name, $detail) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' })
}
function Show($o) { "cep=$($o.cep) msg='$($o.message)' street='$($o.street)' nb='$($o.neighbourhood)' city='$($o.city)' uf='$($o.state)' rates=$(@($o.rates).Count) ship=$($o.ship) sub=$($o.sub) total=$($o.tot)" }

try {
    Start-CdpChrome 'C:\devstack\tmp\cep-transition-profile'
    foreach ($w in $Widths) {
        Write-Host "`n===== $w px"
        Set-Viewport $w
        Open-Url "$Site/?$Query"
        Write-Host ('  cart: ' + (Set-TestCart $VariationId))

        # ---------------- checkout
        Open-Url "$Site/checkout/?$Query"
        Invoke-Js $observeJs | Out-Null

        Step "await typeInto(q('billing_postcode'), '01310100'); await waitIdle(30000);"
        $s1 = Get-State 'billing'
        Check $w '1 valid CEP fills address' ($s1.street -eq 'Avenida Paulista' -and $s1.city -eq 'São Paulo' -and $s1.state -eq 'São Paulo' -and $s1.kind -eq 'is-ok') (Show $s1)
        Check $w '1 valid CEP quotes + total = subtotal + frete' (@($s1.rates).Count -gt 0 -and $s1.ship -and $s1.tot -eq $s1.sub + $s1.ship) (Show $s1)

        # Manual data the customer typed (must survive an invalid CEP), incl. a manual change of an autofilled field.
        Step @"
for (const [id, v] of [['billing_first_name','Teste'],['billing_last_name','Local'],['billing_cpf','529.982.247-25'],['billing_email','teste@example.com'],['billing_number','1000'],['billing_address_2','Apto 5'],['billing_neighborhood','Bela Vista (digitado)']]) { const f = q(id); if (f) await typeInto(f, v, true); }
await waitIdle(20000);
"@
        Step "await typeInto(q('billing_postcode'), '00000000'); await waitIdle(30000);"
        $s3 = Get-State 'billing'
        Check $w '2 unknown CEP: PT-BR message' ($s3.kind -eq 'is-error' -and $s3.message -like 'CEP não encontrado*' -and $s3.ariaInvalid -eq 'true') "msg='$($s3.message)'"
        Check $w '2 unknown CEP: autofilled street/city/state cleared' ($s3.street -eq '' -and $s3.city -eq '' -and $s3.state -eq '') (Show $s3)
        Check $w '2 unknown CEP: manual number/complement/neighbourhood kept' ($s3.number -eq '1000' -and $s3.complement -eq 'Apto 5' -and $s3.neighbourhood -eq 'Bela Vista (digitado)') "number='$($s3.number)' compl='$($s3.complement)' nb='$($s3.neighbourhood)'"
        Check $w '2 unknown CEP: EnvioEcom quotes removed' (@($s3.rates).Count -eq 0 -and -not $s3.ship) "rates=$(@($s3.rates).Count) row='$($s3.shippingRow)'"
        Check $w '2 unknown CEP: total without old frete' ($s3.tot -eq $s3.sub) "sub=$($s3.sub) total=$($s3.tot)"
        Save-Shot "$Out\unknown-cep-$w.png" $w

        Step "q('place_order').click(); await sleep(2500);"
        $s4 = Get-State 'billing'
        Check $w '3 submit blocked in browser (no checkout request)' ($s4.checkoutPosts -eq 0 -and $s4.focused -eq 'billing_postcode') "posts=$($s4.checkoutPosts) focus=$($s4.focused)"

        $srv = Invoke-Js @'
(async () => {
  const r = await fetch(wc_checkout_params.checkout_url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: jQuery('form.checkout').serialize() });
  const j = await r.json(); return JSON.stringify({ result: j.result, messages: String(j.messages || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim() });
})()
'@ | ConvertFrom-Json
        Check $w '4 server rejects unknown CEP (direct post)' ($srv.result -eq 'failure' -and $srv.messages -match 'CEP de cobrança não encontrado') "result=$($srv.result) messages='$($srv.messages)'"

        Step "await typeInto(q('billing_postcode'), '0131', true); await waitIdle(30000);"
        $s5 = Get-State 'billing'
        Check $w '5 incomplete CEP: message + no quotes + total = subtotal' ($s5.message -like 'CEP incompleto*' -and @($s5.rates).Count -eq 0 -and $s5.tot -eq $s5.sub) (Show $s5)
        Step "q('place_order').click(); await sleep(2000);"
        $s5b = Get-State 'billing'
        Check $w '5 incomplete CEP: submit blocked' ($s5b.checkoutPosts -eq 0) "posts=$($s5b.checkoutPosts)"

        # Race: first CEP's ViaCEP answer arrives 3.5 s late (after the second CEP was typed) and must be ignored.
        Step "window.__glDelay['20040020'] = 3500; await typeInto(q('billing_postcode'), '20040020'); await sleep(300); await typeInto(q('billing_postcode'), '40010000'); await waitIdle(30000); await sleep(4500); await waitIdle(30000);"
        $s6 = Get-State 'billing'
        Check $w '6 late answer for an older CEP ignored' ($s6.city -eq 'Salvador' -and $s6.state -eq 'Bahia' -and $s6.cep -match '40010') (Show $s6)
        Check $w '6 new valid CEP re-quotes + total = subtotal + frete' (@($s6.rates).Count -gt 0 -and $s6.ship -and $s6.tot -eq $s6.sub + $s6.ship) (Show $s6)
        Check $w '6 manual number/complement kept' ($s6.number -eq '1000' -and $s6.complement -eq 'Apto 5') "number='$($s6.number)' compl='$($s6.complement)'"
        Check $w '6 no horizontal overflow' (-not $s6.overflowX) ''
        Save-Shot "$Out\new-valid-cep-$w.png" $w

        # ---------------- cart calculator
        Open-Url "$Site/cart/?$Query"
        Invoke-Js $observeJs | Out-Null
        $calc = @'
const btn = document.querySelector('.shipping-calculator-button'); const form = document.querySelector('.shipping-calculator-form');
if (btn && form && getComputedStyle(form).display === 'none') { btn.click(); await sleep(900); }
await typeInto(q('calc_shipping_postcode'), '%CEP%'); await waitIdle(20000);
window.__glCalcPosted = false; jQuery(document).one('ajaxSend', () => { window.__glCalcPosted = true; });
document.querySelector('button[name="calc_shipping"]').click(); await sleep(800); await waitIdle(30000);
'@
        Step $calc.Replace('%CEP%', '30130010')
        $c1 = Get-State 'calc_shipping'
        Check $w '7 cart: valid CEP quotes' (@($c1.rates).Count -gt 0 -and $c1.tot -eq $c1.sub + $c1.ship) (Show $c1)
        Step $calc.Replace('%CEP%', '00000000')
        $c2 = Get-State 'calc_shipping'
        $posted = Invoke-Js 'String(window.__glCalcPosted)'
        Check $w '8 cart: unknown CEP blocked with message, city/state cleared' ($posted -eq 'false' -and $c2.message -like 'CEP não encontrado*' -and $c2.city -eq '' -and $c2.state -eq '') "posted=$posted msg='$($c2.message)' city='$($c2.city)' uf='$($c2.state)'"
        Save-Shot "$Out\cart-unknown-cep-$w.png" $w
        Step $calc.Replace('%CEP%', '01310100')
        $c3 = Get-State 'calc_shipping'
        Check $w '9 cart: new valid CEP re-quotes' (@($c3.rates).Count -gt 0 -and $c3.tot -eq $c3.sub + $c3.ship -and $c3.shippingRow -match '01310-?100') (Show $c3)

        Write-Host ('  cleanup: ' + (Set-TestCart 0))
    }
}
finally { Stop-CdpChrome }
$results | ConvertTo-Json -Depth 4 | Out-File -Encoding utf8 "$Out\results.json"
$fail = @($results | Where-Object { -not $_.pass }).Count
Write-Host "`n$($results.Count - $fail)/$($results.Count) checks passed. Results: $Out\results.json"
if ($fail) { exit 1 }
