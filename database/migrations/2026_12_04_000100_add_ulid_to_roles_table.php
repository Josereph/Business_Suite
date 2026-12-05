<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Frente A — identificador público ULID para los roles. Las URL y los
 * formularios dejan de exponer el id numérico (Fase 0, convenciones).
 * Los roles existentes reciben un ULID antes de volver la columna obligatoria.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->ulid('ulid')->nullable()->after('id');
        });

        /** @param Collection<int, stdClass> $roles */
        $assign = function (Collection $roles): void {
            foreach ($roles as $role) {
                DB::table('roles')->where('id', $role->id)->update(['ulid' => (string) Str::ulid()]);
            }
        };
        DB::table('roles')->whereNull('ulid')->select('id')->chunkById(500, $assign);

        Schema::table('roles', function (Blueprint $table) {
            $table->ulid('ulid')->nullable(false)->change();
            $table->unique('ulid');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
