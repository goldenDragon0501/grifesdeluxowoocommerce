<#
  LOCAL test of CEP handling in the classic checkout and the cart shipping calculator (grifes-core cep.js +
  includes/cep.php): state transitions, lookup fallback (ViaCEP -> BrasilAPI -> manual entry) and server checks.
  Never places an order: client-side blocks are asserted, and the server-side checks are called directly with the
  form data (locally no payment method is available, so the server can never create an order).
    .\devtools\cep-transition-test.ps1                 # 1440 + 390, screenshots + results in C:\devstack\screens\cep
  Lookup-service outages / "unknown" answers are simulated in the page (fetch stub); everything else is real
  (ViaCEP and BrasilAPI are called for real where not stubbed). Shipping quotes come from
  devtools/local/envioecom-mock.php: any CEP is quoted (PAC 25,90 for 0-3xxxx, 38,70 otherwise), 69999-999 gets none.
#>
param(
    [int[]]$Widths = @(1440, 390),
    [int]$VariationId = 859,
    [string]$Site = 'http://localhost:8080',
    [string]$Query = 'local-preview=1',
    [string]$Out = 'C:\devstack\screens\cep',
    # LIVE (production) mode: the page itself refuses to send any order request (wc-ajax=checkout is never sent,
    # even if a client-side check failed), server-side order checks are skipped, and mock-specific prices /
    # the no-quote test CEP are not asserted (real EnvioEcom quotes). Read-only for the store.
    [switch]$Live,
    # Default: ViaCEP/BrasilAPI answered from fixtures (deterministic). -RealServices: unstubbed lookups go to the real services.
    [switch]$RealServices
)
$ErrorActionPreference = 'Stop'
if ($Live) {
    $Site = 'https://grifesdeluxo.com'; $Query = ''
    if ($Out -eq 'C:\devstack\screens\cep') { $Out = 'C:\devstack\screens\live-cep' }
}
. "$PSScriptRoot\lib\cdp.ps1"
New-Item -ItemType Directory -Force $Out | Out-Null
$H = $script:cdpHelpersJs

