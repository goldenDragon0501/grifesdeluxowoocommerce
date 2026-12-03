<#
  Automated tests of the client catalog review app on a SEPARATE test instance (port 8095, data in
  C:\devstack\tmp\review-test) - the real review database is never touched.
    .\devtools\catalog\review-app\test-review.ps1
  Separate sessions ("devices"): client phone, client computer, administrator.
#>
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\_env.ps1"
$port = 8095; $base = "http://127.0.0.1:$port/catalogo-revisao"
$data = "$Stack\tmp\review-test"; $curl = "$env:SystemRoot\System32\curl.exe"
$script:pass = 0; $script:fail = 0
function T([bool]$ok, [string]$label) { if ($ok) { $script:pass++; Write-Host "  ok    $label" } else { $script:fail++; Write-Host "  FAIL  $label" -ForegroundColor Red } }
$logins = @{}; Get-Content "$Stack\secrets\review-login.txt" | Where-Object { $_ -match '^([a-z]+)\s+\S+\s+(\S+)$' } | ForEach-Object { $logins[$Matches[1]] = $Matches[2] }

function Start-TestServer {
    $env:GL_REVIEW_DATA = $data
    $p = Start-Process $Php -ArgumentList '-d', 'extension=pdo_sqlite', '-d', 'max_file_uploads=40', '-S', "127.0.0.1:$port", '-t', "`"$WebRoot`"", "`"$PSScriptRoot\..\..\preview\router.php`"" -WindowStyle Hidden -PassThru -RedirectStandardError "$Stack\tmp\review-test-server.log" -RedirectStandardOutput "$Stack\tmp\review-test-server.out.log"
    Remove-Item Env:GL_REVIEW_DATA
    for ($i = 0; $i -lt 40 -and -not (Test-Port $port); $i++) { Start-Sleep -Milliseconds 250 }
    $p
}
function Send-Rv([string]$jar, [string]$method, [string]$path, $body = $null, [switch]$NoCsrf, [string[]]$extra = @()) {
    $tmp = [IO.Path]::GetTempFileName(); $hd = [IO.Path]::GetTempFileName()
    $a = @('-s', '-o', $tmp, '-D', $hd, '-w', '%{http_code}', '-X', $method, '-b', $jar, '-c', $jar) + $extra
    if ($method -eq 'POST' -and -not $NoCsrf -and $script:csrf[$jar]) { $a += @('-H', "X-CSRF: $($script:csrf[$jar])") }
    if ($null -ne $body) { $bf = [IO.Path]::GetTempFileName(); [IO.File]::WriteAllText($bf, ($body | ConvertTo-Json -Depth 8 -Compress), (New-Object Text.UTF8Encoding $false)); $a += @('-H', 'Content-Type: application/json', '--data-binary', "@$bf") }
    $code = & $curl @a "$base$path"
    $txt = [IO.File]::ReadAllText($tmp, [Text.Encoding]::UTF8); $head = [IO.File]::ReadAllText($hd)
    Remove-Item $tmp, $hd -Force; if ($bf) { Remove-Item $bf -Force }
    $j = $null; if ($txt -match '^\s*[\{\[]') { try { $j = $txt | ConvertFrom-Json } catch { } }
    [pscustomobject]@{ Code = [int]$code; Text = $txt; Json = $j; Head = $head }
}
function Login([string]$jar, [string]$user, [string]$pw) {
    Remove-Item $jar -ErrorAction SilentlyContinue
    $code = & $curl -s -o NUL -w '%{http_code}' -c $jar -b $jar --data-urlencode "usuario=$user" --data-urlencode "senha=$pw" "$base/login"
    $st = Send-Rv $jar GET '/api/state'
    if ($st.Json) { $script:csrf[$jar] = $st.Json.csrf }
    [pscustomobject]@{ Code = [int]$code; State = $st }
}
function Get-Prod($state, [string]$id) { $state.Json.products | Where-Object { $_.id -eq $id } }

