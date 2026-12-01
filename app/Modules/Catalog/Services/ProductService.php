<?php

namespace App\Modules\Catalog\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\UserFacingException;
use App\Modules\Catalog\Models\Presentation;
use App\Modules\Catalog\Models\Product;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Productos, servicios y presentaciones.
 *
 * - SKU único por empresa; código de barras único entre productos y presentaciones.
 * - Cada cambio de precio queda en price_history (y solo con permiso catalog.prices).
 * - Se archivan, no se borran: los documentos históricos los siguen referenciando.
 */
class ProductService
{
    public const FIELDS = [
        'type', 'sku', 'barcode', 'name', 'description', 'category_id', 'brand_id', 'unit_id', 'tax_id',
        'tax_treatment', 'price', 'track_stock', 'min_stock', 'max_stock', 'allow_discount', 'notes',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Product
    {
        $this->entitlements->assertOperative();
        $data = $this->normalize($data);
        $this->assertBarcodeFree($data['barcode'] ?? null);

        return DB::transaction(function () use ($data): Product {
            $product = new Product;
            $product->forceFill(array_intersect_key($data, array_flip(self::FIELDS)) + ['status' => 'active']);
            $this->save($product);
            $this->recordPrice($product, null, (string) $product->price);
            $this->audit->record('product.created', $product, null, $product->only(self::FIELDS));

            return $product;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Product $product, array $data, bool $canChangePrices): Product
    {
        $this->entitlements->assertOperative();
        $data = $this->normalize($data);
        $this->assertBarcodeFree($data['barcode'] ?? null, productId: $product->id);

        if (Dec::cmp((string) $data['price'], (string) $product->price) !== 0 && ! $canChangePrices) {
            throw new UserFacingException('No tienes permiso para cambiar precios.', 403);
        }

        if ($product->type !== $data['type'] && DB::table('stock_movements')->where('product_id', $product->id)->exists()) {
            throw new UserFacingException('No se puede cambiar el tipo de un producto que ya tiene movimientos de inventario.');
        }

        return DB::transaction(function () use ($product, $data): Product {
            $original = $product->getAttributes();
            $oldPrice = (string) $product->price;
            $product->forceFill(array_intersect_key($data, array_flip(self::FIELDS)));
            $this->save($product);

            if (Dec::cmp($oldPrice, (string) $product->price) !== 0) {
                $this->recordPrice($product, $oldPrice, (string) $product->price);
            }

            $this->audit->recordChanges('product.updated', $product, $original);

            return $product;
        });
    }

    public function setStatus(Product $product, string $status, ?string $reason = null): void
    {
        $this->entitlements->assertOperative();

        DB::transaction(function () use ($product, $status, $reason): void {
            $before = $product->status;
            $product->forceFill(['status' => $status])->save();
            $this->audit->record($status === 'archived' ? 'product.archived' : 'product.restored', $product, ['status' => $before], ['status' => $status], $reason);
        });
    }

    /** @param array{name: string, factor: string, barcode?: string|null, price: string} $data */
    public function savePresentation(Product $product, array $data, ?Presentation $presentation = null, bool $canChangePrices = true): Presentation
    {
        $this->entitlements->assertOperative();
        $barcode = isset($data['barcode']) && $data['barcode'] !== '' ? $data['barcode'] : null;
        $this->assertBarcodeFree($barcode, presentationId: $presentation?->id);

        if (Dec::of($data['factor'])->isNegativeOrZero()) {
            throw new UserFacingException('El factor de la presentación debe ser mayor que cero.');
        }

        if ($presentation !== null && Dec::cmp($data['price'], (string) $presentation->price) !== 0 && ! $canChangePrices) {
            throw new UserFacingException('No tienes permiso para cambiar precios.', 403);
        }

        return DB::transaction(function () use ($product, $data, $presentation, $barcode): Presentation {
            $isNew = $presentation === null;
            $presentation ??= new Presentation;
            $oldPrice = $isNew ? null : (string) $presentation->price;
            $presentation->forceFill([
                'product_id' => $product->id,
                'name' => $data['name'],
                'factor' => Dec::qty($data['factor']),
                'barcode' => $barcode,
                'price' => Dec::price($data['price']),
                'status' => $presentation->status ?? 'active',
            ]);

            try {
                $presentation->save();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingException('Ese código de barras ya está en uso.');
            }

            if ($oldPrice === null || Dec::cmp($oldPrice, (string) $presentation->price) !== 0) {
                DB::table('price_history')->insert([
                    'company_id' => $product->company_id, 'product_id' => $product->id, 'presentation_id' => $presentation->id,
                    'old_price' => $oldPrice, 'new_price' => $presentation->price, 'changed_by_user_id' => Auth::id(),
                ]);
            }

            $this->audit->record($isNew ? 'presentation.created' : 'presentation.updated', $presentation, null, $presentation->only(['name', 'factor', 'barcode', 'price']));

            return $presentation;
        });
    }

    public function archivePresentation(Presentation $presentation): void
    {
        DB::transaction(function () use ($presentation): void {
            $presentation->forceFill(['status' => 'archived'])->save();
            $this->audit->record('presentation.archived', $presentation, ['status' => 'active'], ['status' => 'archived']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $data['sku'] = strtoupper(trim((string) $data['sku']));
        $data['barcode'] = isset($data['barcode']) && trim((string) $data['barcode']) !== '' ? trim((string) $data['barcode']) : null;
        $data['price'] = Dec::price((string) ($data['price'] ?? '0'));

        if ($data['type'] === Product::SERVICE) {
            $data['track_stock'] = false;
            $data['min_stock'] = $data['max_stock'] = null;
        }

        if (($data['tax_treatment'] ?? Product::TAXED) !== Product::TAXED) {
            $data['tax_id'] = null;
        }

        foreach (['min_stock', 'max_stock'] as $field) {
            $data[$field] = isset($data[$field]) && $data[$field] !== '' ? Dec::qty((string) $data[$field]) : null;
        }

        if ($data['min_stock'] !== null && $data['max_stock'] !== null && Dec::cmp($data['min_stock'], $data['max_stock']) > 0) {
            throw new UserFacingException('La existencia mínima no puede ser mayor que la máxima.');
        }

        return $data;
    }

    private function assertBarcodeFree(?string $barcode, ?int $productId = null, ?int $presentationId = null): void
    {
        if ($barcode === null) {
            return;
        }

        $inProducts = Product::query()->where('barcode', $barcode)->when($productId, fn ($q) => $q->whereKeyNot($productId))->exists();
        $inPresentations = Presentation::query()->where('barcode', $barcode)->when($presentationId, fn ($q) => $q->whereKeyNot($presentationId))->exists();

        if ($inProducts || $inPresentations) {
            throw new UserFacingException("El código de barras {$barcode} ya pertenece a otro producto o presentación.");
        }
    }

    private function save(Product $product): void
    {
        try {
            $product->save();
        } catch (UniqueConstraintViolationException) {
            throw new UserFacingException("Ya existe un producto con el SKU {$product->sku} o con ese código de barras.");
        }
    }

    private function recordPrice(Product $product, ?string $old, string $new): void
    {
        DB::table('price_history')->insert([
            'company_id' => $product->company_id,
            'product_id' => $product->id,
            'presentation_id' => null,
            'old_price' => $old,
            'new_price' => $new,
            'changed_by_user_id' => Auth::id(),
        ]);
    }
}
