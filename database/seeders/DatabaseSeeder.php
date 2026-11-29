<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Solo datos iniciales legítimos del sistema (catálogos de permisos y
 * características). No crea usuarios, empresas ni datos de demostración:
 * el propietario inicial se crea con `php artisan business:create-owner`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('business:sync-catalog');
    }
}
