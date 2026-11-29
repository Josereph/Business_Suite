<?php

namespace App\Modules\Companies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('company.update');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'trade_name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            // NIT salvadoreño: 14 dígitos (formato antiguo) o 9 (DUI homologado). Se guarda sin guiones.
            'nit' => ['nullable', 'regex:/^(\d{14}|\d{9})$/'],
            'nrc' => ['nullable', 'regex:/^\d{1,8}$/'],
            'economic_activity_code' => ['nullable', 'regex:/^\d{5,6}$/'],
            'economic_activity' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'department_code' => ['nullable', 'regex:/^\d{2}$/'],
            'municipality_code' => ['nullable', 'regex:/^\d{2,4}$/'],
            'district_code' => ['nullable', 'regex:/^\d{2,6}$/'],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'date_format' => ['required', Rule::in(['d/m/Y', 'Y-m-d', 'm/d/Y'])],
            'prices_include_tax' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nit' => $this->filled('nit') ? preg_replace('/\D/', '', (string) $this->input('nit')) : null,
            'nrc' => $this->filled('nrc') ? preg_replace('/\D/', '', (string) $this->input('nrc')) : null,
            'prices_include_tax' => $this->boolean('prices_include_tax'),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nit.regex' => 'El NIT debe tener 14 dígitos, o 9 si es un DUI homologado.',
            'nrc.regex' => 'El NRC solo admite dígitos (hasta 8).',
            'economic_activity_code.regex' => 'El código de actividad económica tiene 5 o 6 dígitos.',
        ];
    }
}
