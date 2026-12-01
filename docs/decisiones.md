# Registro de decisiones

Fuentes de verdad:

- [docs/fase-0/Fase-0-Arquitectura-y-plan.pdf](fase-0/Fase-0-Arquitectura-y-plan.pdf): arquitectura, modelo, seguridad y plan (29-11-2026).
- [docs/fase-0/Prompt-maestro-Fase-2.txt](fase-0/Prompt-maestro-Fase-2.txt): alcance y reglas de la Fase 2.

El prompt de la Fase 2 llama "documentación de la Fase 1" al documento de arquitectura, que lleva el título "Fase 0". Son el mismo documento: no existe en el repositorio otra documentación de Fase 1.

## Decisiones aprobadas

D1 a D5 quedaron abiertas en la Fase 0. El prompt de la Fase 2 las adopta de forma explícita en sus secciones 4, 7, 27 y 29, así que se consideran aprobadas.

| N.º | Decisión | Resultado | Dónde consta |
|-----|----------|-----------|--------------|
| D1 | Backend | Laravel + Blade + Bootstrap 5 + JS sin SPA | Prompt Fase 2 §4 |
| D2 | Ruta DTE | Preparar datos e interfaz fiscal desacoplada y apagada. Habilitar solo tras validación oficial | Prompt Fase 2 §29 |
| D3 | Usuarios | Una identidad por correo, con membresías en varias empresas | Prompt Fase 2 §7.1 |
| D4 | Versiones | PHP 8.4 y MySQL 8.4 LTS en producción; código compatible con PHP 8.3 | Prompt Fase 2 §4, Fase 0 D4 |
| D5 | Alojamiento | Repositorio GitHub y VPS Linux | Prompt Fase 2 §4 (servidor objetivo Linux) |

Otras decisiones técnicas tomadas en la Entrega A (ver [adr/](adr/)):

- [ADR 0001](adr/0001-monolito-modular-laravel.md): monolito modular sobre Laravel 13.
- [ADR 0002](adr/0002-entorno-desarrollo-windows-portable.md): entorno de desarrollo Windows con binarios portables verificados.
- [ADR 0003](adr/0003-redis-solo-en-ci-y-produccion.md): Redis en CI y producción; drivers de base de datos en desarrollo local.
- [ADR 0004](adr/0004-privilegios-base-de-datos.md): separación de privilegios de MySQL (migrador, aplicación, pruebas).
- [ADR 0005](adr/0005-tenencia-y-control-de-acceso.md): tenencia, control de acceso, límites de plan y auditoría (Entrega B).

- [ADR 0006](adr/0006-respaldos-y-recuperacion.md): respaldos y recuperación.

Decisión provisional de la Entrega B: el plan `inicial` (5 usuarios, 2 sucursales, 4 puntos de venta, 30 días de prueba, sin precio) existe solo para que el registro funcione. **No es una decisión comercial.** Se reemplazará con la matriz de planes del documento original (P1).

## Decisiones y datos pendientes

| ID | Tema | Impacto | Recomendación | Bloquea |
|----|------|---------|---------------|---------|
| P1 | **Documento original del plan**. La Fase 0 cita "los casos críticos CR1 a CR10 de tu documento", los planes Starter y Professional, precios de $9 a $29 y una "sección 40". Ese documento no está en el repositorio | Criterios de aceptación incompletos | Añadirlo a `docs/fase-0/` | La definición formal de CR1–CR10 y la matriz de planes (Entrega G). No bloquea B–F |
| P2 | Visibilidad del repositorio GitHub (D5 pide privado) | Exposición del código | Confirmar que `Josereph/Business_Suite` es privado | Nada técnico |
| P3 | Normativa DTE 2.0: la fecha de obligatoriedad no está confirmada en fuente oficial | Legal | Revisar factura.gob.sv antes de la Entrega H | DTE (queda apagado) |
| P4 | Wompi El Salvador: contrato, ambiente de pruebas y credenciales | Cobro de suscripciones | Mientras tanto, pago manual autorizado | Pasarela (queda apagada) |
| P5 | Retención y percepción de IVA | Motor de impuestos | Validar con un contador | Cierre del motor de impuestos (Entrega C). El motor será configurable para no rehacerlo |
| P6 | Protección de datos personales (ley de 2024 y reforma de 2026) | Legal | Revisión por abogado antes de captar clientes | Fase 3 |
| P7 | Proveedor de correo de producción (SMTP) | Notificaciones | Definirlo antes del despliegue | Fase 3 |
| P8 | Servidor de producción (VPS, dominio, TLS) | Despliegue | Definirlo antes de la Fase 3 | Fase 3 |
| P9 | Volumen objetivo (empresas, productos, cajas simultáneas) | Rendimiento | Fijarlo antes de las pruebas de carga | Fase 3 |
| P10 | Redis local en Windows (sin binario oficial) | Paridad dev/prod | Ver ADR 0003 | Nada |

## Diferencias entre la Fase 0 y el entorno real

| Fase 0 observó | Entorno real de la Fase 2 (29-11-2026) | Consecuencia |
|----------------|-----------------------------------------|--------------|
| Ubuntu 24.04, PHP 8.3.6 | Windows 11 Pro, sin permisos de administrador, sin WSL ni Docker | Herramientas portables en `%USERPROFILE%\devtools` (ADR 0002) |
| bcmath ausente | PHP 8.4.28 para Windows trae bcmath | Se puede usar bcmath para aritmética decimal |
| No se pudo descargar MySQL 8.4 | MySQL 8.4.13 descargado del CDN oficial; MD5 y firma PGP verificadas | Las pruebas locales ya corren sobre 8.4 |
| Redis 7.0.15 disponible | Sin Redis en Windows | ADR 0003 |
| Sin pcntl en Windows | `php artisan pail` y las señales de `queue:work` no funcionan en Windows | Usar `queue:work` sin señales y leer los logs en `storage/logs` |
