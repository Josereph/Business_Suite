# PROGRESO — Fase 2

Última actualización: 29-11-2026

Regla del repositorio: no se hacen commits ni push salvo autorización expresa. Todo el trabajo queda sin confirmar en el árbol de trabajo.

## Resumen por entrega

| Entrega | Estado |
|---------|--------|
| A — Preparación | **Terminada y verificada localmente.** CI escrita, pero no ejecutada porque no se ha hecho push |
| B — Núcleo | Pendiente (siguiente) |
| C — Catálogo y terceros | Pendiente |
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

- **La CI no se ha ejecutado** porque no se ha hecho push (por regla del proyecto). La paridad con Linux y Redis queda sin verificar hasta que el workflow corra en GitHub.
- No hay Redis local: ver [ADR 0003](adr/0003-redis-solo-en-ci-y-produccion.md).
- No hay Docker: no se incluye `compose.yaml` porque no se podría probar aquí.
- `php artisan pail` y `composer dev` dependen de pcntl, que no existe en Windows.
- MySQL local no es un servicio: hay que arrancarlo con `mysql-dev.ps1 start`.

### Decisiones pendientes y dependencias externas

Ver [decisiones.md](decisiones.md), pendientes P1 a P10. Los más relevantes:

- P1: falta el documento original del plan (CR1–CR10, planes y precios).
- P2: confirmar que el repositorio es privado.
- P3 y P4: DTE y Wompi quedan apagados.

## Próxima entrega

**Entrega B — Núcleo**:

- Estructura `app/Core` y `app/Modules`.
- Tenancy con `company_id`, contexto de empresa, scopes obligatorios y FK compuestas.
- Identidad con ULID y membresías.
- Autenticación completa.
- RBAC.
- Auditoría inmutable con grants por tabla.
- Servicio de entitlements.
- Empresas, sucursales y puntos de venta.
- Primeras pruebas de aislamiento con dos empresas.
