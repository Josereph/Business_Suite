# PROGRESO — Fase 2

Última actualización: 29-11-2026

Regla del repositorio: no se hacen commits ni push sin autorización expresa del dueño del producto. El commit `eeab295` (Entrega A) ya está en `origin/main`. Todo lo posterior, desde la Entrega B, está sin confirmar en el árbol de trabajo.

> La puerta de la Fase 3 (Bloque 0, 29-11-2026) quedó **bloqueada** porque faltaban las entregas B a I. Según el prompt de la Fase 3 §4.4, el trabajo para completarlas se registra aquí como Fase 2. Estado de la puerta: [fase-3/MATRIZ-ACEPTACION.md](fase-3/MATRIZ-ACEPTACION.md).

## Resumen por entrega

| Entrega | Estado |
|---------|--------|
| A — Preparación | Verificada localmente (29-11-2026) en un segundo equipo, siguiendo la guía. Corregidos H-001 (PHP 8.3 en el lock) y H-002 (pruebas que dependían de `public/build`). CI sin resultado confirmado |
| B — Núcleo | **Implementada y probada localmente.** Pendientes menores: logotipo y archivos (requieren el servicio de archivos, Entrega H), catálogos fiscales versionados y MFA (Entrega G) |
| C — Catálogo y terceros | Pendiente (siguiente) |
| D — Inventario | Pendiente |
| E — Operaciones comerciales | Pendiente |
| F — Inteligencia | Pendiente |
| G — Plataforma SaaS | Pendiente |
| H — Integraciones | Pendiente |
| I — Integración completa | Pendiente |

---

## Entrega A — Preparación

### Diagnóstico inicial

- Repositorio: rama `main`, limpio, un commit (`73676c5 Initial commit`) con un README de 2 líneas. Remoto `origin` → `github.com/Josereph/Business_Suite`. No había código previo.
- Documentación: el documento de la Fase 0 y el prompt de la Fase 2, copiados ahora a [docs/fase-0/](fase-0/).
- Entorno: Windows 11 Pro 10.0.26300, Ryzen 5 3550H (8 hilos), 12,9 GB de RAM y 286,9 GB libres. Sin permisos de administrador, sin WSL ni Docker, y sin PHP, Composer, Node, MySQL ni Redis instalados. Git 2.53.0.
- Red: hay acceso a windows.php.net, getcomposer.org, nodejs.org, packagist, npm y cdn.mysql.com. dev.mysql.com responde 403, pero el CDN sirve los mismos archivos.

### Trabajo terminado

1. Herramientas portables instaladas en `%USERPROFILE%\devtools`, cada una verificada contra su fuente oficial ([ADR 0002](adr/0002-entorno-desarrollo-windows-portable.md)):
   - PHP 8.4.28 NTS x64. SHA-256 `c1f92805…47ac1ed` verificado. Extensiones: bcmath, intl, mbstring, pdo_mysql, sodium, gd, zip, fileinfo, curl, openssl y OPcache. Argon2id disponible.
   - Composer 2.11.3. SHA-256 `04f8b003…a65113ec` verificado.
   - Node 26.13.1 LTS y npm 11.20.0. SHA-256 `e2edda75…2474f1f7` verificado.
   - MySQL 8.4.13 LTS. MD5 `7b94489d…a25a8` verificado y firma PGP **válida** de MySQL Release Engineering (`BCA4 3417 … A8D3 785C`).
2. MySQL 8.4.13 inicializado como proceso de usuario: solo 127.0.0.1, UTC, utf8mb4, InnoDB, modo estricto y registro de consultas lentas (más de 1 s).
3. Bases `business_suite` y `business_suite_test`, con usuarios de privilegios separados ([ADR 0004](adr/0004-privilegios-base-de-datos.md)).
4. Laravel 13.44.1 instalado sobre el repositorio, conservando el README original.
5. Configuración:
   - Argon2id.
   - Idioma `es`.
   - Zona de almacenamiento UTC y zona comercial `America/El_Salvador` ([config/business.php](../config/business.php)).
   - Conexión `mysql_migrator` para las migraciones.
   - Escalas decimales aprobadas documentadas en la configuración.
   - `.env.example` completo (BD, Redis, correo, sesiones, colas, archivos, logs, caché e integraciones apagadas).
   - `.env.testing.example`.
   - `.gitignore` que excluye secretos, respaldos y volcados.
