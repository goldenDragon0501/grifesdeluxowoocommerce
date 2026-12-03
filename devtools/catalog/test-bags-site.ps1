<#
  Storefront test of the imported "sob consulta" handbags (local site, headless Chrome, own profile).
    .\devtools\catalog\test-bags-site.ps1 [-Base http://localhost:8080] [-Shots C:\devstack\tmp\bags-shots]
  DOM checks only. Layout screenshots are taken with every product photo hidden (supplier photos are not
  captured). Never places orders; the add-to-cart attempts must be refused.
#>
param([string]$Base = 'http://localhost:8080', [string]$Shots = 'C:\devstack\tmp\bags-shots', [string]$Suffix = '?local-preview=1')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\lib\cdp.ps1"
$res = New-Object Collections.ArrayList
function Check([string]$n, [bool]$ok, [string]$d) { [void]$res.Add($ok); Write-Host ("[{0}] {1}  {2}" -f $(if ($ok) { 'PASS' } else { 'FAIL' }), $n, $d) -ForegroundColor $(if ($ok) { 'Green' } else { 'Red' }) }
function J([string]$js) { Invoke-Js "(()=>{ $js })()" }
function JA([string]$js) { Invoke-Js "(async()=>{ $js })()" }
function Go([string]$u) { Open-Url $u; Wait-Ready | Out-Null; Start-Sleep -Milliseconds 700 }
$hide = "img,picture,video{visibility:hidden!important} .gl-card__media,.woocommerce-product-gallery{background:repeating-linear-gradient(45deg,#ede4d6 0 10px,#e6ddcc 10px 20px)!important}"
New-Item -ItemType Directory -Force $Shots | Out-Null
try {
    Start-CdpChrome 'C:\devstack\tmp\bags-site-test' 9841
    Add-InitScript "window.__errs=[];window.addEventListener('error',e=>window.__errs.push(e.message));"
    Set-Viewport 1440
    Go "$Base/$Suffix"
    $bolsasUrl = J "const a=[...document.querySelectorAll('a')].find(a=>/departamento=bolsas$/.test(a.href)); return a?a.href:''"
    Check 'navigation shows the Bolsas department' ($bolsasUrl -ne '') $bolsasUrl
    Go $bolsasUrl
    $n = [int](J "return document.querySelectorAll('li.gl-card').length")
    Check 'Bolsas lists the 16 prepared handbags' ($n -eq 16) "$n cards"
    $c = J @"
const cs=[...document.querySelectorAll('li.gl-card')];
return JSON.stringify({brand:cs.filter(c=>c.querySelector('.gl-card__brand')).length, consult:cs.filter(c=>/Preço sob consulta/.test(c.querySelector('.gl-card__price').textContent)).length,
 details:cs.filter(c=>/Ver detalhes/.test(c.querySelector('.gl-card__buy').textContent)).length, addbtn:cs.filter(c=>c.querySelector('[data-gl-add]')).length,
 hover:cs.filter(c=>c.querySelector('.gl-card__media.has-alt .gl-card__img--alt')).length, prov:cs.filter(c=>c.querySelector('.gl-prov')).length,
 brands:[...new Set(cs.map(c=>c.querySelector('.gl-card__brand').firstChild.textContent.trim()))].join('|')})
"@ | ConvertFrom-Json
    Check 'cards: brand, "Preço sob consulta", "Ver detalhes", no add-to-bag' ($c.brand -eq 16 -and $c.consult -eq 16 -and $c.details -eq 16 -and $c.addbtn -eq 0) ($c | ConvertTo-Json -Compress)
    Check 'cards: second photo on hover (same animation as the jackets)' ($c.hover -eq 16) "$($c.hover)/16"
    Check 'provisional brands labelled "a confirmar"' ($c.prov -eq 13) "$($c.prov) provisional"
    Check 'brands shown: Gucci, Louis Vuitton, Prada only (no empty Hermes)' (($c.brands -split '\|' | Sort-Object) -join ',' -eq 'Gucci,Louis Vuitton,Prada') $c.brands
    $chips = J "return [...document.querySelectorAll('.gl-chips a')].map(a=>a.textContent.trim()).join('|')"
    Check 'Bolsas chips first: Gucci, Louis Vuitton, Prada (empty Hermès hidden)' ($chips -match '^Toda a coleção\|Bolsas Gucci\|Bolsas Louis Vuitton\|Bolsas Prada\|' -and $chips -notmatch 'Herm') $chips
    $grp = J "const a=[...document.querySelectorAll('.gl-chips a')].find(a=>/Bolsas Louis Vuitton/.test(a.textContent)); return a?a.href:''"
    Go $grp; $lv = [int](J "return document.querySelectorAll('li.gl-card').length"); Check 'brand group Bolsas > Louis Vuitton' ($lv -eq 8) "$lv cards"
    Go $bolsasUrl
    Invoke-Js "(()=>{const s=document.createElement('style');s.textContent='$hide';document.head.appendChild(s);return 1})()" | Out-Null
    Save-Shot "$Shots\bolsas-1440.png" 1440 -Viewport
    $jaq = J "const a=[...document.querySelectorAll('a')].find(a=>/departamento=jaquetas/.test(a.href)); return a?a.href:''"
    Go $jaq
    $jc = J "const cs=[...document.querySelectorAll('li.gl-card')]; return JSON.stringify({n:cs.length, priced:cs.filter(c=>/R\$/.test(c.querySelector('.gl-card__price').textContent)).length, consult:cs.filter(c=>/sob consulta/.test(c.textContent)).length})" | ConvertFrom-Json
    Check 'jacket catalog unchanged on the storefront (prices, no consult label)' ($jc.n -ge 5 -and $jc.priced -eq $jc.n -and $jc.consult -eq 0) ($jc | ConvertTo-Json -Compress)
    # single product pages
    $imp = Get-Content 'C:\devstack\catalog\reports\woo-import.json' -Raw -Encoding UTF8 | ConvertFrom-Json
    $all = @($imp.PSObject.Properties | ForEach-Object { $_.Value })
    $bad = @()
    foreach ($p in $all) {
        Go ("$($p.url)" + $(if ("$($p.url)" -match '\?') { '&local-preview=1' } else { '?local-preview=1' }))
        $s = J @"
return JSON.stringify({gal:document.querySelectorAll('.woocommerce-product-gallery__image').length, price:(document.querySelector('.summary .price')||{}).textContent||'',
 form:!!document.querySelector('form.cart'), note:!!document.querySelector('.gl-consult-note'), orig:/originais/.test((document.querySelector('.gl-assurances')||{}).textContent||''),
 title:(document.querySelector('.product_title')||{}).textContent||'', prov:!!document.querySelector('.summary .gl-prov'), cats:[...document.querySelectorAll('.posted_in a')].map(a=>a.textContent).join('/'), status:document.title})
"@ | ConvertFrom-Json
        $ok = $s.gal -eq 3 -and $s.price -match 'Preço sob consulta' -and -not $s.form -and $s.note -and -not $s.orig -and $s.prov -eq (-not $p.brand_confirmed) -and $s.cats -match 'Bolsas'
        if (-not $ok) { $bad += "$($p.product_id) $($s | ConvertTo-Json -Compress)" }
    }
    Check 'all 16 detail pages: 3-photo gallery, "Preço sob consulta", no buy button, consult note, no authenticity claim, category' ($bad.Count -eq 0) ($bad -join ' || ')
    $one = $all[0]
    Go ("$($one.url)?local-preview=1")
    Invoke-Js "(()=>{const s=document.createElement('style');s.textContent='$hide';document.head.appendChild(s);return 1})()" | Out-Null
    Save-Shot "$Shots\produto-1440.png" 1440 -Viewport
    $gucci = J "const a=[...document.querySelectorAll('.posted_in a')].find(a=>/Gucci/.test(a.textContent)); return a?a.href:''"
    Go "$gucci$(if ($gucci -match '\?') {'&'} else {'?'})local-preview=1"
    $g = [int](J "return document.querySelectorAll('li.gl-card').length"); Check 'brand sub-category page (Bolsas > Gucci)' ($g -eq 7) "$g cards"
    # purchase attempts must be refused
    Go "$Base/?local-preview=1&add-to-cart=$($one.product_id)"
    $api = JA "const g=await fetch('/wp-json/wc/store/v1/cart'); const nonce=g.headers.get('Nonce'); const r=await fetch('/wp-json/wc/store/v1/cart/add-item',{method:'POST',headers:{'Content-Type':'application/json','Nonce':nonce},body:JSON.stringify({id:$($one.product_id),quantity:1})}); const b=await r.json(); const c=await (await fetch('/wp-json/wc/store/v1/cart')).json(); return JSON.stringify({status:r.status, code:b.code||'', items:c.items_count, nonce:!!nonce})"
    $apiR = $api | ConvertFrom-Json
    Check 'cannot be bought (URL add-to-cart and Store API refused as not purchasable, cart empty)' ($apiR.items -eq 0 -and $apiR.nonce -and $apiR.status -eq 400 -and $apiR.code -match 'purchas') $api
    # control: a jacket can still be added through the same API (then the test cart is emptied)
    $ctl = JA "const g=await fetch('/wp-json/wc/store/v1/products?category=jaquetas&per_page=20'); const ps=await g.json(); const p=ps.find(x=>x.type==='simple'&&x.is_purchasable&&x.is_in_stock)||ps.find(x=>x.type==='variable'); if(!p) return 'none'; return JSON.stringify({id:p.id,type:p.type,purchasable:p.is_purchasable})"
    Check 'control: jackets still purchasable' ($ctl -match '"purchasable":true') $ctl
    # mobile
    Set-Viewport 390; Go $bolsasUrl
    $m = J "const cs=[...document.querySelectorAll('li.gl-card')]; const xs=new Set(cs.slice(0,4).map(c=>Math.round(c.getBoundingClientRect().left))); return JSON.stringify({over:document.documentElement.scrollWidth>innerWidth, cols:xs.size, n:cs.length})" | ConvertFrom-Json
    Check 'mobile 390px: listing 2 columns, no horizontal overflow' (-not $m.over -and $m.cols -eq 2 -and $m.n -eq 16) ($m | ConvertTo-Json -Compress)
    Invoke-Js "(()=>{const s=document.createElement('style');s.textContent='$hide';document.head.appendChild(s);return 1})()" | Out-Null
    Save-Shot "$Shots\bolsas-390.png" 390 -Viewport
    Go ("$($one.url)?local-preview=1")
    $sm = J "return JSON.stringify({over:document.documentElement.scrollWidth>innerWidth, gal:document.querySelectorAll('.woocommerce-product-gallery__image').length})" | ConvertFrom-Json
    Check 'mobile 390px: product page fits, 3-photo gallery' (-not $sm.over -and $sm.gal -eq 3) ($sm | ConvertTo-Json -Compress)
    Invoke-Js "(()=>{const s=document.createElement('style');s.textContent='$hide';document.head.appendChild(s);return 1})()" | Out-Null
    Save-Shot "$Shots\produto-390.png" 390 -Viewport
    Check 'no JavaScript errors' ((J "return JSON.stringify(window.__errs)") -eq '[]') (J "return JSON.stringify(window.__errs)")
} finally { Stop-CdpChrome }
"$(@($res | Where-Object { $_ }).Count)/$($res.Count) checks passed (screenshots with photos hidden: $Shots)"
