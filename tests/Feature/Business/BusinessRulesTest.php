<?php

namespace Tests\Feature\Business;

use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Modules\Catalog\Models\Product;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleCorrectionService;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\BuildsBusinessScenario;
use Tests\TestCase;

class BusinessRulesTest extends TestCase
{
    use BuildsBusinessScenario, RefreshDatabase;

    public function test_reconciliation_is_clean_on_real_operations_and_detects_a_provoked_difference(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $this->buildScenario($owner, $company);
        $this->useCompany($owner, $company);
        $item = Sale::query()->firstOrFail()->items()->firstOrFail();
        app(SaleCorrectionService::class)->returnItems(Sale::query()->firstOrFail(), [['sale_item_id' => $item->id, 'quantity' => '1', 'condition' => 'damaged']], 'cash', 'x', (string) Str::uuid());

        $this->assertSame(0, Artisan::call('business:reconcile'), Artisan::output());

        DB::table('stock_balances')->where('company_id', $company->id)->limit(1)->update(['quantity' => DB::raw('quantity + 1')]);
        $this->assertSame(1, Artisan::call('business:reconcile'));
        $this->assertStringContainsString('Existencia distinta', Artisan::output());
    }

    /** Simulación intensiva (Fase 3 §7.2): operaciones al azar con semilla; los invariantes se cumplen siempre. */
    public function test_random_operations_keep_every_invariant(): void
    {
        Notification::fake();
        foreach ([11, 2026, 777] as $seed) {
            mt_srand($seed);
            [$owner, $company] = $this->createCompany("Simulación {$seed}");
            $this->buildScenario($owner, $company);
            $this->useCompany($owner, $company);
            $product = Product::query()->firstOrFail();
            $nails = $this->makeProduct('LB', '0.3333', ['unit' => 'LB']);
            $this->stockIn($nails, '300.5', '0.123457');
            $this->stockIn($product, '400', '5.333333');

            for ($i = 0; $i < 60; $i++) {
                try {
                    if (mt_rand(1, 4) < 4) {
                        app(SaleService::class)->confirm(['idempotency_key' => (string) Str::uuid(), 'lines' => [
                            ['product' => $nails->ulid, 'quantity' => mt_rand(1, 6).'.'.mt_rand(0, 9999)],
                            ['product' => $product->ulid, 'quantity' => (string) mt_rand(1, 4), 'discount' => '0.'.mt_rand(10, 99)],
                        ], 'payments' => [['method' => $this->method('EFECTIVO')->ulid, 'amount' => '500']]]);
                    } else {
                        $sale = Sale::query()->inRandomOrder(mt_rand())->firstOrFail();
                        $line = $sale->items()->firstOrFail();
                        app(SaleCorrectionService::class)->returnItems($sale, [['sale_item_id' => $line->id, 'quantity' => '1', 'condition' => mt_rand(0, 1) ? 'good' : 'damaged']], 'cash', 'x', (string) Str::uuid());
                    }
                } catch (UserFacingException) {
                    continue; // rechazos legítimos: existencia o disponible insuficiente
                }
            }

            $this->assertGreaterThan(25, Sale::query()->count(), 'La simulación casi no vendió');
            $this->assertSame(0, Artisan::call('business:reconcile', ['--company' => $company->ulid]), "Semilla {$seed}: ".Artisan::output());
        }
    }

    public function test_cr5_a_cashier_cannot_void_a_sale(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $records = $this->buildScenario($owner, $company);
        $cashier = $this->addMember($company, 'cashier');

        $this->actingInCompany($cashier, $company)->post(route('sales.void', $records['sale']), ['reason' => 'x'])->assertForbidden();
        $this->assertSame(0, Sale::withoutGlobalScopes()->where('status', 'voided')->count());

        $this->actingInCompany($owner, $company)->post(route('sales.void', $records['sale']), ['reason' => 'x'])->assertSessionHas('error'); // ya tiene un abono
    }