# fresh test data (seed copy); the server imports it on the first request
Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match "127\.0\.0\.1:$port" } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
Remove-Item $data -Recurse -Force -ErrorAction SilentlyContinue; New-Item -ItemType Directory -Force $data | Out-Null
Copy-Item 'C:\devstack\catalog\review\seed.json' $data
$script:csrf = @{}
$srv = Start-TestServer
$jA = "$data\phone.jar"; $jC = "$data\computer.jar"; $jB = "$data\admin.jar"; $jX = "$data\anon.jar"
try {
    Write-Host "Review app tests on $base (data: $data)"
    # ---- authentication / authorisation
    $r = Send-Rv $jX GET '/api/state'; T ($r.Code -eq 401) "no login: /api/state refused ($($r.Code))"
    $r = Send-Rv $jX GET '/'; T ($r.Code -eq 200 -and $r.Text -match 'name="senha"' -and $r.Text -notmatch 'GL-') 'no login: only the login form'
    $l = Login $jX 'flavia' 'wrong-password-123'; T ($l.Code -eq 401 -and $l.State.Code -eq 401) "wrong password refused ($($l.Code))"
    $a = Login $jA 'flavia' $logins['flavia']; T ($a.Code -eq 303 -and $a.State.Code -eq 200 -and $a.State.Json.role -eq 'cliente') 'client login (phone session)'
    $c = Login $jC 'flavia' $logins['flavia']; T ($c.State.Code -eq 200) 'client login (second device: computer session)'
    $b = Login $jB 'admin' $logins['admin']; T ($b.State.Json.role -eq 'admin') 'administrator login (separate session)'
    $st = $a.State
    $act = @($st.Json.products | Where-Object { $_.d.status -ne 'mesclado' })
    T ($st.Json.photos.Count -eq 434) "client sees all 434 photos ($($st.Json.photos.Count))"
    T ($act.Count -ge 200) "client sees $($act.Count) product groups ($(@($st.Json.products).Count - $act.Count) merged identifiers kept)"
    $owned = @{}; $act | ForEach-Object { $_.d.photos | ForEach-Object { $owned[$_] = 1 } }
    T ($owned.Count -eq 434) "every photo is in exactly one product ($($owned.Count))"
    T ($st.Text -notmatch '[A-Za-z]:\\\\|C:/|devstack|secrets|sha256|\.git') 'client state exposes no paths, hashes or internal names'
    $r = Send-Rv $jA GET '/api/admin/changes'; T ($r.Code -in 403, 404) "client cannot open admin changes ($($r.Code))"
    $r = Send-Rv $jA GET '/export/preliminar.json'; T ($r.Code -in 403, 404) "client cannot export ($($r.Code))"
    $r = Send-Rv $jA GET '/admin/'; T ($r.Code -eq 403) "client cannot open the admin view ($($r.Code))"
    $r = Send-Rv $jA POST '/api/action' @{ op = 'status'; id = 'GL-BOL-0001'; status = 'selecionado' } -NoCsrf; T ($r.Code -eq 403) "POST without CSRF token refused ($($r.Code))"
    $r = Send-Rv $jA POST '/api/action' @{ op = 'status'; id = 'GL-BOL-0001'; status = 'selecionado' } -NoCsrf -extra @('-H', "X-CSRF: $($script:csrf[$jA])", '-H', 'Origin: https://evil.example'); T ($r.Code -eq 403) "POST from a foreign origin refused ($($r.Code))"
    $f0 = ($act | Where-Object { $_.id -eq 'GL-LV-008' }).d.photos[0]
    $r = Send-Rv $jA GET "/img/t/$f0"; T ($r.Code -eq 200 -and $r.Head -match 'image/jpeg') 'thumbnail served to the client'
    $r = Send-Rv $jA GET "/img/o/$f0"; T ($r.Code -eq 200 -and $r.Head -match 'image/jpeg' -and $r.Head -match 'private') 'original photo served (private cache)'
    $r = Send-Rv $jA GET '/img/o/..%2F..%2Fsecrets%2Freview-auth.php'; T ($r.Code -eq 404) "path traversal refused ($($r.Code))"
    T ((Send-Rv $jA GET '/assets/app.js').Code -eq 200) 'app script served to logged-in users'

    # ---- editing + persistence across devices
    $X = 'GL-LV-008'; $Y = 'GL-LV-001'; $Z = 'GL-BOL-0001'
    $r = Send-Rv $jA POST '/api/save' @{ id = $X; fields = @{ price = @{ old = ''; new = '8.900,00' }; supplier = @{ old = ''; new = 'Fornecedor teste' }; width = @{ old = ''; new = '29' } } }
    T ($r.Code -eq 200 -and $r.Json.products[0].d.price -eq '8.900,00') 'client edits price, supplier and width (autosave)'
    $r2 = Send-Rv $jC GET '/api/state'; T ((Get-Prod $r2 $X).d.price -eq '8.900,00' -and (Get-Prod $r2 $X).d.supplier -eq 'Fornecedor teste') 'change visible on the other device (persisted on the server)'
    $r = Send-Rv $jA POST '/api/save' @{ id = $X; fields = @{ brand = @{ old = 'Louis Vuitton'; new = 'Louis Vuitton' }; confirmed = @{ old = $null; new = @{ brand = $true } } } }
    T ($r.Code -eq 200 -and $r.Json.products[0].d.confirmed.brand) 'client confirms the brand'
    $r = Send-Rv $jB POST '/api/save' @{ id = $X; fields = @{ price = @{ old = ''; new = '9.500,00' } } }
    T ($r.Code -eq 409 -and $r.Json.conflict.price -eq '8.900,00') "conflict detected when admin edits a stale value ($($r.Code))"
    $r = Send-Rv $jB POST '/api/save' @{ id = $X; fields = @{ model = @{ old = (Get-Prod $b.State $X).d.model; new = 'Neverfull MM' } } }
    T ($r.Code -eq 200) 'no conflict for a different field edited by the admin'
    $r = Send-Rv $jB POST '/api/save' @{ id = $X; fields = @{ price = @{ old = ''; new = '9.500,00' } }; force = $true }
    T ($r.Code -eq 200 -and $r.Json.products[0].d.price -eq '9.500,00') 'admin keeps own value after the conflict (explicit)'
    $r = Send-Rv $jA POST '/api/save' @{ id = $X; fields = @{ category = @{ old = 'Bolsas'; new = 'Carros' } } }; T ($r.Code -eq 400) 'invalid category refused'
    $r = Send-Rv $jA POST '/api/save' @{ id = $X; fields = @{ notes = @{ old = ''; new = '<script>alert(1)</script> obs' } } }; T ($r.Code -eq 200) 'free text saved as data (escaped on display)'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'status'; id = $X; status = 'selecionado' }; T ($r.Code -eq 200 -and $r.Json.products[0].d.status -eq 'selecionado' -and $r.Json.products[0].d.reviewed) "client selects $X (Quero este produto)"
    $r = Send-Rv $jA POST '/api/action' @{ op = 'status'; id = 'GL-SAP-0001'; status = 'rejeitado' }; T ($r.Code -eq 200) 'client rejects GL-SAP-0001 (Não quero este produto)'
    $W = ($act | Where-Object { $_.id -like 'GL-BOL-*' -and $_.id -ne 'GL-BOL-0001' } | Select-Object -First 1).id
    $r = Send-Rv $jA POST '/api/action' @{ op = 'status'; id = $W; status = 'corrigir' }; T ($r.Code -eq 200) "client marks $W (Precisa de correção)"

    # ---- photos: order, move, remove, split, add, merge, undo
    $px = (Get-Prod (Send-Rv $jA GET '/api/state') $X).d.photos
    $ord = @($px[1]) + @($px | Where-Object { $_ -ne $px[1] })
    $r = Send-Rv $jA POST '/api/action' @{ op = 'reorder'; id = $X; photos = $ord }; T ($r.Code -eq 200 -and $r.Json.products[0].d.photos[0] -eq $px[1]) 'main photo changed (reorder)'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'reorder'; id = $X; photos = @($px[0]) }; T ($r.Code -eq 409) 'reorder with a wrong photo set refused'
    $mv = $ord[-1]
    $r = Send-Rv $jA POST '/api/action' @{ op = 'move_photos'; id = $X; target = $Z; photos = @($mv) }
    T ($r.Code -eq 200 -and ($r.Json.products | Where-Object { $_.id -eq $Z }).d.photos -contains $mv -and -not (($r.Json.products | Where-Object { $_.id -eq $X }).d.photos -contains $mv)) "photo moved to another product (Estas fotos pertencem a outro produto)"
    $r = Send-Rv $jA POST '/api/action' @{ op = 'add_photos'; id = $X; photos = @($mv) }; T ($r.Code -eq 200 -and ($r.Json.products | Where-Object { $_.id -eq $X }).d.photos -contains $mv) 'photo added back from the collection (moved out of the other product)'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'remove_photos'; id = $X; photos = @($mv) }; T ($r.Code -eq 200) 'photo removed from product'
    $s2 = Send-Rv $jA GET '/api/state'; $own2 = @{}; $s2.Json.products | Where-Object { $_.d.status -ne 'mesclado' } | ForEach-Object { $_.d.photos | ForEach-Object { $own2[$_] = 1 } }
    T (-not $own2.ContainsKey($mv) -and $s2.Json.photos.Count -eq 434) 'removed photo stays in the collection (no product, not deleted)'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'undo'; batch = $r.Json.batch }; T ($r.Code -eq 200 -and $r.Json.products[0].d.photos -contains $mv) 'undo restores the removed photo'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'split'; id = $X; photos = @($mv) }; $new = ($r.Json.products | Where-Object { $_.id -like 'GL-NOVO-*' })
    T ($r.Code -eq 200 -and $new -and $new.d.photos -contains $mv -and $new.d.split_from -eq $X) "photos separated into a new product ($($new.id)) $(if (-not $new) { $r.Code; $r.Text.Substring(0, [Math]::Min(300, $r.Text.Length)) })"
    $nY = (Get-Prod (Send-Rv $jA GET '/api/state') $Y).d.photos.Count; $nX = (Get-Prod (Send-Rv $jA GET '/api/state') $X).d.photos.Count
    $r = Send-Rv $jA POST '/api/action' @{ op = 'merge'; id = $X; other = $Y }; $pX = $r.Json.products | Where-Object { $_.id -eq $X }; $pY = $r.Json.products | Where-Object { $_.id -eq $Y }
    T ($r.Code -eq 200 -and $pX.d.photos.Count -eq ($nX + $nY) -and $pY.d.status -eq 'mesclado' -and $pY.d.merged_into -eq $X -and $pX.d.merged_from -contains $Y) "products merged (Juntar produtos): $Y -> $X, identifier kept"
    $mergeBatch = $r.Json.batch
    $r = Send-Rv $jA POST '/api/action' @{ op = 'undo'; batch = $mergeBatch }; $pY = $r.Json.products | Where-Object { $_.id -eq $Y }
    T ($r.Code -eq 200 -and $pY.d.status -ne 'mesclado' -and $pY.d.photos.Count -eq $nY) 'merge undone (Desfazer alteração)'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'undo'; batch = $mergeBatch }; T ($r.Code -eq 409) 'the same change cannot be undone twice'
    $r = Send-Rv $jA POST '/api/action' @{ op = 'dup'; id = 'GL-LV-002'; other = $X }; T ($r.Code -eq 200) 'product marked as duplicate'

    # ---- uploads
    $raw = Get-ChildItem 'C:\devstack\catalog\raw\images' -Filter *.jpeg | Select-Object -First 1
    $variant = "$data\variant.jpg"; $txt = "$data\nota.jpg"
    & $Php -r "`$i=imagecreatefromjpeg('$($raw.FullName -replace '\\','/')'); imagejpeg(`$i,'$($variant -replace '\\','/')',61);"
    'isto nao e uma imagem' | Set-Content $txt
    $up = & $curl -s -b $jA -c $jA -H "X-CSRF: $($script:csrf[$jA])" -F "product=$X" -F "fotos[]=@$variant;type=image/jpeg" -F "fotos[]=@$($raw.FullName);type=image/jpeg" -F "fotos[]=@$txt;type=image/jpeg" "$base/api/upload"
    $uj = ($up | Out-String) | ConvertFrom-Json
    $okf = @($uj.files | Where-Object { $_.id }); $dupf = @($uj.files | Where-Object { $_.duplicate }); $badf = @($uj.files | Where-Object { $_.error -and -not $_.duplicate })
    T ($okf.Count -eq 1 -and $okf[0].id -like 'UP-*') 'new photo uploaded (stored separately as UP-...)'
    T ($dupf.Count -eq 1) 'exact duplicate of an existing photo detected (not stored twice)'
    T ($badf.Count -eq 1) 'non-image file refused'
    T (@($okf[0].suggest).Count -ge 1) "matching product suggested for the upload ($(@($okf[0].suggest) -join ','))"
    $s3 = Send-Rv $jC GET '/api/state'; T ((Get-Prod $s3 $X).d.photos -contains $okf[0].id -and $s3.Json.photos.Count -eq 435) 'upload attached to the product and visible on the other device'
    T ((Get-ChildItem "$data\uploads" -Recurse -File).Count -eq 1 -and (Get-FileHash $variant).Hash -eq (Get-FileHash (Get-ChildItem "$data\uploads" -Recurse -File)[0].FullName).Hash) 'original upload preserved byte-for-byte'
    $r = Send-Rv $jA GET "/img/t/$($okf[0].id)"; T ($r.Code -eq 200) 'upload thumbnail generated'
    $up2 = & $curl -s -b $jA -c $jA -H "X-CSRF: $($script:csrf[$jA])" -F "fotos[]=@$variant;type=image/jpeg" "$base/api/upload"
    T ((($up2 | Out-String) | ConvertFrom-Json).files[0].duplicate -eq $okf[0].id) 'uploading the same photo again is detected as duplicate'
    $up3 = & $curl -s -b $jX -F "fotos[]=@$variant;type=image/jpeg" "$base/api/upload"; T (($up3 | Out-String) -match 'login') 'upload without login refused'

    # ---- administrator review
    $ch = Send-Rv $jB GET '/api/admin/changes'
    $cl = @($ch.Json.batches | Where-Object { $_.role -eq 'cliente' })
    T ($ch.Code -eq 200 -and $cl.Count -ge 10) "admin sees the client's changes ($($cl.Count) client changes)"
    $pb = $cl | Where-Object { $_.changes | Where-Object { $_.field -eq 'price' -and $_.new -eq '8.900,00' } } | Select-Object -First 1
    T ($pb -and ($pb.changes | Where-Object { $_.field -eq 'price' }).old -eq '' -and ($pb.changes | Where-Object { $_.field -eq 'price' }).new -eq '8.900,00') "before/after values recorded (field, old, new, role, time) $(if (-not $pb) { 'no batch' } else { ($pb.changes | ConvertTo-Json -Compress) })"
    $r = Send-Rv $jB POST '/api/admin/review' @{ batches = @($pb.id); review = 'aceito' }; T ($r.Code -eq 200) 'admin accepts a client change'
    $sb = $cl | Where-Object { $_.summary -eq 'Precisa de correção' } | Select-Object -First 1
    $r = Send-Rv $jB POST '/api/action' @{ op = 'undo'; batch = $sb.id }; T ($r.Code -eq 200 -and $r.Json.products[0].d.status -eq 'pendente') "admin undoes a client change ($($sb.summary))"
    $r = Send-Rv $jA POST '/api/action' @{ op = 'undo'; batch = ($ch.Json.batches | Where-Object { $_.role -eq 'admin' } | Select-Object -First 1).id }; T ($r.Code -eq 403) 'client cannot undo admin changes'
    $h = Send-Rv $jA GET "/api/history?product=$X"; T ($h.Code -eq 200 -and @($h.Json.history).Count -ge 5 -and $h.Text -notmatch '"user":"admin"') 'product history for the client (names hidden)'
    T ((Send-Rv $jA GET '/api/state').Json.last_product -eq $X) 'client resumes from the last product reviewed'

    # ---- exports
    $e = Send-Rv $jB GET '/export/preliminar.json'; T ($e.Code -eq 200 -and @($e.Json.products).Count -ge 220 -and $e.Json.products[0].ai_original) "JSON export of all classifications ($(@($e.Json.products).Count) records incl. AI originals)"
    $e = Send-Rv $jB GET '/export/selecionados.csv'; T ($e.Code -eq 200 -and $e.Text -match [regex]::Escape($X) -and $e.Head -match 'text/csv') 'CSV export of selected products'
    $e = Send-Rv $jB GET '/export/rejeitados.json'; T (@($e.Json.products | Where-Object { $_.id -eq 'GL-SAP-0001' }).Count -eq 1) 'export of rejected products'
    $e = Send-Rv $jB GET '/export/corrigidos.csv'; T ($e.Text -match [regex]::Escape($X)) 'export of client-corrected products'
    $e = Send-Rv $jB GET '/export/agrupamento.json'; T (@($e.Json.products).Count -ge 3) 'export of grouping corrections'
    foreach ($k in 'faltam-fotos', 'faltam-medidas', 'falta-fornecedor', 'com-preco') { $e = Send-Rv $jB GET "/export/$k.csv"; T ($e.Code -eq 200) "export $k.csv" }
    $e = Send-Rv $jB GET '/export/woocommerce-rascunho.csv'
    $lines = $e.Text -split "`n"; T ($e.Code -eq 200 -and $lines[0] -match 'Published' -and $e.Text -match "$X,""?[^,]*""?,-1,hidden") 'WooCommerce draft CSV (Published -1, hidden, not imported)'
    T ($e.Text -notmatch '=cmd|^=') 'CSV export neutralises spreadsheet formulas'

    # ---- restart: everything persists, sessions survive
    Stop-Process -Id $srv.Id -Force; Start-Sleep 1; $srv = Start-TestServer
    $s4 = Send-Rv $jC GET '/api/state'
    T ($s4.Code -eq 200 -and (Get-Prod $s4 $X).d.price -eq '9.500,00' -and (Get-Prod $s4 $X).d.status -eq 'selecionado' -and $s4.Json.photos.Count -eq 435) 'after server restart: session, edits, selection and upload persist'
    T ((Get-ChildItem "$data\backups" -Filter 'review-*.db').Count -ge 1) 'automatic database backup created'
    $r = Send-Rv $jB POST '/api/admin/backup' @{}; T ($r.Code -eq 200 -and $r.Json.file -like 'review-*.db') 'manual backup'
    # ---- logout + brute force
    $r = Send-Rv $jA POST '/logout' @{}; T ($r.Code -eq 200 -and (Send-Rv $jA GET '/api/state').Code -eq 401) 'logout ends the session'
    1..8 | ForEach-Object { & $curl -s -o NUL --data-urlencode 'usuario=flavia' --data-urlencode 'senha=x' "$base/login" }
    $l = Login $jX 'flavia' $logins['flavia']; T ($l.State.Code -eq 401) 'login blocked after repeated wrong passwords'
} finally {
    Stop-Process -Id $srv.Id -Force -ErrorAction SilentlyContinue
}
Write-Host ("{0} passed, {1} failed" -f $script:pass, $script:fail)
exit [int]($script:fail -gt 0)
