# Business_Suite
Plataforma integral de gestión empresarial. Controla tu negocio. Impulsa su crecimiento.

**BUSINESS SUITE** es una plataforma SaaS multiempresa y multisucursal para comercios, distribuidoras, ferreterías, supermercados y empresas de servicios. El mercado inicial es El Salvador y Centroamérica (español, USD, `America/El_Salvador`).

## Estado

Fase 2, Entrega A (preparación del entorno). El detalle está en [docs/PROGRESO.md](docs/PROGRESO.md).

## Tecnología

| Componente | Versión |
|------------|---------|
| PHP | 8.4 (compatible con 8.3) |
| Laravel | 13 |
| MySQL | 8.4 LTS |
| Frontend | Blade, Bootstrap 5.3, Bootstrap Icons, Vite |
| Caché y colas | Redis (producción y CI); base de datos en el desarrollo local en Windows |

## Documentación

- [Instalación](docs/instalacion.md)
- [Decisiones aprobadas y pendientes](docs/decisiones.md)
- [Decisiones de arquitectura (ADR)](docs/adr/)
- [Arquitectura y plan de la Fase 0](docs/fase-0/Fase-0-Arquitectura-y-plan.pdf)
- [Progreso](docs/PROGRESO.md)

## Inicio rápido (Windows)

```powershell
powershell -ExecutionPolicy Bypass -File scripts\windows\install-devtools.ps1
. .\scripts\windows\dev-env.ps1
.\scripts\windows\mysql-dev.ps1 init
.\scripts\windows\db-setup.ps1
composer install; php artisan key:generate; composer migrate
npm install; npm run build
composer check
php artisan serve
```

El procedimiento completo está en [docs/instalacion.md](docs/instalacion.md).
