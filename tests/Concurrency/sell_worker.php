<?php

// Proceso independiente: intenta vender la única unidad de cada producto en el
// instante acordado. Solo funciona sobre una base terminada en _test.

use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Services\StockOperationsService;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, 'Solo en la base de pruebas');
    exit(2);
}

[, $userId, $companyId, $branchId, $method, $start, $file, $mode] = $argv;
$products = json_decode((string) file_get_contents($file), true);
Auth::login(User::query()->findOrFail((int) $userId));
$context = app(CompanyContext::class);
$company = Company::query()->findOrFail((int) $companyId);
$membership = $context->runAs($company, null, fn () => Membership::query()->where('user_id', $userId)->firstOrFail());
$context->set($company, $membership);
$context->setBranchAccess(null, (int) $branchId);

$result = ['sold' => 0, 'rejected' => 0, 'errors' => []];
foreach ($products as $i => $ulid) {
    $at = (float) $start + $i * 0.12;
    while (microtime(true) < $at) {
        usleep(200);
    }
    usleep(random_int(0, 20000)); // ningún proceso gana siempre
    try {
        if ($mode === 'waste') {
            app(StockOperationsService::class)->adjust(Branch::query()->findOrFail((int) $branchId), 'waste', 'Carrera', [['product_id' => (int) Product::query()->where('ulid', $ulid)->value('id'), 'quantity' => '1']]);
        } else {
            app(SaleService::class)->confirm([
                'idempotency_key' => (string) Str::uuid(),
                'lines' => [['product' => $ulid, 'quantity' => '1']],
                'payments' => [['method' => $method, 'amount' => '11.30']],
            ]);
        }
        $result['sold']++;
    } catch (UserFacingException $e) {
        $result['rejected']++;
    } catch (Throwable $e) {
        $result['errors'][] = $e::class.': '.$e->getMessage();
    }
}
echo json_encode($result);
