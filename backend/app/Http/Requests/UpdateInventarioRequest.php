<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cantidad_disponible' => ['sometimes', 'numeric', 'min:0'],
            'stock_minimo' => ['sometimes', 'numeric', 'min:0'],
            'tipo_movimiento' => ['sometimes', Rule::in(['entrada', 'salida'])],
            'delta' => ['required_with:tipo_movimiento', 'numeric', 'gt:0'],
        ];
    }
}