    public function test_pos_endpoint_sells_holds_and_answers_json_errors(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $records = $this->buildScenario($owner, $company);
        $lines = [['product' => $records['product'], 'quantity' => '1', 'presentation' => $records['presentation']]];
        $method = $this->inCompany($company, fn () => $this->method('EFECTIVO')->ulid);
        $as = fn () => $this->actingInCompany($owner, $company);

        $as()->postJson(route('pos.preview'), ['lines' => $lines])->assertOk()->assertJsonPath('data.totals.total', '20.00');
        $as()->postJson(route('pos.confirm'), ['idempotency_key' => (string) Str::uuid(), 'lines' => $lines, 'payments' => [['method' => $method, 'amount' => '50']]])
            ->assertCreated()->assertJsonPath('data.total', '20.00')->assertJsonPath('data.change', '30.00');
        $as()->postJson(route('pos.confirm'), ['idempotency_key' => (string) Str::uuid(), 'lines' => [['product' => $records['product'], 'quantity' => '9999']], 'payments' => [['method' => $method, 'amount' => '999999']]])
            ->assertStatus(409)->assertJsonStructure(['message']);

        $held = $as()->postJson(route('pos.hold'), ['payload' => ['lines' => $lines, 'cart' => [['ulid' => $records['product'], 'name' => 'P', 'quantity' => '2']], 'customer' => null, 'quote' => null]])->assertCreated()->json('data.ulid');
        $as()->getJson(route('pos.held', $held))->assertOk()->assertJsonPath('data.payload.cart.0.quantity', '2');
        $as()->getJson(route('products.search', ['q' => '750'.$company->id]))->assertOk()->assertJsonPath('data.0.presentation.ulid', $records['presentation']);
    }

    public function test_cr9_an_import_with_invalid_rows_saves_nothing_and_shows_each_error(): void
    {
        Storage::fake('local'); // no escribir en el almacenamiento real
        [$owner, $company] = $this->createCompany();
        $as = fn () => $this->actingInCompany($owner, $company);
        $bad = "sku,nombre,precio\nA-1,Martillo,5.50\nA-1,Repetido,3\n,Sin sku,2\nA-3,Precio malo,abc\n";

        $as()->post(route('products.import.preview'), ['file' => UploadedFile::fake()->createWithContent('p.csv', $bad)])
            ->assertOk()->assertSee('1 filas válidas')->assertSee('SKU duplicado')->assertSee('Precio no válido');
        $as()->post(route('products.import.store'))->assertSessionHas('error');
        $this->assertSame(0, DB::table('products')->count());

        $as()->post(route('products.import.preview'), ['file' => UploadedFile::fake()->createWithContent('p.csv', "sku;nombre;precio;categoria\nA-1;Martillo ñ;5.50;Herramientas\n")])->assertOk();
        $as()->post(route('products.import.store'))->assertSessionHas('status');
        $this->assertSame('Martillo ñ', DB::table('products')->value('name'));
    }

    public function test_reports_match_the_documents_and_exports_neutralize_formulas(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $this->buildScenario($owner, $company);
        $this->useCompany($owner, $company);
        $today = BusinessDate::today();
        // 2 × 11.30 = 22.60 (20.00 + 2.60 IVA); costo 2 × 5 = 10 → utilidad bruta 10.00.
        $s = app(ReportService::class)->salesSummary($today, $today);
        $this->assertSame(['22.60', '20.00', '2.60', '10.00', '10.00', '50.0'], [$s['total'], $s['subtotal'], $s['tax'], $s['cost'], $s['gross_profit'], $s['margin']]);
        $this->assertSame('3.00', app(ReportService::class)->expensesTotal($today, $today));

        DB::table('sales')->update(['customer_name' => '=HYPERLINK("http://malo")']);
        $csv = $this->actingInCompany($owner, $company)->get(route('reports.export', 'clientes'))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(0, Dec::cmp($s['net'], '22.6'));
    }

    public function test_the_company_filter_is_only_bypassed_in_the_membership_directory(): void
    {
        $offenders = [];
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() === 'php' && $file->getFilename() !== 'MembershipDirectory.php'
                && preg_match('/(without|only)GlobalScope|newQueryWithoutScope/i', (string) file_get_contents($file->getPathname()))) {
                $offenders[] = $file->getPathname();
            }
        }
        $this->assertSame([], $offenders);
    }
}
