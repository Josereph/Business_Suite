<#
.SYNOPSIS
    Crea las bases de datos y los usuarios MySQL de BUSINESS SUITE para desarrollo y pruebas,
    y escribe las credenciales generadas en .env y .env.testing (ambos ignorados por Git).

.DESCRIPTION
    Bases:
      business_suite       desarrollo
      business_suite_test  pruebas automatizadas (las pruebas se niegan a correr en otra base)
    Usuarios (separación de privilegios, ver docs/adr/0004-privilegios-base-de-datos.md):
      bs_migrator  DDL + DML sobre business_suite (solo para migraciones)
      bs_app       DML sobre business_suite (la aplicación en ejecución)
      bs_test      todo sobre business_suite_test
    Es idempotente: si un usuario existe, se le asigna una contraseña nueva y se reescribe el .env.

.PARAMETER RootPasswordFile
    Archivo con la contraseña de root de la instancia local (lo crea mysql-dev.ps1 init).
#>
param(
    [string]$RootPasswordFile = (Join-Path $env:USERPROFILE 'devtools\secrets\mysql-root.txt'),
    [string]$MySqlBin = (Join-Path $env:USERPROFILE 'devtools\mysql\bin'),
    [string]$DbHost = '127.0.0.1',
    [int]$Port = 3306
)
$ErrorActionPreference = 'Stop'
$repo = Resolve-Path (Join-Path $PSScriptRoot '..\..')

function New-Secret([int]$n = 32) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'.ToCharArray()
    $bytes = New-Object byte[] $n
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
}

$pwMigrator = New-Secret; $pwApp = New-Secret; $pwTest = New-Secret; $pwTestApp = New-Secret

# El migrador tiene GRANT OPTION para aplicar los privilegios por tabla del usuario de la
# aplicación (php artisan db:grant-app). bs_app NO recibe DML a nivel de base: lo recibe
# tabla por tabla, de modo que la auditoría sea solo inserción (ADR 0004).
# bs_test_app reproduce esos privilegios en la base de pruebas para probarlos.
$sql = @"
CREATE DATABASE IF NOT EXISTS business_suite CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE IF NOT EXISTS business_suite_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER IF NOT EXISTS 'bs_migrator'@'localhost' IDENTIFIED BY '$pwMigrator';
ALTER USER 'bs_migrator'@'localhost' IDENTIFIED BY '$pwMigrator';
GRANT ALL PRIVILEGES ON business_suite.* TO 'bs_migrator'@'localhost' WITH GRANT OPTION;

CREATE USER IF NOT EXISTS 'bs_app'@'localhost' IDENTIFIED BY '$pwApp';
ALTER USER 'bs_app'@'localhost' IDENTIFIED BY '$pwApp';
REVOKE IF EXISTS SELECT, INSERT, UPDATE, DELETE ON business_suite.* FROM 'bs_app'@'localhost';
GRANT CREATE TEMPORARY TABLES, LOCK TABLES, EXECUTE ON business_suite.* TO 'bs_app'@'localhost';

CREATE USER IF NOT EXISTS 'bs_test'@'localhost' IDENTIFIED BY '$pwTest';
ALTER USER 'bs_test'@'localhost' IDENTIFIED BY '$pwTest';
GRANT ALL PRIVILEGES ON business_suite_test.* TO 'bs_test'@'localhost' WITH GRANT OPTION;

CREATE USER IF NOT EXISTS 'bs_test_app'@'localhost' IDENTIFIED BY '$pwTestApp';
ALTER USER 'bs_test_app'@'localhost' IDENTIFIED BY '$pwTestApp';
GRANT CREATE TEMPORARY TABLES, LOCK TABLES, EXECUTE ON business_suite_test.* TO 'bs_test_app'@'localhost';

FLUSH PRIVILEGES;
"@

$env:MYSQL_PWD = (Get-Content $RootPasswordFile -Raw).Trim()
try {
    $sql | & (Join-Path $MySqlBin 'mysql.exe') -uroot "-h$DbHost" "-P$Port"
    if ($LASTEXITCODE -ne 0) { throw 'Falló la creación de bases o usuarios' }
} finally { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }

function Set-EnvValue([string]$file, [string]$key, [string]$value) {
    $lines = if (Test-Path $file) { [IO.File]::ReadAllLines($file) } else { @() }
    $found = $false
    $lines = $lines | ForEach-Object {
        if ($_ -match "^\s*#?\s*$key=") { $found = $true; "$key=$value" } else { $_ }
    }
    if (-not $found) { $lines += "$key=$value" }
    [IO.File]::WriteAllLines($file, [string[]]$lines, [Text.UTF8Encoding]::new($false))
}

$envFile = Join-Path $repo '.env'
if (-not (Test-Path $envFile)) { Copy-Item (Join-Path $repo '.env.example') $envFile }
Set-EnvValue $envFile 'DB_HOST' $DbHost
Set-EnvValue $envFile 'DB_PORT' "$Port"
Set-EnvValue $envFile 'DB_DATABASE' 'business_suite'
Set-EnvValue $envFile 'DB_USERNAME' 'bs_app'
Set-EnvValue $envFile 'DB_PASSWORD' $pwApp
Set-EnvValue $envFile 'DB_MIGRATOR_USERNAME' 'bs_migrator'
Set-EnvValue $envFile 'DB_MIGRATOR_PASSWORD' $pwMigrator

$testFile = Join-Path $repo '.env.testing'
if (-not (Test-Path $testFile)) { Copy-Item (Join-Path $repo '.env.testing.example') $testFile }
Set-EnvValue $testFile 'DB_HOST' $DbHost
Set-EnvValue $testFile 'DB_PORT' "$Port"
Set-EnvValue $testFile 'DB_DATABASE' 'business_suite_test'
Set-EnvValue $testFile 'DB_USERNAME' 'bs_test'
Set-EnvValue $testFile 'DB_PASSWORD' $pwTest
Set-EnvValue $testFile 'DB_MIGRATOR_USERNAME' 'bs_test'
Set-EnvValue $testFile 'DB_MIGRATOR_PASSWORD' $pwTest
Set-EnvValue $testFile 'DB_TEST_APP_USERNAME' 'bs_test_app'
Set-EnvValue $testFile 'DB_TEST_APP_PASSWORD' $pwTestApp

Write-Host 'Bases y usuarios listos. Credenciales escritas en .env y .env.testing (ignorados por Git).'
