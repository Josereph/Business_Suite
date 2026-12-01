<?php

namespace App\Modules\Companies\Services;

use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Treasury\Models\PaymentMethod;

/**
 * Datos iniciales legítimos de cada empresa (no son datos de demostración):
 * unidades de medida, el IVA de El Salvador, métodos de pago y categorías
 * de gasto. Todo es editable por la empresa. Es idempotente: se puede
 * ejecutar varias veces sin duplicar (por código o nombre).
 */
class CompanyDefaults
{
    private const UNITS = [
        ['UNI', 'Unidad', false], ['KG', 'Kilogramo', true], ['LB', 'Libra', true], ['G', 'Gramo', true],
        ['LT', 'Litro', true], ['ML', 'Mililitro', true], ['GAL', 'Galón', true], ['M', 'Metro', true],
        ['CJ', 'Caja', false], ['PAQ', 'Paquete', false], ['DOC', 'Docena', false], ['SRV', 'Servicio', false],
    ];

    private const PAYMENT_METHODS = [
        ['EFECTIVO', 'Efectivo', 'cash', false, 1],
        ['TARJETA', 'Tarjeta de crédito o débito', 'card', true, 2],
        ['TRANSFER', 'Transferencia bancaria', 'transfer', true, 3],
    ];

    private const EXPENSE_CATEGORIES = [
        'Alquiler', 'Energía eléctrica', 'Agua', 'Internet y telefonía', 'Salarios', 'Transporte y combustible',
        'Mantenimiento', 'Papelería y suministros', 'Publicidad', 'Impuestos y tasas', 'Otros',
    ];

    public function __construct(private readonly CompanyContext $context) {}

    public function ensure(Company $company): void
    {
        $this->context->runAs($company, null, function () use ($company): void {
            foreach (self::UNITS as [$code, $name, $decimals]) {
                if (! Unit::query()->where('code', $code)->exists()) {
                    Unit::query()->create(['code' => $code, 'name' => $name, 'allows_decimals' => $decimals, 'status' => 'active']);
                }
            }

            // IVA vigente en El Salvador (13 %). Configurable y versionado por la empresa.
            if (! Tax::query()->where('code', 'IVA')->exists() && $company->country_code === 'SV') {
                Tax::query()->create(['code' => 'IVA', 'name' => 'IVA 13 %', 'rate' => '0.1300', 'is_default' => true, 'status' => 'active']);
            }

            foreach (self::PAYMENT_METHODS as [$code, $name, $kind, $ref, $sort]) {
                if (! PaymentMethod::query()->where('code', $code)->exists()) {
                    PaymentMethod::query()->create(['code' => $code, 'name' => $name, 'kind' => $kind, 'requires_reference' => $ref, 'is_active' => true, 'sort_order' => $sort]);
                }
            }

            foreach (self::EXPENSE_CATEGORIES as $name) {
                if (! ExpenseCategory::query()->where('name', $name)->exists()) {
                    ExpenseCategory::query()->create(['name' => $name, 'status' => 'active']);
                }
            }
        });
    }
}
