<?php

namespace App\Core\Backup;

/** Qué respaldos conserva la política. Solo reciben protección los verificados. */
final class Retention
{
    /**
     * @param  list<string>  $verifiedIds  de un mismo tipo, del más reciente al más antiguo
     * @param  array{last: int, daily: int, weekly: int, monthly: int}  $rules
     * @return list<string>
     */
    public static function keep(array $verifiedIds, array $rules): array
    {
        // El más reciente se conserva siempre, aunque la configuración diga cero.
        $keep = array_slice($verifiedIds, 0, max(1, $rules['last']));

        foreach (['daily' => 'Y-m-d', 'weekly' => 'o-W', 'monthly' => 'Y-m'] as $rule => $format) {
            $seen = [];

            foreach ($verifiedIds as $id) {
                $date = date_create_immutable_from_format('Ymd\THis\Z', substr($id, 0, 16), new \DateTimeZone('UTC'));
                $period = $date === false ? $id : $date->format($format);

                if (! isset($seen[$period]) && count($seen) < $rules[$rule]) {
                    $seen[$period] = true;
                    $keep[] = $id; // el último de cada período
                }
            }
        }

        return array_values(array_unique($keep));
    }
}
