<?php

namespace Tests\Feature\Sales;

use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Services\BranchService;
use App\Modules\Treasury\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * CR1: dos usuarios venden a la vez la última unidad. Dos procesos con
 * conexiones MySQL propias, 100 carreras. Los datos deben confirmarse para que
 * los procesos los vean: por eso se limpia la base de pruebas antes y después.
 */
class ConcurrentSalesTest extends TestCase
{
    use InteractsWithTenancy;

    private const ROUNDS = 100;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]); // TestCase garantiza que es la base _test
        Artisan::call('business:sync-catalog');
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false; // la siguiente clase vuelve a migrar
        parent::tearDown();
    }

    public function test_cr1_the_last_unit_is_sold_exactly_once_in_100_races(): void
    {
        $this->race('sell');

        $this->assertSame(self::ROUNDS, DB::table('sales')->count());
        $this->assertSame(self::ROUNDS, DB::table('stock_movements')->where('type', 'sale')->count());
        $this->assertSame(self::ROUNDS, DB::table('financial_movements')->count());
        // Numeración sin duplicados ni huecos, pese a los rechazos.
        $this->assertSame(range(1, self::ROUNDS), DB::table('sales')->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->all());
    }

    /** Venta contra merma: no comparten numeración, así que solo las protege el bloqueo de existencias. */
    public function test_a_sale_and_a_waste_never_take_the_same_unit(): void
    {
        $this->race('waste');

        $this->assertSame(self::ROUNDS, DB::table('stock_movements')->whereIn('type', ['sale', 'waste'])->count());
        $this->assertSame(0, Artisan::call('business:reconcile'), Artisan::output());
    }

    private function race(string $secondMode): void
    {
        [$owner, $company] = $this->createCompany();
        $cashier = $this->addMember($company, 'cashier');
        $this->useCompany($owner, $company);
        $branch = Branch::query()->firstOrFail();
        $pos2 = app(BranchService::class)->createPointOfSale($branch, ['code' => '0002', 'name' => 'Caja 2']);
        $ulids = [];

        for ($i = 0; $i < self::ROUNDS; $i++) {
            $product = $this->makeProduct("CR1-{$i}", '11.30');
            $this->stockIn($product, '1', '5');
            $ulids[] = $product->ulid;
        }

        $this->openCash('0');
        $method = $this->method('EFECTIVO')->ulid;
        $this->useCompany($cashier, $company);
        app(CashService::class)->open($pos2, '0');

        $file = (string) tempnam(sys_get_temp_dir(), 'cr1');
        file_put_contents($file, json_encode($ulids));
        $start = (string) (microtime(true) + 4);
        $workers = array_map(fn (array $w) => new Process(
            [PHP_BINARY, base_path('tests/Concurrency/sell_worker.php'), (string) $w[0], (string) $company->id, (string) $branch->id, $method, $start, $file, $w[1]],
            base_path(), ['APP_ENV' => 'testing', 'LOG_CHANNEL' => 'null'], null, 120,
        ), [[$cashier->id, 'sell'], [$owner->id, $secondMode]]);
        array_walk($workers, fn (Process $p) => $p->start());
        $results = array_map(function (Process $p): array {
            $p->wait();
            $this->assertTrue($p->isSuccessful(), $p->getErrorOutput().$p->getOutput());

            return (array) json_decode($p->getOutput(), true);
        }, $workers);
        unlink($file);

        $this->assertSame([], array_merge($results[0]['errors'], $results[1]['errors']));
        $this->assertSame(self::ROUNDS, $results[0]['sold'] + $results[1]['sold']);
        $this->assertSame(self::ROUNDS, $results[0]['rejected'] + $results[1]['rejected']);
        $this->assertGreaterThan(0, min($results[0]['sold'], $results[1]['sold']), 'Los procesos no compitieron de verdad');

        $this->assertSame(0, DB::table('stock_balances')->where('quantity', '<>', 0)->count());
    }
}
