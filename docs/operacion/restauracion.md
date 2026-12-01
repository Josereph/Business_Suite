# Manual de restauración y recuperación

Regla: **se restaura en una base nueva, se comprueba y luego se cambia la aplicación hacia ella.** La base anterior no se toca: queda como evidencia y vía de regreso.

El sistema rechaza un destino cuyo nombre no termine en `_restore`, que sea una base de la aplicación (compara la identidad del servidor, no solo el nombre), que tenga un MySQL anterior o que no esté vacío.

## Restaurar la base

1. Identifica: `php artisan backup list`.
2. Verifica: `php artisan backup verify <id>`.
3. Crea el destino vacío (como administrador de MySQL):

   ```sql
   CREATE DATABASE business_suite_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   CREATE USER 'bs_restore'@'localhost' IDENTIFIED BY '...';
   GRANT ALL PRIVILEGES ON business_suite_restore.* TO 'bs_restore'@'localhost';
   GRANT SHOW_ROUTINE ON *.* TO 'bs_restore'@'localhost';
   ```

   Si el respaldo contiene vistas, rutinas o disparadores con otro DEFINER, hace falta además `SET_ANY_DEFINER`. Hoy el sistema no usa ninguno.
4. Define `DB_RESTORE_HOST`, `DB_RESTORE_PORT`, `DB_RESTORE_DATABASE`, `DB_RESTORE_USERNAME` y `DB_RESTORE_PASSWORD` en `.env`.
5. `php artisan backup database <id>`. Verifica, importa y compara fila por fila con el respaldo.
6. Concilia antes de usarla: `php artisan backup drill <id>` restaura en una instancia aparte y ejecuta `business:reconcile`.

Un destino con datos exige `--replace` y `--authorize="AUTORIZO REEMPLAZAR <base> CON <id>"`. Antes de vaciarlo, se respalda y se verifica ese respaldo (`prerestore`).

## Restaurar archivos y configuración

```bash
php artisan backup files <id> --to=/ruta/nueva
php artisan backup files <id> --part=config --to=/ruta/nueva-config
```

Siempre a una carpeta nueva o vacía. Nunca sobre la aplicación ni sobre los respaldos.

## Poner en servicio lo recuperado

1. `php artisan down`. Detén colas y tareas programadas.
2. Haz un último respaldo del estado actual, aunque esté dañado: `php artisan backup run`.
3. En `.env`, cambia `DB_DATABASE` a la base recuperada. Da al migrador `ALL PRIVILEGES ... WITH GRANT OPTION` sobre ella y ejecuta `php artisan db:grant-app`.
4. Copia los archivos recuperados a `storage/app` (renombra antes la carpeta anterior, no la borres).
5. `php artisan config:clear && php artisan business:reconcile && php artisan up`.
6. Da a `bs_backup` permiso de lectura sobre la nueva base y ejecuta `php artisan backup run`.

Para regresar: vuelve a poner el `DB_DATABASE` anterior.

## Recuperar desde cero (servidor perdido)

1. Servidor nuevo con PHP (sodium, zlib, pdo_mysql) y MySQL 8.4 o posterior.
2. Clona el repositorio en el commit que indica `manifest.json` (`app.commit`) y `composer install`.
3. Coloca los respaldos y la **clave** guardada aparte.
4. Con un `.env` mínimo (`APP_KEY` temporal, `BACKUP_PATH`, `BACKUP_KEY_FILE`, `BACKUP_MYSQL_BIN`), recupera la configuración con `--part=config`.
5. Sigue las secciones anteriores.

Sin la aplicación: `php scripts/backup/decrypt.php <carpeta> database <clave> | mysql ... business_suite_restore`. Produce SQL sin cifrar: no lo dejes en disco. No verifica la firma del manifiesto.

## Qué usar en cada caso

| Incidente | Acción |
|-----------|--------|
| Eliminación accidental o error de programación | Restaurar en `_restore` y copiar solo lo perdido, o cambiar la base completa |
| Migración fallida o actualización | Respaldo antes de migrar; si falla, poner en servicio la base recuperada y el commit anterior |
| Corrupción o fallo del servidor | Recuperar desde cero |
| Incidente de seguridad | Aislar el servidor, recuperar en otro limpio desde un respaldo **anterior** al incidente, y cambiar `APP_KEY`, contraseñas y clave de respaldos |

## Probar sin riesgo

`php artisan backup drill latest --compare-original`. En un sistema en uso, la comparación puede dar "no" solo porque alguien trabajó mientras tanto.
