<?php

namespace App\Modules\Inventory\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentLine;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\Transfer;
use App\Modules\Inventory\Models\TransferLine;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ajustes (entradas, salidas, mermas), transferencias entre sucursales
 * y conteos físicos. Toda variación de existencias pasa por InventoryService.
 */
class StockOperationsService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly DocumentNumberer $numberer,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
        private readonly CompanyContext $context,
    ) {}

    /**
     * @param  'entry'|'exit'|'waste'  $kind
     * @param  list<array{product_id: int, quantity: string, unit_cost?: string|null}>  $lines
     */
    public function adjust(Branch $branch, string $kind, string $reason, array $lines): StockAdjustment
    {
        $this->entitlements->assertOperative();
        $this->assertBranch($branch);
        $lines = $this->validateLines($lines, requireCost: $kind === 'entry');

        return DB::transaction(function () use ($branch, $kind, $reason, $lines): StockAdjustment {
            $adjustment = new StockAdjustment;
            $adjustment->forceFill([
                'branch_id' => $branch->id,
                'number' => $this->numberer->next($branch->id, 'stock_adjustment'),
                'kind' => $kind,
                'reason' => $reason,
                'user_id' => Auth::id(),
                'business_date' => BusinessDate::today(),
            ])->save();

            $entries = [];
            foreach ($lines as $line) {
                $signed = $kind === 'entry' ? $line['quantity'] : '-'.$line['quantity'];
                $entries[] = [
                    'branch_id' => $branch->id, 'product_id' => $line['product_id'], 'quantity' => $signed,
                    'type' => match ($kind) {
                        'entry' => 'adjustment_in', 'waste' => 'waste', default => 'adjustment_out'
                    },
                    'unit_cost' => $line['unit_cost'] ?? null, 'reason' => $reason,
                ];
            }

            $movements = $this->inventory->apply($entries, 'stock_adjustment', $adjustment->id);

            foreach ($lines as $i => $line) {
                $row = new StockAdjustmentLine;
                $row->forceFill([
                    'stock_adjustment_id' => $adjustment->id,
                    'product_id' => $line['product_id'],
                    'quantity' => $entries[$i]['quantity'],
                    'unit_cost' => $movements[$i]->unit_cost ?? '0',
                ])->save();
            }

            $this->audit->record('stock.adjusted', $adjustment, null, ['kind' => $kind, 'lines' => count($lines)], $reason);

            return $adjustment;
        }, 3);
    }

    /**
     * Despacho: la mercadería sale del origen al costo promedio y queda en tránsito.
     *
     * @param  list<array{product_id: int, quantity: string}>  $lines
     */
    public function dispatchTransfer(Branch $from, Branch $to, array $lines, ?string $notes): Transfer
    {
        $this->entitlements->assertOperative();
        $this->assertBranch($from);

        if ($from->id === $to->id || ! $to->isActive()) {
            throw new UserFacingException('Elige una sucursal de destino activa y distinta de la de origen.');
        }

        $lines = $this->validateLines($lines, requireCost: false);

        return DB::transaction(function () use ($from, $to, $lines, $notes): Transfer {
            $transfer = new Transfer;
            $transfer->forceFill([
                'number' => $this->numberer->next($from->id, 'transfer'),
                'from_branch_id' => $from->id,
                'to_branch_id' => $to->id,
                'status' => Transfer::DISPATCHED,
                'notes' => $notes,
                'dispatched_by' => Auth::id(),
                'dispatched_at' => now(),
            ])->save();

            $entries = array_map(fn ($l) => [
                'branch_id' => $from->id, 'product_id' => $l['product_id'], 'quantity' => '-'.$l['quantity'],
                'type' => 'transfer_out', 'reason' => "Transferencia a {$to->name}",
            ], $lines);

            // CR10: si alguna línea excede la existencia, InventoryService rechaza toda la transferencia.
            $movements = $this->inventory->apply($entries, 'transfer', $transfer->id);

            foreach ($lines as $i => $line) {
                $row = new TransferLine;
                $row->forceFill([
                    'transfer_id' => $transfer->id, 'product_id' => $line['product_id'], 'quantity' => $line['quantity'],
                    'unit_cost' => $movements[$i]->unit_cost ?? '0',
                ])->save();
            }

            $this->audit->record('transfer.dispatched', $transfer, null, ['from' => $from->code, 'to' => $to->code, 'lines' => count($lines)]);

            return $transfer;
        }, 3);
    }

    /**
     * Recepción: entra al destino al costo de origen. Lo no recibido queda
     * registrado como diferencia (faltante) en la línea y en la auditoría.
     *
     * @param  array<int, string>  $received  transfer_line_id => cantidad recibida
     */
    public function receiveTransfer(Transfer $transfer, array $received, ?string $notes): Transfer
    {
        $this->entitlements->assertOperative();

        if (! $this->context->canAccessBranch($transfer->to_branch_id)) {
            throw new UserFacingException('No tienes acceso a la sucursal de destino.', 403);
        }

        return DB::transaction(function () use ($transfer, $received, $notes): Transfer {
            /** @var Transfer $locked */
            $locked = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if ($locked->status !== Transfer::DISPATCHED) {
                throw new UserFacingException('La transferencia ya fue recibida o cancelada.', 409);
            }

            $entries = [];
            $shortages = [];
            $lines = $locked->lines()->get();

            foreach ($lines as $line) {
                $qty = Dec::parse($received[$line->id] ?? (string) $line->quantity, Dec::QTY);

                if ($qty === null || Dec::of($qty)->isNegative() || Dec::cmp($qty, (string) $line->quantity) > 0) {
                    throw new UserFacingException('La cantidad recibida no puede ser negativa ni mayor que la despachada.');
                }

                $line->forceFill(['received_quantity' => $qty])->save();

                if (! Dec::isZero($qty)) {
                    $entries[] = [
                        'branch_id' => $locked->to_branch_id, 'product_id' => $line->product_id, 'quantity' => $qty,
                        'type' => 'transfer_in', 'unit_cost' => (string) $line->unit_cost, 'reason' => 'Recepción de transferencia',
                    ];
                }

                if (Dec::cmp($qty, (string) $line->quantity) < 0) {
                    $shortages[] = ['product_id' => $line->product_id, 'missing' => Dec::qty(Dec::of((string) $line->quantity)->minus($qty))];
                }
            }

            if ($entries !== []) {
                $this->inventory->apply($entries, 'transfer', $locked->id);
            }

            $locked->forceFill([
                'status' => Transfer::RECEIVED,
                'received_by' => Auth::id(),
                'received_at' => now(),
                'notes' => trim(($locked->notes ?? '')."\n".($notes ?? '')) ?: null,
            ])->save();

            $this->audit->record('transfer.received', $locked, null, ['shortages' => $shortages], $notes);

            return $locked;
        }, 3);
    }

    /**
     * Crea un conteo físico con los productos indicados (o todos los que llevan existencias).
     *
     * @param  list<int>  $productIds
     */
    public function openCount(Branch $branch, array $productIds, ?string $notes): StockCount
    {
        $this->entitlements->assertOperative();
        $this->assertBranch($branch);

        $ids = Product::query()->where('type', Product::PRODUCT)->where('track_stock', true)->where('status', 'active')
            ->when($productIds !== [], fn ($q) => $q->whereIn('id', $productIds))->pluck('id');

        if ($ids->isEmpty()) {
            throw new UserFacingException('No hay productos con control de existencias para contar.');
        }

        return DB::transaction(function () use ($branch, $ids, $notes): StockCount {
            $count = new StockCount;
            $count->forceFill([
                'branch_id' => $branch->id,
                'number' => $this->numberer->next($branch->id, 'stock_count'),
                'status' => StockCount::OPEN,
                'notes' => $notes,
                'created_by' => Auth::id(),
            ])->save();

            foreach ($ids as $id) {
                $line = new StockCountLine;
                $line->forceFill(['stock_count_id' => $count->id, 'product_id' => $id])->save();
            }

            $this->audit->record('stock_count.opened', $count, null, ['products' => $ids->count()]);

            return $count;
        });
    }

    /** @param array<int, string|null> $counted stock_count_line_id => cantidad contada */
    public function recordCount(StockCount $count, array $counted): void
    {
        if ($count->status !== StockCount::OPEN) {
            throw new UserFacingException('El conteo ya no está abierto.');
        }

        DB::transaction(function () use ($count, $counted): void {
            foreach ($count->lines()->get() as $line) {
                if (! array_key_exists($line->id, $counted)) {
                    continue;
                }

                $raw = $counted[$line->id];
                $value = $raw === null || $raw === '' ? null : Dec::parse($raw, Dec::QTY);

                if ($raw !== null && $raw !== '' && ($value === null || Dec::of($value)->isNegative())) {
                    throw new UserFacingException('Las cantidades contadas deben ser números mayores o iguales a cero.');
                }

                $line->forceFill(['counted_quantity' => $value])->save();
            }
        });
    }

    /**
     * Aprueba el conteo: compara lo contado con la existencia AL MOMENTO de
     * aprobar (con los saldos bloqueados) y genera el ajuste por la diferencia.
     * Así, las ventas hechas durante el conteo no se cuentan dos veces.
     */
    public function approveCount(StockCount $count, string $reason): StockCount
    {
        $this->entitlements->assertOperative();

        return DB::transaction(function () use ($count, $reason): StockCount {
            /** @var StockCount $locked */
            $locked = StockCount::query()->lockForUpdate()->findOrFail($count->id);

            if ($locked->status !== StockCount::OPEN) {
                throw new UserFacingException('El conteo ya fue aprobado o cancelado.', 409);
            }

            $lines = $locked->lines()->whereNotNull('counted_quantity')->orderBy('product_id')->get();

            if ($lines->isEmpty()) {
                throw new UserFacingException('Registra al menos una cantidad contada antes de aprobar.');
            }

            $adjustment = new StockAdjustment;
            $adjustment->forceFill([
                'branch_id' => $locked->branch_id,
                'number' => $this->numberer->next($locked->branch_id, 'stock_adjustment'),
                'kind' => 'count',
                'reason' => "Conteo físico #{$locked->number}: {$reason}",
                'user_id' => Auth::id(),
                'business_date' => BusinessDate::today(),
            ])->save();

            $entries = [];
            foreach ($lines as $line) {
                $system = $this->inventory->lockedQuantity($locked->branch_id, $line->product_id);
                $diff = Dec::of((string) $line->counted_quantity)->minus($system);
                $line->forceFill(['system_quantity' => Dec::qty($system), 'difference' => Dec::qty($diff)])->save();

                if (! $diff->isZero()) {
                    $entries[] = [
                        'branch_id' => $locked->branch_id, 'product_id' => $line->product_id, 'quantity' => Dec::qty($diff),
                        'type' => 'count', 'reason' => "Conteo físico #{$locked->number}",
                    ];
                }
            }

            if ($entries !== []) {
                $movements = $this->inventory->apply($entries, 'stock_adjustment', $adjustment->id);

                foreach ($entries as $i => $entry) {
                    $row = new StockAdjustmentLine;
                    $row->forceFill([
                        'stock_adjustment_id' => $adjustment->id, 'product_id' => $entry['product_id'],
                        'quantity' => $entry['quantity'], 'unit_cost' => $movements[$i]->unit_cost ?? '0',
                    ])->save();
                }
            }

            $locked->forceFill([
                'status' => StockCount::APPROVED, 'approved_by' => Auth::id(), 'approved_at' => now(),
                'stock_adjustment_id' => $adjustment->id,
            ])->save();

            $this->audit->record('stock_count.approved', $locked, null, ['differences' => count($entries)], $reason);

            return $locked;
        }, 3);
    }

    public function cancelCount(StockCount $count): void
    {
        if ($count->status !== StockCount::OPEN) {
            throw new UserFacingException('Solo se cancelan conteos abiertos.');
        }

        DB::transaction(function () use ($count): void {
            $count->forceFill(['status' => StockCount::CANCELLED])->save();
            $this->audit->record('stock_count.cancelled', $count);
        });
    }

    private function assertBranch(Branch $branch): void
    {
        if (! $branch->isActive() || ! $this->context->canAccessBranch($branch->id)) {
            throw new UserFacingException('Sucursal no disponible.', 404);
        }
    }

    /**
     * Valida cantidades (positivas, decimales solo si la unidad los permite) y costos.
     *
     * @param  list<array{product_id: int, quantity: string, unit_cost?: string|null}>  $lines
     * @return list<array{product_id: int, quantity: string, unit_cost?: string|null}>
     */
    private function validateLines(array $lines, bool $requireCost): array
    {
        if ($lines === []) {
            throw new UserFacingException('Agrega al menos un producto.');
        }

        $products = Product::query()->with('unit')->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $clean = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);

            if ($product === null || ! $product->isStockable() || ! $product->isActive()) {
                throw new UserFacingException('Hay productos no válidos o sin control de existencias.');
            }

            $qty = Dec::parse($line['quantity'], Dec::QTY);

            if ($qty === null || Dec::of($qty)->isNegativeOrZero()) {
                throw new UserFacingException("La cantidad de «{$product->name}» debe ser mayor que cero.");
            }

            if (! $product->unit->allows_decimals && ! Dec::of($qty)->isEqualTo(Dec::of($qty)->toScale(0, RoundingMode::Down))) {
                throw new UserFacingException("«{$product->name}» se maneja en unidades enteras.");
            }

            $cost = null;
            if ($requireCost) {
                $cost = Dec::parse($line['unit_cost'] ?? null, Dec::COST);

                if ($cost === null || Dec::of($cost)->isNegative()) {
                    throw new UserFacingException("Indica el costo unitario de «{$product->name}».");
                }
            }

            $clean[] = ['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => $cost];
        }

        return $clean;
    }
}
