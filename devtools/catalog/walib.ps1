# Small Windows input/screen helper (built-in .NET + user32; free, no install). Dot-source it.
Add-Type -AssemblyName System.Windows.Forms, System.Drawing
if (-not ('WaNative' -as [type])) {
Add-Type @'
using System; using System.Runtime.InteropServices;
public static class WaNative {
  [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr h);
  [DllImport("user32.dll")] public static extern bool ShowWindow(IntPtr h, int cmd);
  [DllImport("user32.dll")] public static extern bool IsIconic(IntPtr h);
  [DllImport("user32.dll")] public static extern IntPtr GetForegroundWindow();
  [DllImport("user32.dll")] public static extern bool SetCursorPos(int x, int y);
  [DllImport("user32.dll")] public static extern void mouse_event(uint f, uint dx, uint dy, uint d, UIntPtr e);
  [DllImport("user32.dll")] public static extern void keybd_event(byte vk, byte scan, uint f, UIntPtr e);
  [DllImport("user32.dll")] public static extern short GetAsyncKeyState(int vk);
}
'@
}
function Get-WaWindow { Get-Process chrome | Where-Object { $_.MainWindowTitle -like '*WhatsApp*' -or $_.MainWindowTitle -like 'Grifes de Luxo*' } | Select-Object -First 1 }
function Show-WaWindow {
    $p = Get-WaWindow; if (-not $p) { throw 'WhatsApp Web window not found' }
    $h = $p.MainWindowHandle
    if ([WaNative]::IsIconic($h)) { [WaNative]::ShowWindow($h, 9) | Out-Null }
    # Alt tap lets a background process take the foreground (Windows foreground-lock rule).
    [WaNative]::keybd_event(0x12, 0, 0, [UIntPtr]::Zero); [WaNative]::keybd_event(0x12, 0, 2, [UIntPtr]::Zero)
    [WaNative]::SetForegroundWindow($h) | Out-Null
    Start-Sleep -Milliseconds 600
    return ([WaNative]::GetForegroundWindow() -eq $h)
}
function Save-Screen([string]$file) {
    $b = [System.Windows.Forms.Screen]::PrimaryScreen.Bounds
    $bmp = New-Object Drawing.Bitmap $b.Width, $b.Height; $g = [Drawing.Graphics]::FromImage($bmp)
    $g.CopyFromScreen($b.Location, [Drawing.Point]::Empty, $b.Size); $bmp.Save($file); $g.Dispose(); $bmp.Dispose()
}
# Emergency stop: Esc held, or mouse pushed into the top-left screen corner (PyAutoGUI-style fail-safe).
function Test-EmergencyStop {
    $pos = [System.Windows.Forms.Cursor]::Position
    return ((([WaNative]::GetAsyncKeyState(0x1B) -band 0x8000) -ne 0) -or ($pos.X -le 2 -and $pos.Y -le 2))
}
# Safety: every click / scroll / key goes to WhatsApp only. Re-activates it if another window took focus,
# and stops (throws) rather than act on any other window.
function Assert-WaForeground {
    $p = Get-WaWindow; if (-not $p) { throw 'WhatsApp window not found - stopped for safety' }
    if ([WaNative]::GetForegroundWindow() -eq $p.MainWindowHandle) { return }
    for ($i = 0; $i -lt 3; $i++) {
        if (Show-WaWindow) { Start-Sleep -Milliseconds 400; if ([WaNative]::GetForegroundWindow() -eq $p.MainWindowHandle) { return } }
        Start-Sleep -Milliseconds 500
    }
    throw 'WhatsApp is not the foreground window - stopped for safety'
}
function Invoke-Click([int]$x, [int]$y) {
    if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
    Assert-WaForeground
    [WaNative]::SetCursorPos($x, $y) | Out-Null; Start-Sleep -Milliseconds 120
    [WaNative]::mouse_event(0x2, 0, 0, 0, [UIntPtr]::Zero); Start-Sleep -Milliseconds 60
    [WaNative]::mouse_event(0x4, 0, 0, 0, [UIntPtr]::Zero)
}
function Move-Mouse([int]$x, [int]$y) { [WaNative]::SetCursorPos($x, $y) | Out-Null }
function Invoke-Wheel([int]$x, [int]$y, [int]$notches) {
    # notches > 0 scrolls up, < 0 scrolls down (120 = one wheel notch)
    if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
    Assert-WaForeground
    [WaNative]::SetCursorPos($x, $y) | Out-Null; Start-Sleep -Milliseconds 80
    $d = [BitConverter]::ToUInt32([BitConverter]::GetBytes([int]($notches * 120)), 0)
    [WaNative]::mouse_event(0x800, 0, 0, $d, [UIntPtr]::Zero)
}
function Send-Key([byte]$vk) {
    if (Test-EmergencyStop) { throw 'EMERGENCY STOP' }
    Assert-WaForeground
    [WaNative]::keybd_event($vk, 0, 0, [UIntPtr]::Zero); Start-Sleep -Milliseconds 50; [WaNative]::keybd_event($vk, 0, 2, [UIntPtr]::Zero)
}
