<?php

namespace App\Modules\Branches\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('branches.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Código de establecimiento: 4 caracteres alfanuméricos (catálogo DTE).
            'code' => ['required', 'regex:/^[A-Z0-9]{4}$/'],
            'name' => ['required', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'department_code' => ['nullable', 'regex:/^\d{2}$/'],
            'municipality_code' => ['nullable', 'regex:/^\d{2,4}$/'],
            'district_code' => ['nullable', 'regex:/^\d{2,6}$/'],
            'phone' => ['nullable', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            // Se resuelve dentro de la empresa del contexto por el servicio (ULID público).
            'manager' => ['nullable', 'string', 'size:26'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'El código tiene 4 caracteres: letras mayúsculas o dígitos (p. ej. 0001 o M001).'];
    }
}
