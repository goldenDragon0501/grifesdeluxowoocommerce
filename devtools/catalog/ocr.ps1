# Windows built-in OCR (Windows.Media.Ocr, WinRT) for PowerShell 5.1 - free, no install. Dot-source it.
#   Read-ScreenText -X 600 -Y 615 -W 80 -H 25      -> text inside that screen rectangle
Add-Type -AssemblyName System.Runtime.WindowsRuntime, System.Drawing, System.Windows.Forms
$null = [Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime]
$null = [Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics, ContentType = WindowsRuntime]
$null = [Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime]
$null = [Windows.Globalization.Language, Windows.Globalization, ContentType = WindowsRuntime]
$script:ocrAsTask = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
        $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
function Wait-WinRt($op, [type]$t) { $task = $script:ocrAsTask.MakeGenericMethod($t).Invoke($null, @($op)); $task.Wait(-1) | Out-Null; $task.Result }
$script:ocrEngine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage([Windows.Globalization.Language]::new('en-US'))
if (-not $script:ocrEngine) { $script:ocrEngine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages() }
$script:ocrTmp = Join-Path $env:TEMP 'gl-ocr.png'

function Read-ImageText([string]$path) {
    $f = Wait-WinRt ([Windows.Storage.StorageFile]::GetFileFromPathAsync($path)) ([Windows.Storage.StorageFile])
    $s = Wait-WinRt ($f.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
    try {
        $d = Wait-WinRt ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($s)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $b = Wait-WinRt ($d.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
        return (Wait-WinRt ($script:ocrEngine.RecognizeAsync($b)) ([Windows.Media.Ocr.OcrResult])).Text
    } finally { $s.Dispose() }
}
function Read-ImageResult([string]$path) {
    $f = Wait-WinRt ([Windows.Storage.StorageFile]::GetFileFromPathAsync($path)) ([Windows.Storage.StorageFile])
    $s = Wait-WinRt ($f.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
    try {
        $d = Wait-WinRt ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($s)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $b = Wait-WinRt ($d.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
        return (Wait-WinRt ($script:ocrEngine.RecognizeAsync($b)) ([Windows.Media.Ocr.OcrResult]))
    } finally { $s.Dispose() }
}
function Save-ScreenCrop([int]$X, [int]$Y, [int]$W, [int]$H, [int]$Scale) {
    $src = New-Object Drawing.Bitmap $W, $H; $g = [Drawing.Graphics]::FromImage($src)
    $g.CopyFromScreen($X, $Y, 0, 0, [Drawing.Size]::new($W, $H)); $g.Dispose()
    $big = New-Object Drawing.Bitmap ($W * $Scale), ($H * $Scale); $g = [Drawing.Graphics]::FromImage($big)
    $g.InterpolationMode = [Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic; $g.DrawImage($src, 0, 0, $W * $Scale, $H * $Scale); $g.Dispose(); $src.Dispose()
    $big.Save($script:ocrTmp, [Drawing.Imaging.ImageFormat]::Png); $big.Dispose()
}
# Finds a whole word inside a screen rectangle; returns its centre in SCREEN coordinates, or $null.
function Find-ScreenWord([string]$Word, [int]$X, [int]$Y, [int]$W, [int]$H, [int]$Scale = 2) {
    Save-ScreenCrop $X $Y $W $H $Scale
    $r = Read-ImageResult $script:ocrTmp
    foreach ($line in $r.Lines) {
        foreach ($wd in $line.Words) {
            if ($wd.Text -eq $Word) {
                $b = $wd.BoundingRect
                return [pscustomobject]@{ X = [int]($X + ($b.X + $b.Width / 2) / $Scale); Y = [int]($Y + ($b.Y + $b.Height / 2) / $Scale); Line = $line.Text }
            }
        }
    }
    return $null
}
# Captures a screen rectangle, upscales it (small UI text OCRs better at 3x) and reads it.
function Read-ScreenText([int]$X, [int]$Y, [int]$W, [int]$H, [int]$Scale = 3) {
    $src = New-Object Drawing.Bitmap $W, $H; $g = [Drawing.Graphics]::FromImage($src)
    $g.CopyFromScreen($X, $Y, 0, 0, [Drawing.Size]::new($W, $H)); $g.Dispose()
    $big = New-Object Drawing.Bitmap ($W * $Scale), ($H * $Scale); $g = [Drawing.Graphics]::FromImage($big)
    $g.InterpolationMode = [Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic; $g.DrawImage($src, 0, 0, $W * $Scale, $H * $Scale); $g.Dispose(); $src.Dispose()
    $big.Save($script:ocrTmp, [Drawing.Imaging.ImageFormat]::Png); $big.Dispose()
    return (Read-ImageText $script:ocrTmp).Trim()
}
