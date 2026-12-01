<?php

namespace App\Modules\Inventory\Services;

use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Exceptions\InsufficientStock;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Único punto de entrada para cambiar existencias (Fase 0 §2 y §4).
 *
 * - Cada cambio crea un movimiento de kardex y actualiza el saldo en la
 *   misma transacción del documento que lo origina.
 * - Los saldos se bloquean (SELECT … FOR UPDATE) siempre en el mismo orden
 *   (sucursal, producto) para evitar interbloqueos entre operaciones.
 * - Entradas: costo promedio ponderado C' = (Q·C + q·c) / (Q + q).
 * - Salidas: al costo promedio vigente, salvo que el documento fije el
 *   costo (devolución a proveedor, con revaloración del promedio).
 * - Existencia negativa no permitida: la operación completa se rechaza.
 * - Los servicios y productos sin control de existencias no generan movimientos.
 */
class InventoryService
{
    /**
     * @param  list<array{branch_id: int, product_id: int, quantity: string, type: string, unit_cost?: string|null, reason?: string|null, revalue?: bool}>  $entries
     * @return array<int, StockMovement|null> por índice de $entries (null si el producto no lleva existencias)
     */
    public function apply(array $entries, string $sourceType, int $sourceId): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Los movimientos de inventario deben registrarse dentro de la transacción del documento.');
        }

        $products = Product::query()->whereIn('id', array_unique(array_column($entries, 'product_id')))->get()->keyBy('id');

        // Orden estable de bloqueo: sucursal, producto, índice original.
        $order = array_keys($entries);
        usort($order, fn (int $a, int $b) => [$entries[$a]['branch_id'], $entries[$a]['product_id'], $a] <=> [$entries[$b]['branch_id'], $entries[$b]['product_id'], $b]);

        $result = [];
        $businessDate = BusinessDate::today();

        foreach ($order as $index) {
            $entry = $entries[$index];
            $product = $products->get($entry['product_id']) ?? throw new LogicException('Producto inexistente en la empresa.');

            if (! $product->isStockable()) {
                $result[$index] = null;

                continue;
            }

            $result[$index] = $this->move($product, $entry, $sourceType, $sourceId, $businessDate);
        }

        ksort($result);

        return $result;
    }

    /** Existencia y costo actuales (sin bloqueo, solo lectura). */
    public function balance(int $branchId, int $productId): StockBalance
    {
        return StockBalance::query()->where('branch_id', $branchId)->where('product_id', $productId)->first()
            ?? new StockBalance(['branch_id' => $branchId, 'product_id' => $productId, 'quantity' => '0.0000', 'avg_cost' => '0.000000']);
    }

    /**
     * @param  array{branch_id: int, product_id: int, quantity: string, type: string, unit_cost?: string|null, reason?: string|null, revalue?: bool}  $entry
     */
    private function move(Product $product, array $entry, string $sourceType, int $sourceId, string $businessDate): StockMovement
    {
        $qty = Dec::of((string) $entry['quantity']);

        if ($qty->isZero()) {
            throw new LogicException('Un movimiento de inventario no puede tener cantidad cero.');
        }

        $balance = $this->lockBalance($entry['branch_id'], $product->id);
        $before = Dec::of((string) $balance->quantity);
        $avgBefore = (string) $balance->avg_cost;
        $after = $before->plus($qty);

        if ($after->isNegative()) {
            throw new InsufficientStock($product->name, Dec::qty($before), Dec::qty($qty->abs()));
        }

        if ($qty->isPositive()) {
            $unitCost = Dec::cost($entry['unit_cost'] ?? $avgBefore);
            $avgAfter = Dec::weightedAverage((string) $balance->quantity, $avgBefore, (string) $qty, $unitCost);
        } elseif (($entry['revalue'] ?? false) === true && isset($entry['unit_cost'])) {
            // Salida a un costo distinto del promedio (devolución a proveedor): se recalcula el
            // promedio con el valor restante. Si no es coherente (negativo), el promedio queda en cero.
            $unitCost = Dec::cost($entry['unit_cost']);
            $remainingValue = $before->multipliedBy($avgBefore)->minus($qty->abs()->multipliedBy($unitCost));
            $avgAfter = $after->isZero() || $remainingValue->isNegative()
                ? ($after->isZero() ? $avgBefore : '0.000000')
                : (string) $remainingValue->dividedBy($after, Dec::COST, RoundingMode::HalfUp);
        } else {
            $unitCost = $avgBefore;
            $avgAfter = $avgBefore;
        }

        $balance->forceFill(['quantity' => Dec::qty($after), 'avg_cost' => Dec::cost($avgAfter)])->save();

        $movement = new StockMovement;
        $movement->forceFill([
            'branch_id' => $entry['branch_id'],
            'product_id' => $product->id,
            'type' => $entry['type'],
            'quantity' => Dec::qty($qty),
            'unit_cost' => Dec::cost($unitCost),
            'total_cost' => Dec::round($qty->multipliedBy($unitCost), 4),
            'qty_before' => Dec::qty($before),
            'qty_after' => Dec::qty($after),
            'avg_cost_before' => Dec::cost($avgBefore),
            'avg_cost_after' => Dec::cost($avgAfter),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'reason' => $entry['reason'] ?? null,
            'user_id' => Auth::id(),
            'business_date' => $businessDate,
        ])->save();

        return $movement;
    }

    /** Bloquea el saldo y devuelve la existencia vigente (para comparar y ajustar en la misma transacción). */
    public function lockedQuantity(int $branchId, int $productId): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('El bloqueo de saldos requiere una transacción.');
        }

        return (string) $this->lockBalance($branchId, $productId)->quantity;
    }

    private function lockBalance(int $branchId, int $productId): StockBalance
    {
        $companyId = app(CompanyContext::class)->companyId();

        DB::table('stock_balances')->insertOrIgnore([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'quantity' => 0,
            'avg_cost' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return StockBalance::query()->where('branch_id', $branchId)->where('product_id', $productId)->lockForUpdate()->firstOrFail();
    }
}
