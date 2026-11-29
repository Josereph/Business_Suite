# Carga en la sesión actual de PowerShell las herramientas portables de BUSINESS SUITE.
# Uso:  . .\scripts\windows\dev-env.ps1
# No modifica el PATH permanente del sistema ni del usuario.
param([string]$Root = (Join-Path $env:USERPROFILE 'devtools'))

$dirs = @(
    (Join-Path $Root 'php'),
    (Join-Path $Root 'composer'),
    (Join-Path $Root 'node'),
    (Join-Path $Root 'mysql\bin')
)
foreach ($d in $dirs) {
    if (-not (Test-Path $d)) { Write-Warning "No existe $d. Ejecuta scripts\windows\install-devtools.ps1" }
}
$env:PATH = (($dirs + ($env:PATH -split ';')) | Where-Object { $_ } | Select-Object -Unique) -join ';'
$env:PHPRC = Join-Path $Root 'php'
$env:BS_DEVTOOLS = $Root
