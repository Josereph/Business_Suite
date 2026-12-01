# Instalación del entorno de desarrollo

Este procedimiento reconstruye el entorno desde cero. Está verificado en Windows 11 Pro sin permisos de administrador (29-11-2026). Para Linux, consulta la sección final.

## Windows 11 (verificado)

Requisito previo: Git para Windows. Todo lo demás lo instalan los scripts.

```powershell
# 1. Herramientas portables verificadas por checksum (PHP 8.4, Composer, Node 26 LTS, MySQL 8.4)
powershell -ExecutionPolicy Bypass -File scripts\windows\install-devtools.ps1

# 2. Cargar las herramientas en la terminal actual (en cada terminal nueva)
. .\scripts\windows\dev-env.ps1

# 3. MySQL 8.4: inicializar (solo la primera vez) y arrancar
.\scripts\windows\mysql-dev.ps1 init      # crea los datos y una contraseña aleatoria de root
.\scripts\windows\mysql-dev.ps1 start     # en los siguientes arranques del equipo

# 4. Bases de datos, usuarios y credenciales (.env y .env.testing)
.\scripts\windows\db-setup.ps1

# 5. Dependencias, clave de la aplicación, migraciones y frontend
composer install
php artisan key:generate
composer migrate                # migraciones (usuario migrador) + privilegios por tabla + catálogo del sistema
npm install
npm run build
```

> Si PowerShell bloquea los scripts, ejecútalos con `powershell -ExecutionPolicy Bypass -File <script>`.

### Iniciar la aplicación

```powershell
. .\scripts\windows\dev-env.ps1
.\scripts\windows\mysql-dev.ps1 start
php artisan serve                 # http://127.0.0.1:8000
php artisan queue:work            # colas, en otra terminal
php artisan schedule:work         # tareas programadas, en otra terminal
npm run dev                       # recarga en caliente del frontend (opcional)
```

### Calidad y pruebas

```powershell
composer lint       # formato (Pint)
composer analyse    # análisis estático (Larastan nivel 6)
composer test       # pruebas sobre business_suite_test en MySQL 8.4
composer check      # las tres anteriores
```

Las pruebas solo arrancan si `APP_ENV=testing` y la base termina en `_test` (ver [tests/TestCase.php](../tests/TestCase.php)). No pueden ejecutarse por error sobre la base de desarrollo ni sobre la de producción.

Las pruebas que necesitan Redis forman el grupo `redis`. `phpunit.xml` las excluye porque en Windows no hay Redis (ADR 0003); la CI las ejecuta con `php artisan test --group=redis`.

### Usuario propietario inicial

```powershell
php artisan business:create-owner --email=dueno@empresa.com --name="Nombre" --company="Nombre comercial"
```

El comando crea la empresa completa: suscripción con el plan de registro, diez roles iniciales, la membresía de propietario, la casa matriz y la caja principal. **No fija ninguna contraseña**: envía al correo un enlace de un solo uso para definirla. En desarrollo el correo se escribe en `storage/logs/laravel-*.log` (`MAIL_MAILER=log`).

También se puede registrar una empresa desde `/registro`, salvo que `BUSINESS_REGISTRATION_OPEN=false`.

### Actualizar un entorno anterior a la Entrega B

La Entrega B cambia los privilegios de MySQL: el migrador necesita `GRANT OPTION` y existe el usuario de pruebas `bs_test_app`. Vuelve a ejecutar `.\scripts\windows\db-setup.ps1` (regenera las credenciales en `.env` y `.env.testing`) y después `composer migrate`. La migración inicial de `users` cambió: si tu base tenía la versión antigua, crea una base nueva. **No uses `migrate:fresh` en desarrollo: borra todos los datos**, y el sistema lo rechaza fuera de `APP_ENV=testing` (H-010).

### Respaldos

```powershell
.\scripts\windows\backup-setup.ps1     # carpetas privadas, clave, usuario de solo lectura
php artisan backup run
php artisan backup drill latest         # prueba de recuperación en una instancia temporal
```

Manual: [operacion/respaldos.md](operacion/respaldos.md). **Haz un respaldo antes de cada migración.**

## Separación de entornos

| Entorno | Archivo | Base | Notas |
|---------|---------|------|-------|
| Desarrollo | `.env` | `business_suite` | Usuario `bs_app` (DML por tabla; auditoría solo `SELECT, INSERT`) y `bs_migrator` (DDL y `GRANT OPTION`) |
| Pruebas | `.env.testing` | `business_suite_test` | Usuario `bs_test`; `bs_test_app` reproduce los privilegios de la aplicación para probarlos. La suite se niega a correr sobre otra base |
| Producción | `.env` en el servidor | definida en el despliegue | `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, Redis y SMTP reales |

Ningún archivo `.env*` con valores reales entra en Git. Solo se versionan `.env.example` y `.env.testing.example`.

## Linux (servidor objetivo)

La CI ([.github/workflows/ci.yml](../.github/workflows/ci.yml)) reproduce el entorno sobre Ubuntu 24.04: PHP 8.4 y 8.3, MySQL 8.4 y Redis 8. Los pasos equivalentes son:

```bash
composer install
cp .env.example .env && php artisan key:generate
# crear las bases y los usuarios con los privilegios de docs/adr/0004
php artisan migrate --database=mysql_migrator --force
npm ci && npm run build
php artisan test --env=testing
```

La guía de despliegue en producción (Nginx, PHP-FPM, supervisor de colas, cron del scheduler y TLS) se preparará en la Fase 3, sobre el servidor definido en el pendiente P8.

## Solución de problemas

| Síntoma | Causa | Solución |
|---------|-------|----------|
| `php` no se reconoce | No se cargó el entorno | `. .\scripts\windows\dev-env.ps1` |
| `SQLSTATE[HY000] [2002]` | MySQL detenido | `.\scripts\windows\mysql-dev.ps1 start` |
| `CREATE command denied to user 'bs_app'` al migrar | Se migró con el usuario de la aplicación | `composer migrate` |
| `Pruebas abortadas: APP_ENV=...` | Falta `.env.testing` o apunta a otra base | Ejecuta `db-setup.ps1` |
| `npm warn install-scripts @parcel/watcher` | npm 11 bloquea scripts de instalación | Es esperado; no hace falta aprobarlo |
