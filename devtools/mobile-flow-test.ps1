<#
  Mobile purchase-flow test, fresh browser profile per run (no cookies, empty cart). NEVER places an order.
    .\devtools\mobile-flow-test.ps1                                   # local, 390 px, 1 run
    .\devtools\mobile-flow-test.ps1 -Live -Runs 3 -Network slow3g    # production, read-only shopper flow
    .\devtools\mobile-flow-test.ps1 -Widths 320,390,430,768,1440 -Runs 2
  Per run: product page -> tap first available size -> tap "add to cart" -> (overlay check, screenshot) ->
  cart -> "continue to checkout" -> type CEP with real key presses as soon as the field exists (first attempt)
  -> autofill / shipping / totals / payment methods -> empty the cart. Uses real touch taps and key events.
  Also records JS errors and anything left covering the screen (fixed/absolute layer over the centre).
#>
param(
    [int[]]$Widths = @(390),
    [int]$Runs = 1,
    [ValidateSet('none', 'fast3g', 'slow3g')][string]$Network = 'none',
    [string]$Cep = '01310100',
    [string]$ProductPath = '',
    [switch]$Live,
    [switch]$Redirect,           # LOCAL: test grifes-core's optional mobile cart redirect (cookie read by devtools/local/cart-redirect-toggle.php)
    [string]$Site = 'http://localhost:8080',
    [string]$Query = 'local-preview=1',
    [string]$Out = 'C:\devstack\screens\mobile-flow'
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
if ($Live) { $Site = 'https://grifesdeluxo.com'; $Query = '' }
function Get-Url([string]$path) { if ($Query) { "$Site$path$(if ($path -match '\?') { '&' } else { '?' })$Query" } else { "$Site$path" } }
New-Item -ItemType Directory -Force $Out | Out-Null

$errorsJs = @'
window.__glErrs = [];
window.addEventListener('error', e => window.__glErrs.push('error: ' + (e.message || e.type) + ' @ ' + (e.filename || '').split('/').pop() + ':' + (e.lineno || '')), true);
window.addEventListener('unhandledrejection', e => window.__glErrs.push('promise: ' + (e.reason && (e.reason.message || e.reason))));
'@
# What covers the screen centre? Lists fixed/absolute layers bigger than half the viewport that are visible.
$overlayJs = @'
(() => {
  const vw = innerWidth, vh = innerHeight, out = [];
  for (const el of document.querySelectorAll('body *')) {
    const cs = getComputedStyle(el);
    if (!['fixed', 'absolute'].includes(cs.position) || cs.display === 'none' || cs.visibility === 'hidden' || +cs.opacity === 0) continue;
    const r = el.getBoundingClientRect();
    if (r.width * r.height < vw * vh * 0.5 || r.bottom <= 0 || r.top >= vh) continue;
    const bg = cs.backgroundColor;
    if (bg === 'rgba(0, 0, 0, 0)' && cs.backdropFilter === 'none' && el.children.length > 3) continue; // layout wrappers
    out.push((el.id ? '#' + el.id : el.tagName.toLowerCase()) + '.' + [...el.classList].join('.') + ' bg=' + bg + ' op=' + cs.opacity + ' z=' + cs.zIndex);
  }
  const c = document.elementFromPoint(vw / 2, vh / 2);
  return JSON.stringify({ layers: out.slice(0, 6), centre: c ? (c.id ? '#' + c.id : c.tagName.toLowerCase()) + '.' + [...c.classList].slice(0, 3).join('.') : null,
    bodyClass: document.body.className.split(' ').filter(x => /lock|open|modal|pswp|no-scroll/.test(x)).join(' '),
    bodyOverflow: getComputedStyle(document.body).overflow, notices: [...document.querySelectorAll('.woocommerce-message,.woocommerce-error,.woocommerce-info')].map(n => n.textContent.replace(/\s+/g, ' ').trim()).slice(0, 2),
    errors: window.__glErrs || [] });
})()
'@
$checkoutStateJs = @'
(() => {
  const q = id => document.getElementById(id); const t = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : null;
  const v = id => { const e = q(id); if (!e) return null; return e.tagName === 'SELECT' ? (e.value ? e.options[e.selectedIndex].text : '') : e.value; };
  const sel = document.querySelector('#shipping_method input.shipping_method:checked') || document.querySelector('#shipping_method input[type=hidden]');
  const lab = sel ? document.querySelector('label[for="' + sel.id + '"]') : null;
  return JSON.stringify({ cep: v('billing_postcode'), street: v('billing_address_1'), neighbourhood: v('billing_neighborhood'), city: v('billing_city'), state: v('billing_state'),
    msg: t(document.querySelector('#billing_postcode_field .gl-cep-msg')), cepJs: !!window.grifesCep, rates: document.querySelectorAll('#shipping_method li').length,
    ship: lab ? t(lab.querySelector('.amount')) : null, subtotal: t(document.querySelector('#order_review .cart-subtotal td')), total: t(document.querySelector('#order_review .order-total td')),
    payments: [...document.querySelectorAll('.wc_payment_methods > li > label')].map(t), cpf: !!q('billing_cpf'), errors: window.__glErrs || [] });
})()
'@
function Wait-Js([string]$cond, [int]$timeoutSec = 60) {
    $sw = [Diagnostics.Stopwatch]::StartNew()
    while ($sw.Elapsed.TotalSeconds -lt $timeoutSec) { try { if ((Invoke-Js "(() => { try { return !!($cond); } catch (e) { return false; } })()") -eq $true) { return $true } } catch {}; Start-Sleep -Milliseconds 200 }
    return $false
}

# Product: an in-stock variable product (or -ProductPath).
if (-not $ProductPath) {
    $api = if ($Live) { "$Site/wp-json/wc/store/v1/products?per_page=20&type=variable&stock_status=instock" } else { "$Site/wp-json/wc/store/v1/products?per_page=20&type=variable&stock_status=instock" }
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $prods = [Text.Encoding]::UTF8.GetString((Invoke-WebRequest -UseBasicParsing -Uri $api).RawContentStream.ToArray()) | ConvertFrom-Json
    $ProductPath = ([uri](@($prods)[0].permalink)).AbsolutePath
}
$results = New-Object Collections.ArrayList
$runNo = 0
foreach ($w in $Widths) {
    for ($run = 1; $run -le $Runs; $run++) {
        $runNo++
        $tag = "w$w-r$run"
        $res = [ordered]@{ width = $w; run = $run; network = $Network; product = $ProductPath }
        Write-Host "`n=== $tag ($Network) $ProductPath"
        try {
            Start-CdpChrome "C:\devstack\tmp\mobile-flow-$runNo" (9400 + $runNo)     # brand-new profile: no cookies, no cart
            Set-Viewport $w; Add-InitScript $errorsJs; Set-Network $Network
            $t0 = [Diagnostics.Stopwatch]::StartNew()
            Send-Cdp 'Page.navigate' @{ url = (Get-Url $ProductPath) } | Out-Null
            [void](Wait-Ready 'complete' 90); Start-Sleep -Milliseconds 600
            if ($Redirect) { Invoke-Js "document.cookie = 'gl_test_redirect=1; path=/'; 1" | Out-Null }
            # size
            $sizeOk = Invoke-Tap '.gl-swatch:not([disabled])'
            Start-Sleep -Milliseconds 900
            $res.size = if ($sizeOk) { Invoke-Js "(document.querySelector('.gl-swatch[aria-pressed=true]')||{}).textContent || ''" } else { 'no size buttons' }
            $res.addEnabled = Invoke-Js "!document.querySelector('.single_add_to_cart_button').classList.contains('disabled')"
            # add to cart
            $before = Invoke-Js 'location.href + performance.timeOrigin'
            [void](Invoke-Tap '.single_add_to_cart_button')
            $navigated = Wait-Js "(location.href + performance.timeOrigin) !== '$before' && document.readyState === 'complete'" 60
            Start-Sleep -Milliseconds 1500
            $ov = Invoke-Js $overlayJs | ConvertFrom-Json
            $res.afterAdd = [ordered]@{ url = (Invoke-Js 'location.pathname + location.search'); reloaded = $navigated; centre = $ov.centre; layers = $ov.layers; bodyLock = $ov.bodyClass; notice = ($ov.notices -join ' / '); errors = $ov.errors }
            Save-Shot "$Out\$tag-1-after-add.png" $w -Viewport
            Write-Host ("  after add: {0} reloaded={1} centre={2} layers=[{3}] notice='{4}' errors=[{5}]" -f $res.afterAdd.url, $navigated, $ov.centre, ($ov.layers -join '; '), $res.afterAdd.notice, ($ov.errors -join '; '))
            # cart (redirect -> already there; else the notice's "Ir para a sacola", else the header bag)
            $res.redirectedToCart = ((Invoke-Js 'location.pathname') -like '/cart*')
            if (-not $res.redirectedToCart) {
                $toCart = Invoke-Tap '.woocommerce-message a.gl-goto-cart, .woocommerce-message a.wc-forward'
                if (-not $toCart) { $toCart = Invoke-Tap 'a[href*="/cart"]' }
            }
            [void](Wait-Js "location.pathname.indexOf('/cart') === 0 && document.readyState === 'complete'" 60); Start-Sleep -Milliseconds 800
            $ov2 = Invoke-Js $overlayJs | ConvertFrom-Json
            $res.cart = [ordered]@{ url = (Invoke-Js 'location.pathname'); items = (Invoke-Js "document.querySelectorAll('.woocommerce-cart-form .cart_item').length"); centre = $ov2.centre; layers = $ov2.layers }
            Save-Shot "$Out\$tag-2-cart.png" $w -Viewport
            Write-Host ("  cart: items={0} centre={1} layers=[{2}]" -f $res.cart.items, $ov2.centre, ($ov2.layers -join '; '))
            # checkout - type the CEP as soon as the field exists (a fast shopper on a slow phone)
            [void](Invoke-Tap 'a.checkout-button')
            [void](Wait-Js "location.pathname.indexOf('/checkout') === 0 && !!document.getElementById('billing_postcode')" 90)
            Start-Sleep -Milliseconds 300   # a person needs >= ~300 ms to see the field and tap it (the field settles within 15-80 ms)
            $res.checkoutReadyStateAtTyping = Invoke-Js 'document.readyState'
            $res.cepJsLoadedAtTyping = Invoke-Js '!!window.grifesCep'
            [void](Invoke-Tap '#billing_postcode')
            Send-Keys $Cep 90
            $filled = Wait-Js "(document.getElementById('billing_address_1') || {}).value" 25
            [void](Wait-Ready 'complete' 60)
            [void](Wait-Js "!document.querySelector('.blockUI.blockOverlay') && document.querySelectorAll('#shipping_method li, .woocommerce-shipping-totals').length" 40); Start-Sleep -Milliseconds 1500
            $co = Invoke-Js $checkoutStateJs | ConvertFrom-Json
            $sub = ConvertFrom-Brl $co.subtotal; $ship = ConvertFrom-Brl $co.ship; $tot = ConvertFrom-Brl $co.total
            $res.checkout = [ordered]@{ autofillFirstAttempt = [bool]$filled; street = $co.street; city = $co.city; state = $co.state; msg = $co.msg; rates = $co.rates
                ship = $ship; subtotal = $sub; total = $tot; totalOk = ($sub -and $ship -and ($tot -eq $sub + $ship)); payments = ($co.payments -join ', '); cpf = $co.cpf; errors = $co.errors }
            Save-Shot "$Out\$tag-3-checkout.png" $w -Viewport
            Write-Host ("  checkout: typedAt readyState={0} cepJs={1} | autofill={2} '{3}, {4}/{5}' msg='{6}' rates={7} total {8}+{9}={10} ok={11} | pay: {12} | errors=[{13}]" -f $res.checkoutReadyStateAtTyping, $res.cepJsLoadedAtTyping, [bool]$filled, $co.street, $co.city, $co.state, $co.msg, $co.rates, $sub, $ship, $tot, $res.checkout.totalOk, $res.checkout.payments, ($co.errors -join '; '))
            $res.seconds = [math]::Round($t0.Elapsed.TotalSeconds, 1)
            Set-Network 'none'; Write-Host ('  cleanup: ' + (Set-TestCart 0))
        } catch {
            $res.error = $_.Exception.Message; Write-Host "  ERROR: $($_.Exception.Message)" -ForegroundColor Red
        } finally { Stop-CdpChrome }
        [void]$results.Add([pscustomobject]$res)
    }
}
$results | ConvertTo-Json -Depth 6 | Out-File -Encoding utf8 "$Out\results-$(Get-Date -Format yyyyMMdd-HHmmss).json"
