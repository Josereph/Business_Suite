# MATRIZ DE ACEPTACIÓN

Estados: VERIFICADO, FALLA, NO IMPLEMENTADO, SIN VERIFICAR, BLOQUEADO POR TERCERO.

Evaluación de la puerta (Bloque 0): **29-11-2026**, sobre el árbol de trabajo derivado de `eeab295`, en Windows 11 Home 10.0.26200, PHP 8.4.28, MySQL 8.4.13, Node 26.13.1.

## 1. Criterios de la Fase 2 (prompt Fase 2, §42)

| # | Criterio | Implementación | Evidencia | Estado |
|---|----------|----------------|-----------|--------|
| 1 | Entorno instalable siguiendo la documentación | `docs/instalacion.md`, `scripts/windows/*` | Instalación desde cero en este equipo siguiendo la guía: `install-devtools.ps1` (4 checksums OK), `mysql-dev.ps1 init`, `db-setup.ps1`, `composer install`, `key:generate`, `composer migrate`, `npm ci`, `npm run build` (29-11-2026). Linux solo en CI, sin ejecutar | VERIFICADO (Windows) / SIN VERIFICAR (Linux) |
| 2 | BD creada desde cero con migraciones | `database/migrations` (solo esqueleto: users, cache, jobs) | `migrate --database=mysql_migrator` OK | VERIFICADO (solo esqueleto) |
| 3 | La aplicación inicia sin errores críticos | `routes/web.php` | `ApplicationBootTest`: `/` y `/up` 200 | VERIFICADO |
| 4 | Multiempresa funcionando | `app/Core/Tenancy`, ADR 0005 | Registro, membresías y cambio de empresa: `RegistrationAndLoginTest`, `CrossCompanyAccessTest` (29-11-2026) | VERIFICADO (local; núcleo B) |
| 5 | Aislamiento entre empresas probado | Scope obligatorio, FK compuestas, middleware antes de bindings | `CrossCompanyAccessTest` (16 rutas, cuerpos, sesión, FK, cobertura obligatoria) y `SchemaConventionsTest` | VERIFICADO para las rutas existentes; se amplía con cada módulo |
| 6 | Autenticación y recuperación | `app/Core/Auth` | `RegistrationAndLoginTest` (10 casos: bloqueo, token con hash y de un solo uso, vencimiento, sesiones). Envío real de correo: SIN VERIFICAR (P7) | VERIFICADO (con correo simulado en pruebas) |
| 7 | Roles y permisos en servidor | `app/Core/Authorization`, `AccessService` | `AccessControlTest` (403 en servidor, sin escalamiento, último propietario, suspensión con sesión activa, sucursales) | VERIFICADO |
| 8 | Auditoría de operaciones relevantes | `app/Core/Audit`, `db:grant-app` | `AuditImmutabilityTest` (modelo y privilegios reales de MySQL) | VERIFICADO para el núcleo; cada módulo nuevo debe auditar |
| 9 | Persistencia real en módulos empresariales | — | — | NO IMPLEMENTADO |
| 10 | Kardex consistente | — | — | NO IMPLEMENTADO |
| 11 | Costo promedio probado | — | — | NO IMPLEMENTADO |
| 12 | Compras actualizan inventario y saldos | — | — | NO IMPLEMENTADO |
| 13 | Ventas actualizan inventario, pagos, caja y saldos | — | — | NO IMPLEMENTADO |
| 14 | Devoluciones con movimientos compensatorios | — | — | NO IMPLEMENTADO |
| 15 | Reportes coinciden con documentos | — | — | NO IMPLEMENTADO |
| 16 | Límites de plan en servidor | `EntitlementService`, middleware `subscription` | `PlanLimitsTest` (sucursales, excepciones con vencimiento, CR8), `InvitationTest` (usuarios) | VERIFICADO (límites del núcleo) |
| 17 | Webhooks protegidos contra falsificación y duplicación | — | — | NO IMPLEMENTADO |
| 18 | Exportaciones respetan aislamiento | — | — | NO IMPLEMENTADO |
| 19 | Pruebas automatizadas implementadas y ejecutadas | `tests/Feature/*` | 48/48 aprobadas (29-11-2026); grupo `redis` SIN VERIFICAR en local; faltan los módulos C a I | FALLA (alcance incompleto) |
| 20 | Documentación actualizada | `docs/` | PROGRESO.md estaba desactualizado (H-003, ya corregido) | FALLA (falta documentar módulos inexistentes) |
| 21 | Sin funcionalidades críticas simuladas | — | No hay funcionalidades; tampoco simulaciones | VERIFICADO (vacuamente) |
| 22 | Sin errores críticos conocidos sin documentar | `docs/fase-3/HALLAZGOS.md` | H-001 y H-002 no estaban documentados; ahora lo están | VERIFICADO |
| 23 | Integraciones pendientes identificadas y apagadas | `.env.example` (`FISCAL_DTE_ENABLED`, `PAYMENTS_WOMPI_ENABLED`) | Banderas en `false`, pero no hay código que las lea | SIN VERIFICAR |
| 24 | Fase 3 posible sin reconstruir la arquitectura | ADR 0001–0004 | No hay arquitectura de módulos que evaluar | SIN VERIFICAR |

