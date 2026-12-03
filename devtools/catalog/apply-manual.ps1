<#
  Writes the products built by hand in the review workstation into C:\devstack\catalog\priority-40\Manual\.
    .\devtools\catalog\apply-manual.ps1                      # newest priority40-manual*.json in Downloads
    .\devtools\catalog\apply-manual.ps1 -Json <path>
  Layout: Manual\<Aprovados|Rascunhos|Rejeitados>\<Marca>\<ID>\01-frente.jpg, 02-lateral-verso.jpg,
  03-detalhe-interior.jpg (hard links to raw\images - originals never modified) + product.json.
  Every photo's SHA-256 is checked against the original before linking. Manual\ is rebuilt on each run
  (it only contains links/json written here). Nothing else is touched.
#>
param([string]$Json = '', [string]$Root = 'C:\devstack\catalog')
$ErrorActionPreference = 'Stop'
if (-not $Json) {
    $dl = (New-Object -ComObject Shell.Application).NameSpace('shell:Downloads').Self.Path
    $Json = (Get-ChildItem $dl -Filter 'priority40-manual*.json' | Sort-Object LastWriteTime -Descending | Select-Object -First 1).FullName
    if (-not $Json) { throw "No priority40-manual*.json in $dl - use 'Salvar em priority-40' in the workstation first." }
}
$data = Get-Content $Json -Raw -Encoding UTF8 | ConvertFrom-Json
$manual = Join-Path $Root 'priority-40\Manual'
if (Test-Path $manual) { Get-ChildItem $manual -Recurse -File | Remove-Item -Force; Get-ChildItem $manual -Recurse -Directory | Sort-Object FullName -Descending | Remove-Item -Force }
$folderStatus = @{ 'aprovado' = 'Aprovados'; 'rascunho' = 'Rascunhos'; 'rejeitado' = 'Rejeitados' }
$folderBrand = @{ 'Gucci' = 'Gucci'; 'Louis Vuitton' = 'Louis-Vuitton'; 'Prada' = 'Prada'; 'Hermès' = 'Hermes' }
$n = 0; $links = 0; $problems = @()
foreach ($p in $data.products) {
    $bf = if ($folderBrand.ContainsKey($p.brand)) { $folderBrand[$p.brand] } else { 'Outra-indefinida' }
    $d = Join-Path $manual (Join-Path $folderStatus[$p.status] (Join-Path $bf $p.id)); New-Item -ItemType Directory -Force $d | Out-Null
    $photos = @()
    foreach ($ph in @($p.photos)) {
        if (-not $ph) { continue }
        $src = Join-Path $Root "raw\images\$($ph.file)"
        if (-not (Test-Path -LiteralPath $src)) { $problems += "$($p.id): missing $($ph.file)"; continue }
        if ((Get-FileHash -LiteralPath $src -Algorithm SHA256).Hash -ne $ph.sha256) { $problems += "$($p.id): SHA-256 mismatch $($ph.file)"; continue }
        New-Item -ItemType HardLink -Path (Join-Path $d "$($ph.slot).jpg") -Target $src | Out-Null; $links++
        $photos += [pscustomobject]@{ slot = $ph.slot; image_id = $ph.image_id; original_file = $ph.file; original_path = $src; sha256 = $ph.sha256; published = $ph.published; post = $ph.post
            ai_suggested_similarity = $ph.ai_suggested_similarity; selection = $(if ($null -ne $ph.ai_suggested_similarity) { 'sugerida pela IA (confirmar)' } else { 'escolhida na revisão' }) }
    }
    $missing = @('01-frente', '02-lateral-verso', '03-detalhe-interior') | Where-Object { $photos.slot -notcontains $_ }
    $cat = if ($p.category) { $p.category } else { 'Bolsas' }
    [pscustomobject][ordered]@{ product_id = $p.id; name = $p.name; brand = $p.brand; brand_evidence = $p.brand_evidence; model = $p.model; model_note = 'informado manualmente; vazio = não confirmado'; colour = $p.colour
        description = $p.description; featured_photo = $p.featured_photo; featured_slot = $p.featured_slot; same_bag_check = $p.same_bag_check; alerts = @($p.alerts); origin = $p.origin
        category = $cat; status = $p.status; review_checklist = $p.checks; photos = $photos; missing_photos = @($missing); complete = (@($missing).Count -eq 0)
        supplier = $p.supplier; stock = $p.stock; price = $p.price; authenticity = $p.authenticity; notes = $p.notes; source_export = (Split-Path $Json -Leaf)
    } | ConvertTo-Json -Depth 5 | Out-File -Encoding utf8 (Join-Path $d 'product.json')
    $n++
}
"$n products written to $manual ($links photo links)"
$problems | ForEach-Object { "PROBLEM: $_" }
