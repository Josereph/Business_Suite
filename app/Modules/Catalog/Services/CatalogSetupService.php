<?php

namespace App\Modules\Catalog\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Money\Dec;
use App\Core\Support\UserFacingException;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Datos maestros del catálogo (categorías, marcas, unidades) e impuestos.
 * Los impuestos son configurables y versionados: cada cambio de tasa queda
 * en tax_rate_history y no altera documentos ya emitidos (guardan su tasa).
 */
class CatalogSetupService
{
    public const TYPES = ['category' => Category::class, 'brand' => Brand::class, 'unit' => Unit::class];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function save(string $type, array $data, ?Model $model = null): Model
    {
        $class = self::TYPES[$type] ?? throw new UserFacingException('Tipo no válido.', 404);
        $model ??= new $class;
        $isNew = ! $model->exists;

        $attributes = match ($type) {
            'unit' => ['code' => strtoupper((string) $data['code']), 'name' => $data['name'], 'allows_decimals' => (bool) ($data['allows_decimals'] ?? false)],
            'category' => ['name' => $data['name'], 'parent_id' => $data['parent_id'] ?? null],
            default => ['name' => $data['name']],
        };

        if ($type === 'category' && $model->exists && ($attributes['parent_id'] ?? null) === $model->getKey()) {
            throw new UserFacingException('Una categoría no puede ser su propia categoría superior.');
        }

        if ($type === 'unit' && $model->exists && ! $attributes['allows_decimals'] && $model->getAttribute('allows_decimals')
            && DB::table('stock_balances')->join('products', 'products.id', '=', 'stock_balances.product_id')
                ->where('products.unit_id', $model->getKey())->whereRaw('stock_balances.quantity <> FLOOR(stock_balances.quantity)')->exists()) {
            throw new UserFacingException('Hay existencias fraccionarias con esta unidad: no se puede dejar de permitir decimales.');
        }

        return DB::transaction(function () use ($model, $attributes, $type, $isNew): Model {
            $original = $model->getAttributes();
            $model->forceFill($attributes + ($isNew ? ['status' => 'active'] : []));

            try {
                $model->save();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingException('Ya existe un registro con ese nombre o código.');
            }

            $isNew ? $this->audit->record("{$type}.created", $model, null, $attributes) : $this->audit->recordChanges("{$type}.updated", $model, $original);

            return $model;
        });
    }

    public function toggle(string $type, Model $model): void
    {
        $archiving = $model->getAttribute('status') === 'active';

        if ($archiving && $type === 'unit' && Product::query()->where('unit_id', $model->getKey())->where('status', 'active')->exists()) {
            throw new UserFacingException('Hay productos activos con esta unidad. Cámbialos antes de archivarla.');
        }

        DB::transaction(function () use ($model, $type, $archiving): void {
            $model->forceFill(['status' => $archiving ? 'archived' : 'active'])->save();
            $this->audit->record("{$type}.".($archiving ? 'archived' : 'restored'), $model);
        });
    }

    /** @param array{code: string, name: string, rate_percent: string, is_default?: bool} $data */
    public function saveTax(array $data, ?Tax $tax = null): Tax
    {
        $rate = Dec::of($data['rate_percent'])->dividedBy(100, Dec::RATE, RoundingMode::HalfUp);

        if ($rate->isNegative() || $rate->isGreaterThan(1)) {
            throw new UserFacingException('La tasa debe estar entre 0 % y 100 %.');
        }

        return DB::transaction(function () use ($data, $tax, $rate): Tax {
            $isNew = $tax === null;
            $tax ??= new Tax;
            $oldRate = $isNew ? null : (string) $tax->rate;

            if (($data['is_default'] ?? false) === true) {
                Tax::query()->where('is_default', true)->update(['is_default' => false]);
            }

            $tax->forceFill([
                'code' => strtoupper($data['code']),
                'name' => $data['name'],
                'rate' => (string) $rate,
                'is_default' => (bool) ($data['is_default'] ?? false),
                'status' => $tax->status ?? 'active',
            ]);

            try {
                $tax->save();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingException('Ya existe un impuesto con ese código.');
            }

            if ($oldRate === null || Dec::cmp($oldRate, (string) $rate) !== 0) {
                DB::table('tax_rate_history')->insert([
                    'company_id' => $tax->company_id, 'tax_id' => $tax->id, 'old_rate' => $oldRate,
                    'new_rate' => (string) $rate, 'changed_by_user_id' => Auth::id(),
                ]);
            }

            $this->audit->record($isNew ? 'tax.created' : 'tax.updated', $tax, $isNew ? null : ['rate' => $oldRate], ['code' => $tax->code, 'rate' => (string) $rate]);

            return $tax;
        });
    }
}
