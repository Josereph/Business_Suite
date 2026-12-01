<?php

namespace App\Modules\Catalog\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Money\Dec;
use App\Core\Support\UserFacingException;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use Illuminate\Support\Facades\DB;

/**
 * Importación de productos desde CSV (prompt Fase 2 §25.1):
 * validación de formato → vista previa → errores por fila → duplicados →
 * confirmación → procesamiento en UNA transacción (una importación fallida
 * no deja datos a medias). CR9: las filas inválidas se informan y, si hay
 * alguna, no se importa nada hasta corregirlas.
 */
class ProductImportService
{
    public const COLUMNS = ['sku', 'nombre', 'precio', 'tipo', 'unidad', 'categoria', 'codigo_barras', 'iva', 'existencia_minima'];

    public const MAX_ROWS = 5000;

    public function __construct(
        private readonly ProductService $products,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{rows: list<array{line: int, data: array<string, string>, errors: list<string>, action: string}>, valid: int, invalid: int}
     */
    public function analyze(string $path): array
    {
        $handle = fopen($path, 'rb') ?: throw new UserFacingException('No se pudo leer el archivo.');
        $first = fgets($handle);

        if ($first === false) {
            throw new UserFacingException('El archivo está vacío.');
        }

        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first) ?? $first; // BOM de Excel
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), str_getcsv($first, $delimiter, '"', ''));

        $missing = array_diff(['sku', 'nombre', 'precio'], $header);
        if ($missing !== []) {
            throw new UserFacingException('Faltan columnas obligatorias: '.implode(', ', $missing).'. Descarga la plantilla para ver el formato.');
        }

        $units = Unit::query()->where('status', 'active')->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => $id]);
        $existing = Product::query()->pluck('id', 'sku')->mapWithKeys(fn ($id, $sku) => [mb_strtoupper((string) $sku) => $id]);
        $barcodes = Product::query()->whereNotNull('barcode')->pluck('sku', 'barcode');
        $rows = [];
        $seen = [];
        $line = 1;

        while (($raw = fgets($handle)) !== false) {
            $line++;

            if (trim($raw) === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new UserFacingException('El archivo supera el máximo de '.self::MAX_ROWS.' filas. Divídelo en partes.');
            }

            $values = str_getcsv($raw, $delimiter, '"', '');
            $data = [];
            foreach ($header as $i => $column) {
                $data[$column] = trim((string) ($values[$i] ?? ''));
            }

            $errors = [];
            $sku = mb_strtoupper($data['sku'] ?? '');

            if ($sku === '' || ! preg_match('/^[A-Z0-9\-\._\/]{1,40}$/', $sku)) {
                $errors[] = 'SKU vacío o con caracteres no permitidos';
            } elseif (isset($seen[$sku])) {
                $errors[] = "SKU duplicado en el archivo (fila {$seen[$sku]})";
            }

            $seen[$sku] = $line;

            if (($data['nombre'] ?? '') === '' || mb_strlen($data['nombre']) > 200) {
                $errors[] = 'Nombre vacío o mayor de 200 caracteres';
            }

            $price = Dec::parse($data['precio'] ?? '', Dec::PRICE);
            if ($price === null || Dec::of($price)->isNegative()) {
                $errors[] = 'Precio no válido';
            }

            $type = ($data['tipo'] ?? '') === '' ? 'producto' : mb_strtolower($data['tipo']);
            if (! in_array($type, ['producto', 'servicio'], true)) {
                $errors[] = 'Tipo debe ser "producto" o "servicio"';
            }

            $unitCode = mb_strtoupper(($data['unidad'] ?? '') ?: ($type === 'servicio' ? 'SRV' : 'UNI'));
            if (! $units->has($unitCode)) {
                $errors[] = "Unidad «{$unitCode}» no existe";
            }

            $barcode = $data['codigo_barras'] ?? '';
            if ($barcode !== '' && $barcodes->has($barcode) && mb_strtoupper((string) $barcodes[$barcode]) !== $sku) {
                $errors[] = 'El código de barras ya pertenece a otro producto';
            }

            if (($data['existencia_minima'] ?? '') !== '' && Dec::parse($data['existencia_minima'], Dec::QTY) === null) {
                $errors[] = 'Existencia mínima no válida';
            }

            $rows[] = ['line' => $line, 'data' => $data, 'errors' => $errors, 'action' => $existing->has($sku) ? 'actualizar' : 'crear'];
        }

        fclose($handle);

        if ($rows === []) {
            throw new UserFacingException('El archivo no tiene filas de datos.');
        }

        $invalid = count(array_filter($rows, fn ($r) => $r['errors'] !== []));

        return ['rows' => $rows, 'valid' => count($rows) - $invalid, 'invalid' => $invalid];
    }

    /**
     * Importa todas las filas en una transacción. Si una falla, no queda nada.
     *
     * @return array{created: int, updated: int}
     */
    public function import(string $path, bool $canChangePrices): array
    {
        $analysis = $this->analyze($path);

        if ($analysis['invalid'] > 0) {
            throw new UserFacingException("El archivo tiene {$analysis['invalid']} fila(s) con errores. Corrígelas y vuelve a cargarlo.");
        }

        $units = Unit::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => $id]);
        $tax = Tax::query()->where('is_default', true)->first();

        return DB::transaction(function () use ($analysis, $units, $tax, $canChangePrices): array {
            $created = 0;
            $updated = 0;

            foreach ($analysis['rows'] as $row) {
                $d = $row['data'];
                $type = mb_strtolower($d['tipo'] ?? '') === 'servicio' ? Product::SERVICE : Product::PRODUCT;
                $categoryId = null;

                if (($d['categoria'] ?? '') !== '') {
                    $category = Category::query()->where('name', $d['categoria'])->first()
                        ?? Category::query()->create(['name' => mb_substr($d['categoria'], 0, 120), 'status' => 'active']);
                    $categoryId = $category->id;
                }

                $taxed = ! in_array(mb_strtolower($d['iva'] ?? 'si'), ['no', 'exento', '0'], true);
                $payload = [
                    'type' => $type, 'sku' => $d['sku'], 'barcode' => ($d['codigo_barras'] ?? '') ?: null, 'name' => $d['nombre'],
                    'category_id' => $categoryId, 'unit_id' => $units[mb_strtoupper(($d['unidad'] ?? '') ?: ($type === Product::SERVICE ? 'SRV' : 'UNI'))],
                    'tax_id' => $taxed ? $tax?->id : null, 'tax_treatment' => $taxed ? Product::TAXED : Product::EXEMPT,
                    'price' => $d['precio'], 'track_stock' => $type === Product::PRODUCT, 'allow_discount' => true,
                    'min_stock' => ($d['existencia_minima'] ?? '') ?: null, 'max_stock' => null,
                ];

                $product = Product::query()->where('sku', mb_strtoupper($d['sku']))->first();

                if ($product === null) {
                    $this->products->create($payload);
                    $created++;
                } else {
                    $this->products->update($product, $payload + ['description' => $product->description, 'brand_id' => $product->brand_id, 'notes' => $product->notes], $canChangePrices);
                    $updated++;
                }
            }

            $this->audit->record('products.imported', null, null, ['created' => $created, 'updated' => $updated]);

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * Neutraliza celdas que una hoja de cálculo interpretaría como fórmula
     * (inyección CSV, Fase 0 §6). Se usa en todas las exportaciones.
     */
    public static function safeCell(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value) ? "'".$value : $value;
    }
}
