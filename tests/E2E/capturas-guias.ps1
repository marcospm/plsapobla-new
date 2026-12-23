# Convierte en PNG las pantallas que guarda tests/E2E/CapturasGuiasTest.php (con CAPTURAS_GUIAS=1).
# Uso: powershell -File tests/E2E/capturas-guias.ps1 [-Solo 'v0*']. Los PNG quedan en storage/app/capturas-guias/png.
param([string]$Solo = '*')
Add-Type -AssemblyName System.Drawing
$base = Join-Path $PSScriptRoot '..\..\storage\app\capturas-guias'
$dir = Join-Path $base 'fotos'
$out = Join-Path $base 'png'
New-Item -ItemType Directory -Force $out | Out-Null
$chrome = @("$env:ProgramFiles\Google\Chrome\Application\chrome.exe", "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
$perfil = Join-Path $base 'chrome-perfil'
foreach ($f in Get-ChildItem $dir -Filter "$Solo.html") {
    $html = [IO.File]::ReadAllText($f.FullName)
    $ancho = if ($html -match 'max-width:(\d+)px;width') { [int]$Matches[1] } else { 400 }
    $limite = if ($html -match 'alto-foto:(\d+)') { [int]$Matches[1] } else { 1600 }
    $png = Join-Path $out ($f.BaseName + '.raw.png')
    $uri = 'file:///' + ($f.FullName -replace '\\', '/')
    & $chrome --headless=new --disable-gpu --hide-scrollbars --allow-file-access-from-files "--user-data-dir=$perfil" --force-device-scale-factor=2 "--window-size=$($ancho + 20),2400" --virtual-time-budget=4000 "--screenshot=$png" $uri 2>$null | Out-Null
    Start-Sleep -Milliseconds 300
    if (-not (Test-Path $png)) { "FALLO $($f.BaseName)"; continue }
    $img = [Drawing.Bitmap]::FromFile($png)
    # Recorta el blanco de abajo y de la derecha.
    $maxY = 0; $maxX = 0
    for ($y = 0; $y -lt $img.Height; $y += 2) {
        for ($x = 0; $x -lt $img.Width; $x += 3) {
            $p = $img.GetPixel($x, $y)
            if ($p.R -lt 245 -or $p.G -lt 245 -or $p.B -lt 245) { if ($y -gt $maxY) { $maxY = $y }; if ($x -gt $maxX) { $maxX = $x } }
        }
    }
    $alto = [Math]::Min($maxY + 30, $limite)
    $anc = [Math]::Min($maxX + 30, $img.Width)
    $rect = New-Object Drawing.Rectangle 0, 0, $anc, $alto
    $rec = $img.Clone($rect, $img.PixelFormat)
    $img.Dispose()
    $rec.Save((Join-Path $out ($f.BaseName + '.png')), [Drawing.Imaging.ImageFormat]::Png)
    $rec.Dispose()
    Remove-Item $png
    "$($f.BaseName) ${anc}x${alto}"
}