6. Frontend: se sustituyó Tailwind por Bootstrap 5.3.9, Bootstrap Icons 1.13.2 y Sass, compilados con Vite 8 sin CDN. Se crearon los tokens de diseño iniciales y se eliminó axios (se usará Fetch API).
7. Calidad:
   - Pint (preset Laravel).
   - Larastan 3.15 / PHPStan 2.3.7 a nivel 6.
   - PHPUnit 12.5 sobre MySQL 8.4 (SQLite eliminado de la configuración de pruebas).
   - Barrera que impide ejecutar pruebas fuera de una base `_test`.
8. CI: [.github/workflows/ci.yml](../.github/workflows/ci.yml).
   - Backend con PHP 8.4 y 8.3, MySQL 8.4 y Redis 8: `composer validate`, `composer audit`, Pint, Larastan, migraciones desde cero, rollback y re-migración, y pruebas.
   - Frontend: `npm ci`, `npm audit` y build.
9. Documentación: [README](../README.md), [instalacion.md](instalacion.md), [decisiones.md](decisiones.md) y ADR 0001 a 0004.

### Archivos creados o modificados

- Modificado: `README.md`.
- Creados (esqueleto de Laravel adaptado): `app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/`, `artisan`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `phpunit.xml`, `vite.config.js`, `.editorconfig` y `.gitattributes`.
- Creados (propios):
  - Entorno: `.env.example`, `.env.testing.example`, `.gitignore`.
  - Configuración: `config/business.php`, `config/hashing.php`, `phpstan.neon`, `pint.json`.
  - CI: `.github/workflows/ci.yml`.
  - Scripts: `scripts/windows/{install-devtools,dev-env,mysql-dev,db-setup}.ps1`.
  - Frontend: `resources/scss/{_tokens,app}.scss`, `resources/views/layouts/public.blade.php`, `resources/views/public/home.blade.php`.
  - Pruebas: `tests/TestCase.php`, `tests/Feature/Environment/*`.
  - Documentación: `docs/*`.
- Modificados respecto al esqueleto: `config/app.php` (nombre e idioma), `config/database.php` (MySQL por defecto, utf8mb4_0900_ai_ci, InnoDB, UTC, conexión del migrador), `routes/web.php`, `resources/js/app.js`.
- Eliminados del esqueleto: `resources/css/app.css` (Tailwind), `resources/js/bootstrap.js` (axios), `resources/views/welcome.blade.php` y las pruebas de ejemplo.

### Migraciones

Por ahora solo existen las tres del esqueleto: `users` (con `password_reset_tokens` y `sessions`), `cache` y `jobs`. Se ejecutaron con `bs_migrator` en `business_suite` y en `business_suite_test`. El ciclo `migrate:fresh` → `migrate:rollback` → `migrate` funcionó sin errores.

En la Entrega B se reemplazará `users` por el modelo de identidad aprobado (ULID, membresías, tokens con hash). Como aún no hay ninguna base desplegada, se puede editar la migración inicial sin romper nada.

### Evidencia de comprobaciones (29-11-2026)

| Comprobación | Resultado |
|--------------|-----------|
| `php artisan test --env=testing` | **10 pruebas, 37 aserciones, todas aprobadas** (MySQL 8.4.13) |
| `vendor/bin/pint --test` | passed |
| `vendor/bin/phpstan analyse` (nivel 6) | `[OK] No errors` |
| `composer validate --strict` | válido |
| `composer audit` | sin avisos de seguridad |
| `npm audit` | 0 vulnerabilidades |
| `npm run build` | compilado (CSS de 316 kB, 46 kB con gzip; JS de 80 kB) |
| `bs_app` intenta `CREATE TABLE` | `1142 CREATE command denied`: correcto |
| `php artisan serve` + `GET /` y `GET /up` | 200 y 200; no hay errores en los logs |

Pruebas incluidas:

- Motor MySQL 8.4.x; sesión en UTC; modo estricto; todas las tablas en InnoDB y utf8mb4.
- Rechazo de valores fuera de rango en DECIMAL(19,2).
- Arranque de la aplicación, endpoint de salud y hash Argon2id.
- La barrera de pruebas rechaza una base que no sea `_test` y un `APP_ENV` distinto de `testing`.

### Problemas encontrados y resueltos

