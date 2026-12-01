<#
.SYNOPSIS
    Prepara los respaldos en Windows: carpetas privadas, clave, usuario MySQL de solo lectura y .env.

.DESCRIPTION
    - Carpetas con acceso solo para el usuario actual.
    - bs_backup: SELECT, SHOW VIEW, TRIGGER, EVENT y LOCK TABLES sobre business_suite, y SHOW_ROUTINE. No puede escribir.
    - No cambia otros usuarios, contraseñas ni datos. Si bs_backup o la clave ya existen, se detiene sin tocarlos.

.PARAMETER Offsite
    Segunda ubicación: otro disco, recurso de red o carpeta sincronizada (D:\..., \\servidor\...).
#>
param(
    [string]$Root = (Join-Path $env:USERPROFILE 'devtools'),
    [string]$BackupPath = (Join-Path $env:USERPROFILE 'devtools\backups'),
    [string]$Offsite = '',
    [int]$Port = 3306
)
$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$envFile = Join-Path $repo '.env'
$secrets = Join-Path $Root 'secrets'
$keyFile = Join-Path $secrets 'backup.key'
if (-not (Test-Path $envFile)) { throw 'Falta .env: ejecuta primero db-setup.ps1.' }
if ((Get-Content $envFile) -match '^DB_BACKUP_USERNAME=.+') { throw 'Los respaldos ya están configurados en .env. No se cambió nada.' }

function Set-Private([string]$dir) {
    New-Item -ItemType Directory -Force -Path $dir | Out-Null
    icacls $dir /inheritance:r /grant:r "${env:USERDOMAIN}\${env:USERNAME}:(OI)(CI)F" /Q | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "No se pudo restringir el acceso a $dir" }
}
Set-Private $BackupPath
Set-Private $secrets

$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'.ToCharArray()
$bytes = New-Object byte[] 32; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$password = -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })

# CREATE USER sin IF NOT EXISTS: si ya existe, falla y no se modifica. La sentencia va por stdin, no en la línea de comandos.
$sql = @"
CREATE USER 'bs_backup'@'localhost' IDENTIFIED BY '$password';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON business_suite.* TO 'bs_backup'@'localhost';
GRANT SHOW_ROUTINE ON *.* TO 'bs_backup'@'localhost';
"@
$env:MYSQL_PWD = (Get-Content (Join-Path $secrets 'mysql-root.txt') -Raw).Trim()
try {
    $sql | & (Join-Path $Root 'mysql\bin\mysql.exe') '--no-defaults' '--user=root' '--host=127.0.0.1' "--port=$Port"
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear bs_backup. No se cambió .env.' }
} finally { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }

$values = [ordered]@{
    BACKUP_PATH = $BackupPath -replace '\\', '/'
    BACKUP_KEY_FILE = $keyFile -replace '\\', '/'
    BACKUP_OFFSITE_PATH = $Offsite -replace '\\', '/'
    BACKUP_MYSQL_BIN = (Join-Path $Root 'mysql\bin') -replace '\\', '/'
    DB_BACKUP_USERNAME = 'bs_backup'
    DB_BACKUP_PASSWORD = $password
}
$lines = New-Object System.Collections.Generic.List[string]
$lines.AddRange([string[]][IO.File]::ReadAllLines($envFile))
$lines.Add(''); $lines.Add('# Respaldos (backup-setup.ps1)')
foreach ($k in $values.Keys) { $lines.Add("$k=`"$($values[$k])`"") }
[IO.File]::WriteAllLines($envFile, $lines, [Text.UTF8Encoding]::new($false))

if (-not (Test-Path $keyFile)) {
    Push-Location $repo
    try { & (Join-Path $Root 'php\php.exe') artisan backup key --no-ansi; if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear la clave.' } } finally { Pop-Location }
}
Write-Host "Respaldos en $BackupPath. Copia $keyFile a otro lugar seguro: sin ella no se pueden recuperar."