$observeJs = @'
(() => {
  window.__glPosts = 0;
  const o = XMLHttpRequest.prototype.open, s = XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.open = function (m, u) { this.__u = String(u); return o.apply(this, arguments); };
  window.__glNoOrders = %NOORDERS%;
  XMLHttpRequest.prototype.send = function () {
    if (/wc-ajax=checkout\b/.test(this.__u)) { window.__glPosts++; if (window.__glNoOrders) { this.abort(); return; } }
    return s.apply(this, arguments);
  };
  // Lookup-service stubs: __glMock['viacep:<cep>' | 'viacep:*' | 'brasilapi:...'] = fail | timeout | 500 | erro | 404
  // __glDelay[<cep>] = ms: delay a real ViaCEP answer (ignoring aborts) to prove an older answer can't overwrite.
  const f = window.fetch; window.__glDelay = {}; window.__glMock = {}; window.__glCalls = []; window.__glReal = %REAL%;
  const json = (status, body) => Promise.resolve(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }));
  window.fetch = function (u, opt) {
    const url = String(u);
    if (window.__glNoOrders && /wc-ajax=checkout\b/.test(url)) { window.__glPosts++; return Promise.reject(new Error('order requests disabled in live test')); }
    let m = url.match(/viacep\.com\.br\/ws\/(\d{8})/), svc = 'viacep';
    if (!m) { m = url.match(/brasilapi\.com\.br\/api\/cep\/v2\/(\d{8})/); svc = 'brasilapi'; }
    if (!m) return f.apply(this, arguments);
    const rule = window.__glMock[svc + ':' + m[1]] || window.__glMock[svc + ':*'];
    window.__glCalls.push(svc + ':' + m[1] + ':' + (rule || 'real'));
    if (rule === 'fail') return Promise.reject(new TypeError('Failed to fetch (simulated outage)'));
    if (rule === 'timeout') return new Promise((res, rej) => { if (opt && opt.signal) opt.signal.addEventListener('abort', () => rej(new DOMException('timeout', 'AbortError'))); });
    if (rule === '500') return json(500, { message: 'simulated server error' });
    if (rule === 'erro') return json(200, { erro: 'true' });
    if (rule === '404') return json(404, { name: 'CepPromiseError', message: 'Todos os serviços de CEP retornaram erro.' });
    // Deterministic by default: every lookup is answered from fixtures (recorded from ViaCEP 2026-12-04), so the
    // suite never depends on ViaCEP/BrasilAPI being up. -RealServices passes unstubbed lookups to the real services.
    const fx = { '01310100': ['Avenida Paulista', 'Bela Vista', 'São Paulo', 'SP'], '30130010': ['Praça Sete de Setembro', 'Centro', 'Belo Horizonte', 'MG'],
                 '40010000': ['Avenida da França', 'Comércio', 'Salvador', 'BA'], '20040020': ['Praça Pio X', 'Centro', 'Rio de Janeiro', 'RJ'] };
    const answer = () => {
      const a = fx[m[1]];
      if (svc === 'viacep') return a ? json(200, { cep: m[1].slice(0, 5) + '-' + m[1].slice(5), logradouro: a[0], bairro: a[1], localidade: a[2], uf: a[3] }) : json(200, { erro: 'true' });
      return a ? json(200, { cep: m[1], street: a[0], neighborhood: a[1], city: a[2], state: a[3], service: 'fixture' }) : json(404, { name: 'CepPromiseError', message: 'Todos os serviços de CEP retornaram erro.' });
    };
    const d = window.__glDelay[m[1]];
    if (window.__glReal) {
      if (!d) return f.apply(this, arguments);
      const p = f.call(this, u, Object.assign({}, opt, { signal: undefined }));
      return new Promise((res, rej) => setTimeout(() => p.then(res, rej), d));
    }
    window.__glCalls[window.__glCalls.length - 1] = svc + ':' + m[1] + ':fixture';
    return d ? new Promise(res => setTimeout(() => res(answer()), d)) : answer();
  };
  return 'observers installed';
})()
'@
$probeJs = @'
(() => {
  %H%
  const pc = q('%PC%'); const row = pc ? pc.closest('.form-row') : null; const msg = row ? row.querySelector('.gl-cep-msg') : null;
  const st = q('%P%_state'); const stRow = st ? st.closest('.form-row') : null; const stMsg = stRow ? stRow.querySelector('.gl-cep-msg') : null;
  const totals = document.querySelector('#order_review') || document.querySelector('.cart_totals');
  return JSON.stringify({
    cep: pc ? pc.value : null, message: txt(msg), kind: msg ? msg.className.replace('gl-cep-msg', '').trim() : '', ariaInvalid: pc ? pc.getAttribute('aria-invalid') : null,
    stateMessage: txt(stMsg),
    street: val('%P%_address_1'), number: val('%P%_number'), complement: val('%P%_address_2'), neighbourhood: val('%P%_neighborhood'), city: val('%P%_city'), state: val('%P%_state'),
    rates: rates(), selectedShipping: selectedRate(),
    shippingRow: totals ? txt(totals.querySelector('.woocommerce-shipping-totals td')) : null,
    subtotal: totals ? txt(totals.querySelector('.cart-subtotal td')) : null, total: totals ? txt(totals.querySelector('.order-total td')) : null,
    checkoutPosts: window.__glPosts || 0, focused: document.activeElement ? document.activeElement.id : null,
    calls: (window.__glCalls || []).slice(-4).join(' '),
    overflowX: document.documentElement.scrollWidth > window.innerWidth
  });
})()
'@
$serverJs = @'
(async () => {
  const r = await fetch(wc_checkout_params.checkout_url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: jQuery('form.checkout').serialize() });
  const j = await r.json(); const d = document.createElement('div'); d.innerHTML = String(j.messages || '');
  return JSON.stringify({ result: j.result, messages: d.textContent.replace(/\s+/g, ' ').trim() });
})()
'@
function Get-State([string]$prefix) {
    $o = Invoke-Js ($probeJs.Replace('%H%', $H).Replace('%PC%', "$($prefix)_postcode").Replace('%P%', $prefix)) | ConvertFrom-Json
    $o | Add-Member sub (ConvertFrom-Brl $o.subtotal); $o | Add-Member ship (ConvertFrom-Brl $o.selectedShipping); $o | Add-Member tot (ConvertFrom-Brl $o.total)
    return $o
}
function Step([string]$body) { Invoke-Js ("(async () => { $H`n $body `n return 'ok'; })()") | Out-Null }
function Invoke-ServerCheck { return (Invoke-Js $serverJs | ConvertFrom-Json) }
$observeJs = $observeJs.Replace('%NOORDERS%', $(if ($Live) { 'true' } else { 'false' })).Replace('%REAL%', $(if ($RealServices) { 'true' } else { 'false' }))
function Open-Checkout { Open-Url "$Site/checkout/?$Query"; Invoke-Js $observeJs | Out-Null }

