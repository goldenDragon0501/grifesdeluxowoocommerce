<#
  Cart journey from a fresh browser (LOCAL; never places an order):
  category page -> card "Adicionar à sacola" -> size picker -> (phone: straight to the sacola) -> quantity 2 ->
  "Atualizar" -> totals doubled -> "Calcular frete" with a CEP -> rates -> remove item -> empty-cart page with
  "Voltar para a loja". Real touch taps on phones. Also records JS errors and blocking layers.
    .\devtools\cart-journey-test.ps1                       # 390 px
    .\devtools\cart-journey-test.ps1 -Widths 320,390,768,1440
#>
param([switch]$NoQuickAddRedirect,   # theme < 1.4.0: card quick add shows the toast on phones too
      [int[]]$Widths = @(390), [string]$Cep = '01310100', [string]$Site = 'http://localhost:8080', [string]$Query = 'local-preview=1&local-prod=1')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
function Get-Url([string]$path) { "$Site$path$(if ($path -match '\?') { '&' } else { '?' })$Query" }
function Wait-Js([string]$cond, [int]$timeoutSec = 60) {
    $sw = [Diagnostics.Stopwatch]::StartNew()
    while ($sw.Elapsed.TotalSeconds -lt $timeoutSec) { try { if ((Invoke-Js "(() => { try { return !!($cond); } catch (e) { return false; } })()") -eq $true) { return $true } } catch {}; Start-Sleep -Milliseconds 250 }
    return $false
}
function Invoke-Press([string]$sel, [bool]$touch) { if ($touch) { return Invoke-Tap $sel } ; return (Invoke-Js "(() => { const e = document.querySelector('$sel'); if (!e) return false; e.scrollIntoView({block:'center'}); e.click(); return true; })()") }
$errJs = "window.__glErrs = []; window.addEventListener('error', e => { if (e.target && e.target !== window && e.target.tagName) return; window.__glErrs.push(e.message) }, true);"
$stateJs = @'
(() => { const t = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : null;
  const c = document.elementFromPoint(innerWidth / 2, innerHeight / 2);
  return JSON.stringify({ path: location.pathname, items: document.querySelectorAll('.woocommerce-cart-form .cart_item').length,
    qty: (document.querySelector('.woocommerce-cart-form .qty') || {}).value || null, subtotal: t(document.querySelector('.cart_totals .cart-subtotal td')),
    total: t(document.querySelector('.cart_totals .order-total td')), rates: document.querySelectorAll('.cart_totals #shipping_method li').length,
    empty: !!document.querySelector('.cart-empty, .wc-empty-cart-message'), back: t(document.querySelector('.return-to-shop a')),
    count: t(document.querySelector('.gl-cart-count')), centre: c ? c.tagName.toLowerCase() + '.' + [...c.classList].slice(0, 2).join('.') : null,
    lock: getComputedStyle(document.body).overflow, errors: window.__glErrs || [] }); })()
