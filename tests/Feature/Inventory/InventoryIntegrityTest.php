<?php

namespace Tests\Feature\Inventory;

use App\Core\Money\Dec;
use App\Core\Support\UserFacingException;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Services\BranchService;
use App\Modules\Inventory\Exceptions\InsufficientStock;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Transfer;
use App\Modules\Inventory\Services\StockOperationsService;
use App\Modules\Parties\Services\PartyService;
use App\Modules\Purchasing\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Kardex, costo promedio ponderado, transferencias (CR10) y conteos físicos.
 * Cada prueba comprueba el estado final de la base.
 */
class InventoryIntegrityTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Branch $main;

    private Branch $north;

    protected function setUp(): void
    {
        parent::setUp();
        [$owner, $company] = $this->createCompany();
        $this->useCompany($owner, $company);
        $this->main = Branch::query()->where('code', '0001')->firstOrFail();
        $this->north = app(BranchService::class)->create(['code' => '0002', 'name' => 'Norte']);
    }

    public function test_purchases_update_weighted_average_cost_with_prorated_extra_costs(): void
    {
        $product = $this->makeProduct('CEM-01', '9.50');
        $supplier = app(PartyService::class)->saveSupplier(['name' => 'Cementos SA', 'payment_terms_days' => 30]);
        $purchases = app(PurchaseService::class);

        // 10 sacos × 6.00 = 60.00 + flete 5.00 → costo con gastos 6.50 c/u.
        $purchases->receive($this->main, $supplier, ['condition' => 'credit', 'extra_costs' => '5.00', 'idempotency_key' => (string) Str::uuid()], [
            ['product_id' => $product->id, 'quantity' => '10', 'unit_cost' => '6.00'],
        ]);
        // 5 sacos × 8.00 (sin flete). Promedio: (10 × 6.5 + 5 × 8) / 15 = 105 / 15 = 7.00
        $purchases->receive($this->main, $supplier, ['condition' => 'credit', 'idempotency_key' => (string) Str::uuid()], [
            ['product_id' => $product->id, 'quantity' => '5', 'unit_cost' => '8.00'],
        ]);

        $balance = DB::table('stock_balances')->where('product_id', $product->id)->where('branch_id', $this->main->id)->first();
        $this->assertSame('15.0000', $balance->quantity);
        $this->assertSame('7.000000', $balance->avg_cost);

        // Cuenta por pagar: 60 + IVA 7.80 + flete 5 = 72.80; luego 40 + 5.20 = 45.20.
        $this->assertSame(['72.80', '45.20'], DB::table('payables')->orderBy('id')->pluck('balance')->all());
        $this->assertSaldoIgualAKardex($product->id, $this->main->id);
    }

    public function test_cr10_a_branch_cannot_transfer_more_than_it_has(): void
    {
        $product = $this->makeProduct('TOR-01', '0.10');
        $this->stockIn($product, '8', '0.05');

        try {
            app(StockOperationsService::class)->dispatchTransfer($this->main, $this->north, [['product_id' => $product->id, 'quantity' => '9']], null);
            $this->fail('Se esperaba InsufficientStock');
        } catch (InsufficientStock) {
        }

        $this->assertSame('8.0000', $this->stockOf($product));
        $this->assertSame(0, Transfer::query()->count());
        $this->assertSame(1, DB::table('stock_movements')->where('product_id', $product->id)->count(), 'Solo el movimiento de la entrada inicial');
    }

    public function test_transfers_keep_origin_cost_and_record_shortages_without_duplicating_stock(): void
    {
        $product = $this->makeProduct('PIN-01', '12.00');
        $this->stockIn($product, '10', '7.25');
        $ops = app(StockOperationsService::class);

        $transfer = $ops->dispatchTransfer($this->main, $this->north, [['product_id' => $product->id, 'quantity' => '6']], 'Reposición');

        // En tránsito: salió del origen y aún no entra al destino.
        $this->assertSame('4.0000', $this->stockOf($product, $this->main->id));
        $this->assertSame('0.0000', $this->stockOf($product, $this->north->id));

        $line = $transfer->lines()->firstOrFail();
        $ops->receiveTransfer($transfer, [$line->id => '5'], 'Llegó una lata golpeada y se rechazó');

        $this->assertSame('5.0000', $this->stockOf($product, $this->north->id));
        $this->assertSame('7.250000', DB::table('stock_balances')->where('branch_id', $this->north->id)->where('product_id', $product->id)->value('avg_cost'));
        $this->assertSame('5.0000', $line->fresh()?->received_quantity);

        // No se puede recibir dos veces.
        $this->expectException(UserFacingException::class);
        $ops->receiveTransfer($transfer, [$line->id => '6'], null);
    }

    public function test_physical_count_uses_stock_at_approval_time(): void
    {
        $product = $this->makeProduct('CLA-01', '0.25');
        $this->stockIn($product, '100', '0.10');
        $ops = app(StockOperationsService::class);

        $count = $ops->openCount($this->main, [$product->id], null);
        $line = $count->lines()->firstOrFail();
        $ops->recordCount($count, [$line->id => '95']);

        // Mientras se contaba, salieron 3 por merma: el sistema tiene 97 al aprobar.
        $ops->adjust($this->main, 'waste', 'Producto oxidado', [['product_id' => $product->id, 'quantity' => '3']]);
        $ops->approveCount($count, 'Conteo mensual');

        $this->assertSame('95.0000', $this->stockOf($product));
        $this->assertSame('-2.0000', $line->fresh()?->difference);
        $this->assertSaldoIgualAKardex($product->id, $this->main->id);
    }

    public function test_whole_units_cannot_be_fractioned_and_stock_never_goes_negative(): void
    {
        $product = $this->makeProduct('BOM-01', '3.00');
        $this->stockIn($product, '2', '1.50');

        try {
            app(StockOperationsService::class)->adjust($this->main, 'exit', 'Prueba', [['product_id' => $product->id, 'quantity' => '0.5']]);
            $this->fail('Se esperaba rechazo por unidad entera');
        } catch (UserFacingException $e) {
            $this->assertStringContainsString('unidades enteras', $e->getMessage());
        }

        $this->expectException(InsufficientStock::class);
        app(StockOperationsService::class)->adjust($this->main, 'exit', 'Prueba', [['product_id' => $product->id, 'quantity' => '3']]);
    }

    public function test_the_kardex_is_immutable(): void
    {
        $product = $this->makeProduct('KAR-01', '1.00');
        $this->stockIn($product, '1', '0.50');
        $movement = StockMovement::query()->firstOrFail();

        $this->expectException(\LogicException::class);
        $movement->forceFill(['quantity' => '100'])->save();
    }

    private function assertSaldoIgualAKardex(int $productId, int $branchId): void
    {
        $sum = (string) DB::table('stock_movements')->where('product_id', $productId)->where('branch_id', $branchId)->sum('quantity');
        $balance = (string) DB::table('stock_balances')->where('product_id', $productId)->where('branch_id', $branchId)->value('quantity');
        $this->assertSame(0, Dec::cmp($sum, $balance), "Saldo {$balance} distinto de la suma del kardex {$sum}");
    }
}