- El checksum de Composer llegaba como bytes y el script lo rechazaba. Se corrigió la lectura; la verificación sí detectó el desajuste, que era lo esperado.
- El argumento `-P$Port` no se interpolaba en PowerShell. Se corrigió y root quedó con una contraseña aleatoria.
- PowerShell 5.1 corrompe los acentos de archivos UTF-8 sin BOM. Los scripts `.ps1` se guardan con BOM y los demás archivos se editan sin pasar por PowerShell.

### Limitaciones conocidas

- La CI del commit `eeab295` no podía pasar: H-001 (lock con PHP 8.4) y H-002 (falta de `public/build` en el job backend). Ambos están corregidos en el árbol de trabajo, y la corrección se verificará cuando se autorice el commit.
- No hay Redis local: ver [ADR 0003](adr/0003-redis-solo-en-ci-y-produccion.md).
- No hay Docker: no se incluye `compose.yaml` porque no se podría probar aquí.
- `php artisan pail` depende de pcntl, que no existe en Windows; `composer dev` ya no lo usa (H-005).
- MySQL local no es un servicio: hay que arrancarlo con `mysql-dev.ps1 start`.

### Decisiones pendientes y dependencias externas

Ver [decisiones.md](decisiones.md), pendientes P1 a P10. Los más relevantes:

- P1: falta el documento original del plan (CR1–CR10, planes y precios).
- P2: confirmar que el repositorio es privado.
- P3 y P4: DTE y Wompi quedan apagados.

## Entrega B — Núcleo (29-11-2026)

Diseño completo en [ADR 0005](adr/0005-tenencia-y-control-de-acceso.md).

### Implementado

- **Tenancy**: `CompanyContext`, `BelongsToCompany` con un `CompanyScope` que falla sin contexto, `ResolveCompanyContext` (membresía verificada en cada solicitud, antes de resolver los modelos de la URL), `MembershipDirectory` y FK compuestas con `TenantSchema`.
- **Identidad**: `users` con ULID público. Membresías por empresa con roles y sucursales autorizadas.
- **Autenticación**:
  - Registro de empresa y propietario en una sola transacción.
  - Inicio de sesión con bloqueo creciente y respuestas genéricas de tiempo constante; rotación de sesión.
  - Verificación de correo.
  - Recuperación de contraseña: token con hash, vencimiento y uso único; cierra las sesiones abiertas.
  - Cambio de contraseña, listado y cierre remoto de sesiones, historial `auth_events`.
  - Cambio de empresa auditado.
- **Invitaciones**: token de 256 bits guardado como SHA-256, vence en 7 días, de un solo uso y con fila bloqueada al aceptar. El correo debe coincidir. Cuentan contra el límite de usuarios.
- **RBAC**:
  - Catálogo global de 13 permisos y 10 roles iniciales configurables.
  - Permisos evaluados en el servidor (`Gate::before` + `can:`).
  - Nadie concede permisos que no tiene; solo un propietario concede el rol propietario.
  - El último propietario está protegido; una suspensión corta el acceso y cierra las sesiones.
- **Auditoría**: `AuditLogger`, con antes y después, motivo, IP y sucursal. Es inmutable en el modelo y en MySQL: `db:grant-app` da a la aplicación solo `SELECT, INSERT`. Hay una pantalla de consulta con filtros en la zona horaria de la empresa.
- **Límites de plan**:
  - `EntitlementService`, con excepciones autorizadas que vencen.
  - Límites de usuarios, sucursales y puntos de venta.
  - El middleware `subscription` bloquea las escrituras cuando la suscripción vence, aunque sea a mitad de sesión (CR8).
- **Empresa**: datos tributarios (NIT, NRC, actividad, dirección por departamento, municipio y distrito), zona horaria, formato de fecha y precios con o sin IVA.
- **Sucursales y puntos de venta**: alta, edición, archivado con motivo, reactivación, responsable, código de establecimiento y de punto de venta (4 caracteres), y cambio de sucursal de trabajo.
- **Interfaz**:
  - Layout con navegación por permisos, selector de empresa y de sucursal, y menú de usuario.
  - Componentes reutilizables y estados vacíos.
  - Protección contra doble envío y confirmaciones.
  - CSP estricta con nonce: sin scripts ni estilos en línea.
  - Accesibilidad: salto al contenido, etiquetas, `aria-invalid` y foco visible.
- **Seguridad**: cabeceras (CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS bajo HTTPS); `Model::shouldBeStrict()` fuera de producción.
- **Comandos**: `business:sync-catalog`, `business:create-owner` (sin contraseña fija) y `db:grant-app`.

### Migraciones

