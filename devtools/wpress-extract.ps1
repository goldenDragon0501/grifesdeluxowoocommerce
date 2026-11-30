param(
  [Parameter(Mandatory)][string]$Archive,
  [string]$Dest,            # if set, extract here; otherwise list only
  [switch]$Summary
)
# .wpress format: per entry a 4377-byte header (name 255, size 14, mtime 12, prefix 4096; NUL padded) followed by file bytes.
# End-of-archive is a header of all NULs. Opened read-only.
$enc = [Text.Encoding]::UTF8
function Get-Field([byte[]]$b,[int]$o,[int]$l){ $s=$enc.GetString($b,$o,$l); $i=$s.IndexOf([char]0); if($i -ge 0){$s=$s.Substring(0,$i)}; $s }
$fs = [IO.File]::Open($Archive,'Open','Read','Read')
$hdr = New-Object byte[] 4377
$buf = New-Object byte[] (4MB)
$list = New-Object System.Collections.Generic.List[object]
try {
  while ($true) {
    $n = $fs.Read($hdr,0,4377)
    if ($n -lt 4377) { throw "Truncated header at $($fs.Position)" }
    $name = Get-Field $hdr 0 255
    if ($name -eq '') { break }
    $size = [int64](Get-Field $hdr 255 14)
    $prefix = Get-Field $hdr 281 4096
    $rel = if ($prefix -and $prefix -ne '.') { "$prefix/$name" } else { $name }
    $list.Add([pscustomobject]@{Path=$rel;Size=$size})
    if ($Dest) {
      $out = Join-Path $Dest ($rel -replace '/','\')
      $dir = Split-Path $out -Parent
      if (-not (Test-Path -LiteralPath $dir)) { [void](New-Item -ItemType Directory -Force -Path $dir) }
      $ofs = [IO.File]::Open($out,'Create','Write')
      $left = $size
      while ($left -gt 0) { $r = $fs.Read($buf,0,[int][math]::Min($buf.Length,$left)); if($r -le 0){throw "Truncated data in $rel"}; $ofs.Write($buf,0,$r); $left -= $r }
      $ofs.Close()
    } else { [void]$fs.Seek($size,'Current') }
  }
  "END_OK position=$($fs.Position) length=$($fs.Length)"
} finally { $fs.Close() }
"entries=$($list.Count) bytes=$(($list|Measure-Object Size -Sum).Sum)"
if ($Summary) {
  $list | Where-Object { $_.Path -notmatch '/' } | Format-Table -AutoSize | Out-String -Width 250
  $list | ForEach-Object { ($_.Path -split '/')[0..([math]::Min(2,($_.Path -split '/').Count-2))] -join '/' } | Group-Object | Sort-Object Name | Select Count,Name | Format-Table -AutoSize | Out-String -Width 250
}
