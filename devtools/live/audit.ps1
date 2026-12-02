<#
  READ-ONLY public audit of the live store (what any visitor sees; no login, no admin, no orders).
    .\devtools\live\audit.ps1
  Checks installed code versions (asset ?ver=), intro, boleto wording, cart/checkout layout, privacy text,
  navigation, and – through the public WooCommerce Store API, like a shopper – whether shipping rates
  come back for a real CEP (adds one item to a throw-away cart session; never places an order).
#>
param([string]$Cep = '01310100')
$ErrorActionPreference = 'Stop'
$site = 'https://grifesdeluxo.com'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) site-audit'
function Get-Page([string]$path, $session) {
    $r = Invoke-WebRequest -UseBasicParsing -Uri "$site$path" -UserAgent $ua -WebSession $session -TimeoutSec 60
    return [Text.Encoding]::UTF8.GetString($r.RawContentStream.ToArray())
}
$s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$home_ = Get-Page '/' $s
$ver = { param($h, $pat) $m = [regex]::Match($h, $pat); if ($m.Success) { $m.Groups[1].Value } else { '-' } }
Write-Host '== Code versions (from asset URLs)'
Write-Host ('  grifes-luxe main.css ver = ' + (& $ver $home_ 'grifes-luxe/assets/css/main\.css\?ver=([\d.]+)'))
Write-Host ('  grifes-core cep.js present on home = ' + ($home_ -match 'grifes-core/assets/js/cep\.js'))
Write-Host '== Home'
Write-Host ('  intro markup present = ' + ($home_ -match 'id="gl-splash"'))
Write-Host ('  "boleto" mentions = ' + ([regex]::Matches($home_, '(?i)boleto')).Count)
Write-Host ('  coming-soon page = ' + ($home_ -match '(?i)coming-soon|woocommerce-coming-soon'))
$nav = [regex]::Matches($home_, '<a[^>]+class="[^"]*gl-side__link[^"]*"[^>]*>(?:\s*<[^>]+>)*\s*([^<]+)') | ForEach-Object { $_.Groups[1].Value.Trim() } | Where-Object { $_ } | Select-Object -Unique
Write-Host ('  side navigation: ' + ($nav -join ' | '))

Write-Host '== Store API cart test (throw-away session, no order)'
$nonceResp = Invoke-WebRequest -UseBasicParsing -Uri "$site/wp-json/wc/store/v1/cart" -UserAgent $ua -WebSession $s -TimeoutSec 60
$nonce = $nonceResp.Headers['Nonce']; if (-not $nonce) { $nonce = $nonceResp.Headers['X-WC-Store-API-Nonce'] }
$prods = [Text.Encoding]::UTF8.GetString((Invoke-WebRequest -UseBasicParsing -Uri "$site/wp-json/wc/store/v1/products?per_page=20&stock_status=instock" -UserAgent $ua -WebSession $s).RawContentStream.ToArray()) | ConvertFrom-Json
$p = $prods | Where-Object { $_.is_purchasable -and $_.is_in_stock } | Select-Object -First 1
$body = @{ id = $p.id; quantity = 1 }
if ($p.type -eq 'variable') {
    $v = $p.variations | Select-Object -First 1
    $body = @{ id = $v.id; quantity = 1 }
}
$h = @{ Nonce = $nonce }
function Post-Store([string]$path, $obj) {
    $r = Invoke-WebRequest -UseBasicParsing -Uri "$site/wp-json/wc/store/v1$path" -Method POST -Headers $h -UserAgent $ua -WebSession $s `
        -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -InputObject $obj -Compress))) -TimeoutSec 90
    return [Text.Encoding]::UTF8.GetString($r.RawContentStream.ToArray()) | ConvertFrom-Json
}
$cart = Post-Store '/cart/add-item' $body
Write-Host "  added: $($p.name) (id $($body.id))"
$cart = Post-Store '/cart/update-customer' @{ shipping_address = @{ country = 'BR'; postcode = $Cep; state = 'SP'; city = 'São Paulo'; address_1 = 'Avenida Paulista' } }
$rates = @($cart.shipping_rates | ForEach-Object { $_.shipping_rates } )
Write-Host "  needs_shipping=$($cart.needs_shipping)  rates for CEP ${Cep}: $($rates.Count)"
$rates | ForEach-Object { Write-Host ("    - {0}: R$ {1}" -f $_.name, ([decimal]$_.price / [math]::Pow(10, $_.currency_minor_unit))) }
Write-Host ("  totals: items R$ {0}  shipping R$ {1}  total R$ {2}" -f ([decimal]$cart.totals.total_items / 100), ([decimal]$cart.totals.total_shipping / 100), ([decimal]$cart.totals.total_price / 100))
$gw = @($cart.payment_methods)
Write-Host ('  payment methods offered: ' + ($gw -join ', '))

Write-Host '== Cart / checkout pages (with the item in the cart)'
$cartHtml = Get-Page '/cart/' $s
$coHtml = Get-Page '/checkout/' $s
Write-Host ('  cart layout     = ' + $(if ($cartHtml -match 'wp-block-woocommerce-cart') { 'BLOCK' } elseif ($cartHtml -match 'woocommerce-cart-form') { 'classic' } else { 'unknown' }))
Write-Host ('  checkout layout = ' + $(if ($coHtml -match 'wp-block-woocommerce-checkout') { 'BLOCK' } elseif ($coHtml -match 'woocommerce-checkout') { 'classic' } else { 'unknown' }))
Write-Host ('  CPF field       = ' + ($coHtml -match 'billing_cpf'))
Write-Host ('  cep.js loaded   = ' + ($coHtml -match 'grifes-core/assets/js/cep\.js'))
Write-Host ('  English privacy text = ' + ($coHtml -match 'Your personal data will be used'))
Post-Store '/cart/remove-item' @{ key = $cart.items[0].key } | Out-Null
Write-Host '  test cart emptied.'
