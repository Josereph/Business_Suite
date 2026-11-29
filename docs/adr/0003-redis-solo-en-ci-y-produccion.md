# ADR 0003 — Redis en CI y producción; drivers de base de datos en desarrollo Windows

- Estado: aceptada (revisable)
- Fecha: 29-11-2026

## Contexto

La arquitectura aprobada usa Redis para caché y colas, pero Redis no publica binarios oficiales para Windows. Las alternativas son:

1. **Memurai Developer**, compatible con Redis. Su instalador requiere permisos de administrador.
2. **Compilaciones comunitarias** (github.com/redis-windows), hechas con Cygwin o MSYS2. Son de un tercero no oficial, y el prompt de la Fase 2 (§2.4) pide no ejecutar binarios de procedencia no verificada.
3. **Drivers `database` de Laravel** para caché, colas y sesiones en el entorno local.

## Decisión

Se adopta la opción 3 para el desarrollo local en Windows. Las sesiones usan `database` en todos los entornos, porque la Fase 0 pide sesiones en el servidor que se puedan cerrar de forma remota. CI y producción usan Redis con phpredis.

El código no debe depender del driver:

- Las claves de caché llevarán siempre el `company_id` (Entrega B).
- Los jobs se encolarán con `afterCommit` y serializarán su contexto de empresa.
- No se usarán funciones exclusivas de Redis sin una alternativa.

## Consecuencias

- La CI ([.github/workflows/ci.yml](../../.github/workflows/ci.yml)) levanta un servicio Redis 8. Las pruebas que dependan de Redis se ejecutarán allí.
- Si se consigue Memurai o WSL con permisos, basta cambiar `CACHE_STORE=redis` y `QUEUE_CONNECTION=redis` en `.env`.
