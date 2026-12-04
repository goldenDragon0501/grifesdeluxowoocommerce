<#
  Interaction checks on phones/tablet (LOCAL by default; -Live is read-only): navigation drawer open / close by
  button, Escape and backdrop tap (no scroll lock left behind), favourites drawer, product gallery swipe and the
  fullscreen photo viewer (open + close). Real touch events on phone widths.
    .\devtools\ui-interaction-test.ps1                    # 320, 390, 768
    .\devtools\ui-interaction-test.ps1 -Live -Widths 390
#>
param([int[]]$Widths = @(320, 390, 768), [switch]$Live, [string]$ProductPath = '/product/jaqueta-feminina-gola-pelo-natural-caramelo/')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\lib\cdp.ps1"
$Site = if ($Live) { 'https://grifesdeluxo.com' } else { 'http://localhost:8080' }
$Query = if ($Live) { '' } else { 'local-preview=1&local-prod=1' }
function Get-Url([string]$p) { if ($Query) { "$Site$p$(if ($p -match '\?') { '&' } else { '?' })$Query" } else { "$Site$p" } }
$pass = 0; $fail = 0
function Test-Step([string]$name, [bool]$ok, [string]$detail = '') { if ($ok) { $script:pass++; Write-Host "  PASS $name $detail" } else { $script:fail++; Write-Host "  FAIL $name $detail" -ForegroundColor Red } }
function Get-Layer([string]$id) { (Invoke-Js "(() => { const e = document.getElementById('$id'); if (!e) return 'none'; const r = e.getBoundingClientRect(); const cs = getComputedStyle(e); return JSON.stringify({ open: e.classList.contains('is-open'), onscreen: cs.visibility !== 'hidden' && !e.hidden && r.right > 10 && r.left < innerWidth - 10, lock: getComputedStyle(document.body).overflowY + '/' + getComputedStyle(document.documentElement).overflowY, centre: (document.elementFromPoint(innerWidth/2, innerHeight/2) || {}).className || '' }); })()") | ConvertFrom-Json }
function Send-Swipe([int]$y, [int]$x0, [int]$x1) {
    Send-Cdp 'Input.dispatchTouchEvent' @{ type = 'touchStart'; touchPoints = @(@{ x = $x0; y = $y }) } | Out-Null
    foreach ($k in 1..6) { Send-Cdp 'Input.dispatchTouchEvent' @{ type = 'touchMove'; touchPoints = @(@{ x = [int]($x0 + ($x1 - $x0) * $k / 6); y = $y }) } | Out-Null; Start-Sleep -Milliseconds 25 }
    Send-Cdp 'Input.dispatchTouchEvent' @{ type = 'touchEnd'; touchPoints = @() } | Out-Null
}
$n = 0
foreach ($w in $Widths) {
    $n++; Write-Host "`n=== $w px"
    Start-CdpChrome "C:\devstack\tmp\ui-test-$w-$([Environment]::TickCount)" (9600 + $n)
    try {
        Set-Viewport $w
        Open-Url (Get-Url '/')
        if ($w -lt 1024) {
            [void](Invoke-Tap '.gl-header__burger'); Start-Sleep -Milliseconds 700
            $s = Get-Layer 'gl-side'; Test-Step 'menu opens' ($s.open -and $s.onscreen)
            [void](Invoke-Tap '.gl-side__close'); Start-Sleep -Milliseconds 700
            $s = Get-Layer 'gl-side'; Test-Step 'menu closes (X)' (-not $s.open -and $s.lock -notmatch '^hidden|/hidden') "lock=$($s.lock)"
            [void](Invoke-Tap '.gl-header__burger'); Start-Sleep -Milliseconds 700
            Send-Cdp 'Input.dispatchKeyEvent' @{ type = 'keyDown'; key = 'Escape'; code = 'Escape'; windowsVirtualKeyCode = 27 } | Out-Null
            Send-Cdp 'Input.dispatchKeyEvent' @{ type = 'keyUp'; key = 'Escape'; code = 'Escape'; windowsVirtualKeyCode = 27 } | Out-Null
            Start-Sleep -Milliseconds 700
            $s = Get-Layer 'gl-side'; Test-Step 'menu closes (Escape)' (-not $s.open)
            [void](Invoke-Tap '.gl-header__burger'); Start-Sleep -Milliseconds 700
            # tap the visible backdrop strip to the right of the drawer
            $pt = @(@{ x = $w - 12; y = 400 })
            Send-Cdp 'Input.dispatchTouchEvent' @{ type = 'touchStart'; touchPoints = $pt } | Out-Null; Start-Sleep -Milliseconds 60
            Send-Cdp 'Input.dispatchTouchEvent' @{ type = 'touchEnd'; touchPoints = @() } | Out-Null
            Start-Sleep -Milliseconds 800
            $s = Get-Layer 'gl-side'; Test-Step 'menu closes (backdrop tap), page scrollable, nothing covering' (-not $s.open -and $s.lock -notmatch '^hidden|/hidden' -and $s.centre -notmatch 'backdrop') "lock=$($s.lock) centre=$($s.centre)"
        }
        [void](Invoke-Tap '.gl-action--favs'); Start-Sleep -Milliseconds 700
        $s = Get-Layer 'gl-favs'; Test-Step 'favourites opens' ($s.open)
        [void](Invoke-Tap '#gl-favs .gl-favs__head [data-gl-close]'); Start-Sleep -Milliseconds 700
        $s = Get-Layer 'gl-favs'; Test-Step 'favourites closes, nothing covering' (-not $s.open -and $s.centre -notmatch 'backdrop') "centre=$($s.centre)"

        Open-Url (Get-Url $ProductPath)
        $g = (Invoke-Js "(() => { const v = document.querySelector('.woocommerce-product-gallery .flex-viewport') || document.querySelector('.woocommerce-product-gallery'); v.scrollIntoView({block:'center', behavior:'instant'}); const r = v.getBoundingClientRect(); return JSON.stringify({ y: Math.round(r.top + r.height/2), l: Math.round(r.left), r: Math.round(r.right), slides: document.querySelectorAll('.woocommerce-product-gallery__image').length, active: [...document.querySelectorAll('.flex-control-thumbs img')].findIndex(i => i.classList.contains('flex-active')) }); })()") | ConvertFrom-Json
        Start-Sleep -Milliseconds 400
        if ($w -lt 768) {
            Send-Swipe $g.y ($g.r - 40) ($g.l + 40); Start-Sleep -Milliseconds 1200
            $a = Invoke-Js "[...document.querySelectorAll('.flex-control-thumbs img')].findIndex(i => i.classList.contains('flex-active'))"
            Test-Step 'gallery swipe -> next photo' ($a -eq $g.active + 1) "($($g.slides) photos, $($g.active) -> $a)"
        } else {
            [void](Invoke-Js "(() => { document.querySelector('.flex-direction-nav .flex-next').click(); return 1; })()"); Start-Sleep -Milliseconds 1200
            $a = Invoke-Js "[...document.querySelectorAll('.flex-control-thumbs img')].findIndex(i => i.classList.contains('flex-active'))"
            Test-Step 'gallery next arrow -> next photo' ($a -eq $g.active + 1) "($($g.slides) photos, $($g.active) -> $a)"
        }
        $img2 = 0; for ($k = 0; $k -lt 30 -and $img2 -le 0; $k++) { Start-Sleep -Milliseconds 500; $img2 = Invoke-Js "(() => { const i = document.querySelectorAll('.woocommerce-product-gallery__image img')[$a]; return i && i.complete ? i.naturalWidth : 0; })()" }
        Test-Step 'next photo actually loaded (lazy loading works in the slider)' ($img2 -gt 0) "(width $img2)"
        $lazy = Invoke-Js "[...document.querySelectorAll('.woocommerce-product-gallery__image img')].map(i => i.loading || 'auto').join(',')"
        Write-Host "    gallery img loading: $lazy"
        [void](Invoke-Tap '.woocommerce-product-gallery__trigger'); Start-Sleep -Milliseconds 1500
        $open = Invoke-Js "!!document.querySelector('.pswp.pswp--open')"
        $big = 0; for ($k = 0; $k -lt 40 -and $big -le 0; $k++) { Start-Sleep -Milliseconds 500; $big = Invoke-Js "(() => { const i = [...document.querySelectorAll('.pswp__img')].find(x => x.getBoundingClientRect().width > 100 && x.complete && x.naturalWidth); return i ? i.naturalWidth : 0; })()" }
        Test-Step 'fullscreen viewer opens with the photo' ($open -and $big -gt 0) "(natural width $big px)"
        Send-Cdp 'Input.dispatchKeyEvent' @{ type = 'keyDown'; key = 'Escape'; code = 'Escape'; windowsVirtualKeyCode = 27 } | Out-Null
        Send-Cdp 'Input.dispatchKeyEvent' @{ type = 'keyUp'; key = 'Escape'; code = 'Escape'; windowsVirtualKeyCode = 27 } | Out-Null
        Start-Sleep -Milliseconds 1200
        $closed = Invoke-Js "!document.querySelector('.pswp.pswp--open') && getComputedStyle(document.body).overflow !== 'hidden'"
        Test-Step 'fullscreen viewer closes, page usable' $closed
    } catch { $fail++; Write-Host "  FAIL exception: $($_.Exception.Message)" -ForegroundColor Red }
    finally { Stop-CdpChrome }
}
Write-Host "`nRESULT: $pass passed, $fail failed"