'@
$pass = 0; $fail = 0
function Test-Step([string]$name, [bool]$ok, [string]$detail = '') { if ($ok) { $script:pass++; Write-Host "  PASS $name $detail" } else { $script:fail++; Write-Host "  FAIL $name $detail" -ForegroundColor Red } }
$i = 0
foreach ($w in $Widths) {
    $i++; $touch = $w -lt 768
    Write-Host "`n=== $w px"
    Start-CdpChrome "C:\devstack\tmp\cart-journey-$w-$([Environment]::TickCount)" (9500 + $i)
    try {
        Set-Viewport $w; Add-InitScript $errJs
        Open-Url (Get-Url '/product-category/jaquetas-masculinas/')
        $sel = '.gl-card [data-gl-add]'
        Test-Step 'card add button' ([bool](Invoke-Press $sel $touch))
        Start-Sleep -Milliseconds 700
        $opt = Wait-Js "document.querySelector('.gl-qa .gl-qa__opt:not([disabled])')" 10
        Test-Step 'size picker opens' $opt
        $before = Invoke-Js 'location.pathname'
        [void](Invoke-Press '.gl-qa .gl-qa__opt:not([disabled])' $touch)
        if ($touch -and -not $NoQuickAddRedirect) {
            $went = Wait-Js "location.pathname.indexOf('/cart') === 0 && document.readyState === 'complete'" 40
            Test-Step 'phone: goes to the sacola after quick add' $went
        } else {
            $toast = Wait-Js "document.querySelector('.gl-toast.is-visible a')" 20
            Test-Step 'desktop: toast with Ver sacola (stays on page)' ($toast -and (Invoke-Js 'location.pathname') -eq $before)
            Open-Url (Get-Url '/cart/')
        }
        Start-Sleep -Seconds 1
        $s = (Invoke-Js $stateJs) | ConvertFrom-Json
        Test-Step 'cart has 1 item, qty 1' ($s.items -eq 1 -and $s.qty -eq '1') "($($s.subtotal))"
        Test-Step 'no blocking layer / scroll lock' ($s.lock -ne 'hidden' -and $s.centre -notmatch 'backdrop|overlay|blockUI')
        $sub1 = ConvertFrom-Brl $s.subtotal
        # quantity 2 + update
        Invoke-Js "(() => { const q = document.querySelector('.woocommerce-cart-form .qty'); q.value = 2; q.dispatchEvent(new Event('change', { bubbles: true })); return 1; })()" | Out-Null
        Start-Sleep -Milliseconds 400
        [void](Invoke-Press 'button[name=update_cart]' $touch)
        [void](Wait-Js "document.querySelector('.woocommerce-cart-form .qty') && document.querySelector('.woocommerce-cart-form .qty').value === '2' && !document.querySelector('.blockUI')" 40)
        Start-Sleep -Seconds 1
        $s = (Invoke-Js $stateJs) | ConvertFrom-Json
        Test-Step 'quantity 2 -> subtotal doubled' ((ConvertFrom-Brl $s.subtotal) -eq 2 * $sub1) "($($s.subtotal))"
        # shipping calculator
        $hasCalc = Invoke-Js "!!document.querySelector('.shipping-calculator-button')"
        if ($hasCalc) {
            [void](Invoke-Press '.shipping-calculator-button' $touch); Start-Sleep -Milliseconds 800
            Invoke-Js "(() => { const f = document.getElementById('calc_shipping_postcode'); f.focus(); f.value = ''; return 1; })()" | Out-Null
            Send-Keys $Cep 60
            Start-Sleep -Milliseconds 1500
            [void](Invoke-Press 'button[name=calc_shipping]' $touch)
            [void](Wait-Js "document.querySelectorAll('.cart_totals #shipping_method li').length > 0 && !document.querySelector('.blockUI')" 60)
            Start-Sleep -Seconds 1
        }
        $s = (Invoke-Js $stateJs) | ConvertFrom-Json
        Test-Step 'cart shipping rates for CEP' ($s.rates -gt 0) "(rates=$($s.rates), total $($s.total))"
        Test-Step 'total = subtotal + frete' ((ConvertFrom-Brl $s.total) -gt (ConvertFrom-Brl $s.subtotal))
        Save-Shot "C:\devstack\screens\cart-journey-$w.png" $w | Out-Null
        # remove
        [void](Invoke-Press '.woocommerce-cart-form a.remove' $touch)
        [void](Wait-Js "document.querySelector('.cart-empty, .wc-empty-cart-message')" 40)
        Start-Sleep -Seconds 1
        $s = (Invoke-Js $stateJs) | ConvertFrom-Json
        Test-Step 'remove -> empty cart message' $s.empty
        Test-Step 'continue shopping link' ([bool]$s.back) "('$($s.back)')"
        Test-Step 'no JS errors' ($s.errors.Count -eq 0) ($s.errors -join '; ')
        Save-Shot "C:\devstack\screens\cart-journey-$w-empty.png" $w -Viewport | Out-Null
    } catch { $fail++; Write-Host "  FAIL exception: $($_.Exception.Message)" -ForegroundColor Red }
    finally { try { Set-TestCart 0 | Out-Null } catch {}; Stop-CdpChrome }
}
Write-Host "`nRESULT: $pass passed, $fail failed"