## 2. Entregas de la Fase 2 (prompt Fase 2, §41)

| Entrega | Contenido | Estado |
|---------|-----------|--------|
| A — Preparación | Entorno, dependencias, BD, CI inicial | VERIFICADO localmente; CI SIN VERIFICAR (H-001 y H-002 la rompían) |
| B — Núcleo | Tenancy, autenticación, membresías, RBAC, auditoría, entitlements, empresa, sucursales, puntos de venta | VERIFICADO localmente (48 pruebas). Pendiente: logotipo (servicio de archivos), catálogos fiscales versionados, MFA |
| C — Catálogo y terceros | Productos, servicios, categorías, marcas, unidades, impuestos, clientes, proveedores, CRM, importación | NO IMPLEMENTADO |
| D — Inventario | Saldos, kardex, costo promedio, ajustes, transferencias, conteos, conciliación | NO IMPLEMENTADO |
| E — Operaciones | Compras, tesorería, cajas, ventas, POS, cotizaciones, CxC, CxP, gastos, devoluciones | NO IMPLEMENTADO |
| F — Inteligencia | Dashboard, reportes, exportaciones, notificaciones, PDF, impresión térmica | NO IMPLEMENTADO |
| G — Plataforma SaaS | Planes, suscripciones, panel, pagos, webhooks, registro público | NO IMPLEMENTADO |
| H — Integraciones | API REST, archivos, correo, Redis, colas, pagos, preparación fiscal | NO IMPLEMENTADO |
| I — Integración completa | Pruebas cruzadas y extremo a extremo | NO IMPLEMENTADO |

## 3. Veredicto de la puerta

**FASE 3 BLOQUEADA.** Según el prompt de la Fase 3 §4.4 y el prompt de la Fase 2 §43, primero hay que completar las entregas B a I, en orden de dependencias y con las reglas de la Fase 2. Ese trabajo se registra como Fase 2 en `docs/PROGRESO.md`.

## 4. Casos críticos (prompt Fase 3 §8)

La definición original de CR1–CR10 está en `Prompt-maestro-original.md`, que no está en el repositorio (H-009). Se usa la lista del prompt de la Fase 3 §8.

| CR | Caso | Estado |
|----|------|--------|
| CR1 | Dos usuarios venden a la vez la última unidad | NO IMPLEMENTADO |
| CR2 | Falla una operación en una venta de varios productos | NO IMPLEMENTADO |
| CR3 | Solicitud de pago duplicada | NO IMPLEMENTADO |
| CR4 | Un usuario intenta ver datos de otra empresa | VERIFICADO para el núcleo (`CrossCompanyAccessTest`) |
| CR5 | Cajero intenta anular sin autorización | NO IMPLEMENTADO |
| CR6 | Devolución supera lo disponible | NO IMPLEMENTADO |
| CR7 | Compra recibida parcialmente | NO IMPLEMENTADO |
| CR8 | Suscripción vence durante una sesión activa | VERIFICADO (`PlanLimitsTest::test_cr8_…`); falta la tarea programada de cambio de estado (Entrega G) |
| CR9 | Importación con registros inválidos | NO IMPLEMENTADO |
| CR10 | Sucursal transfiere más de lo que tiene | NO IMPLEMENTADO |
