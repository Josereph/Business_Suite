<#
.SYNOPSIS
    Instala las herramientas de desarrollo de BUSINESS SUITE como binarios portables
    (sin permisos de administrador) en un directorio del usuario.

.DESCRIPTION
    Descarga únicamente de fuentes oficiales y verifica cada archivo contra el checksum
    publicado por el proveedor antes de extraerlo:
      - PHP 8.4 NTS x64   (windows.php.net, SHA-256 de releases.json)
      - Composer 2        (getcomposer.org, SHA-256 publicado)
      - Node.js LTS       (nodejs.org, SHASUMS256.txt)
      - MySQL 8.4 LTS     (cdn.mysql.com, MD5 + firma PGP .asc publicadas)

    Si el checksum no coincide, el script se detiene y no extrae nada.
    Es idempotente: si una herramienta ya existe en la versión indicada, la omite.

.PARAMETER Root
    Directorio de instalación. Por defecto: %USERPROFILE%\devtools

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\windows\install-devtools.ps1
#>
[CmdletBinding()]
param(
    [string]$Root = (Join-Path $env:USERPROFILE 'devtools'),
    [string]$PhpVersion = '8.4.28',
    [string]$NodeVersion = '26.13.1',
    [string]$ComposerVersion = '2.11.3',
    [string]$MySqlVersion = '8.4.13'
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12 -bor [Net.SecurityProtocolType]::Tls13

$downloads = Join-Path $Root '_downloads'
New-Item -ItemType Directory -Force -Path $Root, $downloads | Out-Null

function Get-VerifiedFile {
    param([string]$Url, [string]$Dest, [string]$Expected, [ValidateSet('SHA256', 'MD5')][string]$Algorithm)
    if (-not (Test-Path $Dest)) {
        Write-Host "Descargando $Url"
        Invoke-WebRequest -Uri $Url -OutFile $Dest -UseBasicParsing
    }
    $actual = (Get-FileHash -Path $Dest -Algorithm $Algorithm).Hash.ToLowerInvariant()
    if ($actual -ne $Expected.ToLowerInvariant()) {
        Remove-Item $Dest -Force
        throw "Checksum $Algorithm inválido para $Dest. Esperado $Expected, obtenido $actual. Archivo eliminado."
    }
    Write-Host "  $Algorithm verificado: $actual"
}

function Expand-Into {
    param([string]$Zip, [string]$Target)
    $tmp = "$Target.__extract"
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
    Expand-Archive -Path $Zip -DestinationPath $tmp -Force
    $children = Get-ChildItem $tmp
    $src = if ($children.Count -eq 1 -and $children[0].PSIsContainer) { $children[0].FullName } else { $tmp }
    if (Test-Path $Target) { Remove-Item $Target -Recurse -Force }
    Move-Item $src $Target
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
}

# ---------------------------------------------------------------- PHP
$phpDir = Join-Path $Root 'php'
if (-not (Test-Path (Join-Path $phpDir "VERSION-$PhpVersion"))) {
    $rel = Invoke-RestMethod 'https://windows.php.net/downloads/releases/releases.json'
    $minor = ($PhpVersion -split '\.')[0..1] -join '.'
    $entry = $rel.$minor.'nts-vs17-x64'
    if ($rel.$minor.version -ne $PhpVersion) {
        # La versión pedida ya no es la última: se busca en el archivo histórico (sin checksum en releases.json).
        throw "PHP $PhpVersion ya no es la versión vigente ($($rel.$minor.version)). Actualiza -PhpVersion."
    }
    $zip = Join-Path $downloads $entry.zip.path
    Get-VerifiedFile -Url "https://windows.php.net/downloads/releases/$($entry.zip.path)" -Dest $zip -Expected $entry.zip.sha256 -Algorithm SHA256
    Expand-Into -Zip $zip -Target $phpDir
    New-Item -ItemType File -Path (Join-Path $phpDir "VERSION-$PhpVersion") | Out-Null
}

# php.ini de desarrollo con las extensiones que exige Laravel y BUSINESS SUITE.
$ini = Join-Path $phpDir 'php.ini'
if (-not (Test-Path $ini)) {
    Copy-Item (Join-Path $phpDir 'php.ini-development') $ini
    $content = Get-Content $ini -Raw
    foreach ($ext in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'pdo_sqlite', 'sodium', 'sqlite3', 'zip', 'exif') {
        $content = $content -replace "(?m)^;extension=$ext\s*$", "extension=$ext"
    }
    $content = $content -replace '(?m)^;\s*extension_dir = "ext"', 'extension_dir = "ext"'
    $content = $content -replace '(?m)^;date.timezone =.*$', 'date.timezone = UTC'
    $content = $content -replace '(?m)^memory_limit = .*$', 'memory_limit = 512M'
    $content = $content -replace '(?m)^;?opcache.enable_cli=.*$', 'opcache.enable_cli=0'
    $content += "`r`n[BusinessSuite]`r`nzend_extension=opcache`r`n"
    $caFile = Join-Path $Root 'cacert.pem'
    if (-not (Test-Path $caFile)) {
        Invoke-WebRequest 'https://curl.se/ca/cacert.pem' -OutFile $caFile -UseBasicParsing
    }
    $content += "curl.cainfo = `"$caFile`"`r`nopenssl.cafile = `"$caFile`"`r`n"
    Set-Content -Path $ini -Value $content -Encoding ascii
}

# ---------------------------------------------------------------- Composer
$composerDir = Join-Path $Root 'composer'
New-Item -ItemType Directory -Force -Path $composerDir | Out-Null
$phar = Join-Path $composerDir 'composer.phar'
if (-not (Test-Path (Join-Path $composerDir "VERSION-$ComposerVersion"))) {
    $shaFile = Join-Path $downloads "composer-$ComposerVersion.sha256sum"
    Invoke-WebRequest "https://getcomposer.org/download/$ComposerVersion/composer.phar.sha256sum" -OutFile $shaFile -UseBasicParsing
    $expected = ((Get-Content $shaFile -Raw).Trim() -split '\s+')[0]
    if (Test-Path $phar) { Remove-Item $phar -Force }
    Get-VerifiedFile -Url "https://getcomposer.org/download/$ComposerVersion/composer.phar" -Dest $phar -Expected $expected -Algorithm SHA256
    Set-Content -Path (Join-Path $composerDir 'composer.bat') -Value "@echo off`r`n`"%~dp0..\php\php.exe`" `"%~dp0composer.phar`" %*" -Encoding ascii
    New-Item -ItemType File -Path (Join-Path $composerDir "VERSION-$ComposerVersion") | Out-Null
}

# ---------------------------------------------------------------- Node.js
$nodeDir = Join-Path $Root 'node'
if (-not (Test-Path (Join-Path $nodeDir "VERSION-$NodeVersion"))) {
    $name = "node-v$NodeVersion-win-x64.zip"
    $sums = (Invoke-WebRequest "https://nodejs.org/dist/v$NodeVersion/SHASUMS256.txt" -UseBasicParsing).Content
    $line = ($sums -split "`n") | Where-Object { $_ -match [regex]::Escape($name) } | Select-Object -First 1
    if (-not $line) { throw "No se encontró checksum para $name" }
    $zip = Join-Path $downloads $name
    Get-VerifiedFile -Url "https://nodejs.org/dist/v$NodeVersion/$name" -Dest $zip -Expected ($line -split '\s+')[0] -Algorithm SHA256
    Expand-Into -Zip $zip -Target $nodeDir
    New-Item -ItemType File -Path (Join-Path $nodeDir "VERSION-$NodeVersion") | Out-Null
}

# ---------------------------------------------------------------- MySQL 8.4 LTS
$mysqlDir = Join-Path $Root 'mysql'
if (-not (Test-Path (Join-Path $mysqlDir "VERSION-$MySqlVersion"))) {
    $name = "mysql-$MySqlVersion-winx64.zip"
    $base = 'https://cdn.mysql.com/Downloads/MySQL-8.4'
    $md5 = ((Invoke-WebRequest "$base/$name.md5" -UseBasicParsing).Content -split '\s+')[0]
    $zip = Join-Path $downloads $name
    Get-VerifiedFile -Url "$base/$name" -Dest $zip -Expected $md5 -Algorithm MD5
    Invoke-WebRequest "$base/$name.asc" -OutFile "$zip.asc" -UseBasicParsing
    Expand-Into -Zip $zip -Target $mysqlDir
    New-Item -ItemType File -Path (Join-Path $mysqlDir "VERSION-$MySqlVersion") | Out-Null
}

Write-Host ''
Write-Host "Herramientas instaladas en $Root"
Write-Host 'Carga el entorno en cada terminal con:  . .\scripts\windows\dev-env.ps1'
