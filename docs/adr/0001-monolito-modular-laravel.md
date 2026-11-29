# ADR 0001 — Monolito modular sobre Laravel 13

- Estado: aceptada (D1 y D4 de la Fase 0; prompt de la Fase 2 §4)
- Fecha: 29-11-2026

## Contexto

Venta, inventario, caja y cuentas por cobrar deben confirmarse en una sola transacción. Con microservicios, esa operación sería distribuida y más difícil de mantener íntegra. La Fase 0 recomendó Laravel porque ya trae sesiones, CSRF, migraciones, colas y validación mantenidas por terceros.

## Decisión

- Laravel 13.44 (la versión vigente; requiere PHP ≥ 8.3). Producción en PHP 8.4; la CI verifica también 8.3.
- Una sola aplicación desplegable. Los módulos viven en `app/Modules/<Modulo>` y el núcleo transversal en `app/Core/<Componente>`, según la estructura de la Fase 0, sección 3.
- Cada módulo expone servicios de negocio. Ningún módulo escribe en las tablas de otro: esa regla se verificará con una prueba de arquitectura (Entrega B).
- Blade + Bootstrap 5.3 + Bootstrap Icons, compilados con Vite y sin CDN, para permitir una CSP estricta. JavaScript sin SPA, con Fetch API.
- Calidad: Pint (formato), Larastan nivel 6 (análisis estático) y PHPUnit 12 sobre MySQL 8.4.

## Consecuencias

- Solo se crean carpetas de módulo cuando tienen código real.
- Si un módulo necesita escalar por separado en el futuro, sus límites ya estarán definidos por contratos de servicio.