- `0001_01_01_000000_create_users_table` (reescrita: ULID, estado y último acceso; aún no había ninguna base desplegada).
- `2026_11_29_000100_create_core_tables`: 19 tablas (plataforma, empresa, suscripción, acceso, sucursales, invitaciones, auditoría).
- Verificado con `migrate:fresh --database=mysql_migrator`, `db:grant-app` (28 tablas, 4 de solo inserción) y `business:sync-catalog`.

### Evidencia (29-11-2026, Windows 11 Home, PHP 8.4.28, MySQL 8.4.13)

| Comprobación | Resultado |
|--------------|-----------|
| `php artisan test --env=testing` | **48 pruebas, 364 aserciones, todas aprobadas** |
| `vendor/bin/phpstan analyse` (nivel 6) | sin errores |
| `vendor/bin/pint` | aplicado |
| `npm run build` | compilado (CSS de 322 kB, 48 kB con gzip; JS de 84 kB) |
| `php artisan serve` + `GET /ingresar` | 200; CSP con nonce y recursos compilados con nonce; `/app` sin sesión → 302 a `/ingresar` |
| `business:create-owner` | empresa creada y enlace enviado (`passwords.sent`) |
| `php artisan test --group=redis` | **SIN VERIFICAR** en local (sin Redis en Windows); obligatorio en CI |

Pruebas agregadas:

- `Isolation/CrossCompanyAccessTest` (CR4): 16 rutas con identificadores ajenos, cuerpos con identificadores ajenos, sesión manipulada, FK compuesta y cobertura obligatoria de rutas.
- `Architecture/SchemaConventionsTest`.
- `Auth/RegistrationAndLoginTest`.
- `Authorization/AccessControlTest`.
- `Users/InvitationTest`.
- `Entitlements/PlanLimitsTest` (incluye CR8).
- `Audit/AuditImmutabilityTest` (privilegios reales de MySQL).
- `Ui/PageRenderingTest`: todas las pantallas GET, con CSP sin `unsafe-inline` y sin estilos en línea.
- `Infrastructure/RedisIntegrationTest`.

## Respaldos y recuperación (30-11-2026)

Diseño: [ADR 0006](adr/0006-respaldos-y-recuperacion.md). Manuales: [respaldos](operacion/respaldos.md) y [restauración](operacion/restauracion.md).

Creados: `app/Core/Backup/` (13 clases), `app/Console/Commands/BackupCommand.php`, `config/backup.php`, `scripts/backup/decrypt.php`, `scripts/windows/backup-setup.ps1`, `scripts/windows/scheduler-task.ps1`, `tests/Feature/Backup/BackupTest.php` y los tres documentos. Modificados: `config/database.php`, `routes/console.php`, `.env.example`, `.github/workflows/ci.yml`, `BusinessRulesTest` (dejaba archivos en el almacenamiento real) y documentación. Sin migraciones.

| Comprobación (30-11-2026) | Resultado |
|---------------------------|-----------|
| Copia previa del proyecto | Base restaurada en otra instancia, idéntica byte a byte (73 tablas); repositorio clonado |
| Suite completa | 106 pruebas, 1721 aserciones, 0 fallos. `redis` SIN VERIFICAR en local |
| Guardas | 7 eliminadas a propósito; las pruebas detectaron las 7 |
| Simulacro con la base de desarrollo | 73 tablas, 323 filas y 7 archivos idénticos; conciliada; original sin cambios; 5,6 s |
| Ensayo de servidor perdido | Copia limpia, `.env` mínimo, otro MySQL y `bs_restore`: base, archivos y configuración recuperados; la aplicación arranca y concilia |
| `bs_backup` | UPDATE, DELETE, DROP y CREATE rechazados (1142) |

Pendiente: segunda ubicación real, activar la programación, recuperación a un momento exacto, restauración de una sola empresa, Linux y CI (SIN VERIFICAR), y medir tiempos con volumen real.

## Próxima entrega

**Entrega C — Catálogo y terceros**:

- Productos y servicios, categorías, marcas, unidades y conversiones, y presentaciones.
- Motor de impuestos versionado (pendiente P5 para retención y percepción).
- Historial de precios.
- Clientes y proveedores con CRM básico.
- Importación CSV con vista previa (CR9).

Antes de continuar se necesita del dueño del producto:

- Autorización para hacer commit y push, para que la CI valide H-001, H-002 y H-004.
- `Prompt-maestro-original.md` (P1).
- Confirmar que el repositorio es privado (P2).
