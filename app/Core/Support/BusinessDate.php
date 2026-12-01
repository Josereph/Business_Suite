<?php

namespace App\Core\Support;

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Carbon;

/**
 * Fecha comercial: el día en la zona horaria de la empresa (Fase 0 §2
 * "Fechas"). Las marcas de tiempo se guardan en UTC; la fecha comercial
 * es la que usan reportes, cierres y vencimientos.
 */
final class BusinessDate
{
    public static function timezone(): string
    {
        $context = app(CompanyContext::class);

        return $context->has() ? $context->company()->timezone : (string) config('business.default_timezone');
    }

    public static function today(): string
    {
        return Carbon::now(self::timezone())->toDateString();
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    /**
     * Rango UTC [inicio, fin] de días comerciales.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function utcRange(string $from, string $to): array
    {
        $tz = self::timezone();

        return [Carbon::parse($from, $tz)->startOfDay()->utc(), Carbon::parse($to, $tz)->endOfDay()->utc()];
    }
}
