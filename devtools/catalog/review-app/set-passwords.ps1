<#
  Creates/rotates the logins of the client catalog review app (/catalogo-revisao/).
    .\devtools\catalog\review-app\set-passwords.ps1            # create missing accounts (keeps existing passwords)
    .\devtools\catalog\review-app\set-passwords.ps1 -Rotate    # new random passwords for both (logs everyone out)
  Plain logins (to hand over):  C:\devstack\secrets\review-login.txt   (outside the repo; never commit)
  Hashes read by the app:       C:\devstack\secrets\review-auth.php    (bcrypt)
#>
param([switch]$Rotate)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\..\..\_env.ps1"
$sec = "$Stack\secrets"; $login = "$sec\review-login.txt"; $auth = "$sec\review-auth.php"
New-Item -ItemType Directory -Force $sec, "$Stack\tmp" | Out-Null
$accounts = [ordered]@{ flavia = 'cliente'; admin = 'admin' }
$have = @{}
if ((Test-Path $login) -and -not $Rotate) { Get-Content $login | Where-Object { $_ -match '^([a-z]+)\s+\S+\s+(\S+)$' } | ForEach-Object { $have[$Matches[1]] = $Matches[2] } }
$chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'.ToCharArray()
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$lines = @('# Grifes de Luxo - Central de Selecao de Produtos (usuario  papel  senha). Outside the repo; do not share in public channels.')
$phpLines = @('<?php return array(')
foreach ($u in $accounts.Keys) {
    $pw = $have[$u]
    if (-not $pw) { $b = New-Object byte[] 14; $rng.GetBytes($b); $pw = -join ($b | ForEach-Object { $chars[$_ % $chars.Length] }) }
    $env:GL_PW = $pw
    $hash = & $Php -r "echo password_hash(getenv('GL_PW'), PASSWORD_BCRYPT, ['cost' => 11]);"
    Remove-Item Env:GL_PW
    if ($hash -notmatch '^\$2y\$11\$[./A-Za-z0-9]{53}$') { throw "could not hash password for $u" }
    $lines += "$u  $($accounts[$u])  $pw"
    $phpLines += "  '$u' => array( 'role' => '$($accounts[$u])', 'hash' => '$hash' ),"
}
$phpLines += ');'
[IO.File]::WriteAllLines($login, $lines, (New-Object Text.UTF8Encoding $false))
[IO.File]::WriteAllLines($auth, $phpLines, (New-Object Text.UTF8Encoding $false))
if ($Rotate -and (Test-Path 'C:\devstack\catalog\review\review.db')) {
    & $Php -d extension=pdo_sqlite -r "(new PDO('sqlite:C:/devstack/catalog/review/review.db'))->exec('DELETE FROM sessions');"
}
Write-Host "Logins written to $login (passwords not printed)."
