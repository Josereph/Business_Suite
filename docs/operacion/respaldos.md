# Manual de respaldos

Los respaldos se manejan solo desde la consola del servidor. No hay ninguna pantalla ni ruta web: ningún usuario empresarial puede crearlos, verlos ni descargarlos.

## Qué se respalda

| Parte | Contenido |
|-------|-----------|
| `database.enc` | Todas las tablas: estructura, datos, índices, restricciones, relaciones, vistas, disparadores, rutinas y eventos |
| `files.enc` | `storage/app` (archivos privados y públicos). Más carpetas: `config/backup.php` |
| `config.enc` | `.env`, cifrado. Incluye `APP_KEY`: sin ella no se leen los datos que Laravel cifra |
| `manifest.json` + `.sig` | Identificador, fecha, tipo, estado, versión, filas y huella por tabla. Firmado |
| `verifications.jsonl` | Resultado de cada verificación |

No se respalda el código (está en Git; el manifiesto guarda el commit) ni la clave de cifrado.

## Preparación

**Windows:** `.\scripts\windows\backup-setup.ps1` (opcional `-Offsite D:\respaldos`). Crea carpetas privadas, la clave, el usuario de solo lectura `bs_backup` y añade las variables a `.env`.

**Linux:**

```bash
install -d -m 700 /var/backups/business-suite /etc/business-suite   # del usuario que ejecuta la aplicación
mysql -u root -p   # y dentro:
#   CREATE USER 'bs_backup'@'localhost' IDENTIFIED BY '...';
#   GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON business_suite.* TO 'bs_backup'@'localhost';
#   GRANT SHOW_ROUTINE ON *.* TO 'bs_backup'@'localhost';
php artisan backup key
```

**Guarda una copia de la clave en otro lugar (gestor de contraseñas o medio desconectado). Sin la clave los respaldos no se pueden recuperar, y nadie puede rehacerla.**

## Comandos

| Comando | Uso |
|---------|-----|
| `php artisan backup run [--type=full\|database\|files] [--offsite]` | Crea y verifica |
| `php artisan backup list` · `show <id>` · `history` | Consulta |
| `php artisan backup verify <id\|latest>` | Firma, huellas, descifrado y contenido |
| `php artisan backup drill latest [--compare-original]` | Recuperación completa de prueba en una instancia temporal |
| `php artisan backup offsite <id>` | Segunda copia verificada |
| `php artisan backup prune [--force]` | Retención. Sin `--force` solo muestra |
| `php artisan backup check` | Vigilancia: sale con código 1 y avisa si algo falta |

Restaurar: [restauracion.md](restauracion.md).

## Variables de entorno

| Variable | Significado | Predeterminado |
|----------|-------------|----------------|
| `BACKUP_PATH` | Carpeta privada, fuera del proyecto | obligatoria |
| `BACKUP_KEY_FILE` | Clave, fuera del proyecto y de los respaldos | obligatoria |
| `BACKUP_OFFSITE_PATH` | Segunda ubicación | vacía |
| `BACKUP_MYSQL_BIN` | Carpeta de `mysqldump`, `mysql` y `mysqld` | los del PATH |
| `DB_BACKUP_USERNAME` / `_PASSWORD` | Usuario de solo lectura | obligatorias |
| `BACKUP_ENABLED` | Activa la programación | `false` |
| `BACKUP_CRON`, `BACKUP_CHECK_CRON`, `BACKUP_DRILL_CRON` | Frecuencias (UTC) | cada 6 h, 07:30, domingo 03:00 |
| `BACKUP_PRUNE_ENABLED` | Aplica la retención a diario | `false` |
| `BACKUP_KEEP_LAST` / `DAILY` / `WEEKLY` / `MONTHLY` | Retención | 8 / 14 / 8 / 12 |
| `BACKUP_MAX_AGE_HOURS`, `BACKUP_DRILL_MAX_AGE_DAYS` | Umbrales de alerta | 13 h, 35 días |
| `BACKUP_ALERT_EMAIL` | Destino de avisos (además del registro) | vacío |
| `BACKUP_DRILL_MODE` | `ephemeral` o `connection` (usa `DB_RESTORE_*`) | `ephemeral` |
| `DB_RESTORE_*` | Destino de una recuperación | vacías |

## Automatización

1. `BACKUP_ENABLED=true`.
2. Windows: `.\scripts\windows\scheduler-task.ps1 -Action install`. Linux: `* * * * * cd /ruta && php artisan schedule:run >> /dev/null 2>&1` en el cron del usuario de la aplicación.
3. Comprueba con `php artisan schedule:list`.

| Entorno | Recomendación |
|---------|---------------|
| Desarrollo | Cada 6 horas; segunda copia en un disco externo o carpeta sincronizada |
| Producción | Cada hora o menos según la pérdida aceptable; simulacro semanal; avisos por correo; segunda copia fuera del servidor |

**Almacenamiento externo.** `BACKUP_OFFSITE_PATH` acepta otro disco, un recurso de red o una unidad montada (`rclone mount`, SSHFS, NFS). También se puede sincronizar la carpeta con `rclone copy` hacia un almacenamiento con versiones inmutables. Los archivos viajan cifrados; **no subas la clave al mismo lugar**. `backup check` avisa si falta la segunda copia o está en el mismo disco.

## Política de retención

Un respaldo se conserva si cualquier regla lo protege: los últimos N y el último de cada día, semana y mes. El más reciente verificado nunca se elimina. Los no verificados o dañados no se eliminan solos: hay que investigarlos. La segunda ubicación no se depura automáticamente.

## Seguridad

- Cifrado XChaCha20-Poly1305 en flujo: el volcado en claro no toca el disco. Cada parte está ligada a su respaldo.
- Carpetas 0700 y archivos 0600 (en Windows, acceso solo del usuario).
- Nunca se sobrescribe: los archivos se crean en modo exclusivo y se publican al completarse.
- La contraseña de MySQL va en un archivo temporal privado que siempre se borra.
- El historial está encadenado por hash: una línea editada o quitada en medio se detecta. Quien tenga acceso de escritura al servidor podría rehacerlo entero o recortar el final; por eso importa la segunda copia.
- Durante un simulacro existen datos descifrados en la carpeta privada; se borran al terminar. Tras un corte eléctrico, revisa y elimina `.drill-*` y `.tmp/ephemeral-*`.
