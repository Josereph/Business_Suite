<?php

namespace App\Core\Money;

use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Cálculo de una línea de documento (venta, cotización, compra).
 *
 * Regla de redondeo (documentada en docs/formulas.md):
 * - bruto = cantidad × precio, a 2 decimales.
 * - neto = bruto − descuento (el descuento no supera el bruto).
 * - Precio con impuesto incluido: total = neto; base = total / (1 + tasa) a 2 decimales; impuesto = total − base.
 * - Precio sin impuesto: base = neto; impuesto = base × tasa a 2 decimales; total = base + impuesto.
 * - Los totales del documento son la suma de las líneas (no se recalcula el impuesto sobre el total).
 */
final class LineCalculator
{
    /**
     * @param  string  $rate  tasa como fracción (0.13 = 13 %)
     * @return array{gross: string, discount: string, base: string, tax: string, total: string}
     */
    public static function compute(string $quantity, string $unitPrice, string $discount, string $rate, bool $taxIncluded): array
    {
        $qty = Dec::of($quantity);
        $price = Dec::of($unitPrice);
        $disc = Dec::of($discount);
        $r = Dec::of($rate);

        if ($qty->isNegativeOrZero()) {
            throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
        }

        if ($price->isNegative() || $disc->isNegative() || $r->isNegative()) {
            throw new InvalidArgumentException('Precio, descuento y tasa no pueden ser negativos.');
        }

        $gross = $qty->multipliedBy($price)->toScale(Dec::MONEY, RoundingMode::HalfUp);
        $disc = $disc->toScale(Dec::MONEY, RoundingMode::HalfUp);

        if ($disc->isGreaterThan($gross)) {
            throw new InvalidArgumentException('El descuento no puede superar el importe de la línea.');
        }

        $net = $gross->minus($disc);

        if ($taxIncluded) {
            $total = $net;
            $base = $total->dividedBy($r->plus(1), Dec::MONEY, RoundingMode::HalfUp);
            $tax = $total->minus($base);
        } else {
            $base = $net;
            $tax = $base->multipliedBy($r)->toScale(Dec::MONEY, RoundingMode::HalfUp);
            $total = $base->plus($tax);
        }

        return [
            'gross' => (string) $gross,
            'discount' => (string) $disc,
            'base' => (string) $base,
            'tax' => (string) $tax,
            'total' => (string) $total,
        ];
    }
}
