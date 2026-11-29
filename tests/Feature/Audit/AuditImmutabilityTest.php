<?php

namespace Tests\Feature\Audit;

use App\Core\Audit\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * La auditoría no se modifica ni se borra: ni desde el modelo, ni con el
 * usuario de base de datos de la aplicación (ADR 0004, privilegios reales).
 */
class AuditImmutabilityTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_relevant_operations_are_audited_with_before_and_after(): void
    {
        [$owner, $company] = $this->createCompany();

        $this->actingInCompany($owner, $company)->put(route('company.update'), [
            'trade_name' => 'Ferretería Central S.A.', 'nit' => '0614-010190-101-1', 'timezone' => 'America/El_Salvador', 'date_format' => 'd/m/Y',
        ])->assertSessionHas('status');

        $log = DB::table('audit_log')->where('company_id', $company->id)->where('action', 'company.updated')->first();
        $this->assertNotNull($log);
        $this->assertSame($owner->id, (int) $log->user_id);
        $this->assertSame('Ferretería Central', json_decode((string) $log->before, true)['trade_name']);
        $this->assertSame('06140101901011', json_decode((string) $log->after, true)['nit']);
    }

    public function test_the_model_refuses_updates_and_deletes(): void
    {
        [, $company] = $this->createCompany();

        $this->inCompany($company, function () {
            $log = AuditLog::query()->firstOrFail();

            try {
                $log->forceFill(['action' => 'alterada'])->save();
                $this->fail('La auditoría no debe poder modificarse');
            } catch (\LogicException) {
            }

            $this->expectException(\LogicException::class);
            $log->delete();
        });
    }

    public function test_the_application_database_user_can_insert_and_read_but_not_alter_audit(): void
    {
        $user = (string) config('database.connections.mysql_test_app.username');
        $this->assertNotSame('', $user, 'Falta DB_TEST_APP_USERNAME: ejecuta scripts/windows/db-setup.ps1 (o el paso de CI que crea bs_test_app).');

        // Mismos privilegios por tabla que producción, aplicados por el migrador (conexión aparte: el GRANT no cierra la transacción de la prueba).
        Artisan::call('db:grant-app', ['--connection' => 'mysql_migrator', '--app-user' => $user, '--host' => (string) config('database.connections.mysql_test_app.grant_host')]);

        $app = DB::connection('mysql_test_app');
        $app->select('SELECT COUNT(*) FROM audit_log');

        foreach (['UPDATE audit_log SET action = ? WHERE id = 0' => ['x'], 'DELETE FROM audit_log WHERE id = 0' => [], 'UPDATE auth_events SET event = ? WHERE id = 0' => ['x']] as $sql => $bindings) {
            try {
                $app->statement($sql, $bindings);
                $this->fail("Se esperaba un rechazo por privilegios: {$sql}");
            } catch (QueryException $e) {
                $this->assertSame(1142, $e->errorInfo[1] ?? null, $e->getMessage());
            }
        }

        // INSERT sí está permitido: falla por la FK (empresa inexistente), no por privilegios.
        try {
            $app->insert('INSERT INTO audit_log (company_id, action) VALUES (?, ?)', [999999, 'sonda']);
            $this->fail('Se esperaba error de clave foránea');
        } catch (QueryException $e) {
            $this->assertSame(1452, $e->errorInfo[1] ?? null, $e->getMessage());
        }

        // En una tabla operativa sí puede modificar.
        $this->assertSame(0, $app->update('UPDATE branches SET name = name WHERE id = 0'));
    }
}
