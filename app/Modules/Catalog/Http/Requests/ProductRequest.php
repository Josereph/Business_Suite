<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('catalog.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Product::PRODUCT, Product::SERVICE])],
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-\._\/]+$/'],
            'barcode' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\.]+$/'],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'size:26'],
            'brand' => ['nullable', 'string', 'size:26'],
            'unit' => ['required', 'string', 'size:26'],
            'tax' => ['nullable', 'string', 'size:26'],
            'tax_treatment' => ['required', Rule::in(array_keys(Product::TREATMENTS))],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'track_stock' => ['boolean'],
            'allow_discount' => ['boolean'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'max_stock' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['track_stock' => $this->boolean('track_stock'), 'allow_discount' => $this->boolean('allow_discount')]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['sku.regex' => 'El SKU solo admite letras, números, guion, punto, guion bajo y barra.', 'barcode.regex' => 'El código de barras solo admite letras, números, guion y punto.'];
    }

    /**
     * Datos para el servicio, con las referencias resueltas DENTRO de la
     * empresa del contexto (un ULID ajeno da 422, no se asocia).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();
        $resolve = function (string $class, ?string $ulid, string $label): ?int {
            if ($ulid === null || $ulid === '') {
                return null;
            }

            /** @var class-string<Model> $class */
            $id = $class::query()->where('ulid', $ulid)->value('id');
            abort_if($id === null, 422, "{$label} no válida.");

            return (int) $id;
        };

        $data['category_id'] = $resolve(Category::class, $data['category'] ?? null, 'Categoría');
        $data['brand_id'] = $resolve(Brand::class, $data['brand'] ?? null, 'Marca');
        $data['unit_id'] = $resolve(Unit::class, $data['unit'], 'Unidad');
        $data['tax_id'] = $resolve(Tax::class, $data['tax'] ?? null, 'Impuesto');
        $data['price'] = (string) $data['price'];
        $data['min_stock'] = isset($data['min_stock']) ? (string) $data['min_stock'] : null;
        $data['max_stock'] = isset($data['max_stock']) ? (string) $data['max_stock'] : null;

        unset($data['category'], $data['brand'], $data['unit'], $data['tax']);

        return $data;
    }
}
