<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCosechaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_apiario' => ['required', 'integer', 'exists:apiarios,id'],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'producto' => ['required', Rule::in(['Miel', 'Polen', 'Propóleo', 'Jalea Real'])],
            // RN-05: Cantidad en kilogramos > 0
            'cantidad_kg' => ['required', 'numeric', 'gt:0'],
            'porcentaje_humedad' => ['nullable', 'numeric', 'between:10,30'],
            'temporada' => ['required', 'string', 'max:60'],
            'origen_floral' => ['nullable', 'string', 'max:100'],
            'lote' => ['nullable', 'string', 'max:60'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
