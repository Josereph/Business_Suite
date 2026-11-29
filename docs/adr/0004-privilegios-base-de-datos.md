# ADR 0004 — Separación de privilegios en MySQL

- Estado: aceptada
- Fecha: 29-11-2026

## Contexto

La Fase 0 (sección 6) exige que el usuario de base de datos de la aplicación solo pueda **insertar y leer** en la auditoría. Si ese mismo usuario ejecutara migraciones, necesitaría DDL y la restricción perdería sentido.

## Decisión

| Usuario | Base | Privilegios | Uso |
|---------|------|-------------|-----|
| `bs_migrator` | `business_suite` | ALL | Solo `php artisan migrate --database=mysql_migrator` (o `composer migrate`) |
| `bs_app` | `business_suite` | SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES, LOCK TABLES, EXECUTE | La aplicación en ejecución (conexión `mysql`) |
| `bs_test` | `business_suite_test` | ALL | Suite de pruebas |

- En la Entrega B, cuando exista `audit_log`, se revocarán UPDATE y DELETE de `bs_app` sobre esa tabla y sobre `platform_audit_log`. MySQL no admite revocar un privilegio de tabla que se concedió a nivel de base, así que `bs_app` pasará a recibir sus permisos tabla por tabla mediante un script de grants versionado. Una prueba verificará que la modificación se rechaza.
- Las credenciales se generan al azar con [scripts/windows/db-setup.ps1](../../scripts/windows/db-setup.ps1) y solo se escriben en `.env` y `.env.testing`, ambos ignorados por Git.

## Verificación (29-11-2026)

`bs_app` intentó `CREATE TABLE` y MySQL respondió `1142 CREATE command denied to user 'bs_app'`.
