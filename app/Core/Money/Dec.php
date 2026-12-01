<?php

namespace App\Core\Money;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Aritmética decimal exacta y redondeo centralizado (Fase 0 §2 "Dinero").
 *
 * Nunca se usan float para importes ni cantidades. Los valores viajan como
 * string (así los devuelve MySQL para DECIMAL) y se operan con BigDecimal.
 * Escalas aprobadas: precio 4, total 2, costo promedio 6, cantidad 4.
 * Redondeo: mitad hacia arriba (HALF_UP), por línea.
 */
final class Dec
{
    public const PRICE = 4;

    public const MONEY = 2;

    public const COST = 6;

    public const QTY = 4;

    public const RATE = 4;

    public static function of(BigNumber|int|string|null $value): BigDecimal
    {
        if ($value === null || $value === '') {
            return BigDecimal::zero();
        }

        return BigDecimal::of($value);
    }

    public static function round(BigNumber|int|string|null $value, int $scale): string
    {
        return (string) self::of($value)->toScale($scale, RoundingMode::HalfUp);
    }

    public static function money(BigNumber|int|string|null $value): string
    {
        return self::round($value, self::MONEY);
    }

    public static function qty(BigNumber|int|string|null $value): string
    {
        return self::round($value, self::QTY);
    }

    public static function cost(BigNumber|int|string|null $value): string
    {
        return self::round($value, self::COST);
    }

    public static function price(BigNumber|int|string|null $value): string
    {
        return self::round($value, self::PRICE);
    }

    /** @param iterable<BigNumber|int|string|null> $values */
    public static function sum(iterable $values): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($values as $value) {
            $total = $total->plus(self::of($value));
        }

        return $total;
    }

    public static function cmp(BigNumber|int|string|null $a, BigNumber|int|string|null $b): int
    {
        return self::of($a)->compareTo(self::of($b));
    }

    public static function isZero(BigNumber|int|string|null $value): bool
    {
        return self::of($value)->isZero();
    }

    /** Valida y normaliza una entrada de usuario; null si no es un decimal válido. */
    public static function parse(mixed $value, int $scale): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = str_replace([',', ' '], ['', ''], trim($value));

        if (! preg_match('/^-?\d{1,15}(\.\d+)?$/', $value)) {
            return null;
        }

        return self::round($value, $scale);
    }

    /**
     * Costo promedio ponderado (Fase 0 §2): C' = (Q·C + q·c) / (Q + q).
     * Si la existencia resultante es cero, el costo de la entrada.
     */
    public static function weightedAverage(string $qty, string $avgCost, string $inQty, string $inCost): string
    {
        $q = self::of($qty);
        $newQty = $q->plus($inQty);

        if ($newQty->isNegativeOrZero()) {
            return self::cost($inCost);
        }

        $value = $q->multipliedBy($avgCost)->plus(self::of($inQty)->multipliedBy($inCost));

        return (string) $value->dividedBy($newQty, self::COST, RoundingMode::HalfUp);
    }

    /** Formato de presentación: 1,234.56 */
    public static function format(BigNumber|int|string|null $value, int $decimals = 2): string
    {
        $rounded = self::round($value, $decimals);
        $negative = str_starts_with($rounded, '-');
        $rounded = ltrim($rounded, '-');
        [$int, $frac] = array_pad(explode('.', $rounded), 2, '');
        $int = strrev(implode(',', str_split(strrev($int), 3))); // agrupación de miles sin pasar por float

        return ($negative ? '-' : '').$int.($decimals > 0 ? '.'.$frac : '');
    }
}
