<?php

/*
| Respaldos (docs/operacion/respaldos.md). Sin BACKUP_PATH y BACKUP_KEY_FILE
| los comandos se niegan a trabajar: no hay ubicaciones implícitas.
*/

return [
    // Directorio privado, FUERA del proyecto.
    'path' => env('BACKUP_PATH'),

    // Archivo con la clave (32 bytes en base64). Fuera del proyecto y de los respaldos.
    'key_file' => env('BACKUP_KEY_FILE'),

    // Segunda copia en otro disco, recurso de red o carpeta sincronizada.
    'offsite_path' => env('BACKUP_OFFSITE_PATH'),

    // Conexión de solo lectura (bs_backup) con la que se vuelca la base.
    'connection' => env('BACKUP_CONNECTION', 'mysql_backup'),

    // Conexión de destino para restaurar. La base debe terminar en _restore.
    'restore_connection' => 'mysql_restore',

    // Binarios de MySQL; vacío = los del PATH.
    'mysql_bin' => env('BACKUP_MYSQL_BIN', ''),

    // Carpetas persistentes a respaldar (nombre en el archivo => ruta).
    'files' => [
        'storage/app' => storage_path('app'),
    ],

    // Configuración: se guarda cifrada, nunca en claro. Vacío = no incluirla.
    'config_files' => [
        '.env' => base_path('.env'),
    ],

    'schedule' => [
        'enabled' => (bool) env('BACKUP_ENABLED', false),
        'cron' => env('BACKUP_CRON', '0 */6 * * *'),
        'check_cron' => env('BACKUP_CHECK_CRON', '30 7 * * *'),
        'drill_cron' => env('BACKUP_DRILL_CRON', '0 3 * * 0'),
    ],

    // Se conserva un respaldo si CUALQUIER regla lo protege.
    'retention' => [
        'prune' => (bool) env('BACKUP_PRUNE_ENABLED', false),
        'last' => (int) env('BACKUP_KEEP_LAST', 8),
        'daily' => (int) env('BACKUP_KEEP_DAILY', 14),
        'weekly' => (int) env('BACKUP_KEEP_WEEKLY', 8),
        'monthly' => (int) env('BACKUP_KEEP_MONTHLY', 12),
    ],

    // Vigilancia: backup:check falla (y avisa) si se superan.
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 13),
    'drill_max_age_days' => (int) env('BACKUP_DRILL_MAX_AGE_DAYS', 35),
    'alert_email' => env('BACKUP_ALERT_EMAIL'),

    // ephemeral: instancia MySQL temporal propia; connection: usa mysql_restore.
    'drill_mode' => env('BACKUP_DRILL_MODE', 'ephemeral'),
];
