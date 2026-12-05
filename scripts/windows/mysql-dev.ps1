<#
.SYNOPSIS
    Gestiona la instancia local de MySQL 8.4 para desarrollo (sin servicio de Windows, sin administrador).

.EXAMPLE
    .\scripts\windows\mysql-dev.ps1 init     # crea el directorio de datos (una sola vez)
    .\scripts\windows\mysql-dev.ps1 start
    .\scripts\windows\mysql-dev.ps1 stop
    .\scripts\windows\mysql-dev.ps1 status

.NOTES
    - El directorio de datos vive fuera del repositorio: %USERPROFILE%\devtools\mysql-data
    - Escucha solo en 127.0.0.1.
    - 'init' genera una contraseña aleatoria para root y la guarda en
      %USERPROFILE%\devtools\secrets\mysql-root.txt (fuera del repositorio, solo para el usuario).
#>
param(
    [Parameter(Position = 0, Mandatory)][ValidateSet('init', 'start', 'stop', 'status')][string]$Action,
    [string]$Root = (Join-Path $env:USERPROFILE 'devtools'),
    [int]$Port = 3306
)
$ErrorActionPreference = 'Stop'

$base = Join-Path $Root 'mysql'
$data = Join-Path $Root 'mysql-data'
$secrets = Join-Path $Root 'secrets'
$cnf = Join-Path $Root 'mysql-dev.ini'
$bin = Join-Path $base 'bin'
$rootPwFile = Join-Path $secrets 'mysql-root.txt'

function Write-Config {
    $b = $base -replace '\\', '/'
    $d = $data -replace '\\', '/'
    @"
[mysqld]
basedir=$b
datadir=$d
port=$Port
bind-address=127.0.0.1
mysqlx=OFF
character-set-server=utf8mb4
collation-server=utf8mb4_0900_ai_ci
default-time-zone=+00:00
default-storage-engine=InnoDB
sql-mode=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
innodb_buffer_pool_size=512M
max_connections=200
log-error=$d/mysqld.err
slow_query_log=ON
slow_query_log_file=$d/slow.log
long_query_time=1

[client]
port=$Port
host=127.0.0.1
default-character-set=utf8mb4
"@ | Set-Content -Path $cnf -Encoding ascii
}

function Test-Running {
    $c = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    return [bool]$c
}

switch ($Action) {
    'init' {
        if (Test-Path $data) { throw "El directorio de datos ya existe: $data. No se reinicializa para no perder datos." }
        Write-Config
        New-Item -ItemType Directory -Force -Path $secrets | Out-Null
        & (Join-Path $bin 'mysqld.exe') "--defaults-file=$cnf" --initialize-insecure --console
        if ($LASTEXITCODE -ne 0) { throw 'mysqld --initialize falló' }
        & $PSCommandPath start -Root $Root -Port $Port
        # Contraseña aleatoria de 32 caracteres para root.
        $bytes = New-Object byte[] 24; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
        $pw = [Convert]::ToBase64String($bytes) -replace '[+/=]', 'x'
        # H-007: la sentencia viaja por la entrada estándar, nunca como argumento: la línea de
        # comandos de un proceso es visible para otros procesos del equipo (Administrador de
        # tareas, WMI) y MySQL advierte "Using a password on the command line interface can be insecure".
        # Sin -p ni --skip-password: root aún no tiene contraseña y --skip-password también
        # provoca la advertencia de contraseña en la línea de comandos.
        "ALTER USER 'root'@'localhost' IDENTIFIED BY '$pw';" | & (Join-Path $bin 'mysql.exe') --no-defaults -uroot "-h127.0.0.1" "-P$Port"
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo fijar la contraseña de root' }
        Set-Content -Path $rootPwFile -Value $pw -NoNewline -Encoding ascii
        # Solo el usuario actual puede leer el archivo (sin permisos heredados).
        & icacls $rootPwFile /inheritance:r /grant:r "$($env:USERNAME):(R,W)" | Out-Null
        Write-Host "Contraseña de root guardada en $rootPwFile"
    }
    'start' {
        if (Test-Running) { Write-Host "MySQL ya escucha en 127.0.0.1:$Port"; return }
        if (-not (Test-Path $cnf)) { Write-Config }
        Start-Process -FilePath (Join-Path $bin 'mysqld.exe') -ArgumentList "--defaults-file=`"$cnf`"" -WindowStyle Hidden
        for ($i = 0; $i -lt 60; $i++) { if (Test-Running) { break }; Start-Sleep -Milliseconds 500 }
        if (-not (Test-Running)) { throw "MySQL no arrancó. Revisa $data\mysqld.err" }
        Write-Host "MySQL escuchando en 127.0.0.1:$Port"
    }
    'stop' {
        if (-not (Test-Running)) { Write-Host 'MySQL no está en ejecución'; return }
        $pw = Get-Content $rootPwFile -Raw
        $env:MYSQL_PWD = $pw
        & (Join-Path $bin 'mysqladmin.exe') -uroot "-h127.0.0.1" "-P$Port" shutdown
        Remove-Item Env:\MYSQL_PWD
        Write-Host 'MySQL detenido'
    }
    'status' {
        if (Test-Running) { Write-Host "MySQL escuchando en 127.0.0.1:$Port" } else { Write-Host 'MySQL detenido' }
    }
}
