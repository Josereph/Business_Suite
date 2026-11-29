# ADR 0005 — Tenencia, control de acceso y límites de plan

- Estado: aceptada (aplica la Fase 0, secciones 4 a 6, y las decisiones D3 y D5)
- Fecha: 29-11-2026

## Contexto

Varias empresas comparten la misma base de datos. Si falla una sola barrera, no debe exponerse ningún dato. MySQL no tiene seguridad por filas, así que el aislamiento combina la aplicación y restricciones del esquema.

## Decisión

### Barreras de aislamiento (todas obligatorias)

| Barrera | Implementación | Prueba |
|---------|----------------|--------|
| Contexto | `ResolveCompanyContext` lo toma de la sesión y verifica una membresía activa en **cada** solicitud. Nunca acepta un `company_id` del navegador | `CrossCompanyAccessTest::test_session_company_without_membership_is_ignored` |
| Orden | El middleware `tenant` va antes de `SubstituteBindings` (lista de prioridad en `bootstrap/app.php`). Así, un ULID ajeno da 404 al resolver el modelo | `CrossCompanyAccessTest::test_foreign_ids_respond_404_and_leave_data_untouched` |
| Consultas | Trait `BelongsToCompany` con un `CompanyScope` que **lanza una excepción** si no hay contexto, y fija el `company_id` al crear. Es inmutable al actualizar | Todas las de aislamiento |
| Esquema | `TenantSchema` crea `company_id`, `UNIQUE (company_id, id)` y FK compuestas `(company_id, x_id)` | `SchemaConventionsTest` (falla si una tabla nueva no cumple) y `test_database_rejects_cross_company_references` |
| Cobertura | Toda ruta de empresa con parámetros debe estar en `CrossCompanyAccessTest::COVERED` | `test_every_tenant_route_with_parameters_is_covered` |
| Respuestas | Un recurso ajeno, o de una sucursal no autorizada, responde 404, igual que uno inexistente | Pruebas de aislamiento y de sucursales |
| Persistencia del contexto | `CompanyContext`, `PermissionResolver` y `EntitlementService` se registran como `scoped`, y el middleware limpia el contexto al terminar | — |

La única omisión del filtro fuera del módulo Platform está en `MembershipDirectory`: un usuario consulta **sus propias** membresías para elegir empresa. Esa consulta siempre filtra por `user_id`.

### Identidad y acceso

- `users` es global (D3). `memberships` (una por usuario y empresa) une la identidad con cada empresa. Cada membresía tiene roles y, opcionalmente, una lista de sucursales autorizadas (`all_branches` o `membership_branches`).
- **Permisos**: hay un catálogo global en `config/permissions.php`, sincronizado con la tabla `permissions`. Los roles son por empresa. Un `Gate::before` evalúa cada código del catálogo contra la membresía del contexto; las rutas usan `can:<código>`.
- **Propietario**: el rol `is_owner` concede todo el catálogo, incluidos los permisos futuros. Solo un propietario puede concederlo o retirarlo, y siempre debe quedar al menos un propietario activo.
- **Sin escalamiento**: `AccessService::assertActorHolds` impide conceder o retirar permisos que el actor no tiene.
- **Plantillas de rol**: se crean diez roles iniciales por empresa a partir de `config/permissions.php`. Cada empresa los puede editar después.

### Autenticación

- Contraseñas con Argon2id.
- Bloqueo por cuenta e IP con espera creciente (1, 2, 4… hasta 32 minutos), más 10 fallos por cuenta en 15 minutos. Las respuestas son genéricas, y el tiempo de respuesta es el mismo exista o no la cuenta.
- El identificador de sesión rota al iniciar sesión. Las sesiones se guardan en la base de datos: se pueden listar y cerrar a distancia, y al cambiar o restablecer la contraseña se cierran las demás.
- Tokens de recuperación (broker de Laravel) e invitaciones (SHA-256 de 256 bits): se guardan como hash, vencen y son de un solo uso. La aceptación bloquea la fila de la invitación.
- El propietario inicial se crea con `php artisan business:create-owner`, sin contraseña conocida. Recibe un enlace de un solo uso para definirla.

### Límites de plan

- `EntitlementService` es el único punto de consulta. El orden de precedencia es: excepción vigente de la empresa, luego característica del plan; si no hay ninguna, se deniega.
- Las suscripciones vencidas (por estado **o por fecha**, aunque la tarea programada no haya corrido) bloquean las escrituras con el middleware `subscription`, pero permiten consultar (CR8).
- El plan `inicial` es **provisional**: existe para que el registro funcione mientras falta la matriz comercial (P1).

### Auditoría

- `audit_log` es de solo inserción en tres niveles: el modelo rechaza `update` y `delete`; el usuario de MySQL de la aplicación solo tiene `SELECT, INSERT` sobre las tablas de auditoría (`php artisan db:grant-app`); y una prueba lo verifica con un usuario real que tiene esos privilegios (`AuditImmutabilityTest`).

## Consecuencias

- Cada módulo nuevo debe usar `BelongsToCompany` y `TenantSchema`, agregar sus permisos al catálogo y sus rutas con parámetros a la prueba de aislamiento. Si no lo hace, la CI falla.
- El esquema exige que el migrador tenga `GRANT OPTION` (`db-setup.ps1` actualizado). Después de migrar hay que ejecutar `db:grant-app`; `composer migrate` lo hace automáticamente.
