# Generates the four required PWA PNG icons from frontend/public/codelingologo.png.
# Run from frontend/:  powershell -ExecutionPolicy Bypass -File scripts\generate-icons.ps1

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Drawing

$publicDir = Join-Path $PSScriptRoot '..\public'
$sourcePath = Join-Path $publicDir 'codelingologo.png'

if (-not (Test-Path $sourcePath)) {
    throw "Source logo not found at $sourcePath"
}

$source = [System.Drawing.Image]::FromFile($sourcePath)

function Save-Icon {
    param(
        [string]$FileName,
        [int]$Size,
        [double]$PaddingRatio,
        [string]$BgHex
    )

    $bmp = New-Object System.Drawing.Bitmap($Size, $Size, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $gfx = [System.Drawing.Graphics]::FromImage($bmp)
    $gfx.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
    $gfx.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality
    $gfx.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
    $gfx.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality

    if ($BgHex -ne '') {
        $bgColor = [System.Drawing.ColorTranslator]::FromHtml($BgHex)
        $gfx.Clear($bgColor)
    } else {
        $gfx.Clear([System.Drawing.Color]::Transparent)
    }

    # Fit the logo proportionally inside the safe area.
    $maxInner = [double]$Size * (1.0 - 2.0 * $PaddingRatio)
    $scale = [Math]::Min($maxInner / $source.Width, $maxInner / $source.Height)
    $drawW = [int][Math]::Round($source.Width * $scale)
    $drawH = [int][Math]::Round($source.Height * $scale)
    $offsetX = [int][Math]::Round(($Size - $drawW) / 2.0)
    $offsetY = [int][Math]::Round(($Size - $drawH) / 2.0)

    $destRect = New-Object System.Drawing.Rectangle($offsetX, $offsetY, $drawW, $drawH)
    $gfx.DrawImage($source, $destRect)

    $outPath = Join-Path $publicDir $FileName
    $bmp.Save($outPath, [System.Drawing.Imaging.ImageFormat]::Png)

    $gfx.Dispose()
    $bmp.Dispose()
    Write-Host "Created $FileName ($Size x $Size)"
}

# Standard app icons (lime pad matching the brand mark)
Save-Icon -FileName 'pwa-192x192.png'          -Size 192 -PaddingRatio 0.08 -BgHex '#b9ff00'
Save-Icon -FileName 'pwa-512x512.png'          -Size 512 -PaddingRatio 0.08 -BgHex '#b9ff00'

# Maskable icon: extra padding (20%) so Android adaptive masks never clip the logo
Save-Icon -FileName 'pwa-maskable-512x512.png' -Size 512 -PaddingRatio 0.20 -BgHex '#202020'

# iOS home screen icon (must be opaque)
Save-Icon -FileName 'apple-touch-icon-180x180.png' -Size 180 -PaddingRatio 0.10 -BgHex '#b9ff00'

$source.Dispose()
Write-Host 'All PWA icons generated.'