$results = New-Object Collections.ArrayList
function Check([int]$w, [string]$name, [bool]$ok, [string]$detail) {
    [void]$results.Add([pscustomobject]@{ width = $w; check = $name; pass = $ok; detail = $detail })
    Write-Host ("  [{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $name, $detail) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' })
}
function Show($o) { "cep=$($o.cep) msg='$($o.message)' street='$($o.street)' nb='$($o.neighbourhood)' city='$($o.city)' uf='$($o.state)' rates=$(@($o.rates).Count) ship=$($o.ship) sub=$($o.sub) total=$($o.tot) calls=[$($o.calls)]" }
function Test-Quoted($o) { return (@($o.rates).Count -gt 0 -and $null -ne $o.ship -and $o.tot -eq $o.sub + $o.ship) }
function Test-Unquoted($o) { return (@($o.rates).Count -eq 0 -and $null -eq $o.ship -and $o.tot -eq $o.sub) }
$manualFill = @"
for (const [id, v] of [['billing_first_name','Teste'],['billing_last_name','Local'],['billing_cpf','529.982.247-25'],['billing_email','teste@example.com'],['billing_address_1','Avenida Paulista'],['billing_number','1000'],['billing_neighborhood','Bela Vista'],['billing_city','São Paulo']]) { const f = q(id); if (f) await typeInto(f, v, true); }
jQuery('#billing_state').val('SP').trigger('change'); await waitIdle(20000);
"@

try {
    Start-CdpChrome 'C:\devstack\tmp\cep-transition-profile'
    foreach ($w in $Widths) {
        Write-Host "`n===== $w px"
        Set-Viewport $w
        Open-Url "$Site/?$Query"
        Write-Host ('  cart: ' + (Set-TestCart $VariationId))

        # ================= A. transitions (real ViaCEP)
        Open-Checkout
        Step "await typeInto(q('billing_postcode'), '01310100'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'A1 valid CEP fills address (ViaCEP)' ($s.street -eq 'Avenida Paulista' -and $s.city -eq 'São Paulo' -and $s.state -eq 'São Paulo' -and $s.kind -eq 'is-ok') (Show $s)
        Check $w 'A1 valid CEP quoted, total = subtotal + frete' (Test-Quoted $s) (Show $s)
        Step @"
for (const [id, v] of [['billing_first_name','Teste'],['billing_last_name','Local'],['billing_cpf','529.982.247-25'],['billing_email','teste@example.com'],['billing_number','1000'],['billing_address_2','Apto 5'],['billing_neighborhood','Bela Vista (digitado)']]) { const f = q(id); if (f) await typeInto(f, v, true); }
await waitIdle(20000);
"@
        # Explicitly unknown: ViaCEP "erro" and BrasilAPI 404 (range-valid CEP).
        Step "window.__glMock['viacep:01310999'] = 'erro'; window.__glMock['brasilapi:01310999'] = '404'; await typeInto(q('billing_postcode'), '01310999'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'A2 unknown CEP (ViaCEP + BrasilAPI): PT-BR message' ($s.kind -eq 'is-error' -and $s.message -like 'CEP não encontrado*' -and $s.ariaInvalid -eq 'true') (Show $s)
        Check $w 'A2 unknown CEP: autofilled street/city/state cleared, manual data kept' ($s.street -eq '' -and $s.city -eq '' -and $s.state -eq '' -and $s.number -eq '1000' -and $s.complement -eq 'Apto 5' -and $s.neighbourhood -eq 'Bela Vista (digitado)') (Show $s)
        Check $w 'A2 unknown CEP: old quotes gone, total = subtotal' (Test-Unquoted $s) (Show $s)
        Save-Shot "$Out\unknown-cep-$w.png" $w
        Step "q('place_order').click(); await sleep(2500);"
        $s = Get-State 'billing'
        Check $w 'A3 unknown CEP: submit blocked in browser' ($s.checkoutPosts -eq 0 -and $s.focused -eq 'billing_postcode') "posts=$($s.checkoutPosts) focus=$($s.focused)"
        if (-not $Live) { $srv = Invoke-ServerCheck; Check $w 'A3 unknown CEP: server rejects direct post' ($srv.result -eq 'failure' -and $srv.messages -match 'CEP de cobrança não encontrado') "messages='$($srv.messages)'" }

        Step "await typeInto(q('billing_postcode'), '00000000'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'A4 CEP outside every state range: "CEP inválido", no lookup, no quotes' ($s.message -like 'CEP inválido*' -and (Test-Unquoted $s) -and $s.calls -notmatch '00000000') (Show $s)
        if (-not $Live) { $srv = Invoke-ServerCheck; Check $w 'A4 server rejects out-of-range CEP' ($srv.result -eq 'failure' -and $srv.messages -match 'CEP de cobrança inválido') "messages='$($srv.messages)'" }

        Step "await typeInto(q('billing_postcode'), '0131', true); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'A5 incomplete CEP: message, no quotes, total = subtotal' ($s.message -like 'CEP incompleto*' -and (Test-Unquoted $s)) (Show $s)
        Step "q('place_order').click(); await sleep(2000);"
        Check $w 'A5 incomplete CEP: submit blocked' ((Get-State 'billing').checkoutPosts -eq 0) ''

        Step "window.__glDelay['20040020'] = 3500; await typeInto(q('billing_postcode'), '20040020'); await sleep(300); await typeInto(q('billing_postcode'), '40010000'); await waitIdle(30000); await sleep(4500); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'A6 late answer for an older CEP ignored' ($s.city -eq 'Salvador' -and $s.state -eq 'Bahia' -and $s.cep -match '40010') (Show $s)
        Check $w 'A6 new valid CEP re-quoted (Bahia price), manual number kept' ((Test-Quoted $s) -and ($Live -or $s.ship -eq 38.70) -and $s.number -eq '1000') (Show $s)

        # ================= B. ViaCEP unavailable -> BrasilAPI (fixture; -RealServices: real)
        Open-Checkout
        Step "window.__glMock['viacep:*'] = 'timeout'; await typeInto(q('billing_postcode'), '30130010'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'B1 ViaCEP timeout -> address from BrasilAPI' ($s.city -eq 'Belo Horizonte' -and $s.state -eq 'Minas Gerais' -and $s.kind -eq 'is-ok' -and $s.calls -match 'viacep:30130010:timeout' -and $s.calls -match 'brasilapi:30130010:(real|fixture)') (Show $s)
        Check $w 'B1 quoted, total = subtotal + frete' (Test-Quoted $s) (Show $s)

        Open-Checkout
        Step "window.__glMock['viacep:*'] = 'erro'; await typeInto(q('billing_postcode'), '40010000'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'B2 ViaCEP says unknown, BrasilAPI confirms -> filled' ($s.city -eq 'Salvador' -and $s.state -eq 'Bahia' -and $s.kind -eq 'is-ok') (Show $s)

        # ================= E. quoted CEP, then both services go down and the customer types another CEP
        Open-Checkout
        Step "await typeInto(q('billing_postcode'), '40010000'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'E1 quoted CEP before the outage (Salvador, Bahia price)' ($s.city -eq 'Salvador' -and (Test-Quoted $s)) (Show $s)
        $e1Ship = $s.ship
        Step "window.__glMock['viacep:*'] = 'fail'; window.__glMock['brasilapi:*'] = 'fail'; await typeInto(q('billing_postcode'), '20040020'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'E2 both down: clear PT-BR manual-entry message, field not marked invalid' ($s.message -like 'Não foi possível consultar o CEP agora*' -and $s.ariaInvalid -ne 'true') (Show $s)
        Check $w 'E2 autofilled address of the previous CEP cleared (not kept as if verified)' ($s.street -eq '' -and $s.city -eq '' -and $s.state -eq '' -and $s.neighbourhood -eq '') (Show $s)
        Check $w 'E2 previous CEP quote not reused (no Bahia price for the new CEP)' ($s.ship -ne $e1Ship) (Show $s)
        Save-Shot "$Out\both-down-after-quote-$w.png" $w

        # ================= C. both services down -> manual entry
        Open-Checkout
        Step "window.__glMock['viacep:*'] = 'fail'; window.__glMock['brasilapi:*'] = '500'; await typeInto(q('billing_postcode'), '01310100'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'C1 both services down: neutral manual-entry note, not blocked' ($s.message -like 'Não foi possível consultar o CEP agora*' -and $s.kind -eq '' -and $s.ariaInvalid -ne 'true') (Show $s)
        Check $w 'C1 address saved for the previous CEP cleared (no stale address with the new CEP)' ($s.street -eq '' -and $s.city -eq '' -and $s.state -eq '') (Show $s)
        Step $manualFill
        $s = Get-State 'billing'
        Check $w 'C2 manual address -> EnvioEcom quote for the CEP, total = subtotal + frete' ((Test-Quoted $s) -and ($Live -or $s.ship -eq 25.90)) (Show $s)
        $c2Ship = $s.ship
        Check $w 'C2 manual address is not presented as verified (neutral note stays, no "Endereço preenchido")' ($s.kind -ne 'is-ok' -and $s.message -like 'Não foi possível consultar o CEP agora*') (Show $s)
        Step "window.__glPosts = 0; q('place_order').click(); await sleep(3000); await waitIdle(20000);"
        $s = Get-State 'billing'
        Check $w 'C2 checkout not blocked by the CEP check once the address is complete (request sent)' ($s.checkoutPosts -ge 1) "posts=$($s.checkoutPosts) (local: no gateway -> no order; live: request aborted in the page)"
        if (-not $Live) { $srv = Invoke-ServerCheck; Check $w 'C2 server accepts manual address (only the local payment block remains)' ($srv.result -eq 'failure' -and $srv.messages -notmatch 'CEP|estado|entrega|obrigatório') "messages='$($srv.messages)'" }
        Save-Shot "$Out\manual-fallback-$w.png" $w

        Step "window.__glPosts = 0; jQuery('#billing_state').val('BA').trigger('change'); await waitIdle(20000); q('place_order').click(); await sleep(2500);"
        $s = Get-State 'billing'
        Check $w 'C3 manual state not matching CEP: submit blocked with message' ($s.checkoutPosts -eq 0 -and $s.stateMessage -like 'O estado não corresponde ao CEP*') "posts=$($s.checkoutPosts) stateMsg='$($s.stateMessage)'"
        if (-not $Live) { $srv = Invoke-ServerCheck; Check $w 'C3 server rejects state/CEP mismatch' ($srv.result -eq 'failure' -and $srv.messages -match 'estado não corresponde ao CEP') "messages='$($srv.messages)'" }
        Save-Shot "$Out\state-mismatch-$w.png" $w

        Step "await typeInto(q('billing_postcode'), '40010000'); await waitIdle(30000);"
        $s = Get-State 'billing'
        Check $w 'C4 new CEP in manual mode: re-quoted for the NEW CEP (no reuse)' ((Test-Quoted $s) -and $s.ship -ne $c2Ship -and ($Live -or $s.ship -eq 38.70)) (Show $s)
        Step "jQuery('#billing_state').val('BA').trigger('change'); await waitIdle(20000);"
        $s = Get-State 'billing'
        Check $w 'C4 state corrected: state message cleared' ([string]::IsNullOrEmpty($s.stateMessage)) "stateMsg='$($s.stateMessage)'"

        if (-not $Live) {
        Step "await typeInto(q('billing_postcode'), '69999999'); await waitIdle(30000); jQuery('#billing_state').val('AC').trigger('change'); await waitIdle(20000);"
        $s = Get-State 'billing'
        Check $w 'C5 valid CEP without any carrier quote: no frete, total = subtotal' (Test-Unquoted $s) (Show $s)
        if (-not $Live) { $srv = Invoke-ServerCheck; Check $w 'C5 server refuses delivery order without a quote' ($srv.result -eq 'failure' -and $srv.messages -match 'Nenhum método de entrega') "messages='$($srv.messages)'" }
        }
        Check $w 'C no horizontal overflow' (-not $s.overflowX) ''

        # ================= D. cart calculator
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
        $c = Get-State 'calc_shipping'
        Check $w 'D1 cart: valid CEP quoted' ((Test-Quoted $c)) (Show $c)
        Step $calc.Replace('%CEP%', '00000000')
        $c = Get-State 'calc_shipping'; $posted = Invoke-Js 'String(window.__glCalcPosted)'
        Check $w 'D2 cart: invalid CEP blocked with message, city/state cleared' ($posted -eq 'false' -and $c.message -like 'CEP inválido*' -and $c.city -eq '' -and $c.state -eq '') "posted=$posted msg='$($c.message)' city='$($c.city)' uf='$($c.state)'"
        Save-Shot "$Out\cart-invalid-cep-$w.png" $w
        Step ("window.__glMock['viacep:*'] = 'fail'; window.__glMock['brasilapi:*'] = 'fail';" + $calc.Replace('%CEP%', '01310100'))
        $c = Get-State 'calc_shipping'
        Check $w 'D3 cart: services down, valid CEP still quoted by CEP' ((Test-Quoted $c) -and $c.shippingRow -match '01310-?100') (Show $c)

        Write-Host ('  cleanup: ' + (Set-TestCart 0))
    }
}
finally { Stop-CdpChrome }
$results | ConvertTo-Json -Depth 4 | Out-File -Encoding utf8 "$Out\results.json"
$fail = @($results | Where-Object { -not $_.pass }).Count
Write-Host "`n$($results.Count - $fail)/$($results.Count) checks passed. Results: $Out\results.json"
if ($fail) { exit 1 }
