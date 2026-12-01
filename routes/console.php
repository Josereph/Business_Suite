<?php

use Illuminate\Support\Facades\Schedule;

// Respaldos: se activan con BACKUP_ENABLED=true (docs/operacion/respaldos.md).
if (config('backup.schedule.enabled')) {
    $offsite = (string) config('backup.offsite_path') !== '' ? ' --offsite' : '';

    Schedule::command('backup run'.$offsite)->cron((string) config('backup.schedule.cron'))->withoutOverlapping();
    Schedule::command('backup check')->cron((string) config('backup.schedule.check_cron'));
    Schedule::command('backup drill latest')->cron((string) config('backup.schedule.drill_cron'))->withoutOverlapping();

    if (config('backup.retention.prune')) {
        Schedule::command('backup prune --force')->dailyAt('04:30');
    }
}
