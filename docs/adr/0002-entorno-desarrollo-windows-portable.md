# ADR 0002 — Entorno de desarrollo Windows con binarios portables verificados

- Estado: aceptada
- Fecha: 29-11-2026

## Contexto

El equipo de desarrollo real usa Windows 11 Pro, no el Ubuntu que analizó la Fase 0. El usuario no tiene permisos de administrador, y no hay WSL ni Docker, así que no se pueden instalar servicios de Windows ni paquetes MSI que requieran elevación.

## Decisión

Las herramientas se instalan como binarios portables en `%USERPROFILE%\devtools`, fuera del repositorio, con [scripts/windows/install-devtools.ps1](../../scripts/windows/install-devtools.ps1). Cada archivo se descarga de su fuente oficial y se verifica antes de extraerlo:

| Herramienta | Versión | Origen | Verificación |
|-------------|---------|--------|--------------|
| PHP NTS x64 | 8.4.28 | windows.php.net | SHA-256 de `releases.json` |
| Composer | 2.11.3 | getcomposer.org | SHA-256 publicado |
| Node.js | 26.13.1 LTS | nodejs.org | `SHASUMS256.txt` |
| MySQL Community | 8.4.13 LTS | cdn.mysql.com | MD5 publicado + firma PGP de MySQL Release Engineering (`BCA4 3417 C3B4 85DD 128E C6D4 B7B3 B788 A8D3 785C`) |

- [scripts/windows/dev-env.ps1](../../scripts/windows/dev-env.ps1) añade las herramientas al PATH solo durante la sesión; el PATH del sistema no se modifica.
- [scripts/windows/mysql-dev.ps1](../../scripts/windows/mysql-dev.ps1) controla MySQL como un proceso de usuario (no como servicio). Escucha solo en 127.0.0.1, con datos en `%USERPROFILE%\devtools\mysql-data` y una contraseña de root aleatoria guardada en `%USERPROFILE%\devtools\secrets`.

## Consecuencias

- Cualquier desarrollador puede reconstruir el entorno con dos comandos sin ser administrador.
- MySQL no arranca solo al encender el equipo: hay que ejecutar `mysql-dev.ps1 start`.
- La paridad con producción (Linux) se garantiza en CI, que corre sobre Ubuntu con MySQL 8.4 y Redis.
