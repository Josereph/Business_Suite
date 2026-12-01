<?php

namespace App\Modules\Catalog\Support;

use App\Core\Support\UserFacingException;
use App\Modules\Catalog\Models\Product;
use Illuminate\Http\Request;

/**
 * Lee las líneas de un formulario de documento (lines[i][product] = ULID,
 * quantity, unit_cost…) y resuelve los productos DENTRO de la empresa del
 * contexto. Un ULID ajeno o inexistente se rechaza.
 */
final class LineInput
{
    /**
     * @param  list<string>  $extra  campos adicionales a conservar (unit_cost, purchase_order_line…)
     * @return list<array<string, mixed>> cada línea con product_id resuelto
     */
    public static function read(Request $request, array $extra = []): array
    {
        $rules = ['lines' => ['required', 'array', 'min:1', 'max:300'], 'lines.*.product' => ['required', 'string', 'size:26'], 'lines.*.quantity' => ['required', 'string', 'max:20']];

        foreach ($extra as $field) {
            $rules["lines.*.{$field}"] = ['nullable', 'string', 'max:30'];
        }

        $data = $request->validate($rules, ['lines.required' => 'Agrega al menos un producto.']);
        $ids = Product::query()->whereIn('ulid', array_column($data['lines'], 'product'))->pluck('id', 'ulid');
        $lines = [];

        foreach ($data['lines'] as $line) {
            $id = $ids[$line['product']] ?? throw new UserFacingException('Hay productos no válidos en el documento.');
            $row = ['product_id' => (int) $id, 'quantity' => (string) $line['quantity']];

            foreach ($extra as $field) {
                $row[$field] = isset($line[$field]) ? (string) $line[$field] : null;
            }

            $lines[] = $row;
        }

        return $lines;
    }
}
